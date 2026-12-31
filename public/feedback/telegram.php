<?php
// مكتبة تيليغرام وإدارة الخادم — شباب الإحسان (متوافقة 100% مع الإعدادات السابقة)
// التوكن محفوظ في cei-telegram-config.php فوق public_html أو داخل مجلد feedback (يولّده GitHub من Secrets).

if (!defined('CEI_TG_LIB')) {
    define('CEI_TG_LIB', 1);

    function cei_doc_root() {
        return rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/\\');
    }

    function cei_parent_root() {
        return dirname(cei_doc_root());
    }

    function cei_store_path($name, $forWrite = true) {
        $cands = array_unique([
            cei_parent_root() . '/' . $name,
            __DIR__ . '/' . $name,
            rtrim(sys_get_temp_dir(), '/\\') . '/' . $name,
        ]);
        foreach ($cands as $p) {
            if (!$forWrite && is_file($p) && is_readable($p)) return $p;
            if ($forWrite) {
                if (is_file($p) && is_writable($p)) return $p;
                if (!file_exists($p) && is_dir(dirname($p)) && is_writable(dirname($p))) return $p;
            }
        }
        return false;
    }

    function cei_existing_path($name) {
        foreach (array_unique([
            cei_parent_root() . '/' . $name,
            __DIR__ . '/' . $name,
            rtrim(sys_get_temp_dir(), '/\\') . '/' . $name,
        ]) as $p) {
            if (is_file($p)) return $p;
        }
        return false;
    }

    function cei_read_json($name, $fallback = []) {
        $p = cei_existing_path($name);
        if (!$p) return $fallback;
        $raw = @file_get_contents($p);
        if ($raw === false || $raw === '') return $fallback;
        $v = json_decode($raw, true);
        return is_array($v) ? $v : $fallback;
    }

    function cei_write_json($name, $data) {
        $p = cei_store_path($name, true);
        if (!$p) return false;
        $fp = @fopen($p, 'c+');
        if (!$fp) return false;
        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        rewind($fp);
        $ok = fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false;
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        return $ok;
    }

    function cei_admin_hash() {
        $hash = 'f7577a42ddd9f4f1929a858f1ad4180d9fb332b99e6cb9a799e895993e3263a5';
        $ext = cei_parent_root() . '/cei-stats-code.txt';
        if (is_file($ext)) {
            $x = strtolower(trim((string)@file_get_contents($ext)));
            if (preg_match('/^[a-f0-9]{64}$/', $x)) $hash = $x;
        }
        return $hash;
    }

    function cei_admin_verify($code) {
        return hash_equals(cei_admin_hash(), hash('sha256', 'cei-stats-v1:' . (string)$code));
    }

    function cei_rate_limit($bucket, $max, $windowSec, $recordNow = false) {
        $rl = rtrim(sys_get_temp_dir(), '/\\') . '/cei-rl-' . $bucket . '-' . substr(hash('sha256', 'cei-rl:' . ($_SERVER['REMOTE_ADDR'] ?? 'x')), 0, 24);
        $now = time();
        $arr = is_file($rl) ? json_decode((string)@file_get_contents($rl), true) : [];
        $arr = array_values(array_filter(is_array($arr) ? $arr : [], function ($t) use ($now, $windowSec) {
            return $t > $now - $windowSec;
        }));
        if (count($arr) >= $max) return false;
        if ($recordNow) {
            $arr[] = $now;
            @file_put_contents($rl, json_encode($arr), LOCK_EX);
        }
        return true;
    }

    function cei_rate_record($bucket, $windowSec) {
        $rl = rtrim(sys_get_temp_dir(), '/\\') . '/cei-rl-' . $bucket . '-' . substr(hash('sha256', 'cei-rl:' . ($_SERVER['REMOTE_ADDR'] ?? 'x')), 0, 24);
        $now = time();
        $arr = is_file($rl) ? json_decode((string)@file_get_contents($rl), true) : [];
        $arr = array_values(array_filter(is_array($arr) ? $arr : [], function ($t) use ($now, $windowSec) {
            return $t > $now - $windowSec;
        }));
        $arr[] = $now;
        @file_put_contents($rl, json_encode($arr), LOCK_EX);
    }

    function cei_h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function cei_default_state() {
        return [
            'muted' => false,
            'notifications' => [
                'donations' => true,
                'feedback' => true,
                'problem' => true,
                'volunteer' => true,
                'sadaqa' => true,
                'status' => true,
            ],
            'quiet_hours' => [
                'enabled' => false,
                'start' => 23,
                'end' => 7,
            ],
            'daily_report' => [
                'enabled' => true,
                'hour' => 21,
                'last_sent' => '',
            ],
            'welcome_text' => 'مرحباً بك في لوحة تحكم بوت شباب الإحسان. اختر من الأزرار أدناه لإدارة الموقع ومتابعة التبرعات والإحصائيات.',
            'extra_admins' => [],
            'webhook_secret' => '',
            'cron_key' => '',
            'github' => [
                'token' => '',
                'repo' => 'CHABABelihssan111/chabab-el-ihssan',
                'branch' => 'main',
            ],
            'pending_input' => [],
        ];
    }

    function cei_get_state() {
        $def = cei_default_state();
        $cur = cei_read_json('cei-telegram-state.json', []);
        $st = array_replace_recursive($def, is_array($cur) ? $cur : []);
        if (empty($st['webhook_secret'])) {
            $st['webhook_secret'] = bin2hex(random_bytes(16));
            cei_write_json('cei-telegram-state.json', $st);
        }
        if (empty($st['cron_key'])) {
            $st['cron_key'] = bin2hex(random_bytes(12));
            cei_write_json('cei-telegram-state.json', $st);
        }
        return $st;
    }

    function cei_save_state($st) {
        return cei_write_json('cei-telegram-state.json', $st);
    }

    function cei_tg_config() {
        $cfgFile = cei_parent_root() . '/cei-telegram-config.php';
        if (!is_file($cfgFile)) $cfgFile = __DIR__ . '/cei-telegram-config.php';
        $cfg = is_file($cfgFile) ? require $cfgFile : [];
        if (!is_array($cfg)) $cfg = [];
        $cfg['api'] = rtrim((string)($cfg['api'] ?? 'https://api.telegram.org'), '/');
        $cfg['base_chats'] = array_values(array_unique(array_filter(array_map('trim', array_map('strval', (array)($cfg['chat_id'] ?? []))))));
        $st = cei_get_state();
        $extra = array_values(array_unique(array_filter(array_map('trim', array_map('strval', (array)($st['extra_admins'] ?? []))))));
        $cfg['all_chats'] = array_values(array_unique(array_merge($cfg['base_chats'], $extra)));
        $cfg['site_url'] = rtrim((string)($cfg['site_url'] ?? 'https://chababelihssan.com'), '/');
        $cfg['github_token'] = trim((string)($cfg['github_token'] ?? ($st['github']['token'] ?? '')));
        $cfg['github_repo'] = trim((string)($cfg['github_repo'] ?? ($st['github']['repo'] ?? 'CHABABelihssan111/chabab-el-ihssan')));
        $cfg['github_branch'] = trim((string)($cfg['github_branch'] ?? ($st['github']['branch'] ?? 'main')));
        $cfg['webhook_secret'] = trim((string)($cfg['webhook_secret'] ?? ($st['webhook_secret'] ?? '')));
        $cfg['cfg_file_found'] = is_file($cfgFile);
        return $cfg;
    }

    function cei_is_admin_chat($chatId) {
        $cfg = cei_tg_config();
        return in_array((string)$chatId, $cfg['all_chats'], true);
    }

    function cei_bot_log($event, $detail = '', $actor = 'system') {
        $logs = cei_read_json('cei-bot-log.json', []);
        if (!is_array($logs)) $logs = [];
        array_unshift($logs, [
            'at' => date('Y-m-d H:i:s'),
            'event' => mb_substr((string)$event, 0, 60),
            'detail' => mb_substr((string)$detail, 0, 300),
            'actor' => mb_substr((string)$actor, 0, 60),
        ]);
        $logs = array_slice($logs, 0, 200);
        cei_write_json('cei-bot-log.json', $logs);
    }

    function cei_in_quiet_hours($st) {
        if (empty($st['quiet_hours']['enabled'])) return false;
        $h = (int)date('G');
        $start = (int)($st['quiet_hours']['start'] ?? 23);
        $end = (int)($st['quiet_hours']['end'] ?? 7);
        if ($start === $end) return false;
        if ($start < $end) return $h >= $start && $h < $end;
        return $h >= $start || $h < $end;
    }

    function cei_should_notify($category) {
        $st = cei_get_state();
        if (!empty($st['muted'])) return false;
        if (isset($st['notifications'][$category]) && !$st['notifications'][$category]) return false;
        // البلاغات العاجلة تتجاوز ساعات الهدوء فقط إذا كانت مفعّلة
        if ($category !== 'problem' && cei_in_quiet_hours($st)) return false;
        return true;
    }

    function cei_tg_call($method, $data = [], $cfg = null) {
        if ($cfg === null) $cfg = cei_tg_config();
        if (empty($cfg['token']) || !function_exists('curl_init')) {
            return ['ok' => false, 'description' => 'Telegram token or cURL missing'];
        }
        $url = $cfg['api'] . '/bot' . $cfg['token'] . '/' . $method;
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $data,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 25,
        ]);
        $res = curl_exec($c);
        $err = $res === false ? curl_error($c) : '';
        curl_close($c);
        if ($res === false) {
            error_log('cei telegram ' . $method . ' curl error: ' . $err);
            return ['ok' => false, 'description' => $err];
        }
        $json = json_decode($res, true);
        if (!is_array($json)) return ['ok' => false, 'description' => 'Invalid JSON from Telegram'];
        if (empty($json['ok'])) error_log('cei telegram ' . $method . ' failed: ' . $res);
        return $json;
    }

    function cei_tg_send($chatId, $html, $replyMarkup = null, $silent = false) {
        $data = [
            'chat_id' => $chatId,
            'text' => mb_substr($html, 0, 4000),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => 'true',
        ];
        if ($silent) $data['disable_notification'] = 'true';
        if ($replyMarkup !== null) $data['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE);
        return cei_tg_call('sendMessage', $data);
    }

    function cei_tg_edit($chatId, $messageId, $html, $replyMarkup = null) {
        $data = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => mb_substr($html, 0, 4000),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => 'true',
        ];
        if ($replyMarkup !== null) $data['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE);
        $res = cei_tg_call('editMessageText', $data);
        if (empty($res['ok']) && stripos((string)($res['description'] ?? ''), 'message is not modified') !== false) {
            return ['ok' => true];
        }
        return $res;
    }

    function cei_tg_edit_caption($chatId, $messageId, $caption, $replyMarkup = null) {
        $data = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'caption' => mb_substr($caption, 0, 1000),
            'parse_mode' => 'HTML',
        ];
        if ($replyMarkup !== null) $data['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE);
        return cei_tg_call('editMessageCaption', $data);
    }

    function cei_tg_answer_cb($callbackId, $text = '', $alert = false) {
        $data = ['callback_query_id' => $callbackId];
        if ($text !== '') $data['text'] = mb_substr($text, 0, 190);
        if ($alert) $data['show_alert'] = 'true';
        return cei_tg_call('answerCallbackQuery', $data);
    }

    function cei_tg_send_photo($chatId, $photoPathOrUrl, $caption = '', $replyMarkup = null) {
        $data = [
            'chat_id' => $chatId,
            'caption' => mb_substr($caption, 0, 1000),
            'parse_mode' => 'HTML',
        ];
        if ($replyMarkup !== null) $data['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE);
        if (is_file($photoPathOrUrl)) {
            $data['photo'] = new CURLFile($photoPathOrUrl);
            $r = cei_tg_call('sendPhoto', $data);
            if (!empty($r['ok'])) return $r;
            // sendPhoto يرفض بعض الصيغ مثل HEIC
            unset($data['photo']);
            $data['document'] = new CURLFile($photoPathOrUrl);
            return cei_tg_call('sendDocument', $data);
        }
        $data['photo'] = $photoPathOrUrl;
        return cei_tg_call('sendPhoto', $data);
    }

    function cei_tg_send_doc($chatId, $filePath, $fileName, $caption = '') {
        $data = [
            'chat_id' => $chatId,
            'document' => new CURLFile($filePath, 'application/octet-stream', $fileName),
            'caption' => mb_substr($caption, 0, 1000),
            'parse_mode' => 'HTML',
        ];
        return cei_tg_call('sendDocument', $data);
    }

    function cei_tg_register_commands() {
        $cmds = [
            ['command' => 'menu', 'description' => 'لوحة التحكم الرئيسية التفاعلية'],
            ['command' => 'stats', 'description' => 'إحصائيات الزوار اليوم و7 و30 يوماً'],
            ['command' => 'donations', 'description' => 'ملخص التبرعات وأحدث الوصولات'],
            ['command' => 'pending', 'description' => 'التبرعات التي تنتظر التحقق'],
            ['command' => 'inbox', 'description' => 'الرسائل وطلبات التطوع والصدقة'],
            ['command' => 'toggle_donate', 'description' => 'فتح أو غلق استمارة التبرع'],
            ['command' => 'maintenance', 'description' => 'وضع الصيانة: /maintenance on أو off'],
            ['command' => 'announce', 'description' => 'شريط الإعلان: /announce النص أو off'],
            ['command' => 'campaign', 'description' => 'تحديث الحملة: /campaign المجموع الهدف'],
            ['command' => 'news', 'description' => 'نشر خبر سريع: /news العنوان | التفاصيل'],
            ['command' => 'deploy', 'description' => 'إعادة بناء ونشر الموقع على الخادم'],
            ['command' => 'status', 'description' => 'فحص حالة الموقع والخدمات'],
            ['command' => 'report', 'description' => 'إرسال التقرير التنفيذي اليومي الآن'],
            ['command' => 'backup', 'description' => 'تصدير نسخة احتياطية كاملة'],
            ['command' => 'search', 'description' => 'بحث في التبرعات والرسائل'],
            ['command' => 'mute', 'description' => 'إيقاف الإشعارات مؤقتاً'],
            ['command' => 'unmute', 'description' => 'تفعيل الإشعارات'],
            ['command' => 'help', 'description' => 'قائمة الأوامر والمساعدة'],
        ];
        return cei_tg_call('setMyCommands', ['commands' => json_encode($cmds, JSON_UNESCAPED_UNICODE)]);
    }

    function cei_phone_wa($raw) {
        $ph = preg_replace('/[^0-9]/', '', (string)$raw);
        if ($ph === '') return '';
        $ph = preg_replace('/^00/', '', $ph);
        if (strpos($ph, '0') === 0) $ph = '213' . substr($ph, 1);
        return strlen($ph) >= 10 ? $ph : '';
    }

    // دالة متوافقة تماماً مع الاستدعاءات السابقة cei_notify($title, $rows, $photo, $replyMarkup, $category)
    function cei_notify($title, $rows, $photo = null, $replyMarkup = null, $category = 'status') {
        $cfg = cei_tg_config();
        if (empty($cfg['token']) || empty($cfg['all_chats']) || !function_exists('curl_init')) return;
        if (!cei_should_notify($category)) {
            cei_bot_log('notify_skipped', $category . ': ' . $title);
            return;
        }

        $text = '<b>' . cei_h($title) . "</b>\n";
        foreach ($rows as $label => $value) {
            if ((string)$value !== '') {
                $text .= "\n<b>" . cei_h($label) . ':</b> ' . cei_h($value);
            }
        }

        foreach ($cfg['all_chats'] as $chat) {
            if ($photo && is_file($photo)) {
                $r = cei_tg_send_photo($chat, $photo, $text, $replyMarkup);
                if (empty($r['ok'])) {
                    cei_tg_send($chat, $text . "\n\nتعذر إرسال صورة الوصل، راجع لوحة الأدمن.", $replyMarkup);
                }
            } else {
                cei_tg_send($chat, $text, $replyMarkup);
            }
        }
        cei_bot_log('notify_sent', $category . ': ' . $title);
    }

    function cei_reply_then_notify($title, $rows, $photo = null, $replyMarkup = null, $category = 'status') {
        ignore_user_abort(true);
        echo '{"ok":1}';
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        cei_notify($title, $rows, $photo, $replyMarkup, $category);
    }

    // =================== GitHub API للتحكم الكامل بالموقع من تيليغرام ===================
    function cei_gh_configured() {
        $cfg = cei_tg_config();
        return !empty($cfg['github_token']) && !empty($cfg['github_repo']);
    }

    function cei_gh_request($path, $method = 'GET', $body = null) {
        $cfg = cei_tg_config();
        if (empty($cfg['github_token'])) return ['ok' => false, 'err' => 'مفتاح GitHub غير مضبوط'];
        $url = 'https://api.github.com/repos/' . $cfg['github_repo'] . '/' . ltrim($path, '/');
        $c = curl_init($url);
        $headers = [
            'Authorization: token ' . $cfg['github_token'],
            'Accept: application/vnd.github+json',
            'User-Agent: ChababElIhssanBot/2.0',
        ];
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        curl_setopt_array($c, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 25,
        ]);
        if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        $res = curl_exec($c);
        $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
        $err = $res === false ? curl_error($c) : '';
        curl_close($c);
        if ($res === false) return ['ok' => false, 'err' => $err];
        $json = $res !== '' ? json_decode($res, true) : [];
        if ($code >= 200 && $code < 300) return ['ok' => true, 'code' => $code, 'data' => is_array($json) ? $json : []];
        return ['ok' => false, 'code' => $code, 'err' => $json['message'] ?? ('HTTP ' . $code)];
    }

    function cei_gh_read_json($filePath) {
        $cfg = cei_tg_config();
        $r = cei_gh_request('contents/' . ltrim($filePath, '/') . '?ref=' . urlencode($cfg['github_branch']));
        if (!$r['ok']) return $r;
        $raw = base64_decode(preg_replace('/\s+/', '', (string)($r['data']['content'] ?? '')));
        $json = json_decode((string)$raw, true);
        if (!is_array($json)) return ['ok' => false, 'err' => 'Invalid JSON in ' . $filePath];
        return ['ok' => true, 'sha' => $r['data']['sha'] ?? '', 'data' => $json];
    }

    function cei_gh_commit_files($files, $message) {
        $cfg = cei_tg_config();
        $branch = $cfg['github_branch'];
        $ref = cei_gh_request('git/ref/heads/' . $branch);
        if (!$ref['ok']) return $ref;
        $baseSha = $ref['data']['object']['sha'] ?? '';
        $commit = cei_gh_request('git/commits/' . $baseSha);
        if (!$commit['ok']) return $commit;
        $baseTree = $commit['data']['tree']['sha'] ?? '';

        $treeItems = [];
        foreach ($files as $f) {
            if (!empty($f['del'])) {
                $treeItems[] = ['path' => $f['path'], 'mode' => '100644', 'type' => 'blob', 'sha' => null];
                continue;
            }
            $payload = isset($f['b64'])
                ? ['content' => $f['b64'], 'encoding' => 'base64']
                : ['content' => (string)$f['text'], 'encoding' => 'utf-8'];
            $blob = cei_gh_request('git/blobs', 'POST', $payload);
            if (!$blob['ok']) return $blob;
            $treeItems[] = ['path' => $f['path'], 'mode' => '100644', 'type' => 'blob', 'sha' => $blob['data']['sha']];
        }

        $newTree = cei_gh_request('git/trees', 'POST', ['base_tree' => $baseTree, 'tree' => $treeItems]);
        if (!$newTree['ok']) return $newTree;
        $newCommit = cei_gh_request('git/commits', 'POST', [
            'message' => 'Telegram Bot — ' . $message,
            'tree' => $newTree['data']['sha'],
            'parents' => [$baseSha],
        ]);
        if (!$newCommit['ok']) return $newCommit;
        return cei_gh_request('git/refs/heads/' . $branch, 'PATCH', ['sha' => $newCommit['data']['sha']]);
    }

    function cei_gh_dispatch_deploy() {
        $cfg = cei_tg_config();
        return cei_gh_request('actions/workflows/deploy-dzsecurity.yml/dispatches', 'POST', ['ref' => $cfg['github_branch']]);
    }

    function cei_gh_latest_run() {
        $r = cei_gh_request('actions/runs?per_page=1');
        if (!$r['ok']) return $r;
        $run = $r['data']['workflow_runs'][0] ?? null;
        return ['ok' => true, 'run' => $run];
    }

    // =================== ملخصات البيانات والتقارير ===================
    function cei_stats_summary() {
        $days = cei_read_json('cei-stats.json', []);
        $today = date('Y-m-d');
        $yest = date('Y-m-d', strtotime('-1 day'));
        $sumRange = function ($n) use ($days) {
            $res = ['visits' => 0, 'views' => 0, 'dur' => 0, 'durn' => 0, 'src' => [], 'pg' => [], 'dev' => []];
            for ($i = 0; $i < $n; $i++) {
                $k = date('Y-m-d', strtotime("-{$i} days"));
                $d = $days[$k] ?? [];
                $res['visits'] += (int)($d['visits'] ?? 0);
                $res['views'] += (int)($d['views'] ?? 0);
                $res['dur'] += (int)($d['dur'] ?? 0);
                $res['durn'] += (int)($d['durn'] ?? 0);
                foreach (['src', 'pg', 'dev'] as $m) {
                    foreach (($d[$m] ?? []) as $mk => $mv) {
                        $res[$m][$mk] = ($res[$m][$mk] ?? 0) + (int)$mv;
                    }
                }
            }
            foreach (['src', 'pg', 'dev'] as $m) arsort($res[$m]);
            return $res;
        };
        return [
            'today' => [
                'date' => $today,
                'visits' => (int)($days[$today]['visits'] ?? 0),
                'views' => (int)($days[$today]['views'] ?? 0),
            ],
            'yesterday' => [
                'date' => $yest,
                'visits' => (int)($days[$yest]['visits'] ?? 0),
                'views' => (int)($days[$yest]['views'] ?? 0),
            ],
            'd7' => $sumRange(7),
            'd30' => $sumRange(30),
            'total_days' => count($days),
        ];
    }

    function cei_donations_summary() {
        $items = cei_read_json('cei-donations.json', []);
        $state = cei_read_json('cei-donation-settings.json', ['open' => true]);
        $pending = 0; $verified = 0; $rejected = 0;
        $totalAll = 0; $totalVerified = 0; $totalPending = 0;
        $campaigns = [];
        foreach ($items as $it) {
            $amt = (float)str_replace([',', ' '], '', (string)($it['amount'] ?? 0));
            $st = $it['status'] ?? 'pending';
            $totalAll += $amt;
            if ($st === 'verified') { $verified++; $totalVerified += $amt; }
            elseif ($st === 'rejected') { $rejected++; }
            else { $pending++; $totalPending += $amt; }
            $camp = $it['campaign'] ?? ($it['project'] ?? 'عام');
            $campaigns[$camp] = ($campaigns[$camp] ?? 0) + $amt;
        }
        arsort($campaigns);
        return [
            'open' => ($state['open'] ?? true) === true,
            'count' => count($items),
            'pending' => $pending,
            'verified' => $verified,
            'rejected' => $rejected,
            'total_all' => $totalAll,
            'total_verified' => $totalVerified,
            'total_pending' => $totalPending,
            'campaigns' => array_slice($campaigns, 0, 6, true),
            'latest' => array_slice($items, 0, 5),
        ];
    }

    function cei_feedback_summary() {
        $items = cei_read_json('cei-feedback.json', []);
        $unread = 0; $fb = 0; $fm = 0; $problems = 0; $volunteers = 0; $sadaqa = 0;
        foreach ($items as $it) {
            $isUnread = empty($it['seen']);
            if ($isUnread) $unread++;
            if (($it['kind'] ?? '') === 'feedback') $fb++; else $fm++;
            if (($it['type'] ?? '') === 'problem' && $isUnread) $problems++;
            if (($it['type'] ?? '') === 'join' && $isUnread) $volunteers++;
            if (($it['type'] ?? '') === 'sadaqa' && $isUnread) $sadaqa++;
        }
        return [
            'count' => count($items),
            'unread' => $unread,
            'feedback' => $fb,
            'forms' => $fm,
            'unread_problems' => $problems,
            'unread_volunteers' => $volunteers,
            'unread_sadaqa' => $sadaqa,
        ];
    }

    function cei_build_report_html() {
        $s = cei_stats_summary();
        $d = cei_donations_summary();
        $f = cei_feedback_summary();
        $topSrc = '';
        $i = 0;
        foreach ($s['d7']['src'] as $k => $v) {
            $topSrc .= ($i++ ? ' • ' : '') . cei_h($k) . ': ' . $v;
            if ($i >= 3) break;
        }
        $avgDur = $s['d7']['durn'] > 0 ? round($s['d7']['dur'] / $s['d7']['durn']) . 'ث' : '—';
        $txt = "<b>📊 التقرير التنفيذي — شباب الإحسان</b>\n";
        $txt .= '<i>' . date('Y-m-d H:i') . "</i>\n\n";
        $txt .= "<b>👥 الزيارات:</b>\n";
        $txt .= "• اليوم: <b>{$s['today']['visits']}</b> زيارة ({$s['today']['views']} مشاهدة)\n";
        $txt .= "• أمس: <b>{$s['yesterday']['visits']}</b> زيارة\n";
        $txt .= "• آخر 7 أيام: <b>{$s['d7']['visits']}</b> زيارة ({$s['d7']['views']} مشاهدة)\n";
        $txt .= "• آخر 30 يوماً: <b>{$s['d30']['visits']}</b> زيارة\n";
        $txt .= "• متوسط البقاء (7أ): <b>{$avgDur}</b>\n";
        if ($topSrc !== '') $txt .= "• أهم المصادر (7أ): {$topSrc}\n";
        $txt .= "\n<b>💎 التبرعات:</b> (" . ($d['open'] ? 'الاستمارة مفتوحة' : 'الاستمارة مغلقة') . ")\n";
        $txt .= "• الإجمالي: <b>{$d['count']}</b> تبرع — " . number_format($d['total_all']) . " دج\n";
        $txt .= "• الموثّقة: <b>{$d['verified']}</b> — " . number_format($d['total_verified']) . " دج\n";
        $txt .= "• قيد التحقق: <b>{$d['pending']}</b> — " . number_format($d['total_pending']) . " دج\n";
        $txt .= "\n<b>📬 الرسائل والطلبات:</b>\n";
        $txt .= "• غير مقروءة: <b>{$f['unread']}</b> من أصل {$f['count']}\n";
        $txt .= "• بلاغات جديدة: <b>{$f['unread_problems']}</b> | تطوع: <b>{$f['unread_volunteers']}</b> | صدقة: <b>{$f['unread_sadaqa']}</b>";
        return $txt;
    }

    function cei_export_backup_data() {
        return [
            'exported_at' => date('c'),
            'site' => 'chababelihssan.com',
            'donations' => cei_read_json('cei-donations.json', []),
            'donation_settings' => cei_read_json('cei-donation-settings.json', ['open' => true]),
            'feedback' => cei_read_json('cei-feedback.json', []),
            'stats' => cei_read_json('cei-stats.json', []),
            'bot_logs' => cei_read_json('cei-bot-log.json', []),
        ];
    }

    function cei_health_check() {
        $cfg = cei_tg_config();
        $siteOk = false; $siteCode = 0; $latency = 0;
        if (function_exists('curl_init')) {
            $t0 = microtime(true);
            $c = curl_init($cfg['site_url'] . '/');
            curl_setopt_array($c, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true]);
            curl_exec($c);
            $siteCode = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
            $latency = (int)round((microtime(true) - $t0) * 1000);
            curl_close($c);
            $siteOk = ($siteCode >= 200 && $siteCode < 400);
        }
        $writable = [];
        foreach (['cei-donations.json', 'cei-feedback.json', 'cei-stats.json', 'cei-telegram-state.json'] as $n) {
            $writable[$n] = (cei_store_path($n, true) !== false);
        }
        return [
            'site_ok' => $siteOk,
            'site_code' => $siteCode,
            'site_latency_ms' => $latency,
            'php_version' => PHP_VERSION,
            'curl_loaded' => function_exists('curl_init'),
            'tg_token_set' => !empty($cfg['token']),
            'tg_chats_count' => count($cfg['all_chats']),
            'github_connected' => cei_gh_configured(),
            'storage_writable' => $writable,
            'disk_free_mb' => function_exists('disk_free_space') ? round(@disk_free_space(__DIR__) / 1048576) : null,
            'time' => date('Y-m-d H:i:s'),
        ];
    }
}
