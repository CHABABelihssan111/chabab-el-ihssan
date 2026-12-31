<?php
// =========================================================================
// بوت تيليغرام التفاعلي الكامل للتحكم بموقع شباب الإحسان
// Webhook URL: https://chababelihssan.com/feedback/bot.php
// Cron Report: https://chababelihssan.com/feedback/bot.php?action=cron&key=CRON_KEY
// =========================================================================
require __DIR__ . '/telegram.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// --------------- وضع التقرير التلقائي (Cron) ---------------
if (($_GET['action'] ?? '') === 'cron') {
    $st = cei_get_state();
    $key = (string)($_GET['key'] ?? '');
    if (empty($st['cron_key']) || !hash_equals($st['cron_key'], $key)) {
        http_response_code(403);
        echo '{"ok":0,"err":"forbidden"}';
        exit;
    }
    if (empty($st['daily_report']['enabled'])) {
        echo '{"ok":1,"skipped":"disabled"}';
        exit;
    }
    $today = date('Y-m-d');
    if (($st['daily_report']['last_sent'] ?? '') === $today && ($_GET['force'] ?? '') !== '1') {
        echo '{"ok":1,"skipped":"already_sent"}';
        exit;
    }
    $cfg = cei_tg_config();
    $report = cei_build_report_html();
    $kb = ['inline_keyboard' => [
        [['text' => '📊 الإحصائيات التفصيلية', 'callback_data' => 'nav:stats'], ['text' => '💎 التبرعات', 'callback_data' => 'nav:donations']],
        [['text' => '📬 الرسائل الجديدة', 'callback_data' => 'nav:inbox'], ['text' => '🎛 تحكم بالموقع', 'callback_data' => 'nav:control']],
    ]];
    foreach ($cfg['all_chats'] as $chat) {
        cei_tg_send($chat, $report, $kb);
    }
    $st['daily_report']['last_sent'] = $today;
    cei_save_state($st);
    cei_bot_log('daily_report_sent', 'Cron dispatched', 'cron');
    echo '{"ok":1,"sent":true}';
    exit;
}

// --------------- التحقق من أن الطلب Webhook حقيقي ---------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => true, 'service' => 'Chabab El Ihssan Bot v2.0']);
    exit;
}

