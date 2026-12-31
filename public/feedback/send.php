<?php
// استقبال الملاحظات والاقتراحات واستمارتي الانضمام/الصدقة الجارية — شباب الإحسان
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo '{"ok":0}';
    exit;
}

require __DIR__ . '/telegram.php';

// حد الطلبات: 6 رسائل كل 10 دقائق لكل عنوان (بصمة فقط)
if (!cei_rate_limit('fb', 6, 600, false)) {
    http_response_code(429);
    echo '{"ok":0,"err":"rate"}';
    exit;
}

// فخ للروبوتات: حقل مخفي يجب أن يبقى فارغاً
if (!empty($_POST['website'])) {
    echo '{"ok":1}';
    exit;
}

function cut_fb($s, $n) {
    $s = trim((string)$s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s);
    return mb_substr($s, 0, $n);
}

$kind = (($_POST['kind'] ?? '') === 'feedback') ? 'feedback' : 'form';
$id = bin2hex(random_bytes(6));
$item = [
    'id' => $id,
    'kind' => $kind,
    'at' => date('Y-m-d H:i:s'),
    'page' => cut_fb($_POST['page'] ?? '', 80),
    'seen' => 0,
    'status' => 'new',
    'admin_note' => '',
];

if ($kind === 'feedback') {
    $allowedTypes = ['suggestion', 'remark', 'problem', 'thanks'];
    $item['type'] = in_array($_POST['type'] ?? '', $allowedTypes, true) ? $_POST['type'] : 'suggestion';
    $item['name'] = cut_fb($_POST['name'] ?? '', 80);
    $item['contact'] = cut_fb($_POST['contact'] ?? '', 120);
    $item['message'] = cut_fb($_POST['message'] ?? '', 2000);
    if (mb_strlen($item['message']) < 3) {
        http_response_code(422);
        echo '{"ok":0,"err":"message_required"}';
        exit;
    }
} else {
    $item['type'] = in_array($_POST['type'] ?? '', ['join', 'sadaqa'], true) ? $_POST['type'] : 'join';
    foreach (['name' => 80, 'phone' => 30, 'email' => 120, 'wilaya' => 60, 'amount' => 30, 'project' => 80, 'skills' => 200, 'note' => 1500] as $k => $n) {
        $item[$k] = cut_fb($_POST[$k] ?? '', $n);
    }
    if (mb_strlen($item['name']) < 2 || mb_strlen($item['phone']) < 6) {
        http_response_code(422);
        echo '{"ok":0,"err":"required"}';
        exit;
    }
}

$p = cei_store_path('cei-feedback.json', true);
if (!$p) {
    http_response_code(500);
    echo '{"ok":0,"err":"storage"}';
    exit;
}

$fp = @fopen($p, 'c+');
if (!$fp) {
    http_response_code(500);
    echo '{"ok":0,"err":"storage"}';
    exit;
}
flock($fp, LOCK_EX);
$d = json_decode(stream_get_contents($fp) ?: '[]', true);
if (!is_array($d)) $d = [];
array_unshift($d, $item);
$d = array_slice($d, 0, 3000);
ftruncate($fp, 0);
rewind($fp);
fwrite($fp, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

cei_rate_record('fb', 600);

$titles = [
    'join' => '🙋 طلب تطوع / انضمام جديد',
    'sadaqa' => '🌱 طلب صدقة جارية',
    'suggestion' => '💡 اقتراح جديد',
    'remark' => '📝 ملاحظة جديدة',
    'problem' => '⚠️ بلاغ عن مشكلة',
    'thanks' => '💚 رسالة شكر',
];
$labels = [
    'name' => 'الاسم',
    'phone' => 'الهاتف',
    'email' => 'البريد',
    'contact' => 'التواصل',
    'wilaya' => 'الولاية',
    'amount' => 'المبلغ',
    'project' => 'المشروع',
    'skills' => 'المهارات',
    'note' => 'ملاحظة',
    'message' => 'الرسالة',
    'page' => 'الصفحة',
    'at' => 'التاريخ',
];
$rows = [];
foreach ($labels as $k => $label) {
    if (isset($item[$k]) && (string)$item[$k] !== '') $rows[$label] = $item[$k];
}

// تصنيف الإشعار للتحكم الفردي في البوت
$cat = 'feedback';
if ($item['type'] === 'problem') $cat = 'problem';
elseif ($item['type'] === 'join') $cat = 'volunteer';
elseif ($item['type'] === 'sadaqa') $cat = 'sadaqa';

$btnRow = [['text' => '👁 تم الاطلاع', 'callback_data' => 'fb:seen:' . $id]];
$phoneRaw = $item['phone'] ?? '';
if ($phoneRaw === '' && preg_match('/[0-9]{8,}/', (string)($item['contact'] ?? ''))) $phoneRaw = $item['contact'];
$wa = cei_phone_wa($phoneRaw);
if ($wa !== '') $btnRow[] = ['text' => '💬 واتساب', 'url' => 'https://wa.me/' . $wa];
$btnRow[] = ['text' => '🗑 حذف', 'callback_data' => 'fb:del:' . $id];
$markup = ['inline_keyboard' => [$btnRow]];

cei_reply_then_notify($titles[$item['type']] ?? '📬 رسالة جديدة', $rows, null, $markup, $cat);
