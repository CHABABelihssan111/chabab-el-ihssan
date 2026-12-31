(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var CODE = '', DATA = null;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function toast(msg) {
    var t = $('toast'); t.textContent = msg; t.hidden = false;
    clearTimeout(toast._t); toast._t = setTimeout(function () { t.hidden = true; }, 3200);
  }

  function api(action, extra) {
    var p = new URLSearchParams(Object.assign({ code: CODE, action: action }, extra || {}));
    return fetch('/feedback/bot_admin.php', {
      method: 'POST', cache: 'no-store',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: p
    }).then(function (r) {
      return r.json().then(function (j) {
        if (!r.ok) { var e = new Error(j.err || ('HTTP ' + r.status)); e.status = r.status; throw e; }
        return j;
      });
    });
  }

  function render() {
    var d = DATA; if (!d) return;
    var st = d.state || {}, wh = d.webhook || {}, me = d.me || {};
    var n = st.notifications || {}, q = st.quiet_hours || {}, dr = st.daily_report || {}, gh = st.github || {};

    $('kpis').innerHTML = [
      ['حالة البوت', d.me ? 'متصل ✅' : 'غير متصل', me.username ? '@' + me.username : (d.me_error || 'تحقق من التوكن')],
      ['حالة Webhook', wh.url ? 'نشط ✅' : 'متوقف', 'تحديثات معلّقة: ' + (wh.pending_update_count || 0)],
      ['ربط GitHub', gh.connected ? 'متصل ✅' : 'غير مضبوط', gh.repo || '—'],
      ['المشرفون المصرّح لهم', String((d.all_chats || []).length), 'أساسي: ' + (d.base_chats || []).length + ' • إضافي: ' + (st.extra_admins || []).length]
    ].map(function (k) {
      return '<div class="kpi"><small>' + esc(k[0]) + '</small><b>' + esc(k[1]) + '</b><em>' + esc(k[2]) + '</em></div>';
    }).join('');

    $('whBadge').className = 'pill ' + (wh.url ? 'ok' : 'bad');
    $('whBadge').textContent = wh.url ? 'Webhook نشط' : 'غير مفعّل';
    $('whUrl').value = wh.url || d.webhook_default_url || '';
    $('whInfo').textContent = wh.url
      ? ('المفعّل حالياً: ' + wh.url + (wh.last_error_message ? ' — آخر خطأ: ' + wh.last_error_message : ' — لا أخطاء'))
      : 'اضغط «تفعيل Webhook» لتشغيل كل أزرار وأوامر البوت التفاعلية.';

    $('ghBadge').className = 'pill ' + (gh.connected ? 'ok' : 'bad');
    $('ghBadge').textContent = gh.connected ? 'مربوط بنجاح' : 'غير مربوط';
    $('ghRepo').value = gh.repo || 'CHABABelihssan111/chabab-el-ihssan';
    $('ghBranch').value = gh.branch || 'main';

    $('nMuted').checked = !!st.muted;
    $('nDon').checked = n.donations !== false;
    $('nFb').checked = n.feedback !== false;
    $('nProb').checked = n.problem !== false;
    $('nVol').checked = n.volunteer !== false;
    $('nSad').checked = n.sadaqa !== false;
    $('nStat').checked = n.status !== false;
    $('nQuiet').checked = !!q.enabled;
    $('qStart').value = q.start != null ? q.start : 23;
    $('qEnd').value = q.end != null ? q.end : 7;
    $('welcomeTxt').value = st.welcome_text || '';
    $('extraAdmins').value = (st.extra_admins || []).join(', ');
    $('dEnabled').checked = dr.enabled !== false;
    $('cronUrl').textContent = d.cron_url || '—';

    var logs = d.logs || [];
    $('logTable').querySelector('tbody').innerHTML = logs.length
      ? logs.map(function (l) {
        return '<tr><td dir="ltr">' + esc(l.at) + '</td><td><b>' + esc(l.event) + '</b></td><td>' + esc(l.detail) + '</td><td>' + esc(l.actor) + '</td></tr>';
      }).join('')
      : '<tr><td colspan="4" style="text-align:center;color:var(--mut)">لا توجد أحداث مسجلة بعد.</td></tr>';
  }

  function loadStatus() {
    return api('status').then(function (j) { DATA = j; render(); });
  }

  function unlock(code) {
    CODE = String(code || '').trim();
    if (!CODE) return;
    $('err').textContent = '';
    api('status').then(function (j) {
      try { sessionStorage.setItem('cei_st', CODE); } catch (e) {}
      DATA = j; $('gate').hidden = true; $('app').hidden = false; render();
    }).catch(function (e) {
      CODE = '';
      $('err').textContent = e.status === 429 ? 'محاولات كثيرة، انتظر قليلاً.' : 'الرمز غير صحيح أو تعذر الاتصال بالخادم.';
    });
  }

  $('loginForm').addEventListener('submit', function (e) { e.preventDefault(); unlock($('code').value); });
  $('dk').addEventListener('click', function () {
    document.body.classList.toggle('dark');
    try { localStorage.setItem('cei_bot_dark', document.body.classList.contains('dark') ? '1' : '0'); } catch (e) {}
  });
  try {
    if (localStorage.getItem('cei_bot_dark') === '1') document.body.classList.add('dark');
  } catch (e) {}

  $('btnRef').addEventListener('click', function () { loadStatus().then(function () { toast('تم التحديث'); }).catch(function (e) { toast(e.message); }); });
  $('btnSetWh').addEventListener('click', function () {
    api('set_webhook', { url: $('whUrl').value.trim(), drop_pending: $('whDrop').checked ? '1' : '0' })
      .then(function (j) { toast(j.ok ? '✅ تم تفعيل Webhook وتسجيل الأوامر!' : ('❌ ' + (j.err || 'فشل'))); return loadStatus(); })
      .catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnDelWh').addEventListener('click', function () {
    if (!confirm('إيقاف Webhook مؤقتاً؟')) return;
    api('delete_webhook').then(function () { toast('تم إيقاف Webhook'); return loadStatus(); }).catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnCmds').addEventListener('click', function () {
    api('set_commands').then(function (j) { toast(j.ok ? '✅ تم تسجيل كل أوامر البوت!' : ('❌ ' + j.err)); }).catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnSaveGh').addEventListener('click', function () {
    api('save_github', { token: $('ghTok').value.trim(), repo: $('ghRepo').value.trim(), branch: $('ghBranch').value.trim() })
      .then(function () { $('ghTok').value = ''; toast('✅ تم حفظ إعدادات GitHub بأمان'); return loadStatus(); })
      .catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnClearGh').addEventListener('click', function () {
    if (!confirm('مسح مفتاح GitHub من الخادم؟')) return;
    api('clear_github').then(function () { toast('تم مسح المفتاح'); return loadStatus(); }).catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnBroadcast').addEventListener('click', function () {
    var msg = $('bcMsg').value.trim(); if (!msg) { toast('اكتب نص الرسالة أولاً'); return; }
    api('broadcast', {
      message: msg, photo_url: $('bcPhoto').value.trim(), target: $('bcTarget').value.trim(),
      btn_text: $('bcBtnTxt').value.trim(), btn_url: $('bcBtnUrl').value.trim(), silent: $('bcSilent').checked ? '1' : '0'
    }).then(function (j) { toast('✅ تم الإرسال إلى ' + j.sent + ' / ' + j.total); return loadStatus(); })
      .catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnTest').addEventListener('click', function () {
    api('test_message', { chat_id: $('bcTarget').value.trim() })
      .then(function (j) { toast(j.ok ? ('✅ أُرسلت رسالة تجريبية (' + j.sent + ')') : ('❌ ' + (j.err || 'فشل'))); return loadStatus(); })
      .catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnReport').addEventListener('click', function () {
    api('send_report').then(function (j) { toast(j.ok ? '✅ تم إرسال تقرير اليوم إلى تيليغرام' : '❌ تعذر الإرسال'); return loadStatus(); }).catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnSaveSettings').addEventListener('click', function () {
    var extra = $('extraAdmins').value.split(/[\s,]+/).filter(Boolean);
    var payload = {
      muted: $('nMuted').checked,
      welcome_text: $('welcomeTxt').value.trim(),
      extra_admins: extra,
      notifications: {
        donations: $('nDon').checked, feedback: $('nFb').checked, problem: $('nProb').checked,
        volunteer: $('nVol').checked, sadaqa: $('nSad').checked, status: $('nStat').checked
      },
      quiet_hours: { enabled: $('nQuiet').checked, start: +$('qStart').value || 23, end: +$('qEnd').value || 7 },
      daily_report: { enabled: $('dEnabled').checked, hour: 21 }
    };
    api('save_settings', { settings: JSON.stringify(payload) })
      .then(function () { toast('✅ تم حفظ جميع إعدادات البوت'); return loadStatus(); })
      .catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnCopyCron').addEventListener('click', function () {
    var txt = $('cronUrl').textContent;
    if (navigator.clipboard) navigator.clipboard.writeText(txt).then(function () { toast('📋 تم نسخ رابط Cron'); });
  });
  $('btnRegenKey').addEventListener('click', function () {
    if (!confirm('تجديد مفاتيح Webhook و Cron؟ ستحتاج لتفعيل Webhook من جديد بعدها.')) return;
    api('regen_secret').then(function (j) { $('cronUrl').textContent = j.cron_url; toast('✅ تم تجديد المفاتيح'); }).catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnHealth').addEventListener('click', function () {
    api('health').then(function (j) {
      var h = j.health || {};
      var storeRows = Object.keys(h.storage_writable || {}).map(function (k) {
        return (h.storage_writable[k] ? '✅ ' : '❌ ') + k;
      }).join(' • ');
      $('healthBox').innerHTML =
        '<b>الموقع:</b> ' + (h.site_ok ? ('يعمل ✅ (' + h.site_code + ' — ' + h.site_latency_ms + 'ms)') : 'مشكلة ❌') +
        ' | <b>PHP:</b> ' + esc(h.php_version) +
        ' | <b>cURL:</b> ' + (h.curl_loaded ? '✅' : '❌') +
        (h.disk_free_mb != null ? (' | <b>المساحة الحرة:</b> ' + h.disk_free_mb + ' MB') : '') +
        '<br><b>ملفات التخزين:</b> ' + esc(storeRows);
    }).catch(function (e) { toast('❌ ' + e.message); });
  });
  $('btnBackup').addEventListener('click', function () {
    var f = document.createElement('form'); f.method = 'POST'; f.action = '/feedback/bot_admin.php';
    [['code', CODE], ['action', 'backup']].forEach(function (kv) {
      var inp = document.createElement('input'); inp.type = 'hidden'; inp.name = kv[0]; inp.value = kv[1]; f.appendChild(inp);
    });
    document.body.appendChild(f); f.submit(); setTimeout(function () { f.remove(); }, 500);
  });
  $('btnClearLogs').addEventListener('click', function () {
    if (!confirm('مسح سجل نشاط البوت؟')) return;
    api('clear_logs').then(function () { toast('تم مسح السجل'); return loadStatus(); }).catch(function (e) { toast('❌ ' + e.message); });
  });

  try { var saved = sessionStorage.getItem('cei_st'); if (saved) unlock(saved); } catch (e) {}
})();
