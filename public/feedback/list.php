<?php
// قراءة / إدارة الرسائل والاستمارات — محمي بنفس كود الإحصائيات
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

require __DIR__ . '/telegram.php';

if (!cei_rate_limit('fblist', 8, 600, false)) {
    http_response_code(429);
    echo '{"error":"too_many_attempts"}';
    exit;
}

$code = (string)($_POST['code'] ?? '');
if (!cei_admin_verify($code)) {
    cei_rate_record('fblist', 600);
    sleep(1);
    http_response_code(403);
    echo '{"error":"forbidden"}';
    exit;
}

$d = cei_read_json('cei-feedback.json', []);
$dirty = false;

$del = (string)($_POST['delete'] ?? '');
if ($del !== '' && preg_match('/^[a-f0-9]{12}$/', $del)) {
    $d = array_values(array_filter($d, function ($i) use ($del) {
        return ($i['id'] ?? '') !== $del;
    }));
    $dirty = true;
}

$bulkDel = (string)($_POST['bulk_delete'] ?? '');
if ($bulkDel !== '') {
    $ids = array_values(array_filter(array_map('trim', explode(',', $bulkDel)), function ($x) {
        return (bool)preg_match('/^[a-f0-9]{12}$/', $x);
    }));
    if ($ids) {
        $d = array_values(array_filter($d, function ($i) use ($ids) {
            return !in_array($i['id'] ?? '', $ids, true);
        }));
        $dirty = true;
    }
}

$seen = (string)($_POST['seen'] ?? '');
$val = (($_POST['val'] ?? '1') === '0') ? 0 : 1;
if ($seen !== '' && ($seen === 'all' || preg_match('/^[a-f0-9]{12}$/', $seen))) {
    foreach ($d as &$i) {
        if ($seen === 'all' || ($i['id'] ?? '') === $seen) {
            $i['seen'] = $val;
            if (!isset($i['status']) || $i['status'] === 'new' || $i['status'] === 'seen') {
                $i['status'] = $val ? 'seen' : 'new';
            }
        }
    }
    unset($i);
    $dirty = true;
}

$setStatusId = (string)($_POST['set_status_id'] ?? '');
$newStatus = (string)($_POST['status'] ?? '');
if ($setStatusId !== '' && preg_match('/^[a-f0-9]{12}$/', $setStatusId) && in_array($newStatus, ['new', 'seen', 'replied', 'archived'], true)) {
    foreach ($d as &$i) {
        if (($i['id'] ?? '') === $setStatusId) {
            $i['status'] = $newStatus;
            $i['seen'] = ($newStatus === 'new') ? 0 : 1;
            $dirty = true;
            break;
        }
    }
    unset($i);
}

$noteId = (string)($_POST['note_id'] ?? '');
if ($noteId !== '' && preg_match('/^[a-f0-9]{12}$/', $noteId)) {
    $noteVal = mb_substr(trim(strip_tags((string)($_POST['admin_note'] ?? ''))), 0, 500);
    foreach ($d as &$i) {
        if (($i['id'] ?? '') === $noteId) {
            $i['admin_note'] = $noteVal;
            $dirty = true;
            break;
        }
    }
    unset($i);
}

if ($dirty) {
    cei_write_json('cei-feedback.json', $d);
}

// ضمان توافق الحقول للواجهة الجديدة
foreach ($d as &$i) {
    if (!isset($i['status'])) $i['status'] = !empty($i['seen']) ? 'seen' : 'new';
    if (!isset($i['admin_note'])) $i['admin_note'] = '';
}
unset($i);

echo json_encode(['items' => $d], JSON_UNESCAPED_UNICODE);
