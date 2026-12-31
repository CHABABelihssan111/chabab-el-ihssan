/* =====================================================================
   مركز القيادة المتقدم — إضافات لوحة تحكم شباب الإحسان (admin-pro.js)
   يعمل فوق admin.js بشكل نظيف ومتوافق كلياً مع سياسة CSP (script-src 'self').
   ===================================================================== */
(function () {
  'use strict';
  var C = window.CEI;
  if (!C || !C.S) return;

  var S = C.S, esc = C.esc, ic = C.ic;
  var PRO = {
    overview: null,
    overviewErr: '',
    overviewLoading: false,
    run: null,
    runLoading: false,
    runFetched: false,
    seoRules: null,
    seoSha: '',
    seoRawHt: '',
    seoTestUrl: '/informations-sur-le-don/',
    seoQ: '',
    media: null,
    mediaQ: '',
    history: null,
    health: null,
    healthRunning: false,
    pinOut: '',
    codeOut: '',
    utmUrl: 'https://chababelihssan.com/donate',
    utmSrc: 'whatsapp',
    utmCamp: ''
  };

  function getStatsCode() { return C.sess('cei_st') || ''; }

  function phpPost(url, data) {
    var body = new URLSearchParams(Object.assign({ code: getStatsCode() }, data || {}));
    return fetch(url, { method: 'POST', cache: 'no-store', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body: body })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) { var e = new Error(j.err || ('HTTP ' + r.status)); e.status = r.status; throw e; } return j; }); });
  }

  function fetchOverview(force) {
    if (!getStatsCode() || (PRO.overviewLoading && !force)) return;
    PRO.overviewLoading = true; PRO.overviewErr = '';
    phpPost('/feedback/bot_admin.php', { action: 'overview' }).then(function (j) {
      PRO.overview = j; PRO.overviewLoading = false;
      if (S.view.t === 'home') C.render();
    }).catch(function (e) {
      PRO.overviewLoading = false;
      if (e.status === 403) { C.sess('cei_st', null); PRO.overviewErr = 'رمز الإدارة غير صحيح.'; }
      else PRO.overviewErr = 'تعذر تحميل بيانات الخادم المباشرة.';
      if (S.view.t === 'home') C.render();
    });
  }

  function fetchLatestRun() {
    if (PRO.runLoading) return;
    PRO.runLoading = true;
    C.ghr('actions/runs?per_page=1').then(function (r) {
      PRO.run = (r && r.workflow_runs && r.workflow_runs[0]) || null;
      PRO.runLoading = false; PRO.runFetched = true;
      if (S.view.t === 'home' || S.view.t === 'history') C.render();
    }).catch(function () { PRO.runLoading = false; PRO.runFetched = true; });
  }

  function triggerDeploy() {
    C.busy(true, 'جارٍ تشغيل إعادة البناء والنشر');
    C.ghr('actions/workflows/deploy-dzsecurity.yml/dispatches', { method: 'POST', body: JSON.stringify({ ref: C.BRANCH }) })
      .then(function () {
        C.busy(false); C.toast('✅ بدأ إعادة البناء والنشر على GitHub Actions');
        setTimeout(fetchLatestRun, 2500);
      }).catch(C.fail);
  }

  function quickToggleJson(file, keys, newVal, label) {
    C.busy(true, 'جارٍ تنفيذ: ' + label);
    C.readJson(file, true).then(function (cur) {
      var d = C.clone(cur.data), ref = d;
      for (var i = 0; i < keys.length - 1; i++) {
        if (!ref[keys[i]] || typeof ref[keys[i]] !== 'object') ref[keys[i]] = {};
        ref = ref[keys[i]];
      }
      ref[keys[keys.length - 1]] = newVal;
      var before = JSON.stringify(cur.data);
      return C.commitFiles([{ path: file, text: C.jsonText(d) }], label).then(function () {
        S.undo = { file: file, before: before, msg: label };
      });
    }).then(function () {
      C.busy(false); C.deployBanner(); C.toast('✅ ' + label);
      C.loadHome(); C.render(); setTimeout(fetchLatestRun, 3000);
    }).catch(C.fail);
  }

  function quickToggleDonation() {
    if (!getStatsCode()) { C.toast('⚠️ أدخل رمز الإدارة في الشريط العلوي أولاً', true); return; }
    var cur = PRO.overview && PRO.overview.donations ? PRO.overview.donations.open : true;
    C.busy(true, 'جارٍ تحديث حالة استمارة التبرع');
    phpPost('/feedback/donate.php', { action: 'toggle', open: cur ? '0' : '1' }).then(function (j) {
      C.busy(false);
      if (PRO.overview && PRO.overview.donations) PRO.overview.donations.open = !!j.open;
      C.toast(j.open ? '✅ تم فتح استمارة التبرع للزوار' : '⛔ تم إغلاق استمارة التبرع مؤقتاً');
      C.render();
    }).catch(C.fail);
  }

  /* ==================== ويدجتات الصفحة الرئيسية ==================== */
  function buildAudit() {
    var issues = [];
    var ST = C.cached('src/content/settings.json') || {};
    var AN = C.cached('src/content/announcement.json') || {};
    var CA = C.cached('src/content/campaign.json') || {};
    var pay = ST.payment || {};
    if (ST.maintenance && ST.maintenance.enabled) issues.push(['bad', 'وضع الصيانة مفعّل حالياً — الموقع غير متاح للزوار.', 'ed|maintenance', 'إدارة الصيانة']);
    if (!pay.ccp_number && !pay.bdl_account && !pay.cpa_account && !pay.rip) issues.push(['warn', 'لا يوجد أي رقم حساب تبرع مفعّل حالياً.', 'ed|payment', 'إضافة حساب']);
    if (AN.enabled && (!AN.text || !AN.text.fr || !AN.text.en)) issues.push(['info', 'شريط الإعلان يفتقد الترجمة الفرنسية أو الإنجليزية.', 'ed|announce', 'تعديل الإعلان']);
    if (CA.enabled && CA.goal > 0 && (CA.raised || 0) >= CA.goal && !CA.ended) issues.push(['info', 'الحملة الحالية وصلت إلى الهدف 100% ولم تُعلَّم كمنتهية.', 'ed|campaign', 'تحديث الحملة']);
    if (!AN.enabled) issues.push(['ok', 'شريط الإعلان متوقف حالياً.', 'ed|announce', 'تفعيل']);
    if (!issues.length) return '';
    return '<div class="pro-panel"><div class="pro-ph"><b>🩺 فحص ذكي سريع للمحتوى</b><span class="pro-badge">' + issues.length + ' ملاحظات</span></div><div class="pro-audit">' +
      issues.map(function (it) { return '<div class="ai ' + it[0] + '"><span>' + esc(it[1]) + '</span><button type="button" class="btn sm ghost" data-open="' + it[2] + '">' + esc(it[3]) + '</button></div>'; }).join('') +
      '</div></div>';
  }

  function homeWidgets() {
    if (S.screen === 'app' && !PRO.runFetched && !PRO.runLoading) setTimeout(fetchLatestRun, 100);
    if (S.screen === 'app' && getStatsCode() && !PRO.overview && !PRO.overviewLoading) setTimeout(function () { fetchOverview(false); }, 150);

    var ST = C.cached('src/content/settings.json') || {};
    var AN = C.cached('src/content/announcement.json') || {};
    var CA = C.cached('src/content/campaign.json') || {};
    var RM = C.cached('src/content/ramadan.json') || {};
    var SF = (ST && ST.social_feed) || {};

    /* 1. شريط الإحصائيات المباشرة من الخادم */
    var liveBar = '';
    if (!getStatsCode()) {
      liveBar = '<div class="pro-panel pro-lock"><div class="pro-ph"><b>⚡ المؤشرات المباشرة وبوت تيليغرام</b><span class="pro-badge">يتطلب رمز الإدارة</span></div>' +
        '<p class="pro-sub">أدخل رمز الإحصائيات/الإدارة مرة واحدة لعرض الزيارات الحقيقية، التبرعات المعلّقة، الرسائل غير المقروءة، وحالة بوت تيليغرام مباشرةً هنا.</p>' +
        '<form class="pro-inline" id="pro-code-form"><input id="pro-code-inp" type="password" inputmode="numeric" maxlength="12" placeholder="أدخل رمز الإدارة…" autocomplete="off"><button type="submit" class="btn red">🔓 تفعيل المؤشرات الحية</button></form>' +
        (PRO.overviewErr ? '<div class="pro-err">' + esc(PRO.overviewErr) + '</div>' : '') + '</div>';
    } else if (PRO.overview) {
      var o = PRO.overview, st = o.stats || {}, dn = o.donations || {}, fb = o.feedback || {}, bt = o.bot || {};
      liveBar = '<div class="pro-kpi-grid">' +
        '<a class="pro-kpi" href="/admin/stats.html"><span>📈 زيارات اليوم</span><b>' + ((st.today && st.today.visits) || 0) + '</b><small>آخر 7 أيام: ' + ((st.d7 && st.d7.visits) || 0) + ' • 30 يوم: ' + ((st.d30 && st.d30.visits) || 0) + '</small></a>' +
        '<a class="pro-kpi ' + (dn.pending > 0 ? 'hot' : '') + '" href="/admin/donations.html"><span>💎 تبرعات قيد التحقق</span><b>' + (dn.pending || 0) + '</b><small>موثّق: ' + Number(dn.total_verified || 0).toLocaleString('en-US') + ' دج • ' + (dn.open ? 'الاستمارة مفتوحة' : 'الاستمارة مغلقة') + '</small></a>' +
        '<a class="pro-kpi ' + (fb.unread > 0 ? 'hot' : '') + '" href="/admin/feedback.html"><span>📬 رسائل غير مقروءة</span><b>' + (fb.unread || 0) + '</b><small>بلاغات: ' + (fb.unread_problems || 0) + ' • تطوع: ' + (fb.unread_volunteers || 0) + ' • صدقة: ' + (fb.unread_sadaqa || 0) + '</small></a>' +
        '<a class="pro-kpi ' + (bt.connected ? 'ok' : '') + '" href="/admin/bot.html"><span>🤖 بوت تيليغرام</span><b>' + (bt.connected ? 'متصل' : 'غير مضبوط') + '</b><small>' + (bt.username ? '@' + esc(bt.username) : '') + (bt.webhook_url ? ' • Webhook نشط' : ' • بلا Webhook') + (bt.github_connected ? ' • GitHub ✓' : '') + '</small></a>' +
        '</div>';
    } else {
      liveBar = '<div class="pro-panel"><div class="pro-ph"><b>⏳ جارٍ جلب المؤشرات المباشرة من الخادم…</b></div></div>';
    }

    /* 2. لوحة التحكم الفورية (Switches) */
    var sw = function (key, lbl, on, desc) {
      return '<button type="button" class="pro-sw ' + (on ? 'on' : 'off') + '" data-pro="tog:' + key + '">' +
        '<i></i><div><b>' + esc(lbl) + '</b><small>' + esc(desc) + '</small></div><em>' + (on ? 'مفعّل' : 'متوقف') + '</em></button>';
    };
    var switches = '<div class="pro-panel"><div class="pro-ph"><b>🎛 لوحة التحكم السريعة بالموقع</b><span class="pro-badge">تغيير بضغطة واحدة</span></div><div class="pro-sw-grid">' +
      sw('maint', 'وضع الصيانة', !!(ST.maintenance && ST.maintenance.enabled), ST.maintenance && ST.maintenance.enabled ? 'الموقع مغلق الآن!' : 'الموقع يعمل للزوار') +
      sw('announce', 'شريط الإعلان', !!AN.enabled, AN.enabled ? 'ظاهر أعلى كل الصفحات' : 'مخفي عن الزوار') +
      sw('campaign', 'الحملة الحالية', CA.enabled !== false, CA.enabled !== false ? 'ظاهرة في الرئيسية' : 'مخفية حالياً') +
      sw('ramadan', 'وضع رمضان', !!RM.enabled, RM.enabled ? 'قسم رمضان مفعّل' : 'مخفي حالياً') +
      sw('social', 'قسم السوشيال', SF.enabled !== false && SF.enabled !== undefined ? !!SF.enabled : false, SF.enabled ? 'ظاهر في الرئيسية' : 'مخفي حالياً') +
      sw('donateform', 'استمارة التبرع (فوري)', PRO.overview && PRO.overview.donations ? PRO.overview.donations.open : true, 'تبديل فوري دون إعادة بناء') +
      '</div></div>';

    /* 3. مراقب النشر المباشر (GitHub Actions) */
    var run = PRO.run;
    var rState = !run ? 'جارٍ التحقق…' : (run.status !== 'completed' ? '⏳ قيد البناء والنشر الآن…' : (run.conclusion === 'success' ? '✅ آخر نشر نجح' : '❌ فشل آخر نشر (' + (run.conclusion || '') + ')'));
    var rCls = !run ? '' : (run.status !== 'completed' ? 'run' : (run.conclusion === 'success' ? 'ok' : 'bad'));
    var deployCard = '<div class="pro-panel pro-deploy ' + rCls + '"><div class="pro-ph"><div><b>🚀 مراقب النشر التلقائي (GitHub → DZSecurity)</b>' +
      '<div class="pro-dep-meta">' + esc(rState) + (run ? ' — ' + esc((run.display_title || '').slice(0, 70)) + ' • ' + esc(C.ago(run.created_at)) : '') + '</div></div>' +
      '<div class="pro-btns">' +
      (run && run.html_url ? '<a class="btn sm ghost" href="' + esc(run.html_url) + '" target="_blank" rel="noopener">عرض السجل</a>' : '') +
      '<button type="button" class="btn sm ghost" data-pro="run_ref">↻ تحديث</button>' +
      '<button type="button" class="btn sm red" data-pro="deploy_now">▶ إعادة النشر</button>' +
      '</div></div></div>';

    return liveBar + deployCard + switches + buildAudit();
  }

  /* ==================== محرّك SEO والتحويلات 301 ==================== */
  var START_MARK = '# === MANAGED REDIRECTS START ===';
  var END_MARK = '# === MANAGED REDIRECTS END ===';

  function parseRedirects(ht) {
    var i = ht.indexOf(START_MARK), j = ht.indexOf(END_MARK);
    if (i < 0 || j < 0 || j <= i) return [];
    var block = ht.slice(i + START_MARK.length, j);
    var out = [];
    block.split(/\r?\n/).forEach(function (line) {
      var t = line.trim();
      var m = t.match(/^RewriteRule\s+(\S+)\s+(\S+)\s+\[([^\]]+)\]$/i);
      if (m) out.push({ pattern: m[1], target: m[2], flags: m[3] });
    });
    return out;
  }

  function loadSeo() {
    C.ghr('contents/public/.htaccess?ref=' + C.BRANCH).then(function (r) {
      var raw = C.utf8b64(r.content);
      PRO.seoRawHt = raw; PRO.seoSha = r.sha; PRO.seoRules = parseRedirects(raw);
      if (S.view.t === 'seo') C.render();
    }).catch(C.fail);
  }

  function testRedirect(url) {
    var clean = String(url || '').replace(/^https?:\/\/[^/]+/i, '').replace(/^\//, '').split(/[?#]/)[0];
    var rules = PRO.seoRules || [];
    for (var i = 0; i < rules.length; i++) {
      try {
        var rx = new RegExp(rules[i].pattern, /NC/i.test(rules[i].flags) ? 'i' : '');
        if (rx.test(clean)) return rules[i];
      } catch (e) { /* invalid regex ignored */ }
    }
    return null;
  }

  function saveSeo() {
    if (!PRO.seoRawHt || !PRO.seoRules) return;
    var i = PRO.seoRawHt.indexOf(START_MARK), j = PRO.seoRawHt.indexOf(END_MARK);
    var lines = PRO.seoRules.filter(function (r) { return r.pattern && r.target; }).map(function (r) {
      return '  RewriteRule ' + r.pattern.trim() + ' ' + r.target.trim() + ' [' + (r.flags || 'L,R=301,NC').trim() + ']';
    }).join('\n');
    var next;
    if (i >= 0 && j > i) {
      next = PRO.seoRawHt.slice(0, i + START_MARK.length) + '\n' + lines + '\n  ' + PRO.seoRawHt.slice(j);
    } else {
      next = PRO.seoRawHt + '\n' + START_MARK + '\n' + lines + '\n' + END_MARK + '\n';
    }
    C.busy(true, 'جارٍ حفظ تحويلات 301 في .htaccess');
    C.commitFiles([{ path: 'public/.htaccess', text: next }], 'تحديث تحويلات SEO 301').then(function () {
      PRO.seoRawHt = next; C.busy(false); C.deployBanner(); C.toast('✅ تم حفظ ونشر تحويلات 301 بنجاح');
    }).catch(C.fail);
  }

  function vSeo() {
    if (!PRO.seoRules) return C.subHead('🔍 محرّك SEO والتحويلات 301') + '<div class="empty">⏳ جارٍ قراءة public/.htaccess من GitHub…</div>';
    var q = PRO.seoQ.trim().toLowerCase();
    var match = testRedirect(PRO.seoTestUrl);
    var filtered = PRO.seoRules.map(function (r, idx) { return { r: r, idx: idx }; }).filter(function (x) {
      return !q || (x.r.pattern + ' ' + x.r.target).toLowerCase().indexOf(q) > -1;
    });
    return C.subHead('🔍 محرّك SEO والتحويلات 301', '<button type="button" class="btn red" data-pro="seo_save">💾 حفظ ونشر .htaccess</button>') +
      '<p class="sub">كل رابط قديم مفهرس في Google (مثل <code>/informations-sur-le-don/</code>) يُحوَّل هنا بتحويل دائم <b>301</b> إلى الصفحة الصحيحة دون الوقوع في 404.</p>' +
      '<div class="pro-panel"><div class="pro-ph"><b>🧪 اختبار رابط فوري</b><div class="pro-btns"><a class="btn sm ghost" href="/sitemap.xml" target="_blank" rel="noopener">sitemap.xml</a><a class="btn sm ghost" href="/robots.txt" target="_blank" rel="noopener">robots.txt</a><a class="btn sm ghost" href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a></div></div>' +
      '<div class="pro-inline"><input id="seo-test-inp" dir="ltr" value="' + esc(PRO.seoTestUrl) + '" placeholder="/informations-sur-le-don/"><button type="button" class="btn" data-pro="seo_test">فحص</button></div>' +
      '<div class="pro-test-res ' + (match ? 'ok' : 'bad') + '">' + (match ? '✅ يطابق القاعدة: <code>' + esc(match.pattern) + '</code> ← <b>' + esc(match.target) + '</b> (301)' : '⚠️ لا توجد قاعدة تطابق هذا الرابط حالياً (قد يذهب إلى 404 إن لم يكن صفحة موجودة في الموقع).') + '</div></div>' +
      '<div class="pro-panel"><div class="pro-ph"><b>➕ إضافة قاعدة تحويل 301 جديدة</b></div>' +
      '<div class="pro-grid3"><input id="seo-new-p" dir="ltr" placeholder="المسار القديم (مثال: ^old-page/?$)"><select id="seo-new-t" dir="ltr"><option value="/donate">/donate (التبرع)</option><option value="/news">/news (الأخبار)</option><option value="/programs">/programs (برامجنا)</option><option value="/gallery">/gallery (المعرض)</option><option value="/volunteer">/volunteer (التطوع)</option><option value="/sadaqa-jariya">/sadaqa-jariya (صدقة جارية)</option><option value="/participate">/participate (المشاركة)</option><option value="/feedback">/feedback (اقتراحات)</option><option value="/privacy-policy">/privacy-policy</option><option value="/terms-of-use">/terms-of-use</option><option value="/">/ (الرئيسية)</option></select><button type="button" class="btn red" data-pro="seo_add">＋ إضافة قاعدة</button></div></div>' +
      '<div class="pro-panel"><div class="pro-ph"><b>📋 القواعد المفعّلة (' + PRO.seoRules.length + ')</b><input id="seo-q" class="pro-search" placeholder="بحث داخل القواعد…" value="' + esc(PRO.seoQ) + '"></div>' +
      '<div class="pro-table-wrap"><table class="pro-table"><thead><tr><th>النمط (Regex)</th><th>الوجهة</th><th>الأعلام</th><th></th></tr></thead><tbody>' +
      filtered.map(function (x) {
        return '<tr><td dir="ltr"><code>' + esc(x.r.pattern) + '</code></td><td dir="ltr"><b>' + esc(x.r.target) + '</b></td><td dir="ltr"><small>' + esc(x.r.flags) + '</small></td><td><button type="button" class="btn sm danger" data-pro="seo_del:' + x.idx + '">حذف</button></td></tr>';
      }).join('') +
      '</tbody></table></div></div>';
  }

  /* ==================== مكتبة الوسائط ==================== */
  function loadMedia() {
    C.ghr('contents/' + C.UP_DIR.replace(/\/$/, '') + '?ref=' + C.BRANCH).then(function (arr) {
      PRO.media = Array.isArray(arr) ? arr.filter(function (x) { return x.type === 'file'; }).reverse() : [];
      if (S.view.t === 'media') C.render();
    }).catch(function () { PRO.media = []; if (S.view.t === 'media') C.render(); });
  }

  function vMedia() {
    if (!PRO.media) return C.subHead('🗂️ مكتبة الوسائط') + '<div class="empty">⏳ جارٍ جلب الصور المرفوعة من GitHub…</div>';
    var q = PRO.mediaQ.trim().toLowerCase();
    var list = PRO.media.filter(function (x) { return !q || x.name.toLowerCase().indexOf(q) > -1; });
    var totalBytes = PRO.media.reduce(function (a, x) { return a + (x.size || 0); }, 0);
    return C.subHead('🗂️ مكتبة الوسائط (' + PRO.media.length + ' ملف • ' + C.kb(totalBytes) + ')', '<button type="button" class="btn red" data-pro="media_up">⬆️ رفع صور جديدة</button>') +
      '<input id="media-q" class="q" placeholder="🔍 ابحث باسم الملف…" value="' + esc(PRO.mediaQ) + '">' +
      (list.length ? '<div class="pro-media-grid">' + list.map(function (f) {
        var url = '/images/uploads/' + f.name;
        return '<div class="pro-mcard"><div class="pro-mimg"><img src="' + esc(url) + '" alt="" loading="lazy"></div><div class="pro-mmeta"><b dir="ltr">' + esc(f.name) + '</b><small>' + C.kb(f.size || 0) + '</small><div class="pro-btns"><button type="button" class="btn sm ghost" data-pro="copy:' + esc(url) + '">نسخ الرابط</button><button type="button" class="btn sm danger" data-pro="media_del:' + esc(f.path) + '">حذف</button></div></div></div>';
      }).join('') + '</div>' : '<div class="empty">لا توجد ملفات مطابقة.</div>');
  }

  /* ==================== سجل التعديلات والتراجع ==================== */
  function loadHistory() {
    C.ghr('commits?per_page=25&sha=' + C.BRANCH).then(function (arr) {
      PRO.history = Array.isArray(arr) ? arr : [];
      if (S.view.t === 'history') C.render();
    }).catch(C.fail);
    fetchLatestRun();
  }

  function vHistory() {
    if (!PRO.history) return C.subHead('📜 سجل النشر والتعديلات') + '<div class="empty">⏳ جارٍ تحميل آخر 25 عملية نشر…</div>';
    return C.subHead('📜 سجل النشر والتعديلات', '<button type="button" class="btn red" data-pro="deploy_now">▶ إعادة البناء الآن</button>') +
      '<div class="pro-panel"><div class="pro-hist">' + PRO.history.map(function (c) {
        var sha = (c.sha || '').slice(0, 7);
        var msg = (c.commit && c.commit.message || '').split('\n')[0];
        var auth = (c.commit && c.commit.author && c.commit.author.name) || '';
        var dt = c.commit && c.commit.author && c.commit.author.date;
        return '<div class="pro-hrow"><code class="sha">' + esc(sha) + '</code><div class="htx"><b>' + esc(msg) + '</b><small>' + esc(auth) + ' • ' + esc(C.ago(dt)) + '</small></div>' +
          '<div class="pro-btns"><a class="btn sm ghost" href="' + esc(c.html_url || '#') + '" target="_blank" rel="noopener">عرض الفرق</a></div></div>';
      }).join('') + '</div></div>';
  }

  /* ==================== النسخ الاحتياطي، الأمان، وروابط الحملات ==================== */
  function exportAllContent() {
    C.busy(true, 'جارٍ تجميع كل محتوى الموقع');
    var singles = ['announcement', 'branches', 'campaign', 'donation-campaigns', 'gallery', 'impact', 'media', 'projects', 'ramadan', 'settings'];
    var out = { exported_at: new Date().toISOString(), repo: C.REPO, files: {} };
    var p = Promise.all(singles.map(function (n) {
      var fp = 'src/content/' + n + '.json';
      return C.readJson(fp, true).then(function (r) { out.files[fp] = r.data; }).catch(function () {});
    }));
    p.then(function () {
      return Promise.all(['news', 'activities', 'testimonials'].map(function (col) {
        return C.listDir('src/content/' + col).then(function (arr) {
          return Promise.all(arr.map(function (f) {
            return C.readJson(f.path, true).then(function (r) { out.files[f.path] = r.data; }).catch(function () {});
          }));
        }).catch(function () {});
      }));
    }).then(function () {
      C.busy(false);
      var blob = new Blob([JSON.stringify(out, null, 2)], { type: 'application/json;charset=utf-8' });
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob);
      a.download = 'chabab-content-backup-' + C.todayStr() + '.json';
      document.body.appendChild(a); a.click(); setTimeout(function () { a.remove(); URL.revokeObjectURL(a.href); }, 1000);
      C.toast('✅ تم تنزيل نسخة احتياطية كاملة (' + Object.keys(out.files).length + ' ملف)');
    }).catch(C.fail);
  }

  function restoreFromBackup() {
    var inp = document.createElement('input'); inp.type = 'file'; inp.accept = 'application/json,.json';
    inp.onchange = function () {
      var f = inp.files && inp.files[0]; if (!f) return;
      var rd = new FileReader();
      rd.onload = function () {
        try {
          var j = JSON.parse(String(rd.result));
          if (!j || !j.files || typeof j.files !== 'object') throw new Error('صيغة النسخة غير صالحة');
          var keys = Object.keys(j.files).filter(function (k) { return /^src\/content\/.+\.json$/.test(k); });
          if (!keys.length) throw new Error('لا توجد ملفات محتوى صالحة داخل النسخة');
          if (!confirm('سيتم استعادة ' + keys.length + ' ملف محتوى على GitHub ونشرها تلقائياً. متابعة؟')) return;
          C.busy(true, 'جارٍ استعادة النسخة الاحتياطية');
          C.commitFiles(keys.map(function (k) { return { path: k, text: C.jsonText(j.files[k]) }; }), 'استعادة نسخة احتياطية (' + keys.length + ' ملف)')
            .then(function () { C.busy(false); C.deployBanner(); C.toast('✅ تم استعادة النسخة الاحتياطية بنجاح'); C.loadHome(); })
            .catch(C.fail);
        } catch (err) { C.fail(err); }
      };
      rd.readAsText(f);
    };
    inp.click();
  }

  function builtUtmUrl() {
    var base = (PRO.utmUrl || 'https://chababelihssan.com/').trim();
    var sep = base.indexOf('?') > -1 ? '&' : '?';
    var q = 'src=' + encodeURIComponent(PRO.utmSrc || 'whatsapp');
    if (PRO.utmCamp.trim()) q += '&utm_campaign=' + encodeURIComponent(PRO.utmCamp.trim());
    return base + sep + q;
  }

  function vTools() {
    var utm = builtUtmUrl();
    return C.subHead('🧰 النسخ الاحتياطي، الأمان وأدوات التتبع') +
      '<div class="pro-2col">' +
      '<div class="pro-panel"><div class="pro-ph"><b>📦 النسخ الاحتياطي الكامل للمحتوى</b></div><p class="pro-sub">نزّل كل ملفات الأخبار، الأنشطة، المشاريع، المعرض والإعدادات في ملف JSON واحد، واستعدها وقت الحاجة بضغطة واحدة.</p>' +
      '<div class="pro-btns"><button type="button" class="btn red" data-pro="bak_exp">⬇️ تنزيل نسخة احتياطية كاملة</button><button type="button" class="btn ghost" data-pro="bak_imp">⬆️ استعادة من ملف JSON</button></div></div>' +
      '<div class="pro-panel"><div class="pro-ph"><b>🔗 مولّد روابط الحملات (لإحصائيات دقيقة)</b></div><p class="pro-sub">واتساب وتيك توك غالباً لا يرسلان مصدر الزيارة. أنشئ رابطاً موسماً ليظهر بدقة في الإحصائيات:</p>' +
      '<div class="pro-form-col"><input id="utm-url" dir="ltr" value="' + esc(PRO.utmUrl) + '" placeholder="https://chababelihssan.com/donate">' +
      '<div class="pro-grid2"><select id="utm-src"><option value="whatsapp"' + (PRO.utmSrc === 'whatsapp' ? ' selected' : '') + '>واتساب</option><option value="facebook"' + (PRO.utmSrc === 'facebook' ? ' selected' : '') + '>فيسبوك</option><option value="instagram"' + (PRO.utmSrc === 'instagram' ? ' selected' : '') + '>إنستغرام</option><option value="tiktok"' + (PRO.utmSrc === 'tiktok' ? ' selected' : '') + '>تيك توك</option><option value="telegram"' + (PRO.utmSrc === 'telegram' ? ' selected' : '') + '>تيليغرام</option><option value="youtube"' + (PRO.utmSrc === 'youtube' ? ' selected' : '') + '>يوتيوب</option></select>' +
      '<input id="utm-camp" value="' + esc(PRO.utmCamp) + '" placeholder="اسم الحملة (اختياري: ramadan27)"></div>' +
      '<div class="pro-code-out" id="utm-out" dir="ltr">' + esc(utm) + '</div><button type="button" class="btn" id="utm-copy" data-pro="copy:' + esc(utm) + '">📋 نسخ الرابط الموسوم</button></div></div>' +
      '<div class="pro-panel"><div class="pro-ph"><b>🔐 مولّد بصمة الرقم السري (PIN) للوحة /admin</b></div><p class="pro-sub">لتغيير الرقم السري المكوّن من 4 أرقام: أدخل الرقم الجديد واضغط توليد، ثم ضع الناتج مكان <code>PIN_HASH</code> في <code>admin.js</code>.</p>' +
      '<div class="pro-inline"><input id="pin-gen" type="text" inputmode="numeric" maxlength="4" placeholder="مثال: 2027" dir="ltr"><button type="button" class="btn" data-pro="gen_pin">توليد SHA-256</button></div>' +
      (PRO.pinOut ? '<div class="pro-code-out" dir="ltr">' + esc(PRO.pinOut) + '</div><button type="button" class="btn sm ghost" data-pro="copy:' + esc(PRO.pinOut) + '">نسخ البصمة</button>' : '') + '</div>' +
      '<div class="pro-panel"><div class="pro-ph"><b>🛡️ مولّد بصمة رمز الخادم (cei-stats-code.txt)</b></div><p class="pro-sub">لتغيير رمز الإحصائيات / التبرعات / الرسائل / البوت: ارفع ملف <code>cei-stats-code.txt</code> فوق <code>public_html</code> وفيه هذا السطر:</p>' +
      '<div class="pro-inline"><input id="code-gen" type="text" maxlength="20" placeholder="الرمز الجديد" dir="ltr"><button type="button" class="btn" data-pro="gen_code">توليد SHA-256</button></div>' +
      (PRO.codeOut ? '<div class="pro-code-out" dir="ltr">' + esc(PRO.codeOut) + '</div><button type="button" class="btn sm ghost" data-pro="copy:' + esc(PRO.codeOut) + '">نسخ البصمة</button>' : '') + '</div>' +
      '</div>';
  }

  /* ==================== فحص صحة الموقع ==================== */
  function runHealthCheck() {
    var urls = [
      ['/', 'الصفحة الرئيسية'], ['/donate', 'صفحة التبرع'], ['/news', 'صفحة الأخبار'], ['/programs', 'صفحة البرامج'],
      ['/gallery', 'المعرض'], ['/sadaqa-jariya', 'الصدقة الجارية'], ['/volunteer', 'التطوع'],
      ['/sitemap.xml', 'خريطة الموقع Sitemap'], ['/robots.txt', 'ملف robots.txt'],
      ['/informations-sur-le-don/', 'تحويل رابط قوقل القديم'], ['/feedback/donate.php', 'API التبرعات'],
      ['/admin/bot.html', 'مركز بوت تيليغرام']
    ];
    PRO.healthRunning = true; PRO.health = urls.map(function (u) { return { url: u[0], name: u[1], status: 'testing', ms: 0, finalUrl: '' }; });
    C.render();
    Promise.all(PRO.health.map(function (item) {
      var t0 = performance.now();
      return fetch(item.url, { method: 'GET', cache: 'no-store' }).then(function (r) {
        item.status = r.status; item.ms = Math.round(performance.now() - t0);
        item.ok = r.status >= 200 && r.status < 400;
        item.finalUrl = r.redirected ? r.url : '';
      }).catch(function () { item.status = 'ERR'; item.ok = false; item.ms = Math.round(performance.now() - t0); });
    })).then(function () { PRO.healthRunning = false; if (S.view.t === 'health') C.render(); });
  }

  function vHealth() {
    if (!PRO.health) { setTimeout(runHealthCheck, 50); return C.subHead('❤️ فحص صحة الموقع') + '<div class="empty">⏳ جارٍ اختبار جميع الروابط والخدمات…</div>'; }
    return C.subHead('❤️ فحص صحة الموقع والخدمات', '<button type="button" class="btn red" data-pro="health_run">' + (PRO.healthRunning ? '⏳ جارٍ الفحص…' : '🔄 إعادة الفحص') + '</button>') +
      '<div class="pro-panel"><div class="pro-table-wrap"><table class="pro-table"><thead><tr><th>الصفحة / الخدمة</th><th>المسار</th><th>الحالة</th><th>السرعة</th></tr></thead><tbody>' +
      PRO.health.map(function (h) {
        var b = h.status === 'testing' ? '<span class="pro-badge">…</span>' : '<span class="pro-badge ' + (h.ok ? 'ok' : 'bad') + '">' + esc(h.status) + (h.finalUrl ? ' ↪ محوّل' : '') + '</span>';
        return '<tr><td><b>' + esc(h.name) + '</b></td><td dir="ltr"><code>' + esc(h.url) + '</code></td><td>' + b + '</td><td dir="ltr">' + (h.ms ? h.ms + ' ms' : '—') + '</td></tr>';
      }).join('') +
      '</tbody></table></div></div>';
  }

  /* ==================== قوالب الأخبار + معاينة التغييرات ==================== */
  var NEWS_TPL = [
    ['caravan', '🚐 قافلة إنسانية', 'انطلاق قافلة الإحسان رقم … نحو ولاية …', 'بحمد الله وتوفيقه، انطلقت قافلة الإحسان محمّلة بالمساعدات الغذائية والطبية نحو العائلات المعوزة في ولاية …'],
    ['ramadan', '🌙 توزيع قفف رمضان', 'توزيع قفف رمضان على العائلات المحتاجة', 'ضمن حملة رمضان للتضامن، قامت جمعية شباب الإحسان بتوزيع قفف غذائية متكاملة على الأسر المتعففة.'],
    ['campaign', '💰 إطلاق حملة تبرع', 'إطلاق حملة تضامنية جديدة: …', 'تدعوكم جمعية شباب الإحسان للمساهمة في الحملة الجديدة. كل مساهمة تصنع فرقاً حقيقياً.'],
    ['statement', '📄 بيان رسمي', 'بيان من جمعية شباب الإحسان', 'تعلن جمعية شباب الإحسان للجمهور الكريم عن …']
  ];

  function newsTemplatesBar() {
    return '<div class="pro-tpl"><span>⚡ قالب سريع:</span>' + NEWS_TPL.map(function (t) {
      return '<button type="button" class="btn sm ghost" data-pro="tpl:' + t[0] + '">' + esc(t[1]) + '</button>';
    }).join('') + '</div>';
  }

  function openDiffModal() {
    var e = S.edit; if (!e || !e.orig) return;
    var oldObj = JSON.parse(e.orig), curObj = e.data, diffs = [];
    function walk(a, b, pre) {
      var ks = {};
      Object.keys(a || {}).forEach(function (k) { ks[k] = 1; });
      Object.keys(b || {}).forEach(function (k) { ks[k] = 1; });
      Object.keys(ks).forEach(function (k) {
        var p = pre ? pre + '.' + k : k;
        var va = a ? a[k] : undefined, vb = b ? b[k] : undefined;
        if (JSON.stringify(va) === JSON.stringify(vb)) return;
        if (va && vb && typeof va === 'object' && typeof vb === 'object' && !Array.isArray(va) && !Array.isArray(vb)) walk(va, vb, p);
        else diffs.push([p, typeof va === 'object' ? JSON.stringify(va) : String(va == null ? '' : va), typeof vb === 'object' ? JSON.stringify(vb) : String(vb == null ? '' : vb)]);
      });
    }
    walk(oldObj, curObj, '');
    var ex = document.getElementById('pro-modal'); if (ex) ex.remove();
    var m = document.createElement('div'); m.id = 'pro-modal';
    m.innerHTML = '<div class="pro-mbox"><div class="pro-ph"><b>👁 معاينة التغييرات قبل النشر (' + diffs.length + ')</b><button type="button" class="btn sm ghost" id="pro-mclose">✕ إغلاق</button></div>' +
      (diffs.length ? '<div class="pro-diff">' + diffs.slice(0, 60).map(function (d) {
        return '<div class="pro-drow"><code dir="ltr">' + esc(d[0]) + '</code><div class="old">− ' + esc(d[1].slice(0, 200)) + '</div><div class="new">+ ' + esc(d[2].slice(0, 200)) + '</div></div>';
      }).join('') + '</div>' : '<div class="empty">لا توجد تغييرات بعد مقارنةً بالنسخة الحالية.</div>') + '</div>';
    document.body.appendChild(m);
    m.onclick = function (ev) { if (ev.target === m || ev.target.id === 'pro-mclose') m.remove(); };
  }

  /* ==================== واجهة التوصيل بـ admin.js ==================== */
  var VIEWS = { seo: vSeo, media: vMedia, history: vHistory, tools: vTools, health: vHealth };
  window.CEI_PRO = {
    homeWidgets: homeWidgets,
    newsTemplatesBar: newsTemplatesBar,
    hasView: function (t) { return !!VIEWS[t]; },
    renderView: function (t) { return VIEWS[t](); },
    openView: function (t) {
      S.view = { t: t }; C.render(); window.scrollTo(0, 0);
      if (t === 'seo' && !PRO.seoRules) loadSeo();
      if (t === 'media' && !PRO.media) loadMedia();
      if (t === 'history' && !PRO.history) loadHistory();
      if (t === 'health') runHealthCheck();
    }
  };

  /* ==================== أحداث النقرات والإدخال ==================== */
  document.addEventListener('submit', function (e) {
    if (e.target && e.target.id === 'pro-code-form') {
      e.preventDefault();
      var v = (document.getElementById('pro-code-inp') || {}).value || '';
      if (!v.trim()) return;
      C.sess('cei_st', v.trim()); fetchOverview(true);
    }
  });

  document.addEventListener('input', function (e) {
    var id = e.target && e.target.id;
    if (id === 'seo-q') { PRO.seoQ = e.target.value; C.render(); var el = document.getElementById('seo-q'); if (el) { el.focus(); el.setSelectionRange(el.value.length, el.value.length); } }
    if (id === 'media-q') { PRO.mediaQ = e.target.value; C.render(); var ml = document.getElementById('media-q'); if (ml) { ml.focus(); ml.setSelectionRange(ml.value.length, ml.value.length); } }
    if (id === 'seo-test-inp') PRO.seoTestUrl = e.target.value;
    if (id === 'utm-url' || id === 'utm-camp') {
      if (id === 'utm-url') PRO.utmUrl = e.target.value; else PRO.utmCamp = e.target.value;
      var uOut = document.getElementById('utm-out'), uBtn = document.getElementById('utm-copy'), uVal = builtUtmUrl();
      if (uOut) uOut.textContent = uVal;
      if (uBtn) uBtn.dataset.pro = 'copy:' + uVal;
    }
  });

  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'utm-src') { PRO.utmSrc = e.target.value; C.render(); }
  });

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-pro]');
    if (!b) return;
    var act = b.dataset.pro;

    if (act === 'run_ref') { fetchLatestRun(); if (getStatsCode()) fetchOverview(true); return; }
    if (act === 'deploy_now') { if (confirm('تشغيل إعادة بناء ونشر الموقع على الخادم الآن؟')) triggerDeploy(); return; }
    if (act === 'diff') return openDiffModal();
    if (act === 'dup' && S.edit && S.edit.kind === 'entry') {
      S.edit.isNew = true; S.edit.path = null; S.edit.orig = null; S.edit.dirty = true;
      if (S.edit.data && S.edit.data.date) S.edit.data.date = C.todayStr();
      C.toast('📋 تم نسخ العنصر كعنصر جديد — عدّل ثم اضغط حفظ ونشر');
      C.render(); return;
    }
    if (act.indexOf('tpl:') === 0 && S.edit) {
      var k = act.slice(4), found = NEWS_TPL.filter(function (x) { return x[0] === k; })[0];
      if (found) {
        S.edit.data.title = { ar: found[2], fr: '', en: '' };
        S.edit.data.description = { ar: found[3], fr: '', en: '' };
        C.markDirty(); C.toast('✅ تم تطبيق القالب'); C.render();
      }
      return;
    }
    if (act.indexOf('tog:') === 0) {
      var tk = act.slice(4);
      var ST = C.cached('src/content/settings.json') || {};
      var AN = C.cached('src/content/announcement.json') || {};
      var CA = C.cached('src/content/campaign.json') || {};
      var RM = C.cached('src/content/ramadan.json') || {};
      var SF = ST.social_feed || {};
      if (tk === 'donateform') return quickToggleDonation();
      if (tk === 'maint') return quickToggleJson('src/content/settings.json', ['maintenance', 'enabled'], !(ST.maintenance && ST.maintenance.enabled), !(ST.maintenance && ST.maintenance.enabled) ? 'تفعيل وضع الصيانة' : 'إيقاف وضع الصيانة');
      if (tk === 'announce') return quickToggleJson('src/content/announcement.json', ['enabled'], !AN.enabled, !AN.enabled ? 'تفعيل شريط الإعلان' : 'إيقاف شريط الإعلان');
      if (tk === 'campaign') return quickToggleJson('src/content/campaign.json', ['enabled'], CA.enabled === false, CA.enabled === false ? 'إظهار الحملة الحالية' : 'إخفاء الحملة الحالية');
      if (tk === 'ramadan') return quickToggleJson('src/content/ramadan.json', ['enabled'], !RM.enabled, !RM.enabled ? 'تفعيل وضع رمضان' : 'إيقاف وضع رمضان');
      if (tk === 'social') return quickToggleJson('src/content/settings.json', ['social_feed', 'enabled'], !SF.enabled, !SF.enabled ? 'إظهار قسم السوشيال' : 'إخفاء قسم السوشيال');
      return;
    }
    if (act === 'seo_test') { PRO.seoTestUrl = (document.getElementById('seo-test-inp') || {}).value || ''; C.render(); return; }
    if (act === 'seo_add') {
      var p = ((document.getElementById('seo-new-p') || {}).value || '').trim();
      var t = ((document.getElementById('seo-new-t') || {}).value || '/').trim();
      if (!p) { C.toast('⚠️ أدخل المسار القديم', true); return; }
      try { new RegExp(p, 'i'); } catch (err) { C.toast('⚠️ تعبير Regex غير صالح', true); return; }
      PRO.seoRules.unshift({ pattern: p, target: t, flags: 'L,R=301,NC' });
      C.toast('✅ أُضيفت القاعدة — اضغط «حفظ ونشر .htaccess»'); C.render(); return;
    }
    if (act.indexOf('seo_del:') === 0) {
      var idx = +act.slice(8);
      if (confirm('حذف قاعدة التحويل هذه؟')) { PRO.seoRules.splice(idx, 1); C.render(); }
      return;
    }
    if (act === 'seo_save') return saveSeo();
    if (act === 'media_up') {
      return C.pickFiles(true, function (files) {
        var valid = files.filter(C.isImage); if (!valid.length) return;
        C.busy(true, 'جارٍ ضغط ورفع الصور (' + valid.length + ')');
        var uploaded = [];
        valid.reduce(function (pr, f) {
          return pr.then(function () { return C.addPending(f).then(function (url) { uploaded.push(S.pending[url]); }); });
        }, Promise.resolve()).then(function () {
          return C.commitFiles(uploaded.map(function (u) { return { path: u.path, b64: u.b64 }; }), 'رفع ' + uploaded.length + ' صورة عبر مكتبة الوسائط');
        }).then(function () {
          C.busy(false); C.deployBanner(); C.toast('✅ تم رفع ' + uploaded.length + ' صورة'); loadMedia();
        }).catch(C.fail);
      });
    }
    if (act.indexOf('media_del:') === 0) {
      var fp = act.slice(10);
      if (!confirm('حذف هذا الملف نهائياً من المستودع؟ تأكد أنه غير مستخدم في أي صفحة!')) return;
      C.busy(true, 'جارٍ حذف الملف');
      C.commitFiles([{ path: fp, del: true }], 'حذف صورة من مكتبة الوسائط').then(function () {
        C.busy(false); C.toast('🗑 تم حذف الصورة'); loadMedia();
      }).catch(C.fail);
      return;
    }
    if (act.indexOf('copy:') === 0) {
      var txt = act.slice(5);
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(function () { C.toast('📋 تم النسخ'); });
      else C.toast(txt);
      return;
    }
    if (act === 'bak_exp') return exportAllContent();
    if (act === 'bak_imp') return restoreFromBackup();
    if (act === 'gen_pin') {
      var pv = ((document.getElementById('pin-gen') || {}).value || '').trim();
      if (!/^\d{4}$/.test(pv)) { C.toast('⚠️ أدخل 4 أرقام فقط', true); return; }
      PRO.pinOut = C.sha256('cei-admin-v1:' + pv); C.render(); return;
    }
    if (act === 'gen_code') {
      var cv = ((document.getElementById('code-gen') || {}).value || '').trim();
      if (!cv) { C.toast('⚠️ أدخل الرمز الجديد', true); return; }
      PRO.codeOut = C.sha256('cei-stats-v1:' + cv); C.render(); return;
    }
    if (act === 'health_run') return runHealthCheck();
  });
})();
