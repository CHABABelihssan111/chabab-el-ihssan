(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var code = '', items = [], isOpen = true, lang = 'ar', stFilter = 'all', campFilter = '', q = '', sel = {};

  var T = {
    ar: {
      loginTitle: 'إدارة التبرعات', loginSub: 'أدخل رمز الإدارة للمتابعة بأمان', login: 'دخول آمن',
      eyebrow: 'مركز القيادة • التبرعات', title: 'مركز إدارة التبرعات', subtitle: 'التحقق من الوصولات، التصفية، الإضافة اليدوية والتصدير',
      visibility: 'ظهور استمارة التبرع', open: 'مفتوحة • OPEN', closed: 'مغلقة • CLOSED',
      shown: 'استمارة التبرع ظاهرة للزوار الآن', hidden: 'استمارة التبرع مخفية عن الزوار الآن',
      campaigns: 'قائمة التبرعات', breakdown: 'توزيع المبالغ حسب الحملات', refresh: '↻ تحديث',
      count: 'إجمالي التبرعات', verified: 'الموثّق ✅', pending: 'قيد التحقق ⏳', total: 'إجمالي المبالغ',
      emptyTitle: 'لا توجد تبرعات مطابقة', empty: 'ستظهر التبرعات الجديدة هنا بمجرد إرسالها.',
      phone: 'الهاتف', amount: 'المبلغ', bank: 'البنك', date: 'التاريخ',
      view: 'معاينة الوصل', delete: 'حذف', verify: 'توثيق ✅', reject: 'رفض', note: 'ملاحظة',
      wa: 'واتساب', confirm: 'هل تريد حذف هذا التبرع نهائياً؟',
      bad: 'رمز غير صحيح أو تعذر الاتصال بالخادم.', server: 'تعذر الاتصال بالخادم.', deleted: 'تم الحذف.',
      sAll: 'الكل', sPending: 'قيد التحقق', sVerified: 'موثّق', sRejected: 'مرفوض'
    },
    fr: {
      loginTitle: 'Gestion des dons', loginSub: 'Entrez le code administrateur', login: 'Connexion sécurisée',
      eyebrow: 'CENTRE DE PILOTAGE • DONS', title: 'Centre de gestion des dons', subtitle: 'Validation des reçus, filtres, ajout manuel et export CSV',
      visibility: 'Visibilité du formulaire de don', open: 'OUVERT', closed: 'FERMÉ',
      shown: 'Le formulaire est visible par les visiteurs', hidden: 'Le formulaire est masqué aux visiteurs',
      campaigns: 'Liste des dons', breakdown: 'Répartition par campagne', refresh: '↻ Actualiser',
      count: 'Total dons', verified: 'Validés ✅', pending: 'En attente ⏳', total: 'Montant total',
      emptyTitle: 'Aucun don trouvé', empty: 'Les nouveaux dons apparaîtront ici.',
      phone: 'Téléphone', amount: 'Montant', bank: 'Compte', date: 'Date',
      view: 'Voir reçu', delete: 'Supprimer', verify: 'Valider ✅', reject: 'Refuser', note: 'Note',
      wa: 'WhatsApp', confirm: 'Supprimer définitivement ce don ?',
      bad: 'Code incorrect ou serveur inaccessible.', server: 'Connexion impossible.', deleted: 'Supprimé.',
      sAll: 'Tous', sPending: 'En attente', sVerified: 'Validés', sRejected: 'Refusés'
    },
    en: {
      loginTitle: 'Donation management', loginSub: 'Enter admin code to continue', login: 'Secure sign in',
      eyebrow: 'CONTROL CENTER • DONATIONS', title: 'Donation Management Center', subtitle: 'Receipt verification, filters, manual entries and CSV export',
      visibility: 'Donation form visibility', open: 'OPEN', closed: 'CLOSED',
      shown: 'Donation form is visible to visitors', hidden: 'Donation form is hidden from visitors',
      campaigns: 'Donations list', breakdown: 'Distribution by campaign', refresh: '↻ Refresh',
      count: 'Total donations', verified: 'Verified ✅', pending: 'Pending ⏳', total: 'Total amount',
      emptyTitle: 'No matching donations', empty: 'New donations will appear here.',
      phone: 'Phone', amount: 'Amount', bank: 'Bank', date: 'Date',
      view: 'Receipt', delete: 'Delete', verify: 'Verify ✅', reject: 'Reject', note: 'Note',
      wa: 'WhatsApp', confirm: 'Permanently delete this donation?',
      bad: 'Incorrect code or server unavailable.', server: 'Could not connect.', deleted: 'Deleted.',
      sAll: 'All', sPending: 'Pending', sVerified: 'Verified', sRejected: 'Rejected'
    }
  };
  var t = function (k) { return (T[lang] && T[lang][k]) || k; };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var num = function (v) { return Number(String(v || 0).replace(/[, ]/g, '')) || 0; };
  var waNum = function (raw) {
    var p = String(raw || '').replace(/[^0-9]/g, '').replace(/^00/, '');
    if (p.charAt(0) === '0') p = '213' + p.slice(1);
    return p.length >= 10 ? p : '';
  };

  function setLang(v) {
    lang = v; document.documentElement.lang = v; document.documentElement.dir = v === 'ar' ? 'rtl' : 'ltr';
    document.querySelectorAll('[data-i]').forEach(function (el) { el.textContent = t(el.dataset.i); });
    document.querySelectorAll('[data-lang]').forEach(function (b) { b.classList.toggle('active', b.dataset.lang === v); });
    if (!$('app').hidden) { statusUI(); draw(); }
  }
  function toast(s) {
    $('toast').textContent = s; $('toast').hidden = false;
    clearTimeout(toast._t); toast._t = setTimeout(function () { $('toast').hidden = true; }, 2600);
  }
  function api(data) {
    return fetch('/feedback/donate.php', {
      method: 'POST', cache: 'no-store',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: new URLSearchParams(Object.assign({ code: code }, data))
    }).then(function (r) {
      return r.json().then(function (j) { if (!r.ok) throw Error(j.err || t('server')); return j; });
    });
  }
  function statusUI() {
    $('switch').classList.toggle('on', isOpen);
    $('stateLabel').textContent = isOpen ? t('open') : t('closed');
    $('stateLabel').classList.toggle('off', !isOpen);
    $('stateText').textContent = isOpen ? t('shown') : t('hidden');
  }
  function updateBulkBtn() {
    var c = Object.keys(sel).filter(function (k) { return sel[k]; }).length;
    $('btnBulk').hidden = c === 0;
    if (c > 0) $('btnBulk').textContent = '🗑 ' + t('delete') + ' (' + c + ')';
  }
  function draw() {
    var totalAll = 0, totalVer = 0, cntVer = 0, cntPend = 0, campMap = {};
    items.forEach(function (x) {
      var a = num(x.amount), st = x.status || 'pending', cp = x.campaign || x.project || 'عام';
      totalAll += a;
      if (st === 'verified') { totalVer += a; cntVer++; }
      else if (st === 'pending') cntPend++;
      campMap[cp] = (campMap[cp] || 0) + a;
    });
    var fmt = function (n) { return n.toLocaleString(lang === 'en' ? 'en-US' : 'fr-FR'); };
    $('stats').innerHTML =
      '<article class="stat"><b>' + items.length + '</b><span>' + t('count') + '</span><em>CHABAB EL IHSSAN</em></article>' +
      '<article class="stat"><b>' + fmt(totalAll) + ' DA</b><span>' + t('total') + '</span><em>DZD</em></article>' +
      '<article class="stat"><b>' + fmt(totalVer) + ' DA</b><span>' + t('verified') + ' (' + cntVer + ')</span><em>VERIFIED</em></article>' +
      '<article class="stat"><b>' + cntPend + '</b><span>' + t('pending') + '</span><em>WAITING</em></article>';

    var campNames = Object.keys(campMap).sort(function (a, b) { return campMap[b] - campMap[a]; });
    $('chartPanel').hidden = campNames.length === 0;
    var maxCamp = campNames.length ? (campMap[campNames[0]] || 1) : 1;
    $('bars').innerHTML = campNames.slice(0, 6).map(function (c) {
      return '<div class="brow"><b>' + esc(c) + '</b><div class="btrack"><i style="width:' + Math.round(campMap[c] * 100 / maxCamp) + '%"></i></div><span>' + fmt(campMap[c]) + ' DA</span></div>';
    }).join('');

    var fCamp = $('fCamp'), prev = fCamp.value;
    fCamp.innerHTML = '<option value="">' + t('sAll') + '</option>' + campNames.map(function (c) {
      return '<option value="' + esc(c) + '"' + (c === prev ? ' selected' : '') + '>' + esc(c) + '</option>';
    }).join('');

    $('stChips').innerHTML = [['all', t('sAll')], ['pending', t('sPending')], ['verified', t('sVerified')], ['rejected', t('sRejected')]].map(function (ch) {
      return '<button type="button" class="chip' + (stFilter === ch[0] ? ' on' : '') + '" data-st="' + ch[0] + '">' + ch[1] + '</button>';
    }).join('');

    var qq = q.trim().toLowerCase();
    var filtered = items.filter(function (x) {
      var st = x.status || 'pending', cp = x.campaign || x.project || 'عام';
      if (stFilter !== 'all' && st !== stFilter) return false;
      if (campFilter && cp !== campFilter) return false;
      if (qq && [x.name, x.phone, cp, x.bank, x.amount, x.admin_note].join(' ').toLowerCase().indexOf(qq) < 0) return false;
      return true;
    });

    if (!filtered.length) {
      $('list').innerHTML = '<div class="empty"><strong>' + t('emptyTitle') + '</strong><br>' + t('empty') + '</div>';
      updateBulkBtn(); return;
    }

    var groups = {};
    filtered.forEach(function (x) { (groups[x.campaign || x.project || 'عام'] = groups[x.campaign || x.project || 'عام'] || []).push(x); });

    $('list').innerHTML = Object.keys(groups).map(function (campaign) {
      var rows = groups[campaign];
      var gSum = rows.reduce(function (a, x) { return a + num(x.amount); }, 0);
      return '<section><h3 class="campaign"><span>✦ ' + esc(campaign) + ' <small>(' + rows.length + ')</small></span><small>' + fmt(gSum) + ' DA</small></h3>' +
        rows.map(function (x) {
          var st = x.status || 'pending', wa = waNum(x.phone);
          var stLabel = st === 'verified' ? t('sVerified') : (st === 'rejected' ? t('sRejected') : t('sPending'));
          var rc = x.receipt
            ? '<img class="receipt" loading="lazy" src="' + esc(x.receipt) + '" alt="' + esc(t('view')) + '" data-view="' + esc(x.receipt) + '">'
            : '<div class="receipt-empty">بدون وصل</div>';
          return '<article class="donor ' + st + '">' +
            '<input type="checkbox" class="dsel" data-id="' + esc(x.id) + '"' + (sel[x.id] ? ' checked' : '') + ' style="width:18px;height:18px;margin-top:4px">' +
            '<div><h3>' + esc(x.name) + ' <span class="badge ' + st + '">' + stLabel + '</span></h3>' +
            '<div class="meta"><span>' + t('phone') + ': ' + esc(x.phone) + '</span><span>' + t('amount') + ': <b>' + esc(x.amount) + ' DA</b></span><span>' + t('bank') + ': ' + esc(x.bank) + '</span><span>' + t('date') + ': ' + esc(x.at) + '</span></div>' +
            (x.admin_note ? '<div class="note-line">📝 ' + esc(x.admin_note) + '</div>' : '') +
            '<div class="actions">' +
            (st !== 'verified' ? '<button class="btn sm okbtn" data-setst="verified" data-id="' + esc(x.id) + '">' + t('verify') + '</button>' : '') +
            (st !== 'rejected' ? '<button class="btn sm warnbtn" data-setst="rejected" data-id="' + esc(x.id) + '">' + t('reject') + '</button>' : '') +
            '<button class="btn sm" data-note="' + esc(x.id) + '">📝 ' + t('note') + '</button>' +
            (wa ? '<a class="btn sm" target="_blank" rel="noopener" href="https://wa.me/' + wa + '">💬 ' + t('wa') + '</a>' : '') +
            (x.receipt ? '<button class="btn sm" data-view="' + esc(x.receipt) + '">▣ ' + t('view') + '</button>' : '') +
            '<button class="btn sm danger" data-delete="' + esc(x.id) + '">🗑 ' + t('delete') + '</button>' +
            '</div></div>' + rc + '</article>';
        }).join('') + '</section>';
    }).join('');
    updateBulkBtn();
  }

  function refresh() {
    return api({ action: 'list' }).then(function (j) {
      items = Array.isArray(j.items) ? j.items : [];
      if (typeof j.open === 'boolean') { isOpen = j.open; statusUI(); }
      draw();
    });
  }
  function unlock(c) {
    code = String(c || '').trim(); $('err').textContent = '';
    api({ action: 'list' }).then(function (j) {
      if (!j.ok) throw Error();
      try { sessionStorage.setItem('cei_st', code); } catch (e) {}
      items = Array.isArray(j.items) ? j.items : []; isOpen = j.open !== false;
      $('gate').hidden = true; $('app').hidden = false; statusUI(); draw();
    }).catch(function () { $('err').textContent = t('bad'); code = ''; $('code').focus(); });
  }

  document.addEventListener('click', function (e) {
    var l = e.target.closest('[data-lang]'); if (l) { setLang(l.dataset.lang); return; }
    var ch = e.target.closest('[data-st]'); if (ch) { stFilter = ch.dataset.st; draw(); return; }
    var v = e.target.closest('[data-view]'); if (v) { $('previewImg').src = v.dataset.view; $('preview').hidden = false; return; }
    var ss = e.target.closest('[data-setst]');
    if (ss) {
      api({ action: 'set_status', id: ss.dataset.id, status: ss.dataset.setst }).then(function () { toast('✅ تم تحديث الحالة'); return refresh(); }).catch(function (err) { toast(err.message); });
      return;
    }
    var nt = e.target.closest('[data-note]');
    if (nt) {
      var cur = items.filter(function (x) { return x.id === nt.dataset.note; })[0];
      var val = prompt('ملاحظة الإدارة على هذا التبرع:', (cur && cur.admin_note) || '');
      if (val === null) return;
      api({ action: 'update_note', id: nt.dataset.note, note: val }).then(function () { toast('تم حفظ الملاحظة'); return refresh(); }).catch(function (err) { toast(err.message); });
      return;
    }
    var d = e.target.closest('[data-delete]');
    if (d && confirm(t('confirm'))) {
      api({ action: 'delete', id: d.dataset.delete }).then(function () { delete sel[d.dataset.delete]; toast(t('deleted')); return refresh(); }).catch(function (err) { toast(err.message); });
    }
  });
  document.addEventListener('change', function (e) {
    if (e.target.classList && e.target.classList.contains('dsel')) {
      sel[e.target.dataset.id] = e.target.checked; updateBulkBtn();
    }
  });
  $('q').addEventListener('input', function () { q = this.value; draw(); });
  $('fCamp').addEventListener('change', function () { campFilter = this.value; draw(); });
  $('preview').addEventListener('click', function () { $('preview').hidden = true; });
  $('loginForm').addEventListener('submit', function (e) { e.preventDefault(); unlock($('code').value); });
  $('refresh').addEventListener('click', function () { refresh().then(function () { toast(t('refresh').replace('↻ ', '')); }); });
  $('switch').addEventListener('click', function () {
    api({ action: 'toggle', open: isOpen ? '0' : '1' }).then(function (j) { isOpen = !!j.open; statusUI(); toast(isOpen ? t('open') : t('closed')); }).catch(function (e) { toast(e.message); });
  });
  $('btnBulk').addEventListener('click', function () {
    var ids = Object.keys(sel).filter(function (k) { return sel[k]; });
    if (!ids.length || !confirm('حذف ' + ids.length + ' تبرعات نهائياً؟')) return;
    api({ action: 'bulk_delete', ids: ids.join(',') }).then(function () { sel = {}; toast(t('deleted')); return refresh(); }).catch(function (e) { toast(e.message); });
  });
  $('btnCsv').addEventListener('click', function () {
    var f = document.createElement('form'); f.method = 'POST'; f.action = '/feedback/donate.php';
    [['code', code], ['action', 'export_csv']].forEach(function (kv) {
      var i = document.createElement('input'); i.type = 'hidden'; i.name = kv[0]; i.value = kv[1]; f.appendChild(i);
    });
    document.body.appendChild(f); f.submit(); setTimeout(function () { f.remove(); }, 500);
  });
  $('btnAdd').addEventListener('click', function () { $('addModal').hidden = false; });
  $('mCancel').addEventListener('click', function () { $('addModal').hidden = true; });
  $('addForm').addEventListener('submit', function (e) {
    e.preventDefault();
    api({
      action: 'add_manual', name: $('mName').value.trim(), phone: $('mPhone').value.trim(),
      amount: $('mAmount').value.trim(), campaign: $('mCamp').value.trim(), bank: $('mBank').value.trim(), note: $('mNote').value.trim(), status: 'verified'
    }).then(function () {
      $('addModal').hidden = true; $('addForm').reset(); toast('✅ تم تسجيل التبرع'); return refresh();
    }).catch(function (err) { toast(err.message); });
  });

  setLang('ar');
  try { var saved = sessionStorage.getItem('cei_st'); if (saved) unlock(saved); } catch (e) {}
})();
