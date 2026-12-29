<?php
// إشعارات تيليغرام. التوكن محفوظ في cei-telegram-config.php فوق public_html (ليس في GitHub).
function cei_notify($title, $rows, $photo = null) {
    $cfgFile = dirname($_SERVER['DOCUMENT_ROOT'] ?? __DIR__) . '/cei-telegram-config.php';
    if (!is_file($cfgFile)) $cfgFile = __DIR__ . '/cei-telegram-config.php'; // يولّده GitHub من الـ Secrets
    if (!is_file($cfgFile) || !function_exists('curl_init')) return;
    $cfg = require $cfgFile;
    if (empty($cfg['token']) || empty($cfg['chat_id'])) return;

    $text = $title . "\n";
    foreach ($rows as $label => $value) if ((string)$value !== '') $text .= "\n" . $label . ': ' . $value;

    $api = ($cfg['api'] ?? 'https://api.telegram.org') . '/bot' . $cfg['token'] . '/';
    $call = function ($method, $data) use ($api) {
        $c = curl_init($api . $method);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $data, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 25]);
        $res = curl_exec($c);
        $ok = $res !== false && !empty(json_decode($res, true)['ok']);
        if (!$ok) error_log('cei telegram ' . $method . ' failed: ' . ($res === false ? curl_error($c) : $res));
        return $ok;
    };

    foreach ((array)$cfg['chat_id'] as $chat) {
        if ($photo && is_file($photo)) {
            $caption = mb_substr($text, 0, 1000);
            // sendPhoto يرفض بعض الصيغ (مثل HEIC) فنرسلها كملف
            if (!$call('sendPhoto', ['chat_id' => $chat, 'caption' => $caption, 'photo' => new CURLFile($photo)])
                && !$call('sendDocument', ['chat_id' => $chat, 'caption' => $caption, 'document' => new CURLFile($photo)])) {
                $call('sendMessage', ['chat_id' => $chat, 'text' => $text . "\n\n⚠️ تعذر إرسال الصورة، راجع لوحة الأدمن."]);
            }
        } else {
            $call('sendMessage', ['chat_id' => $chat, 'text' => $text]);
        }
    }
}

// يرد على الزائر أولاً ثم يرسل الإشعار، حتى لا يتأخر الموقع
function cei_reply_then_notify($title, $rows, $photo = null) {
    ignore_user_abort(true);
    echo '{"ok":1}';
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    cei_notify($title, $rows, $photo);
}