$cfg = cei_tg_config();
if (!empty($cfg['webhook_secret'])) {
    $hdr = (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
    if ($hdr !== '' && !hash_equals($cfg['webhook_secret'], $hdr)) {
        http_response_code(403);
        echo '{"ok":0,"err":"bad_secret"}';
        exit;
    }
}

$raw = file_get_contents('php://input');
$update = json_decode((string)$raw, true);
if (!is_array($update)) {
    echo '{"ok":1}';
    exit;
}

// الرد فوراً لتيليغرام لتجنب إعادة الإرسال عند تنفيذ أوامر GitHub
ignore_user_abort(true);
echo '{"ok":1}';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();

// ==================== لوحات المفاتيح التفاعلية ====================
function bot_main_keyboard() {
    $d = cei_donations_summary();
    $f = cei_feedback_summary();
    $st = cei_get_state();
    $pendBadge = $d['pending'] > 0 ? " ({$d['pending']})" : '';
    $unrBadge = $f['unread'] > 0 ? " ({$f['unread']})" : '';
    return ['inline_keyboard' => [
        [['text' => '📊 الإحصائيات', 'callback_data' => 'nav:stats'], ['text' => "💎 التبرعات{$pendBadge}", 'callback_data' => 'nav:donations']],
        [['text' => "📬 الرسائل والطلبات{$unrBadge}", 'callback_data' => 'nav:inbox'], ['text' => '🎛 تحكم بالموقع', 'callback_data' => 'nav:control']],
        [['text' => '🚀 النشر والتحديث', 'callback_data' => 'nav:deploy'], ['text' => '❤️ فحص الحالة', 'callback_data' => 'nav:health']],
        [['text' => '🔔 الإشعارات' . (!empty($st['muted']) ? ' (مكتوم)' : ''), 'callback_data' => 'nav:notif'], ['text' => '⚙️ الإعدادات', 'callback_data' => 'nav:settings']],
        [['text' => '📄 تقرير اليوم', 'callback_data' => 'bot:report'], ['text' => '💾 نسخة احتياطية', 'callback_data' => 'bot:backup']],
        [['text' => '🔍 بحث سريع', 'callback_data' => 'prompt:search'], ['text' => '🌐 فتح الموقع', 'url' => cei_tg_config()['site_url']]],
    ]];
}

function bot_back_btn($target = 'nav:main', $label = '↩️ رجوع') {
    return [['text' => $label, 'callback_data' => $target]];
}

function bot_main_text() {
    $d = cei_donations_summary();
    $f = cei_feedback_summary();
    $s = cei_stats_summary();
    $st = cei_get_state();
    $ghOk = cei_gh_configured() ? 'متصل' : 'غير مضبوط';
    $donState = $d['open'] ? 'مفتوحة ✅' : 'مغلقة ⛔';
    $muteState = !empty($st['muted']) ? 'مكتومة 🔕' : 'مفعّلة 🔔';
    $welcome = trim((string)($st['welcome_text'] ?? ''));
    return "<b>🏛 لوحة تحكم بوت شباب الإحسان</b>\n"
        . ($welcome !== '' ? "<i>" . cei_h($welcome) . "</i>\n\n" : "\n")
        . "• زيارات اليوم: <b>{$s['today']['visits']}</b> | آخر 7 أيام: <b>{$s['d7']['visits']}</b>\n"
        . "• التبرعات: <b>{$d['pending']}</b> قيد التحقق | الاستمارة: <b>{$donState}</b>\n"
        . "• رسائل غير مقروءة: <b>{$f['unread']}</b> (بلاغات: {$f['unread_problems']})\n"
        . "• الإشعارات: <b>{$muteState}</b> | ربط GitHub: <b>{$ghOk}</b>";
}

function bot_stats_view() {
    $s = cei_stats_summary();
    $avgDur = $s['d7']['durn'] > 0 ? round($s['d7']['dur'] / $s['d7']['durn']) . 'ث' : '—';
    $txt = "<b>📊 إحصائيات الزوار</b>\n\n"
        . "<b>اليوم ({$s['today']['date']}):</b> {$s['today']['visits']} زيارة • {$s['today']['views']} مشاهدة\n"
        . "<b>أمس ({$s['yesterday']['date']}):</b> {$s['yesterday']['visits']} زيارة • {$s['yesterday']['views']} مشاهدة\n"
        . "<b>آخر 7 أيام:</b> {$s['d7']['visits']} زيارة • {$s['d7']['views']} مشاهدة (متوسط البقاء: {$avgDur})\n"
        . "<b>آخر 30 يوماً:</b> {$s['d30']['visits']} زيارة • {$s['d30']['views']} مشاهدة\n";
    if (!empty($s['d30']['src'])) {
        $txt .= "\n<b>مصادر الزوار (30 يوم):</b>\n";
        $i = 0;
        foreach ($s['d30']['src'] as $k => $v) {
            $txt .= '• ' . cei_h($k) . ": <b>{$v}</b>\n";
            if (++$i >= 6) break;
        }
    }
    if (!empty($s['d30']['pg'])) {
        $txt .= "\n<b>أكثر الصفحات مشاهدة (30 يوم):</b>\n";
        $i = 0;
        foreach ($s['d30']['pg'] as $k => $v) {
            $txt .= '• <code>' . cei_h($k) . "</code>: <b>{$v}</b>\n";
            if (++$i >= 5) break;
        }
    }
    if (!empty($s['d30']['dev'])) {
        $txt .= "\n<b>الأجهزة (30 يوم):</b> ";
        $parts = [];
        foreach ($s['d30']['dev'] as $k => $v) $parts[] = cei_h($k) . ': ' . $v;
        $txt .= implode(' | ', $parts);
    }
    $kb = ['inline_keyboard' => [
        [['text' => '🔄 تحديث', 'callback_data' => 'nav:stats'], ['text' => '📄 تقرير كامل', 'callback_data' => 'bot:report']],
        [['text' => '📈 صفحة الإحصائيات', 'url' => cei_tg_config()['site_url'] . '/admin/stats.html']],
        bot_back_btn('nav:main'),
    ]];
    return [$txt, $kb];
}

function bot_donations_view() {
    $d = cei_donations_summary();
    $txt = "<b>💎 مركز التبرعات</b>\n\n"
        . "• حالة الاستمارة: <b>" . ($d['open'] ? 'مفتوحة للزوار ✅' : 'مغلقة ⛔') . "</b>\n"
        . "• إجمالي المسجلة: <b>{$d['count']}</b> (" . number_format($d['total_all']) . " دج)\n"
        . "• موثّقة ✅: <b>{$d['verified']}</b> (" . number_format($d['total_verified']) . " دج)\n"
        . "• قيد التحقق ⏳: <b>{$d['pending']}</b> (" . number_format($d['total_pending']) . " دج)\n"
        . "• مرفوضة ❌: <b>{$d['rejected']}</b>\n";
    if (!empty($d['campaigns'])) {
        $txt .= "\n<b>حسب الحملة:</b>\n";
        foreach ($d['campaigns'] as $c => $amt) {
            $txt .= '• ' . cei_h($c) . ': <b>' . number_format($amt) . " دج</b>\n";
        }
    }
    $togLabel = $d['open'] ? '⛔ إغلاق استمارة التبرع' : '✅ فتح استمارة التبرع';
    $togCb = $d['open'] ? 'ctl:donate_close' : 'ctl:donate_open';
    $kb = ['inline_keyboard' => [
        [['text' => "⏳ قيد التحقق ({$d['pending']})", 'callback_data' => 'nav:pending'], ['text' => '📋 أحدث 5 تبرعات', 'callback_data' => 'don:recent']],
        [['text' => $togLabel, 'callback_data' => $togCb]],
        [['text' => '🔄 تحديث', 'callback_data' => 'nav:donations'], ['text' => '🌐 إدارة التبرعات', 'url' => cei_tg_config()['site_url'] . '/admin/donations.html']],
        bot_back_btn('nav:main'),
    ]];
    return [$txt, $kb];
}

function bot_control_view() {
    $d = cei_donations_summary();
    $ghOk = cei_gh_configured();
    $txt = "<b>🎛 التحكم المباشر بالموقع</b>\n\n"
        . "• استمارة التبرع (فوري): <b>" . ($d['open'] ? 'مفتوحة ✅' : 'مغلقة ⛔') . "</b>\n";
    $rows = [
        [['text' => $d['open'] ? '⛔ إغلاق استمارة التبرع' : '✅ فتح استمارة التبرع', 'callback_data' => $d['open'] ? 'ctl:donate_close' : 'ctl:donate_open']],
    ];
    if ($ghOk) {
        $stRes = cei_gh_read_json('src/content/settings.json');
        $anRes = cei_gh_read_json('src/content/announcement.json');
        $rmRes = cei_gh_read_json('src/content/ramadan.json');
        $caRes = cei_gh_read_json('src/content/campaign.json');

        $maintOn = !empty($stRes['data']['maintenance']['enabled']);
        $annOn = !empty($anRes['data']['enabled']);
        $annText = (string)($anRes['data']['text']['ar'] ?? '');
        $ramOn = !empty($rmRes['data']['enabled']);
        $caOn = ($caRes['data']['enabled'] ?? true) !== false;
        $caRaised = (float)($caRes['data']['raised'] ?? 0);
        $caGoal = (float)($caRes['data']['goal'] ?? 0);
        $pct = $caGoal > 0 ? min(100, round($caRaised * 100 / $caGoal)) : 0;

        $txt .= "• وضع الصيانة: <b>" . ($maintOn ? 'معطّل حالياً 🛑' : 'الموقع يعمل 🟢') . "</b>\n"
            . "• شريط الإعلان: <b>" . ($annOn ? 'مفعّل ✅' : 'متوقف ⚪') . "</b>"
            . ($annText !== '' ? "\n  <i>" . cei_h(mb_substr($annText, 0, 80)) . "</i>" : '') . "\n"
            . "• وضع رمضان: <b>" . ($ramOn ? 'مفعّل 🌙' : 'متوقف ⚪') . "</b>\n"
            . "• الحملة الحالية: <b>" . ($caOn ? 'ظاهرة' : 'مخفية') . "</b> (" . number_format($caRaised) . ' / ' . number_format($caGoal) . " دج — {$pct}%)\n"
            . "\n<i>تغييرات GitHub تُنشر تلقائياً خلال دقيقة تقريباً.</i>";

        $rows[] = [['text' => $maintOn ? '🟢 تشغيل الموقع (إيقاف الصيانة)' : '🛑 تفعيل وضع الصيانة', 'callback_data' => $maintOn ? 'ctl:maint_off' : 'ctl:maint_on']];
        $rows[] = [
            ['text' => $annOn ? '⚪ إخفاء الإعلان' : '📢 تفعيل الإعلان', 'callback_data' => $annOn ? 'ctl:ann_off' : 'ctl:ann_on'],
            ['text' => '✏️ تعديل نص الإعلان', 'callback_data' => 'prompt:announce'],
        ];
        $rows[] = [
            ['text' => $ramOn ? '⚪ إيقاف رمضان' : '🌙 تفعيل رمضان', 'callback_data' => $ramOn ? 'ctl:ram_off' : 'ctl:ram_on'],
            ['text' => $caOn ? '🙈 إخفاء الحملة' : '👁 إظهار الحملة', 'callback_data' => $caOn ? 'ctl:camp_hide' : 'ctl:camp_show'],
        ];
        $rows[] = [
            ['text' => '💰 تحديث مبلغ الحملة', 'callback_data' => 'prompt:campaign'],
            ['text' => '📰 نشر خبر سريع', 'callback_data' => 'prompt:news'],
        ];
    } else {
        $txt .= "\n⚠️ للتحكم عن بُعد بوضع الصيانة وشريط الإعلان والحملة ورمضان ونشر الأخبار والنشر التلقائي، أضف مفتاح GitHub من:\n<code>/admin/bot.html</code> (قسم ربط GitHub).";
    }
    $rows[] = [['text' => '🔄 تحديث', 'callback_data' => 'nav:control'], ['text' => '↩️ رجوع', 'callback_data' => 'nav:main']];
    return [$txt, ['inline_keyboard' => $rows]];
}

function bot_notif_view() {
    $st = cei_get_state();
    $n = $st['notifications'];
    $on = fn($b) => $b ? '✅' : '⛔';
    $txt = "<b>🔔 إعدادات الإشعارات</b>\n\n"
        . "• الكتم الشامل: <b>" . (!empty($st['muted']) ? 'مكتوم 🔕' : 'يعمل 🔔') . "</b>\n"
        . "• ساعات الهدوء ({$st['quiet_hours']['start']}:00 → {$st['quiet_hours']['end']}:00): <b>" . $on(!empty($st['quiet_hours']['enabled'])) . "</b>\n"
        . "• التقرير اليومي التلقائي: <b>" . $on(!empty($st['daily_report']['enabled'])) . "</b>\n\n"
        . "اضغط لتفعيل أو إيقاف كل نوع:";
    $kb = ['inline_keyboard' => [
        [['text' => (!empty($st['muted']) ? '🔔 إلغاء الكتم' : '🔕 كتم الكل مؤقتاً'), 'callback_data' => 'tog:muted']],
        [['text' => $on(!empty($n['donations'])) . ' التبرعات', 'callback_data' => 'tog:donations'], ['text' => $on(!empty($n['feedback'])) . ' الملاحظات', 'callback_data' => 'tog:feedback']],
        [['text' => $on(!empty($n['problem'])) . ' البلاغات', 'callback_data' => 'tog:problem'], ['text' => $on(!empty($n['volunteer'])) . ' التطوع', 'callback_data' => 'tog:volunteer']],
        [['text' => $on(!empty($n['sadaqa'])) . ' الصدقة الجارية', 'callback_data' => 'tog:sadaqa'], ['text' => $on(!empty($n['status'])) . ' تغييرات الحالة', 'callback_data' => 'tog:status']],
        [['text' => $on(!empty($st['quiet_hours']['enabled'])) . ' ساعات الهدوء', 'callback_data' => 'tog:quiet'], ['text' => $on(!empty($st['daily_report']['enabled'])) . ' التقرير اليومي', 'callback_data' => 'tog:daily']],
        bot_back_btn('nav:main'),
    ]];
    return [$txt, $kb];
}

function bot_inbox_view() {
    $f = cei_feedback_summary();
    $txt = "<b>📬 صندوق الرسائل والطلبات</b>\n\n"
        . "• الإجمالي: <b>{$f['count']}</b>\n"
        . "• غير مقروءة: <b>{$f['unread']}</b>\n"
        . "• بلاغات جديدة: <b>{$f['unread_problems']}</b>\n"
        . "• طلبات تطوع جديدة: <b>{$f['unread_volunteers']}</b>\n"
        . "• طلبات صدقة جارية: <b>{$f['unread_sadaqa']}</b>";
    $kb = ['inline_keyboard' => [
        [['text' => "🆕 غير المقروءة ({$f['unread']})", 'callback_data' => 'fb:list:unread'], ['text' => '⚠️ البلاغات', 'callback_data' => 'fb:list:problem']],
        [['text' => '🙋 التطوع', 'callback_data' => 'fb:list:join'], ['text' => '🌱 الصدقة الجارية', 'callback_data' => 'fb:list:sadaqa']],
        [['text' => '✅ تعليم الكل كمقروء', 'callback_data' => 'fb:seenall'], ['text' => '🌐 فتح الصندوق', 'url' => cei_tg_config()['site_url'] . '/admin/feedback.html']],
        bot_back_btn('nav:main'),
    ]];
    return [$txt, $kb];
}

function bot_deploy_view() {
    if (!cei_gh_configured()) {
        return [
            "<b>🚀 النشر والتحديث</b>\n\n⚠️ ربط GitHub غير مضبوط. أضف مفتاح GitHub (Fine-grained بصلاحية Contents + Actions) في <code>/admin/bot.html</code> لتتمكن من إعادة النشر ومتابعة البناء من تيليغرام.",
            ['inline_keyboard' => [bot_back_btn('nav:main')]],
        ];
    }
    $r = cei_gh_latest_run();
    $txt = "<b>🚀 حالة النشر (GitHub Actions)</b>\n\n";
    $rows = [];
    if ($r['ok'] && !empty($r['run'])) {
        $run = $r['run'];
        $status = $run['status'] ?? '';
        $conc = $run['conclusion'] ?? '';
        $badge = $status !== 'completed' ? '⏳ قيد التنفيذ' : ($conc === 'success' ? '✅ ناجح' : '❌ ' . ($conc ?: 'فشل'));
        $txt .= "• آخر عملية: <b>{$badge}</b>\n"
            . "• العنوان: " . cei_h($run['display_title'] ?? '') . "\n"
            . "• التاريخ: " . cei_h($run['created_at'] ?? '') . "\n"
            . "• المرسل: " . cei_h($run['actor']['login'] ?? '');
        if (!empty($run['html_url'])) $rows[] = [['text' => '🔗 عرض سجل البناء', 'url' => $run['html_url']]];
    } else {
        $txt .= 'تعذر جلب آخر عملية: ' . cei_h($r['err'] ?? '');
    }
    $rows[] = [['text' => '▶️ تشغيل نشر جديد الآن', 'callback_data' => 'ctl:deploy'], ['text' => '🔄 تحديث الحالة', 'callback_data' => 'nav:deploy']];
    $rows[] = bot_back_btn('nav:main');
    return [$txt, ['inline_keyboard' => $rows]];
}

function bot_health_view() {
    $h = cei_health_check();
    $txt = "<b>❤️ فحص صحة الموقع والخادم</b>\n\n"
        . "• الموقع: <b>" . ($h['site_ok'] ? "يعمل ✅ ({$h['site_code']} — {$h['site_latency_ms']}ms)" : "مشكلة ❌ ({$h['site_code']})") . "</b>\n"
        . "• PHP: <code>{$h['php_version']}</code> | cURL: " . ($h['curl_loaded'] ? '✅' : '❌') . "\n"
        . "• المشرفون المصرّح لهم: <b>{$h['tg_chats_count']}</b>\n"
        . "• ربط GitHub: <b>" . ($h['github_connected'] ? 'متصل ✅' : 'غير مضبوط') . "</b>\n"
        . ($h['disk_free_mb'] !== null ? "• المساحة الحرة: <b>{$h['disk_free_mb']} MB</b>\n" : '')
        . "\n<b>ملفات التخزين:</b>\n";
    foreach ($h['storage_writable'] as $fn => $ok) {
        $txt .= ($ok ? '✅ ' : '❌ ') . '<code>' . cei_h($fn) . "</code>\n";
    }
    return [$txt, ['inline_keyboard' => [[['text' => '🔄 إعادة الفحص', 'callback_data' => 'nav:health']], bot_back_btn('nav:main')]]];
}

function bot_settings_view() {
    $cfg = cei_tg_config();
    $st = cei_get_state();
    $txt = "<b>⚙️ إعدادات البوت والإدارة</b>\n\n"
        . "• المشرفون الأساسيون: <code>" . cei_h(implode(', ', $cfg['base_chats'])) . "</code>\n"
        . "• المشرفون الإضافيون: <code>" . cei_h(!empty($st['extra_admins']) ? implode(', ', $st['extra_admins']) : 'لا يوجد') . "</code>\n"
        . "• المستودع: <code>" . cei_h($cfg['github_repo']) . "</code>\n\n"
        . "<b>أوامر إدارة المشرفين:</b>\n"
        . "<code>/addadmin CHAT_ID</code>\n"
        . "<code>/deladmin CHAT_ID</code>\n"
        . "<code>/admins</code>";
    return [$txt, ['inline_keyboard' => [
        [['text' => '📨 إرسال إشعار تجريبي', 'callback_data' => 'bot:test'], ['text' => '📋 تحديث قائمة الأوامر', 'callback_data' => 'bot:cmds']],
        [['text' => '🌐 لوحة إعدادات البوت', 'url' => $cfg['site_url'] . '/admin/bot.html']],
        bot_back_btn('nav:main'),
    ]]];
}

function bot_send_donation_cards($chatId, $onlyPending = true, $limit = 5) {
    $items = cei_read_json('cei-donations.json', []);
    $filtered = array_values(array_filter($items, function ($x) use ($onlyPending) {
        $st = $x['status'] ?? 'pending';
        return !$onlyPending || $st === 'pending';
    }));
    if (!$filtered) {
        cei_tg_send($chatId, $onlyPending ? '✅ لا توجد تبرعات قيد الانتظار حالياً.' : 'لا توجد تبرعات مسجلة بعد.', ['inline_keyboard' => [bot_back_btn('nav:donations')]]);
        return;
    }
    $slice = array_slice($filtered, 0, $limit);
    $stMap = ['pending' => '⏳ قيد التحقق', 'verified' => '✅ موثّق', 'rejected' => '❌ مرفوض'];
    foreach ($slice as $it) {
        $id = $it['id'] ?? '';
        $st = $it['status'] ?? 'pending';
        $txt = "<b>💎 تبرع — {$stMap[$st]}</b>\n"
            . '<b>المبلغ:</b> ' . cei_h($it['amount'] ?? '') . " دج\n"
            . '<b>المتبرع:</b> ' . cei_h($it['name'] ?? '') . "\n"
            . '<b>الهاتف:</b> ' . cei_h($it['phone'] ?? '') . "\n"
            . '<b>الحملة:</b> ' . cei_h($it['campaign'] ?? ($it['project'] ?? '')) . "\n"
            . '<b>البنك:</b> ' . cei_h($it['bank'] ?? '') . "\n"
            . '<b>التاريخ:</b> ' . cei_h($it['at'] ?? '');
        $rows = [];
        if ($st !== 'verified') $rows[] = ['text' => '✅ قبول وتوثيق', 'callback_data' => 'don:verify:' . $id];
        if ($st !== 'rejected') $rows[] = ['text' => '❌ رفض', 'callback_data' => 'don:reject:' . $id];
        $row2 = [];
        $wa = cei_phone_wa($it['phone'] ?? '');
        if ($wa !== '') $row2[] = ['text' => '💬 واتساب', 'url' => 'https://wa.me/' . $wa];
        $row2[] = ['text' => '🗑 حذف', 'callback_data' => 'don:del:' . $id];
        $kb = ['inline_keyboard' => array_filter([$rows, $row2])];
        $receiptRel = (string)($it['receipt'] ?? '');
        $localReceipt = $receiptRel !== '' ? cei_doc_root() . $receiptRel : '';
        if ($localReceipt !== '' && is_file($localReceipt)) {
            cei_tg_send_photo($chatId, $localReceipt, $txt, $kb);
        } else {
            cei_tg_send($chatId, $txt, $kb);
        }
    }
}

function bot_send_feedback_cards($chatId, $filter = 'unread', $limit = 5) {
    $items = cei_read_json('cei-feedback.json', []);
    $filtered = array_values(array_filter($items, function ($it) use ($filter) {
        if ($filter === 'unread') return empty($it['seen']);
        return ($it['type'] ?? '') === $filter;
    }));
    if (!$filtered) {
        cei_tg_send($chatId, '📭 لا توجد رسائل مطابقة حالياً.', ['inline_keyboard' => [bot_back_btn('nav:inbox')]]);
        return;
    }
    $tNames = ['suggestion' => '💡 اقتراح', 'remark' => '📝 ملاحظة', 'problem' => '⚠️ بلاغ', 'thanks' => '💚 شكر', 'join' => '🙋 تطوع', 'sadaqa' => '🌱 صدقة جارية'];
    foreach (array_slice($filtered, 0, $limit) as $it) {
        $id = $it['id'] ?? '';
        $type = $tNames[$it['type'] ?? ''] ?? '📬 رسالة';
        $txt = "<b>{$type}</b> " . (empty($it['seen']) ? '<b>(جديد)</b>' : '(مقروء)') . "\n"
            . '<b>الاسم:</b> ' . cei_h($it['name'] ?? 'مجهول') . "\n";
        foreach (['phone' => 'الهاتف', 'contact' => 'التواصل', 'email' => 'البريد', 'wilaya' => 'الولاية', 'amount' => 'المبلغ', 'project' => 'المشروع', 'skills' => 'المهارات', 'at' => 'التاريخ'] as $k => $lbl) {
            if (!empty($it[$k])) $txt .= "<b>{$lbl}:</b> " . cei_h($it[$k]) . "\n";
        }
        $body = $it['message'] ?? ($it['note'] ?? '');
        if ($body !== '') $txt .= "\n" . cei_h(mb_substr($body, 0, 1200));
        $btn = [empty($it['seen']) ? ['text' => '👁 تم الاطلاع', 'callback_data' => 'fb:seen:' . $id] : ['text' => '↩️ إرجاع كجديد', 'callback_data' => 'fb:unseen:' . $id]];
        $phRaw = $it['phone'] ?? '';
        if ($phRaw === '' && preg_match('/[0-9]{8,}/', (string)($it['contact'] ?? ''))) $phRaw = $it['contact'];
        $wa = cei_phone_wa($phRaw);
        if ($wa !== '') $btn[] = ['text' => '💬 واتساب', 'url' => 'https://wa.me/' . $wa];
        $btn[] = ['text' => '🗑 حذف', 'callback_data' => 'fb:del:' . $id];
        cei_tg_send($chatId, $txt, ['inline_keyboard' => [$btn]]);
    }
}

function bot_send_backup($chatId) {
    $data = cei_export_backup_data();
    $tmp = tempnam(sys_get_temp_dir(), 'cei_bak_');
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $fname = 'chabab-backup-' . date('Y-m-d_H-i') . '.json';
    cei_tg_send_doc($chatId, $tmp, $fname, "💾 نسخة احتياطية كاملة\nتحتوي على: التبرعات + الرسائل + الإحصائيات + سجل البوت");
    @unlink($tmp);
    cei_bot_log('backup_sent', $fname, (string)$chatId);
}

// ==================== تحديثات GitHub السريعة ====================
function bot_toggle_gh_bool($file, $pathKeys, $newVal, $label, $actor) {
    $r = cei_gh_read_json($file);
    if (!$r['ok']) return ['ok' => false, 'err' => $r['err']];
    $d = $r['data'];
    $ref = &$d;
    for ($i = 0; $i < count($pathKeys) - 1; $i++) {
        $k = $pathKeys[$i];
        if (!isset($ref[$k]) || !is_array($ref[$k])) $ref[$k] = [];
        $ref = &$ref[$k];
    }
    $ref[$pathKeys[count($pathKeys) - 1]] = (bool)$newVal;
    $c = cei_gh_commit_files([['path' => $file, 'text' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"]], $label);
    if ($c['ok']) cei_bot_log('gh_update', $label, (string)$actor);
    return $c;
}

function bot_publish_news($title, $desc, $actor, $photoB64 = null, $photoExt = 'jpg') {
    $title = trim((string)$title);
    $desc = trim((string)$desc);
    if ($title === '' || $desc === '') return ['ok' => false, 'err' => 'العنوان والنص مطلوبان'];
    $date = date('Y-m-d');
    $slug = 'bot-' . date('His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    $files = [];
    $imgUrl = '';
    if ($photoB64 !== null) {
        $imgName = 'news-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4) . '.' . $photoExt;
        $files[] = ['path' => 'public/images/uploads/' . $imgName, 'b64' => $photoB64];
        $imgUrl = '/images/uploads/' . $imgName;
    }
    $newsObj = [
        'date' => $date,
        'image_url' => $imgUrl,
        'is_pinned' => false,
        'title' => ['ar' => $title, 'fr' => $title, 'en' => $title],
        'description' => ['ar' => $desc, 'fr' => $desc, 'en' => $desc],
        'location' => ['ar' => '', 'fr' => '', 'en' => ''],
    ];
    $path = 'src/content/news/' . $date . '-' . $slug . '.json';
    $files[] = ['path' => $path, 'text' => json_encode($newsObj, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"];
    $res = cei_gh_commit_files($files, 'نشر خبر من تيليغرام: ' . mb_substr($title, 0, 50));
    if ($res['ok']) cei_bot_log('news_published', $title, (string)$actor);
    return $res;
}

function bot_search($chatId, $query) {
    $q = mb_strtolower(trim($query));
    if ($q === '') {
        cei_tg_send($chatId, 'اكتب كلمة للبحث، مثال: <code>/search أحمد</code>');
        return;
    }
    $dons = cei_read_json('cei-donations.json', []);
    $fbs = cei_read_json('cei-feedback.json', []);
    $dHits = [];
    foreach ($dons as $x) {
        $hay = mb_strtolower(($x['name'] ?? '') . ' ' . ($x['phone'] ?? '') . ' ' . ($x['campaign'] ?? '') . ' ' . ($x['amount'] ?? ''));
        if (mb_strpos($hay, $q) !== false) $dHits[] = $x;
    }
    $fHits = [];
    foreach ($fbs as $x) {
        $hay = mb_strtolower(($x['name'] ?? '') . ' ' . ($x['phone'] ?? '') . ' ' . ($x['contact'] ?? '') . ' ' . ($x['message'] ?? '') . ' ' . ($x['note'] ?? ''));
        if (mb_strpos($hay, $q) !== false) $fHits[] = $x;
    }
    $txt = "<b>🔍 نتائج البحث عن:</b> <code>" . cei_h($query) . "</code>\n\n";
    $txt .= '<b>💎 التبرعات (' . count($dHits) . "):</b>\n";
    foreach (array_slice($dHits, 0, 5) as $x) {
        $txt .= '• ' . cei_h($x['name'] ?? '') . ' — ' . cei_h($x['amount'] ?? '') . ' دج (' . cei_h($x['campaign'] ?? '') . ")\n";
    }
    if (!$dHits) $txt .= "• لا نتائج\n";
    $txt .= "\n<b>📬 الرسائل (" . count($fHits) . "):</b>\n";
    foreach (array_slice($fHits, 0, 5) as $x) {
        $txt .= '• ' . cei_h($x['name'] ?? 'مجهول') . ': ' . cei_h(mb_substr($x['message'] ?? ($x['note'] ?? ''), 0, 60)) . "\n";
    }
    if (!$fHits) $txt .= "• لا نتائج\n";
    cei_tg_send($chatId, $txt, ['inline_keyboard' => [bot_back_btn('nav:main')]]);
}

function bot_download_tg_photo_b64($photos) {
    if (!is_array($photos) || empty($photos)) return null;
    $best = end($photos);
    $fileId = $best['file_id'] ?? '';
    if ($fileId === '') return null;
    $info = cei_tg_call('getFile', ['file_id' => $fileId]);
    $filePath = $info['result']['file_path'] ?? '';
    if ($filePath === '') return null;
    $cfg = cei_tg_config();
    $url = $cfg['api'] . '/file/bot' . $cfg['token'] . '/' . $filePath;
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    $bytes = curl_exec($c);
    curl_close($c);
    if (!$bytes) return null;
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) $ext = 'jpg';
    if ($ext === 'jpeg') $ext = 'jpg';
    return ['b64' => base64_encode($bytes), 'ext' => $ext];
}

// ==================== معالجة الأزرار (Callback Queries) ====================
if (isset($update['callback_query'])) {
    $cb = $update['callback_query'];
    $cbId = $cb['id'] ?? '';
    $chatId = (string)($cb['message']['chat']['id'] ?? '');
    $msgId = (int)($cb['message']['message_id'] ?? 0);
    $data = (string)($cb['data'] ?? '');
    $fromName = (string)($cb['from']['first_name'] ?? 'Admin');

    if (!cei_is_admin_chat($chatId)) {
        cei_tg_answer_cb($cbId, 'غير مصرّح لك باستخدام هذا البوت.', true);
        exit;
    }

    // تنقل الصفحات الرئيسية
    if ($data === 'nav:main') {
        cei_tg_answer_cb($cbId);
        cei_tg_edit($chatId, $msgId, bot_main_text(), bot_main_keyboard());
        exit;
    }
    if ($data === 'nav:stats') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_stats_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if ($data === 'nav:donations') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_donations_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if ($data === 'nav:pending') {
        cei_tg_answer_cb($cbId, 'جارٍ تحميل التبرعات المعلّقة...');
        bot_send_donation_cards($chatId, true, 5);
        exit;
    }
    if ($data === 'don:recent') {
        cei_tg_answer_cb($cbId, 'جارٍ تحميل أحدث التبرعات...');
        bot_send_donation_cards($chatId, false, 5);
        exit;
    }
    if ($data === 'nav:inbox') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_inbox_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if ($data === 'nav:control') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_control_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if ($data === 'nav:notif') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_notif_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if ($data === 'nav:deploy') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_deploy_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if ($data === 'nav:health') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_health_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if ($data === 'nav:settings') {
        cei_tg_answer_cb($cbId);
        [$t, $k] = bot_settings_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }

    // إجراءات سريعة على التبرعات
    if (preg_match('/^don:(verify|reject|del):([a-f0-9]+)$/', $data, $m)) {
        $act = $m[1];
        $id = $m[2];
        $items = cei_read_json('cei-donations.json', []);
        $found = null;
        if ($act === 'del') {
            $items = array_values(array_filter($items, function ($x) use ($id, &$found) {
                if (($x['id'] ?? '') === $id) { $found = $x; return false; }
                return true;
            }));
            cei_write_json('cei-donations.json', $items);
            cei_bot_log('tg_don_del', $id, $fromName);
            cei_tg_answer_cb($cbId, 'تم حذف التبرع.');
            $isPhoto = !empty($cb['message']['photo']);
            if ($isPhoto) cei_tg_edit_caption($chatId, $msgId, '🗑 <b>تم حذف هذا التبرع</b> بواسطة ' . cei_h($fromName));
            else cei_tg_edit($chatId, $msgId, '🗑 <b>تم حذف هذا التبرع</b> بواسطة ' . cei_h($fromName));
            exit;
        }
        $newStatus = $act === 'verify' ? 'verified' : 'rejected';
        foreach ($items as &$it) {
            if (($it['id'] ?? '') === $id) {
                $it['status'] = $newStatus;
                $it['updated_at'] = date('Y-m-d H:i:s');
                $it['verified_by'] = $fromName . ' (Telegram)';
                $found = $it;
                break;
            }
        }
        unset($it);
        if (!$found) {
            cei_tg_answer_cb($cbId, 'التبرع غير موجود أو تم حذفه.', true);
            exit;
        }
        cei_write_json('cei-donations.json', $items);
        cei_bot_log('tg_don_' . $act, $id, $fromName);
        $badge = $act === 'verify' ? '✅ تم القبول والتوثيق' : '❌ تم الرفض';
        $caption = "<b>{$badge}</b> (بواسطة " . cei_h($fromName) . ")\n"
            . '<b>المبلغ:</b> ' . cei_h($found['amount'] ?? '') . " دج\n"
            . '<b>المتبرع:</b> ' . cei_h($found['name'] ?? '') . "\n"
            . '<b>الهاتف:</b> ' . cei_h($found['phone'] ?? '') . "\n"
            . '<b>الحملة:</b> ' . cei_h($found['campaign'] ?? '') . "\n"
            . '<b>البنك:</b> ' . cei_h($found['bank'] ?? '');
        $row = [];
        $wa = cei_phone_wa($found['phone'] ?? '');
        if ($wa !== '') $row[] = ['text' => '💬 واتساب', 'url' => 'https://wa.me/' . $wa];
        $row[] = ['text' => $act === 'verify' ? '❌ تغيير إلى رفض' : '✅ تغيير إلى قبول', 'callback_data' => ($act === 'verify' ? 'don:reject:' : 'don:verify:') . $id];
        $isPhoto = !empty($cb['message']['photo']);
        if ($isPhoto) cei_tg_edit_caption($chatId, $msgId, $caption, ['inline_keyboard' => [$row]]);
        else cei_tg_edit($chatId, $msgId, $caption, ['inline_keyboard' => [$row]]);
        cei_tg_answer_cb($cbId, $badge);
        exit;
    }

    // إجراءات الرسائل والاستمارات
    if (preg_match('/^fb:list:(unread|problem|join|sadaqa)$/', $data, $m)) {
        cei_tg_answer_cb($cbId, 'جارٍ التحميل...');
        bot_send_feedback_cards($chatId, $m[1], 5);
        exit;
    }
    if ($data === 'fb:seenall') {
        $items = cei_read_json('cei-feedback.json', []);
        foreach ($items as &$it) { $it['seen'] = 1; if (($it['status'] ?? 'new') === 'new') $it['status'] = 'seen'; }
        unset($it);
        cei_write_json('cei-feedback.json', $items);
        cei_bot_log('tg_fb_seenall', 'All marked seen', $fromName);
        cei_tg_answer_cb($cbId, '✅ تم تعليم الكل كمقروء');
        [$t, $k] = bot_inbox_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }
    if (preg_match('/^fb:(seen|unseen|del):([a-f0-9]+)$/', $data, $m)) {
        $act = $m[1];
        $id = $m[2];
        $items = cei_read_json('cei-feedback.json', []);
        if ($act === 'del') {
            $items = array_values(array_filter($items, fn($x) => ($x['id'] ?? '') !== $id));
            cei_write_json('cei-feedback.json', $items);
            cei_bot_log('tg_fb_del', $id, $fromName);
            cei_tg_answer_cb($cbId, 'تم حذف الرسالة.');
            cei_tg_edit($chatId, $msgId, '🗑 <b>تم حذف الرسالة</b> بواسطة ' . cei_h($fromName));
            exit;
        }
        $val = $act === 'seen' ? 1 : 0;
        foreach ($items as &$it) {
            if (($it['id'] ?? '') === $id) {
                $it['seen'] = $val;
                $it['status'] = $val ? 'seen' : 'new';
                break;
            }
        }
        unset($it);
        cei_write_json('cei-feedback.json', $items);
        cei_tg_answer_cb($cbId, $val ? '✅ تم التعليم كمقروء' : 'تم الإرجاع كجديد');
        $oldTxt = (string)($cb['message']['text'] ?? '');
        $suffix = $val ? "\n\n✅ <i>تم الاطلاع ({$fromName})</i>" : '';
        $newBtn = [[$val ? ['text' => '↩️ إرجاع كجديد', 'callback_data' => 'fb:unseen:' . $id] : ['text' => '👁 تم الاطلاع', 'callback_data' => 'fb:seen:' . $id], ['text' => '🗑 حذف', 'callback_data' => 'fb:del:' . $id]]];
        cei_tg_edit($chatId, $msgId, cei_h(preg_replace('/\n\n✅.*$/s', '', $oldTxt)) . $suffix, ['inline_keyboard' => $newBtn]);
        exit;
    }

    // تحكم فوري باستمارة التبرع
    if ($data === 'ctl:donate_open' || $data === 'ctl:donate_close') {
        $open = ($data === 'ctl:donate_open');
        cei_write_json('cei-donation-settings.json', ['open' => $open, 'updated_at' => date('Y-m-d H:i:s'), 'by' => $fromName]);
        cei_bot_log('tg_donate_toggle', $open ? 'open' : 'close', $fromName);
        cei_tg_answer_cb($cbId, $open ? '✅ تم فتح استمارة التبرع' : '⛔ تم إغلاق استمارة التبرع');
        [$t, $k] = bot_control_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }

    // تحكم GitHub عن بُعد
    if (in_array($data, ['ctl:maint_on', 'ctl:maint_off', 'ctl:ann_on', 'ctl:ann_off', 'ctl:ram_on', 'ctl:ram_off', 'ctl:camp_show', 'ctl:camp_hide'], true)) {
        cei_tg_answer_cb($cbId, '⏳ جارٍ التحديث على GitHub...');
        $map = [
            'ctl:maint_on' => ['src/content/settings.json', ['maintenance', 'enabled'], true, 'تفعيل وضع الصيانة'],
            'ctl:maint_off' => ['src/content/settings.json', ['maintenance', 'enabled'], false, 'إيقاف وضع الصيانة'],
            'ctl:ann_on' => ['src/content/announcement.json', ['enabled'], true, 'تفعيل شريط الإعلان'],
            'ctl:ann_off' => ['src/content/announcement.json', ['enabled'], false, 'إيقاف شريط الإعلان'],
            'ctl:ram_on' => ['src/content/ramadan.json', ['enabled'], true, 'تفعيل وضع رمضان'],
            'ctl:ram_off' => ['src/content/ramadan.json', ['enabled'], false, 'إيقاف وضع رمضان'],
            'ctl:camp_show' => ['src/content/campaign.json', ['enabled'], true, 'إظهار الحملة الحالية'],
            'ctl:camp_hide' => ['src/content/campaign.json', ['enabled'], false, 'إخفاء الحملة الحالية'],
        ];
        [$file, $keys, $val, $lbl] = $map[$data];
        $res = bot_toggle_gh_bool($file, $keys, $val, $lbl, $fromName);
        if (!$res['ok']) {
            cei_tg_send($chatId, '❌ تعذر التحديث: ' . cei_h($res['err'] ?? ''));
        } else {
            cei_tg_send($chatId, "✅ <b>{$lbl}</b> — بدأ النشر التلقائي (حوالي دقيقة).");
        }
        [$t, $k] = bot_control_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }

    if ($data === 'ctl:deploy') {
        $res = cei_gh_dispatch_deploy();
        cei_bot_log('tg_deploy', $res['ok'] ? 'dispatched' : ($res['err'] ?? 'failed'), $fromName);
        cei_tg_answer_cb($cbId, $res['ok'] ? '▶️ بدأ إعادة البناء والنشر' : '❌ تعذر تشغيل النشر', !$res['ok']);
        [$t, $k] = bot_deploy_view();
        cei_tg_edit($chatId, $msgId, $t, $k);
        exit;
    }

    // تبديل الإشعارات
    if (preg_match('/^tog:([a-z]+)$/', $data, $m)) {
        $k = $m[1];
        $st = cei_get_state();
        if ($k === 'muted') $st['muted'] = empty($st['muted']);
        elseif ($k === 'quiet') $st['quiet_hours']['enabled'] = empty($st['quiet_hours']['enabled']);
        elseif ($k === 'daily') $st['daily_report']['enabled'] = empty($st['daily_report']['enabled']);
        elseif (isset($st['notifications'][$k])) $st['notifications'][$k] = empty($st['notifications'][$k]);
        cei_save_state($st);
        cei_tg_answer_cb($cbId, 'تم حفظ الإعداد');
        [$t, $kb] = bot_notif_view();
        cei_tg_edit($chatId, $msgId, $t, $kb);
        exit;
    }

    // أوامر المساعدة والإدخال التفاعلي
    if (preg_match('/^prompt:(announce|campaign|news|search)$/', $data, $m)) {
        $mode = $m[1];
        $st = cei_get_state();
        $st['pending_input'][$chatId] = ['mode' => $mode, 'at' => time()];
        cei_save_state($st);
        cei_tg_answer_cb($cbId);
        $prompts = [
            'announce' => "✏️ <b>أرسل الآن نص شريط الإعلان الجديد</b> (أو <code>off</code> لإيقافه، أو <code>/cancel</code> للإلغاء):",
            'campaign' => "💰 <b>أرسل المبلغ المجموع والهدف</b> مفصولَين بمسافة، مثال:\n<code>2500000 8000000</code>\n(أو المجموع فقط، أو <code>/cancel</code> للإلغاء):",
            'news' => "📰 <b>أرسل الخبر بهذا الشكل:</b>\n<code>العنوان | تفاصيل الخبر</code>\nيمكنك أيضاً إرسال <b>صورة مع تعليق</b> بنفس الشكل.\n(أو <code>/cancel</code> للإلغاء):",
            'search' => "🔍 <b>أرسل كلمة البحث</b> (اسم، هاتف، حملة أو نص من رسالة):",
        ];
        cei_tg_send($chatId, $prompts[$mode]);
        exit;
    }

    if ($data === 'bot:report') {
        cei_tg_answer_cb($cbId, 'جارٍ إعداد التقرير...');
        cei_tg_send($chatId, cei_build_report_html(), ['inline_keyboard' => [bot_back_btn('nav:main')]]);
        exit;
    }
    if ($data === 'bot:backup') {
        cei_tg_answer_cb($cbId, 'جارٍ تجهيز النسخة الاحتياطية...');
        bot_send_backup($chatId);
        exit;
    }
    if ($data === 'bot:test') {
        cei_tg_answer_cb($cbId, 'تم إرسال إشعار تجريبي ✅');
        cei_tg_send($chatId, "✅ <b>إشعار تجريبي</b>\nالبوت متصل ويعمل بشكل سليم.\n" . date('Y-m-d H:i:s'));
        exit;
    }
    if ($data === 'bot:cmds') {
        $r = cei_tg_register_commands();
        cei_tg_answer_cb($cbId, !empty($r['ok']) ? '✅ تم تحديث قائمة الأوامر' : '❌ تعذر التحديث', empty($r['ok']));
        exit;
    }

    cei_tg_answer_cb($cbId);
    exit;
}

// ==================== معالجة الرسائل والأوامر النصية ====================
$msg = $update['message'] ?? null;
if (!$msg) exit;

$chatId = (string)($msg['chat']['id'] ?? '');
$fromName = (string)($msg['from']['first_name'] ?? 'Admin');
$text = trim((string)($msg['text'] ?? ($msg['caption'] ?? '')));
$hasPhoto = !empty($msg['photo']);

if (!cei_is_admin_chat($chatId)) {
    if ($text === '/start' || $text === '/id') {
        cei_tg_send($chatId, "هذا البوت خاص بإدارة جمعية شباب الإحسان.\nمعرّف محادثتك (Chat ID): <code>{$chatId}</code>");
    }
    exit;
}

if ($text === '/cancel') {
    $st = cei_get_state();
    unset($st['pending_input'][$chatId]);
    cei_save_state($st);
    cei_tg_send($chatId, 'تم إلغاء العملية.', ['inline_keyboard' => [bot_back_btn('nav:main', '🏠 القائمة الرئيسية')]]);
    exit;
}

// معالجة الإدخال التفاعلي المنتظر (إن وُجد ولم يبدأ بأمر /)
$st = cei_get_state();
$pend = $st['pending_input'][$chatId] ?? null;
if ($pend && (time() - (int)($pend['at'] ?? 0)) < 600 && ($text === '' || $text[0] !== '/')) {
    $mode = $pend['mode'];
    unset($st['pending_input'][$chatId]);
    cei_save_state($st);

    if ($mode === 'search') {
        bot_search($chatId, $text);
        exit;
    }
    if ($mode === 'announce') {
        $r = cei_gh_read_json('src/content/announcement.json');
        if (!$r['ok']) { cei_tg_send($chatId, '❌ ' . cei_h($r['err'])); exit; }
        $d = $r['data'];
        if (strtolower($text) === 'off') {
            $d['enabled'] = false;
            $label = 'إيقاف شريط الإعلان';
        } else {
            $d['enabled'] = true;
            $d['text']['ar'] = $text;
            $label = 'تحديث نص الإعلان';
        }
        $c = cei_gh_commit_files([['path' => 'src/content/announcement.json', 'text' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"]], $label);
        cei_bot_log('tg_announce', $label, $fromName);
        cei_tg_send($chatId, $c['ok'] ? "✅ تم <b>{$label}</b> — سيظهر في الموقع خلال دقيقة." : '❌ ' . cei_h($c['err']), ['inline_keyboard' => [bot_back_btn('nav:control', '🎛 تحكم بالموقع')]]);
        exit;
    }
    if ($mode === 'campaign') {
        $parts = preg_split('/\s+/', trim($text));
        $raised = (float)str_replace([',', '_'], '', $parts[0] ?? '');
        $goal = isset($parts[1]) ? (float)str_replace([',', '_'], '', $parts[1]) : null;
        if ($raised < 0 || !is_numeric(str_replace([',', '_'], '', $parts[0] ?? ''))) {
            cei_tg_send($chatId, '❌ أدخل أرقاماً صحيحة مثل: <code>2500000 8000000</code>');
            exit;
        }
        $r = cei_gh_read_json('src/content/campaign.json');
        if (!$r['ok']) { cei_tg_send($chatId, '❌ ' . cei_h($r['err'])); exit; }
        $d = $r['data'];
        $d['raised'] = $raised;
        if ($goal !== null && $goal > 0) $d['goal'] = $goal;
        $c = cei_gh_commit_files([['path' => 'src/content/campaign.json', 'text' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"]], 'تحديث مبلغ الحملة');
        cei_bot_log('tg_campaign', "raised={$raised}", $fromName);
        cei_tg_send($chatId, $c['ok'] ? '✅ تم تحديث الحملة إلى <b>' . number_format($raised) . '</b> / ' . number_format((float)$d['goal']) . ' دج.' : '❌ ' . cei_h($c['err']), ['inline_keyboard' => [bot_back_btn('nav:control', '🎛 تحكم بالموقع')]]);
        exit;
    }
    if ($mode === 'news') {
        $chunks = explode('|', $text, 2);
        if (count($chunks) < 2) {
            cei_tg_send($chatId, '❌ الصيغة المطلوبة: <code>العنوان | التفاصيل</code>');
            exit;
        }
        $photo = $hasPhoto ? bot_download_tg_photo_b64($msg['photo']) : null;
        $c = bot_publish_news($chunks[0], $chunks[1], $fromName, $photo['b64'] ?? null, $photo['ext'] ?? 'jpg');
        cei_tg_send($chatId, $c['ok'] ? '✅ تم نشر الخبر' . ($photo ? ' مع الصورة' : '') . ' على GitHub — سيظهر في الموقع خلال دقيقة.' : '❌ ' . cei_h($c['err']), ['inline_keyboard' => [bot_back_btn('nav:main', '🏠 القائمة')]]);
        exit;
    }
}

// استخراج الأمر والمعاملات
$cmd = ''; $arg = '';
if (preg_match('/^\/([a-zA-Z_]+)(?:@\w+)?(?:\s+(.*))?$/s', $text, $m)) {
    $cmd = strtolower($m[1]);
    $arg = trim((string)($m[2] ?? ''));
}

switch ($cmd) {
    case 'start':
    case 'menu':
        cei_tg_send($chatId, bot_main_text(), bot_main_keyboard());
        break;
    case 'help':
        cei_tg_send($chatId, "<b>📖 أوامر بوت شباب الإحسان</b>\n\n"
            . "<code>/menu</code> — لوحة التحكم التفاعلية\n"
            . "<code>/stats</code> — إحصائيات الزوار\n"
            . "<code>/donations</code> — ملخص التبرعات\n"
            . "<code>/pending</code> — التبرعات المعلّقة مع أزرار قبول/رفض\n"
            . "<code>/inbox</code> — الرسائل والطلبات غير المقروءة\n"
            . "<code>/toggle_donate</code> — فتح / غلق استمارة التبرع\n"
            . "<code>/maintenance on|off</code> — تفعيل/إيقاف وضع الصيانة\n"
            . "<code>/announce النص | off</code> — تحديث أو إيقاف الإعلان\n"
            . "<code>/campaign المجموع [الهدف]</code> — تحديث مبلغ الحملة\n"
            . "<code>/news العنوان | التفاصيل</code> — نشر خبر (أو مع صورة)\n"
            . "<code>/deploy</code> — تشغيل إعادة البناء والنشر\n"
            . "<code>/status</code> — فحص صحة الموقع والخادم\n"
            . "<code>/report</code> — التقرير التنفيذي اليومي\n"
            . "<code>/backup</code> — تحميل نسخة احتياطية JSON\n"
            . "<code>/search كلمة</code> — بحث في التبرعات والرسائل\n"
            . "<code>/mute</code> / <code>/unmute</code> — كتم/تفعيل الإشعارات\n"
            . "<code>/addadmin ID</code> / <code>/deladmin ID</code> / <code>/admins</code>", bot_main_keyboard());
        break;
    case 'stats':
        [$t, $k] = bot_stats_view();
        cei_tg_send($chatId, $t, $k);
        break;
    case 'donations':
        [$t, $k] = bot_donations_view();
        cei_tg_send($chatId, $t, $k);
        break;
    case 'pending':
        bot_send_donation_cards($chatId, true, 6);
        break;
    case 'inbox':
        [$t, $k] = bot_inbox_view();
        cei_tg_send($chatId, $t, $k);
        break;
    case 'toggle_donate':
        $cur = cei_read_json('cei-donation-settings.json', ['open' => true]);
        $next = !($cur['open'] ?? true);
        cei_write_json('cei-donation-settings.json', ['open' => $next, 'updated_at' => date('Y-m-d H:i:s'), 'by' => $fromName]);
        cei_bot_log('tg_donate_toggle', $next ? 'open' : 'close', $fromName);
        cei_tg_send($chatId, $next ? '✅ تم <b>فتح</b> استمارة التبرع للزوار.' : '⛔ تم <b>إغلاق</b> استمارة التبرع مؤقتاً.');
        break;
    case 'donate_open':
    case 'donate_close':
        $next = ($cmd === 'donate_open');
        cei_write_json('cei-donation-settings.json', ['open' => $next, 'updated_at' => date('Y-m-d H:i:s'), 'by' => $fromName]);
        cei_tg_send($chatId, $next ? '✅ تم فتح استمارة التبرع.' : '⛔ تم إغلاق استمارة التبرع.');
        break;
    case 'maintenance':
        if ($arg !== 'on' && $arg !== 'off') {
            cei_tg_send($chatId, 'استعمل: <code>/maintenance on</code> أو <code>/maintenance off</code>');
            break;
        }
        $on = ($arg === 'on');
        $res = bot_toggle_gh_bool('src/content/settings.json', ['maintenance', 'enabled'], $on, $on ? 'تفعيل وضع الصيانة' : 'إيقاف وضع الصيانة', $fromName);
        cei_tg_send($chatId, $res['ok'] ? ($on ? '🛑 تم تفعيل وضع الصيانة — النشر خلال دقيقة.' : '🟢 تم إيقاف وضع الصيانة — الموقع يعود للعمل خلال دقيقة.') : '❌ ' . cei_h($res['err']));
        break;
    case 'announce':
        if ($arg === '') {
            cei_tg_send($chatId, 'استعمل: <code>/announce نص الإعلان</code> أو <code>/announce off</code>');
            break;
        }
        $r = cei_gh_read_json('src/content/announcement.json');
        if (!$r['ok']) { cei_tg_send($chatId, '❌ ' . cei_h($r['err'])); break; }
        $d = $r['data'];
        if (strtolower($arg) === 'off') { $d['enabled'] = false; $lbl = 'إيقاف شريط الإعلان'; }
        else { $d['enabled'] = true; $d['text']['ar'] = $arg; $lbl = 'تحديث شريط الإعلان'; }
        $c = cei_gh_commit_files([['path' => 'src/content/announcement.json', 'text' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"]], $lbl);
        cei_tg_send($chatId, $c['ok'] ? "✅ تم {$lbl} — سيظهر خلال دقيقة." : '❌ ' . cei_h($c['err']));
        break;
    case 'campaign':
        if ($arg === '') { cei_tg_send($chatId, 'استعمل: <code>/campaign المجموع [الهدف]</code>'); break; }
        $parts = preg_split('/\s+/', $arg);
        $raised = (float)str_replace([',', '_'], '', $parts[0] ?? '');
        $goal = isset($parts[1]) ? (float)str_replace([',', '_'], '', $parts[1]) : null;
        $r = cei_gh_read_json('src/content/campaign.json');
        if (!$r['ok']) { cei_tg_send($chatId, '❌ ' . cei_h($r['err'])); break; }
        $d = $r['data']; $d['raised'] = $raised; if ($goal !== null && $goal > 0) $d['goal'] = $goal;
        $c = cei_gh_commit_files([['path' => 'src/content/campaign.json', 'text' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n"]], 'تحديث الحملة من تيليغرام');
        cei_tg_send($chatId, $c['ok'] ? '✅ تم تحديث الحملة: <b>' . number_format($raised) . '</b> / ' . number_format((float)$d['goal']) . ' دج' : '❌ ' . cei_h($c['err']));
        break;
    case 'ramadan':
        if ($arg !== 'on' && $arg !== 'off') { cei_tg_send($chatId, 'استعمل: <code>/ramadan on</code> أو <code>/ramadan off</code>'); break; }
        $res = bot_toggle_gh_bool('src/content/ramadan.json', ['enabled'], $arg === 'on', 'تحديث وضع رمضان', $fromName);
        cei_tg_send($chatId, $res['ok'] ? '✅ تم تحديث وضع رمضان.' : '❌ ' . cei_h($res['err']));
        break;
    case 'news':
        $chunks = explode('|', $arg, 2);
        if (count($chunks) < 2) { cei_tg_send($chatId, 'استعمل: <code>/news العنوان | التفاصيل</code>'); break; }
        $photo = $hasPhoto ? bot_download_tg_photo_b64($msg['photo']) : null;
        $c = bot_publish_news($chunks[0], $chunks[1], $fromName, $photo['b64'] ?? null, $photo['ext'] ?? 'jpg');
        cei_tg_send($chatId, $c['ok'] ? '✅ تم نشر الخبر' . ($photo ? ' مع الصورة' : '') . ' بنجاح.' : '❌ ' . cei_h($c['err']));
        break;
    case 'deploy':
        $res = cei_gh_dispatch_deploy();
        cei_tg_send($chatId, $res['ok'] ? '▶️ تم تشغيل إعادة بناء ونشر الموقع على GitHub Actions.' : '❌ ' . cei_h($res['err']));
        break;
    case 'status':
        [$t, $k] = bot_health_view();
        cei_tg_send($chatId, $t, $k);
        break;
    case 'report':
        cei_tg_send($chatId, cei_build_report_html(), ['inline_keyboard' => [bot_back_btn('nav:main')]]);
        break;
    case 'backup':
        bot_send_backup($chatId);
        break;
    case 'search':
        bot_search($chatId, $arg);
        break;
    case 'mute':
    case 'unmute':
        $st = cei_get_state();
        $st['muted'] = ($cmd === 'mute');
        cei_save_state($st);
        cei_tg_send($chatId, $st['muted'] ? '🔕 تم كتم الإشعارات مؤقتاً.' : '🔔 تم تفعيل الإشعارات من جديد.');
        break;
    case 'addadmin':
        if (!preg_match('/^-?\d{5,15}$/', $arg)) { cei_tg_send($chatId, 'استعمل: <code>/addadmin 123456789</code>'); break; }
        $st = cei_get_state();
        if (!in_array($arg, $st['extra_admins'], true)) $st['extra_admins'][] = $arg;
        cei_save_state($st);
        cei_bot_log('admin_added', $arg, $fromName);
        cei_tg_send($chatId, "✅ تم إضافة المشرف: <code>{$arg}</code>");
        break;
    case 'deladmin':
        $st = cei_get_state();
        $st['extra_admins'] = array_values(array_filter($st['extra_admins'], fn($x) => $x !== $arg));
        cei_save_state($st);
        cei_bot_log('admin_removed', $arg, $fromName);
        cei_tg_send($chatId, "🗑 تم إزالة المشرف: <code>{$arg}</code>");
        break;
    case 'admins':
        [$t, $k] = bot_settings_view();
        cei_tg_send($chatId, $t, $k);
        break;
    case 'id':
        cei_tg_send($chatId, "معرّف محادثتك: <code>{$chatId}</code>");
        break;
    default:
        cei_tg_send($chatId, "اختر من لوحة التحكم أو اكتب <code>/help</code> لعرض كل الأوامر.", bot_main_keyboard());
        break;
}
