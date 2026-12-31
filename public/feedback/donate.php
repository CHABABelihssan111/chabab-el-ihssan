<?php
// إدارة التبرعات واستقبال الوصولات — شباب الإحسان
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/telegram.php';

$statePath = cei_store_path('cei-donation-settings.json', true);
if (!$statePath) {
    http_response_code(500);
    echo '{"ok":0,"err":"storage"}';
    exit;
}
$state = cei_read_json('cei-donation-settings.json', ['open' => true]);

// GET: حالة استمارة التبرع للزوار (تبقى كما هي بدون تغيير للموقع الرئيسي)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode(['open' => ($state['open'] ?? true) === true]);
    exit;
}

$action = (string)($_POST['action'] ?? '');
$code = (string)($_POST['code'] ?? '');
$isAdminAction = in_array($action, ['status', 'toggle', 'list', 'delete', 'set_status', 'update_note', 'add_manual', 'bulk_delete', 'export_csv'], true);

if ($isAdminAction) {
    if (!cei_rate_limit('don-admin', 10, 600, false)) {
        http_response_code(429);
        echo '{"ok":0,"err":"too_many_attempts"}';
        exit;
    }
    if (!cei_admin_verify($code)) {
        cei_rate_record('don-admin', 600);
        sleep(1);
        http_response_code(403);
        echo '{"ok":0,"err":"forbidden"}';
        exit;
    }

    if ($action === 'status') {
        echo json_encode(['ok' => 1, 'open' => ($state['open'] ?? true) === true]);
        exit;
    }

    if ($action === 'toggle') {
        $state['open'] = ($_POST['open'] ?? '0') === '1';
        $state['updated_at'] = date('Y-m-d H:i:s');
        cei_write_json('cei-donation-settings.json', $state);
        cei_bot_log('donate_toggle', $state['open'] ? 'opened' : 'closed', 'admin');
        if (cei_should_notify('status')) {
            cei_notify('🎛 تحديث استمارة التبرع', [
                'الحالة الجديدة' => $state['open'] ? 'مفتوحة للزوار' : 'مغلقة مؤقتاً',
                'بواسطة' => 'لوحة التحكم',
                'التاريخ' => $state['updated_at'],
            ], null, null, 'status');
        }
        echo json_encode(['ok' => 1, 'open' => $state['open']]);
        exit;
    }

    $items = cei_read_json('cei-donations.json', []);

    if ($action === 'list') {
        // ضمان توافق العناصر القديمة بإضافة حقل status افتراضي
        foreach ($items as &$it) {
            if (!isset($it['status'])) $it['status'] = 'pending';
        }
        unset($it);
        echo json_encode(['ok' => 1, 'open' => ($state['open'] ?? true) === true, 'items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'set_status') {
        $id = (string)($_POST['id'] ?? '');
        $newStatus = (string)($_POST['status'] ?? 'pending');
        if (!in_array($newStatus, ['pending', 'verified', 'rejected'], true)) {
            http_response_code(422);
            echo '{"ok":0,"err":"status"}';
            exit;
        }
        $updated = null;
        foreach ($items as &$it) {
            if (($it['id'] ?? '') === $id) {
                $it['status'] = $newStatus;
                $it['updated_at'] = date('Y-m-d H:i:s');
                $it['verified_by'] = 'لوحة التحكم';
                $updated = $it;
                break;
            }
        }
        unset($it);
        if (!$updated) {
            http_response_code(404);
            echo '{"ok":0,"err":"not_found"}';
            exit;
        }
        cei_write_json('cei-donations.json', $items);
        $lbl = ['verified' => 'تم التوثيق ✅', 'rejected' => 'مرفوض ❌', 'pending' => 'قيد المراجعة ⏳'][$newStatus];
        cei_bot_log('donation_status', $id . ' -> ' . $newStatus, 'admin');
        cei_notify('💎 تحديث حالة تبرع', [
            'الحالة' => $lbl,
            'المتبرع' => $updated['name'] ?? '',
            'المبلغ' => ($updated['amount'] ?? '') . ' دج',
            'الحملة' => $updated['campaign'] ?? '',
            'بواسطة' => 'لوحة التحكم',
        ], null, null, 'donations');
        echo json_encode(['ok' => 1, 'item' => $updated], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'update_note') {
        $id = (string)($_POST['id'] ?? '');
        $note = mb_substr(trim(strip_tags((string)($_POST['note'] ?? ''))), 0, 500);
        foreach ($items as &$it) {
            if (($it['id'] ?? '') === $id) {
                $it['admin_note'] = $note;
                $it['updated_at'] = date('Y-m-d H:i:s');
                break;
            }
        }
        unset($it);
        cei_write_json('cei-donations.json', $items);
        echo '{"ok":1}';
        exit;
    }

    if ($action === 'add_manual') {
        $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 100);
        $phone = mb_substr(trim(strip_tags((string)($_POST['phone'] ?? ''))), 0, 35);
        $amount = mb_substr(trim(strip_tags((string)($_POST['amount'] ?? ''))), 0, 30);
        $campaign = mb_substr(trim(strip_tags((string)($_POST['campaign'] ?? ''))), 0, 180);
        $bank = mb_substr(trim(strip_tags((string)($_POST['bank'] ?? 'يدوي'))), 0, 100);
        $note = mb_substr(trim(strip_tags((string)($_POST['note'] ?? ''))), 0, 500);
        $status = in_array($_POST['status'] ?? 'verified', ['pending', 'verified', 'rejected'], true) ? $_POST['status'] : 'verified';
        if (mb_strlen($name) < 2 || !is_numeric(str_replace([',', ' '], '', $amount)) || $campaign === '') {
            http_response_code(422);
            echo '{"ok":0,"err":"fields"}';
            exit;
        }
        $item = [
            'id' => bin2hex(random_bytes(6)),
            'at' => date('Y-m-d H:i:s'),
            'name' => $name,
            'phone' => $phone,
            'amount' => $amount,
            'campaign' => $campaign,
            'bank' => $bank,
            'receipt' => '',
            'status' => $status,
            'admin_note' => $note,
            'manual' => true,
        ];
        array_unshift($items, $item);
        $items = array_slice($items, 0, 5000);
        cei_write_json('cei-donations.json', $items);
        cei_bot_log('donation_manual', $name . ' - ' . $amount . ' DA', 'admin');
        echo json_encode(['ok' => 1, 'item' => $item], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        $items = array_values(array_filter($items, function ($x) use ($id) {
            return ($x['id'] ?? '') !== $id;
        }));
        cei_write_json('cei-donations.json', $items);
        cei_bot_log('donation_delete', $id, 'admin');
        echo '{"ok":1}';
        exit;
    }

    if ($action === 'bulk_delete') {
        $ids = array_filter(array_map('trim', explode(',', (string)($_POST['ids'] ?? ''))));
        $items = array_values(array_filter($items, function ($x) use ($ids) {
            return !in_array($x['id'] ?? '', $ids, true);
        }));
        cei_write_json('cei-donations.json', $items);
        cei_bot_log('donation_bulk_delete', count($ids) . ' items', 'admin');
        echo json_encode(['ok' => 1, 'remaining' => count($items)]);
        exit;
    }

    if ($action === 'export_csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="donations-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Date', 'Status', 'Name', 'Phone', 'Amount', 'Campaign', 'Bank', 'Note', 'Receipt']);
        foreach ($items as $it) {
            $safe = function ($v) {
                $s = (string)$v;
                if ($s !== '' && preg_match('/^[=+\-@]/', $s)) $s = "'" . $s;
                return $s;
            };
            fputcsv($out, [
                $safe($it['id'] ?? ''),
                $safe($it['at'] ?? ''),
                $safe($it['status'] ?? 'pending'),
                $safe($it['name'] ?? ''),
                $safe($it['phone'] ?? ''),
                $safe($it['amount'] ?? ''),
                $safe($it['campaign'] ?? ($it['project'] ?? '')),
                $safe($it['bank'] ?? ''),
                $safe($it['admin_note'] ?? ''),
                $safe($it['receipt'] ?? ''),
            ]);
        }
        fclose($out);
        exit;
    }
}

// ====================== إرسال تبرع جديد من الزائر ======================
if ($action !== 'submit') {
    http_response_code(403);
    echo '{"ok":0}';
    exit;
}
if (!($state['open'] ?? true)) {
    http_response_code(403);
    echo '{"ok":0,"closed":1}';
    exit;
}
if (!cei_rate_limit('don-submit', 8, 600, true)) {
    http_response_code(429);
    echo '{"ok":0,"err":"rate"}';
    exit;
}

function clean_don($v, $n = 180) {
    return mb_substr(trim(strip_tags((string)$v)), 0, $n);
}

$name = clean_don($_POST['name'] ?? '', 100);
$phone = clean_don($_POST['phone'] ?? '', 35);
$amount = clean_don($_POST['amount'] ?? '', 30);
$campaign = clean_don($_POST['project'] ?? '', 180);
$bank = clean_don($_POST['bank'] ?? '', 180);

if (mb_strlen($name) < 2 || mb_strlen($phone) < 6 || !is_numeric(str_replace([',', ' '], '', $amount)) || $campaign === '' || $bank === '') {
    http_response_code(422);
    echo '{"ok":0,"err":"fields"}';
    exit;
}

$f = $_FILES['receipt'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8 * 1024 * 1024) {
    http_response_code(422);
    echo '{"ok":0,"err":"receipt"}';
    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
$exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/heic' => 'heic', 'image/heif' => 'heif'];
if (!isset($exts[$mime])) {
    http_response_code(415);
    echo '{"ok":0,"err":"image"}';
    exit;
}

$dir = __DIR__ . '/receipts';
if (!is_dir($dir)) @mkdir($dir, 0755, true);
$file = bin2hex(random_bytes(12)) . '.' . $exts[$mime];
if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $file)) {
    http_response_code(500);
    echo '{"ok":0,"err":"upload"}';
    exit;
}

