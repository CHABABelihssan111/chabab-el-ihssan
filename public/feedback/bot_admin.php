<?php
// =========================================================================
// واجهة برمجة لوحة تحكم البوت والإدارة الموحّدة — /admin/ و /admin/bot.html
// محمية بنفس رمز الإدارة/الإحصائيات (SHA-256 + حد محاولات)
// =========================================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/telegram.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo '{"ok":0,"err":"method"}';
    exit;
}

if (!cei_rate_limit('bot-admin', 10, 600, false)) {
    http_response_code(429);
    echo '{"ok":0,"err":"too_many_attempts"}';
    exit;
}

$code = (string)($_POST['code'] ?? '');
if (!cei_admin_verify($code)) {
    cei_rate_record('bot-admin', 600);
    sleep(1);
    http_response_code(403);
    echo '{"ok":0,"err":"forbidden"}';
    exit;
}

$action = (string)($_POST['action'] ?? 'status');
$cfg = cei_tg_config();
$st = cei_get_state();

// نظرة عامة موحّدة تُستعمل داخل لوحة /admin الرئيسية
if ($action === 'overview') {
    $don = cei_donations_summary();
    $fb = cei_feedback_summary();
    $stats = cei_stats_summary();
    $me = !empty($cfg['token']) ? cei_tg_call('getMe', [], $cfg) : ['ok' => false];
    $wh = !empty($cfg['token']) ? cei_tg_call('getWebhookInfo', [], $cfg) : ['ok' => false];
    echo json_encode([
        'ok' => 1,
        'stats' => $stats,
        'donations' => [
            'open' => $don['open'],
            'count' => $don['count'],
            'pending' => $don['pending'],
            'verified' => $don['verified'],
            'rejected' => $don['rejected'],
            'total_all' => $don['total_all'],
            'total_verified' => $don['total_verified'],
            'total_pending' => $don['total_pending'],
        ],
        'feedback' => $fb,
        'bot' => [
            'connected' => !empty($me['ok']),
            'username' => $me['result']['username'] ?? '',
            'webhook_url' => $wh['result']['url'] ?? '',
            'pending_updates' => (int)($wh['result']['pending_update_count'] ?? 0),
            'muted' => !empty($st['muted']),
            'github_connected' => cei_gh_configured(),
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'status') {
    $me = !empty($cfg['token']) ? cei_tg_call('getMe', [], $cfg) : ['ok' => false, 'description' => 'Token غير مضبوط'];
    $wh = !empty($cfg['token']) ? cei_tg_call('getWebhookInfo', [], $cfg) : ['ok' => false];
    $publicState = $st;
    // لا نُرجع التوكن أو المفاتيح السرية أبداً للواجهة
    $publicState['github'] = [
        'connected' => cei_gh_configured(),
        'repo' => $cfg['github_repo'],
        'branch' => $cfg['github_branch'],
        'has_token' => !empty($cfg['github_token']),
    ];
    unset($publicState['pending_input'], $publicState['webhook_secret']);
    echo json_encode([
        'ok' => 1,
        'token_configured' => !empty($cfg['token']),
        'cfg_file_found' => $cfg['cfg_file_found'],
        'base_chats' => $cfg['base_chats'],
        'all_chats' => $cfg['all_chats'],
        'webhook_default_url' => $cfg['site_url'] . '/feedback/bot.php',
        'cron_url' => $cfg['site_url'] . '/feedback/bot.php?action=cron&key=' . $st['cron_key'],
        'me' => !empty($me['ok']) ? $me['result'] : null,
        'me_error' => empty($me['ok']) ? ($me['description'] ?? '') : '',
        'webhook' => !empty($wh['ok']) ? $wh['result'] : null,
        'state' => $publicState,
        'logs' => array_slice(cei_read_json('cei-bot-log.json', []), 0, 50),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'set_webhook') {
    $url = trim((string)($_POST['url'] ?? ''));
    if ($url === '') $url = $cfg['site_url'] . '/feedback/bot.php';
    if (!preg_match('#^https://#i', $url)) {
        http_response_code(422);
        echo '{"ok":0,"err":"يجب أن يبدأ رابط الـ Webhook بـ https://"}';
        exit;
    }
    $r = cei_tg_call('setWebhook', [
        'url' => $url,
        'secret_token' => $st['webhook_secret'],
        'drop_pending_updates' => (($_POST['drop_pending'] ?? '0') === '1') ? 'true' : 'false',
        'allowed_updates' => json_encode(['message', 'callback_query']),
    ], $cfg);
    if (!empty($r['ok'])) {
        cei_tg_register_commands();
        cei_bot_log('webhook_set', $url, 'admin');
    }
    echo json_encode(['ok' => !empty($r['ok']) ? 1 : 0, 'result' => $r, 'err' => $r['description'] ?? ''], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'delete_webhook') {
    $r = cei_tg_call('deleteWebhook', ['drop_pending_updates' => 'false'], $cfg);
    cei_bot_log('webhook_deleted', '', 'admin');
    echo json_encode(['ok' => !empty($r['ok']) ? 1 : 0, 'result' => $r], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'set_commands') {
    $r = cei_tg_register_commands();
    cei_bot_log('commands_registered', !empty($r['ok']) ? 'ok' : 'fail', 'admin');
    echo json_encode(['ok' => !empty($r['ok']) ? 1 : 0, 'err' => $r['description'] ?? ''], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'test_message') {
    $target = trim((string)($_POST['chat_id'] ?? ''));
    $chats = $target !== '' ? [$target] : $cfg['all_chats'];
    if (!$chats) {
        http_response_code(422);
        echo '{"ok":0,"err":"لا يوجد Chat ID"}';
        exit;
    }
    $sent = 0; $lastErr = '';
    foreach ($chats as $cid) {
        $r = cei_tg_send($cid, "✅ <b>رسالة تجريبية من لوحة التحكم</b>\nالاتصال ببوت شباب الإحسان يعمل بنجاح!\n<i>" . date('Y-m-d H:i:s') . '</i>');
        if (!empty($r['ok'])) $sent++;
        else $lastErr = $r['description'] ?? '';
    }
    cei_bot_log('test_message', "sent={$sent}/" . count($chats), 'admin');
    echo json_encode(['ok' => $sent > 0 ? 1 : 0, 'sent' => $sent, 'total' => count($chats), 'err' => $lastErr], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'broadcast') {
    $msg = trim((string)($_POST['message'] ?? ''));
    $btnText = trim((string)($_POST['btn_text'] ?? ''));
    $btnUrl = trim((string)($_POST['btn_url'] ?? ''));
    $photoUrl = trim((string)($_POST['photo_url'] ?? ''));
    $target = trim((string)($_POST['target'] ?? ''));
    $silent = (($_POST['silent'] ?? '0') === '1');
    if ($msg === '') {
        http_response_code(422);
        echo '{"ok":0,"err":"الرسالة فارغة"}';
        exit;
    }
    $chats = $target !== '' ? array_values(array_filter(array_map('trim', explode(',', $target)))) : $cfg['all_chats'];
    $kb = null;
    if ($btnText !== '' && preg_match('#^https?://#i', $btnUrl)) {
        $kb = ['inline_keyboard' => [[['text' => $btnText, 'url' => $btnUrl]]]];
    }
    $sent = 0; $errs = [];
    foreach ($chats as $cid) {
        if ($photoUrl !== '' && preg_match('#^https?://#i', $photoUrl)) {
            $r = cei_tg_send_photo($cid, $photoUrl, $msg, $kb);
        } else {
            $r = cei_tg_send($cid, $msg, $kb, $silent);
        }
        if (!empty($r['ok'])) $sent++;
        else $errs[] = $cid . ': ' . ($r['description'] ?? 'err');
    }
    cei_bot_log('broadcast', "sent={$sent}/" . count($chats), 'admin');
    echo json_encode(['ok' => $sent > 0 ? 1 : 0, 'sent' => $sent, 'total' => count($chats), 'errors' => $errs], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'save_settings') {
    $raw = json_decode((string)($_POST['settings'] ?? '{}'), true);
    if (!is_array($raw)) {
        http_response_code(422);
        echo '{"ok":0,"err":"invalid_json"}';
        exit;
    }
    if (isset($raw['muted'])) $st['muted'] = (bool)$raw['muted'];
    if (isset($raw['welcome_text'])) $st['welcome_text'] = mb_substr(trim((string)$raw['welcome_text']), 0, 500);
    if (isset($raw['notifications']) && is_array($raw['notifications'])) {
        foreach (['donations', 'feedback', 'problem', 'volunteer', 'sadaqa', 'status'] as $k) {
            if (array_key_exists($k, $raw['notifications'])) $st['notifications'][$k] = (bool)$raw['notifications'][$k];
        }
    }
    if (isset($raw['quiet_hours']) && is_array($raw['quiet_hours'])) {
        $st['quiet_hours']['enabled'] = !empty($raw['quiet_hours']['enabled']);
        $st['quiet_hours']['start'] = max(0, min(23, (int)($raw['quiet_hours']['start'] ?? 23)));
        $st['quiet_hours']['end'] = max(0, min(23, (int)($raw['quiet_hours']['end'] ?? 7)));
    }
    if (isset($raw['daily_report']) && is_array($raw['daily_report'])) {
        $st['daily_report']['enabled'] = !empty($raw['daily_report']['enabled']);
        $st['daily_report']['hour'] = max(0, min(23, (int)($raw['daily_report']['hour'] ?? 21)));
    }
    if (isset($raw['extra_admins']) && is_array($raw['extra_admins'])) {
        $st['extra_admins'] = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $raw['extra_admins'])), function ($id) {
            return (bool)preg_match('/^-?\d{5,15}$/', $id);
        })));
    }
    cei_save_state($st);
    cei_bot_log('settings_saved', 'Bot settings updated', 'admin');
    echo '{"ok":1}';
    exit;
}

if ($action === 'save_github') {
    $tok = trim((string)($_POST['token'] ?? ''));
    $repo = trim((string)($_POST['repo'] ?? 'CHABABelihssan111/chabab-el-ihssan'));
    $branch = trim((string)($_POST['branch'] ?? 'main'));
    if ($tok !== '') $st['github']['token'] = $tok;
    if (preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) $st['github']['repo'] = $repo;
    if (preg_match('#^[A-Za-z0-9_./-]+$#', $branch)) $st['github']['branch'] = $branch;
    cei_save_state($st);
    cei_bot_log('github_config_saved', $st['github']['repo'], 'admin');
    echo json_encode(['ok' => 1, 'connected' => !empty($st['github']['token'])]);
    exit;
}

if ($action === 'clear_github') {
    $st['github']['token'] = '';
    cei_save_state($st);
    cei_bot_log('github_token_cleared', '', 'admin');
    echo '{"ok":1}';
    exit;
}

if ($action === 'send_report') {
    $report = cei_build_report_html();
    $sent = 0;
    foreach ($cfg['all_chats'] as $cid) {
        $r = cei_tg_send($cid, $report);
        if (!empty($r['ok'])) $sent++;
    }
    cei_bot_log('manual_report', "sent={$sent}", 'admin');
    echo json_encode(['ok' => $sent > 0 ? 1 : 0, 'sent' => $sent, 'html' => $report], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'regen_secret') {
    $st['webhook_secret'] = bin2hex(random_bytes(16));
    $st['cron_key'] = bin2hex(random_bytes(12));
    cei_save_state($st);
    cei_bot_log('secrets_regenerated', '', 'admin');
    echo json_encode(['ok' => 1, 'cron_url' => $cfg['site_url'] . '/feedback/bot.php?action=cron&key=' . $st['cron_key']]);
    exit;
}

if ($action === 'health') {
    echo json_encode(['ok' => 1, 'health' => cei_health_check()], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'logs') {
    echo json_encode(['ok' => 1, 'logs' => cei_read_json('cei-bot-log.json', [])], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'clear_logs') {
    cei_write_json('cei-bot-log.json', []);
    echo '{"ok":1}';
    exit;
}

if ($action === 'backup') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="chabab-server-backup-' . date('Y-m-d') . '.json"');
    echo json_encode(cei_export_backup_data(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

http_response_code(400);
echo '{"ok":0,"err":"unknown_action"}';
