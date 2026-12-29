<?php
// استقبال الملاحظات والاقتراحات واستمارتي الانضمام/الصدقة الجارية.
// تُحفظ البيانات في ملف JSON على الاستضافة دون خدمة خارجية.
// الملف يُحفظ فوق public_html إن أمكن، وإلا داخل هذا المجلد (محمي بـ .htaccess).
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":0}'; exit; }

// حد الطلبات: 6 رسائل كل 10 دقائق لكل عنوان (يُخزَّن أثر مشفّر فقط)
$rl = sys_get_temp_dir() . '/cei-rl-fb-' . substr(hash('sha256', 'cei-fb:' . ($_SERVER['REMOTE_ADDR'] ?? 'x')), 0, 24);
$now = time();
$h = is_file($rl) ? json_decode((string)@file_get_contents($rl), true) : [];
$h = array_values(array_filter(is_array($h) ? $h : [], function ($t) use ($now) { return $t > $now - 600; }));
if (count($h) >= 6) { http_response_code(429); echo '{"ok":0,"err":"rate"}'; exit; }

// فخ للروبوتات: حقل مخفي يجب أن يبقى فارغاً
if (!empty($_POST['website'])) { echo '{"ok":1}'; exit; }

function cut($s, $n) { $s = trim((string)$s); $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s); return mb_substr($s, 0, $n); }
$kind = (($_POST['kind'] ?? '') === 'feedback') ? 'feedback' : 'form';
$item = [
    'id' => bin2hex(random_bytes(6)),
    'kind' => $kind,
    'at' => date('Y-m-d H:i:s'),
    'page' => cut($_POST['page'] ?? '', 80),
    'seen' => 0
];

if ($kind === 'feedback') {
    // رسائل الاقتراحات والملاحظات: الاسم ووسيلة التواصل اختياريان حسب الاستمارة.
    $allowedTypes = ['suggestion', 'remark', 'problem', 'thanks'];
    $item['type'] = in_array($_POST['type'] ?? '', $allowedTypes, true) ? $_POST['type'] : 'suggestion';
    $item['name'] = cut($_POST['name'] ?? '', 80);
    $item['contact'] = cut($_POST['contact'] ?? '', 120);
    $item['message'] = cut($_POST['message'] ?? '', 2000);

    if (mb_strlen($item['message']) < 3) {
        http_response_code(422);
        echo '{"ok":0,"err":"message_required"}';
        exit;
    }
} else {
    // استمارات الانضمام والصدقة الجارية — نحافظ على التحقق السابق كما هو.
    $item['type'] = in_array($_POST['type'] ?? '', ['join', 'sadaqa'], true) ? $_POST['type'] : 'join';
    foreach (['name' => 80, 'phone' => 30, 'email' => 120, 'wilaya' => 60, 'amount' => 30, 'project' => 80, 'skills' => 200, 'note' => 1500] as $k => $n) {
        $item[$k] = cut($_POST[$k] ?? '', $n);
    }
    if (mb_strlen($item['name']) < 2 || mb_strlen($item['phone']) < 6) {
        http_response_code(422);
        echo '{"ok":0,"err":"required"}';
        exit;
    }
}

// مسارات التخزين المحتملة (الأول المتاح يُستعمل) — يمنع فشل الحفظ إن كان مجلد الجذر غير قابل للكتابة
$fp = false; $file = '';
foreach (array_unique([dirname($_SERVER['DOCUMENT_ROOT'] ?? __DIR__) . '/cei-feedback.json', __DIR__ . '/cei-feedback.json', rtrim(sys_get_temp_dir(), '/') . '/cei-feedback.json']) as $cand) {
    if (is_file($cand) && !is_writable($cand)) continue;
    $fp = @fopen($cand, 'c+');
    if ($fp) { $file = $cand; break; }
}
if (!$fp) { http_response_code(500); echo '{"ok":0,"err":"storage"}'; exit; }
flock($fp, LOCK_EX);
$d = json_decode(stream_get_contents($fp) ?: '[]', true);
if (!is_array($d)) $d = [];
array_unshift($d, $item);
$d = array_slice($d, 0, 3000);
ftruncate($fp, 0); rewind($fp);
fwrite($fp, json_encode($d, JSON_UNESCAPED_UNICODE));
fflush($fp); flock($fp, LOCK_UN); fclose($fp);

$h[] = $now; @file_put_contents($rl, json_encode($h), LOCK_EX);

require __DIR__ . '/telegram.php';
$titles = ['join' => '🙋 طلب تطوع / انضمام جديد', 'sadaqa' => '🌱 طلب صدقة جارية', 'suggestion' => '💡 اقتراح جديد', 'remark' => '📝 ملاحظة جديدة', 'problem' => '⚠️ بلاغ عن مشكلة', 'thanks' => '💚 رسالة شكر'];
$labels = ['name' => 'الاسم', 'phone' => 'الهاتف', 'email' => 'البريد', 'contact' => 'التواصل', 'wilaya' => 'الولاية', 'amount' => 'المبلغ', 'project' => 'المشروع', 'skills' => 'المهارات', 'note' => 'ملاحظة', 'message' => 'الرسالة', 'at' => 'التاريخ'];
$rows = [];
foreach ($labels as $k => $label) if (isset($item[$k])) $rows[$label] = $item[$k];
cei_reply_then_notify($titles[$item['type']], $rows);