$id = bin2hex(random_bytes(6));
$item = [
    'id' => $id,
    'at' => date('Y-m-d H:i:s'),
    'name' => $name,
    'phone' => $phone,
    'amount' => $amount,
    'campaign' => $campaign,
    'bank' => $bank,
    'receipt' => '/feedback/receipts/' . $file,
    'status' => 'pending',
    'admin_note' => '',
];

$p = cei_store_path('cei-donations.json', true);
if (!$p) {
    @unlink($dir . '/' . $file);
    http_response_code(500);
    echo '{"ok":0}';
    exit;
}

$fp = fopen($p, 'c+');
flock($fp, LOCK_EX);
$items = json_decode(stream_get_contents($fp) ?: '[]', true);
if (!is_array($items)) $items = [];
array_unshift($items, $item);
$items = array_slice($items, 0, 5000);
ftruncate($fp, 0);
rewind($fp);
fwrite($fp, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
fflush($fp);
flock($fp, LOCK_UN);
fclose($fp);

// أزرار تفاعلية مباشرة في رسالة تيليغرام
$rows = [
    ['text' => '✅ قبول وتوثيق', 'callback_data' => 'don:verify:' . $id],
    ['text' => '❌ رفض', 'callback_data' => 'don:reject:' . $id],
];
$actionRow = [];
$wa = cei_phone_wa($phone);
if ($wa !== '') $actionRow[] = ['text' => '💬 واتساب', 'url' => 'https://wa.me/' . $wa];
$actionRow[] = ['text' => '🗑 حذف', 'callback_data' => 'don:del:' . $id];
$markup = ['inline_keyboard' => [$rows, $actionRow]];

cei_reply_then_notify('💰 تبرع جديد (تحقق من الوصل)', [
    'المبلغ' => $amount . ' دج',
    'الاسم' => $name,
    'الهاتف' => $phone,
    'الحملة' => $campaign,
    'البنك' => $bank,
    'التاريخ' => $item['at'],
    'المعرّف' => $id,
], $dir . '/' . $file, $markup, 'donations');
