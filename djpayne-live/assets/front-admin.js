/* DJ Payne Live — front-end admin (/dj-admin/) */
(function () {
  'use strict';
  var B = window.DJP_FA, app = document.getElementById('fa-app');
  var S = null; // state from the server
  var dirty = { form: false, faq: false, site: false, sec: false, seo: false, msg: false };
  var view = { tab: 'bookings', q: '', kind: '', cat: '', bf: 'upcoming', bq: '', cq: '' };
  var KINDS = { package: 'Package', service: 'Service', addon: 'Add-on' };

  /* ---------- helpers ---------- */
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function money(n) { n = +n || 0; var s = Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); return (n < 0 ? '-' : '') + (S ? S.currency : '$') + s.replace(/\.00$/, ''); }
  function num(n) { return String(Math.round((+n || 0) * 100) / 100); }
  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); }
  function api(path, method, body, isForm) {
    var opt = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': B.nonce } };
    if (body && !isForm) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
    if (isForm) opt.body = body;
    return fetch(B.rest + path, opt).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok) { var e = new Error((j && j.message) || ('Something went wrong (' + r.status + ')')); e.status = r.status; e.code = j && j.code; e.data = j && j.data; throw e; }
        return j;
      });
    });
  }
  function toast(msg, bad) {
    var t = document.createElement('div'); t.className = 'fa-toast' + (bad ? ' bad' : ''); t.textContent = msg;
    $('.fa-toasts').appendChild(t); setTimeout(function () { t.classList.add('out'); }, 2600); setTimeout(function () { t.remove(); }, 3100);
  }
  function fail(e) { toast(e.message || 'Could not save — please try again.', true); if (e.status === 401 || e.status === 403) setTimeout(function () { location.reload(); }, 1500); }
  function freshView() { var o = $('#fa-view'), v = document.createElement('div'); v.id = 'fa-view'; o.replaceWith(v); return v; }
  function catLabel(it) { return it.parent ? it.parent + ' › ' + it.cat : (it.cat || ''); }
  function priceLabel(it) {
    if (it.kind === 'package') return money(it.price) + ' · ' + num(it.included_hours) + ' hrs';
    if (it.unit === 'hour') return money(it.price) + ' / hr' + (it.min_hours ? ' · min ' + num(it.min_hours) : '');
    return money(it.price) + (it.price_note ? ' ' + it.price_note : '');
  }
  function catOptions(sel, none) {
    return '<option value="0">' + (none || 'No category') + '</option>' + S.categories.map(function (c) {
      return '<option value="' + c.id + '"' + (+sel === c.id ? ' selected' : '') + '>' + (c.depth ? '\u00a0\u00a0\u00a0↳ ' : '') + esc(c.name) + '</option>';
    }).join('');
  }
  function sw(name, on, label, hint) {
    return '<label class="fa-sw"><input type="checkbox" name="' + name + '"' + (on ? ' checked' : '') + '><i></i><span><b>' + esc(label) + '</b>' + (hint ? '<small>' + esc(hint) + '</small>' : '') + '</span></label>';
  }

  /* ---------- tabs ---------- */
  function setTab(t) {
    var ok = B.owner ? /^(bookings|customers|products|categories|form|faq|team|settings|security|seo|messages|speed)$/ : /^(bookings|customers)$/;
    if (!ok.test(t)) t = 'bookings';
    if (t !== view.tab && (dirty.site || dirty.sec || dirty.seo || dirty.msg)) { if (!confirm('You have unsaved changes. Leave without saving?')) { history.replaceState(null, '', '#' + view.tab); return; } dirty.site = dirty.sec = dirty.seo = dirty.msg = false; }
    view.tab = t;
    $$('.fa-tabs a').forEach(function (a) { a.classList.toggle('on', a.dataset.tab === t); });
    render();
  }
  window.addEventListener('hashchange', function () { setTab(location.hash.slice(1)); });
  app.addEventListener('click', function (e) {
    if (e.target.closest('[data-act=newinv]')) openInvoice(null);
    if (e.target.closest('[data-act=gobank]')) { e.preventDefault(); view.openBank = true; if (view.tab === 'settings') renderSettings(); else location.hash = '#settings'; return; }
    if (e.target.closest('[data-act=seercpt]')) { view.bf = 'receipts'; if (view.tab === 'bookings') { var fv = $('#fa-view'); if (BK && fv) drawBookings(fv, BK); } else location.hash = '#bookings'; }
  });
  window.addEventListener('beforeunload', function (e) { if (dirty.form || dirty.faq || dirty.site || dirty.sec || dirty.seo || dirty.msg) { e.preventDefault(); e.returnValue = ''; } });
  /* ---------- menu position (left side or top) ---------- */
  function setMenu(m, quiet) {
    m = m === 'top' ? 'top' : 'left'; B.menu = m;
    document.body.classList.toggle('fa-menu-left', m === 'left'); document.body.classList.toggle('fa-menu-top', m === 'top');
    var b = $('.fa-menu-sw'); if (b) b.textContent = m === 'top' ? '⇤ Menu on the left' : '⇡ Menu on top';
    $$('[name=fa-menupos]').forEach(function (x) { x.checked = x.value === m; });
    api('prefs', 'POST', { menu: m }).then(function () { if (!quiet) toast(m === 'top' ? 'Menu moved to the top' : 'Menu moved to the left'); }).catch(fail);
  }
  document.addEventListener('click', function (e) { if (e.target.closest('[data-act=menupos]')) setMenu(B.menu === 'top' ? 'left' : 'top'); });

  function render() {
    if (!S) return;
    var stats = '<div class="fa-stats"><div><small>Confirmed upcoming</small><b>' + S.stats.upcoming + '</b></div><div><small>Awaiting payment</small><b>' + S.stats.waiting + '</b></div><div><small>Outstanding</small><b>' + money(S.stats.owed) + '</b></div>' +
      (B.owner ? '<button type="button" class="fa-stat-link" data-act="newinv">+ New invoice</button>' : '') + '</div>';
    var warn = S.payReady || !B.owner ? '' : '<div class="fa-warn">Card payments are not switched on yet. <a href="' + esc(B.links.payments) + '">Turn on a payment method in WooCommerce →</a></div>';
    if (B.owner && !((S.bank || {}).accounts || []).length) warn += '<div class="fa-warn fa-nobank">🏦 <b>No bank transfer details yet</b> — your invoices and PDF downloads don\'t show how to pay by bank transfer. <a href="#settings" data-act="gobank">Add your bank accounts →</a></div>';
    var rn = S.stats.receipts || 0;
    var rw = rn ? '<div class="fa-warn fa-rcpt-warn"><span>🧾 <b>' + rn + ' payment receipt' + (rn > 1 ? 's' : '') + '</b> from customers to check.</span><button type="button" class="fa-btn sm red" data-act="seercpt">Review</button></div>' : '';
    app.innerHTML = stats + warn + rw + '<div id="fa-view"></div>';
    ({ bookings: renderBookings, customers: renderCustomers, team: renderTeam, products: renderProducts, categories: renderCategories, form: renderForm, faq: renderFaq, settings: renderSettings, security: renderSecurity, seo: renderSeo, messages: renderMessages, speed: renderSpeed })[view.tab]();
  }

  /* =================== shared bits =================== */
  var STATUS = { unpaid: 'Awaiting payment', deposit: 'Deposit paid', paid: 'Paid in full', cancelled: 'Cancelled' };
  function pill(st, label) { return '<span class="fa-pill p-' + esc(st) + '">' + esc(label || STATUS[st] || st) + '</span>'; }
  function fdate(d) { if (!d) return 'No date'; var x = new Date(d + 'T12:00:00'); return x.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }); }
  function ftime(t) { if (!t) return ''; var p = t.split(':'), h = +p[0], ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12; return h + ':' + p[1] + ' ' + ap; }
  function nextDay(d) { if (!d) return ''; var x = new Date(d + 'T12:00:00'); x.setDate(x.getDate() + 1); return x.getFullYear() + '-' + String(x.getMonth() + 1).padStart(2, '0') + '-' + String(x.getDate()).padStart(2, '0'); }
  function endDateOf(e) { if (e.end_date) return e.end_date; if (!e.date) return ''; return e.start && e.end && e.end <= e.start ? nextDay(e.date) : e.date; }
  function fwhen(e) {
    var ed = endDateOf(e), s = fdate(e.date) + (e.start ? ' · ' + ftime(e.start) + (e.end ? ' – ' + ftime(e.end) : '') : '');
    if (e.date && ed && ed !== e.date) { var x = new Date(ed + 'T12:00:00'); s += ' (ends ' + x.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' }) + ')'; }
    return s;
  }
  function fts(t) { return t ? new Date(t * 1000).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) : ''; }
  function sheet(title, body, foot) {
    var m = document.createElement('div'); m.className = 'fa-modal';
    m.innerHTML = '<div class="fa-sheet" role="dialog" aria-modal="true"><div class="fa-sheet-hd"><h2>' + title + '</h2><button type="button" class="fa-x" data-act="close" aria-label="Close">×</button></div><div class="fa-sheet-bd">' + body + '</div>' + (foot ? '<div class="fa-sheet-ft">' + foot + '</div>' : '') + '</div>';
    document.body.appendChild(m); document.body.classList.add('fa-noscroll');
    m.close = function () { m.remove(); document.body.classList.remove('fa-noscroll'); document.removeEventListener('keydown', esck); };
    function esck(e) { if (e.key === 'Escape') m.close(); }
    document.addEventListener('keydown', esck);
    m.addEventListener('click', function (e) { if (e.target === m || e.target.closest('[data-act=close]')) m.close(); });
    // Never let the dark background scroll the window out of view (only the window's own body scrolls).
    m.addEventListener('scroll', function () { if (m.scrollTop && getComputedStyle(m).overflowY !== 'auto') m.scrollTop = 0; });
    return m;
  }
  function copy(text) { (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { toast('Link copied'); }).catch(function () { prompt('Copy this link:', text); }); }

  /* =================== INVOICE EDITOR (create / edit) =================== */
  function rcptWarn(n) { var w = $('.fa-rcpt-warn'); if (!w) return; if (!n) { w.remove(); return; } w.querySelector('b').textContent = n + ' payment receipt' + (n > 1 ? 's' : ''); }
  function refreshStats() {
    api('state').then(function (r) { S.stats = r.stats; var st = $('.fa-stats'); if (st) { var bs = st.querySelectorAll('b'); bs[0].textContent = r.stats.upcoming; bs[1].textContent = r.stats.waiting; bs[2].textContent = money(r.stats.owed); } rcptWarn(r.stats.receipts || 0); }).catch(function () {});
  }
  function openInvoice(b) {
    var st = S.settings || {}, e = b ? b.event : { city: 'Nassau', start: '19:00', end: '23:00' }, c = b ? b.client : {}, o = b ? (b.opts || {}) : {};
    var picked = {}; (b ? b.items || [] : []).forEach(function (it) { picked[it.id] = it; });
    var items = S.items.filter(function (it) { return it.active || picked[it.id]; });
    var dep = o.deposit_pct != null ? o.deposit_pct : (+st.deposit_on ? st.deposit_pct : 100);
    var taxOn = o.tax != null ? !!o.tax : !!+st.tax_on;
    var fld = function (name, label, val, type, attr, cls) { return '<label class="fa-iv-f' + (cls ? ' ' + cls : '') + '"><span class="fa-lbl">' + label + '</span><input class="fa-in" name="' + name + '" type="' + (type || 'text') + '" value="' + esc(val == null ? '' : val) + '" ' + (attr || '') + '></label>'; };
    var types = (S.eventTypes || []).slice(); if (e.type && types.indexOf(e.type) < 0) types.unshift(e.type);
    var groups = [['package', 'Packages'], ['service', 'Services'], ['addon', 'Add-ons']].map(function (g) {
      var list = items.filter(function (it) { return it.kind === g[0]; }); if (!list.length) return '';
      return '<div class="fa-iv-grp"><h4>' + g[1] + (g[0] === 'package' ? ' <small>one per invoice</small>' : '') + '</h4>' + list.map(function (it) {
        var p = picked[it.id], on = !!p, hourly = it.kind === 'package' || it.unit === 'hour';
        var minH = it.kind === 'package' ? Math.max(1, +it.included_hours) : Math.max(1, +it.min_hours || 1);
        var ctl = hourly ? '<label class="fa-iv-n"><span>Hours</span><input class="fa-in" type="number" inputmode="numeric" min="' + minH + '" max="24" step="1" data-h="' + it.id + '" value="' + esc(p && p.hours ? p.hours : '') + '" placeholder="Auto"></label>'
          : (+it.max_qty > 1 ? '<label class="fa-iv-n"><span>Qty</span><input class="fa-in" type="number" inputmode="numeric" min="1" max="' + (+it.max_qty) + '" step="1" data-q="' + it.id + '" value="' + (p ? p.qty : 1) + '"></label>' : '');
        var pv = p && p.price != null ? p.price : '', xv = p && p.xrate != null ? p.xrate : '';
        var pr = B.owner ? '<div class="fa-iv-pr"><label class="fa-iv-n"><span>' + (it.kind === 'package' ? 'Price' : (it.unit === 'hour' ? 'Rate / hr' : 'Price each')) + '</span><span class="fa-iv-money"><i>' + esc(S.currency || '$') + '</i><input class="fa-in" type="number" inputmode="decimal" min="0" step="0.01" data-p="' + it.id + '" value="' + esc(pv) + '" placeholder="' + esc(num(it.price)) + '" aria-label="Price for ' + esc(it.title) + '"></span></label>' +
          (it.kind === 'package' && +it.extra_hour > 0 ? '<label class="fa-iv-n"><span>Extra hr</span><span class="fa-iv-money"><i>' + esc(S.currency || '$') + '</i><input class="fa-in" type="number" inputmode="decimal" min="0" step="0.01" data-x="' + it.id + '" value="' + esc(xv) + '" placeholder="' + esc(num(it.extra_hour)) + '" aria-label="Extra hour rate for ' + esc(it.title) + '"></span></label>' : '') +
          '<button type="button" class="fa-iv-reset" data-preset="' + it.id + '"' + (pv === '' && xv === '' ? ' hidden' : '') + '>Use list price</button></div>' : '';
        return '<div class="fa-iv-it' + (on ? ' on' : '') + (pv !== '' || xv !== '' ? ' priced' : '') + '"><label class="fa-iv-ck"><input type="checkbox" data-it="' + it.id + '" data-kind="' + it.kind + '"' + (on ? ' checked' : '') + '><i></i><span><b>' + esc(it.title) + (it.active ? '' : ' (hidden)') + '</b><small>' + esc(priceLabel(it)) + '</small></span></label>' + ctl + pr + '</div>';
      }).join('') + '</div>';
    }).join('');
    var clRow = function (cl) { cl = cl || {}; return '<div class="fa-iv-cl"><input class="fa-in" data-cl="label" placeholder="e.g. Travel to Paradise Island" value="' + esc(cl.label || '') + '" aria-label="Description"><input class="fa-in" data-cl="qty" type="number" inputmode="decimal" min="0.5" step="0.5" value="' + esc(cl.qty || 1) + '" aria-label="Qty"><input class="fa-in" data-cl="price" type="number" inputmode="decimal" step="0.01" placeholder="Price" value="' + esc(cl.price != null ? cl.price : '') + '" aria-label="Price"><button type="button" class="fa-x" data-act="rmcl" aria-label="Remove line">×</button></div>'; };
    var cust = (o.custom || []);
    var ISS = S.issuers || [], curIss = b && b.issuer ? b.issuer : null;
    var fromCard = !B.owner ? '' : '<div class="fa-card fa-iv-from"><h3>Invoice from</h3>' + (b
        ? '<p class="fa-iv-fromv">' + (curIss ? '<b>' + esc(curIss.name) + '</b> <span class="fa-tag oth">For others</span><small class="fa-hint">Only their details are on this invoice.</small>' : '<b>' + esc((S.settings || {}).business_name || 'You') + '</b> <small class="fa-hint">(you)</small>') + '</p>'
        : '<div class="fa-iv-fromrow"><select class="fa-in" name="issuer"><option value="">' + esc((S.settings || {}).business_name || 'Me') + ' (me)</option>' + ISS.map(function (p) { return '<option value="' + esc(p.id) + '">' + esc(p.name) + '</option>'; }).join('') + '</select><button type="button" class="fa-btn sm ghost" data-act="manageiss">' + (ISS.length ? 'Manage profiles' : '+ Add someone to invoice for') + '</button></div>' +
          '<p class="fa-hint fa-iv-fromhint">Choose someone else to send this invoice <b>from them</b> — their name, logo, contact details and bank accounts, with nothing of yours. Only admins can do this.</p>') + '</div>';
    var body = '<div class="fa-iv">' +
      '<div class="fa-iv-main">' + fromCard +
        '<div class="fa-card"><h3>Client</h3>' +
          (b ? '' : '<label class="fa-iv-f fa-iv-find"><span class="fa-lbl">Existing customer? Start typing a name or email</span><input class="fa-in" data-f="find" list="fa-iv-people" placeholder="Search customers…" autocomplete="off"><datalist id="fa-iv-people"></datalist></label>') +
          '<div class="fa-iv-g2">' + fld('first', 'First name *', c.first, 'text', 'autocomplete="off"') + fld('last', 'Last name', c.last) + fld('email', 'Email *', c.email, 'email', 'autocomplete="off"') + fld('phone', 'Phone', c.phone, 'tel') + '</div></div>' +
        '<div class="fa-card"><h3>Event</h3><div class="fa-iv-g2">' +
          fld('name', 'Event name <small>(optional — shown as a heading at the top of the invoice)</small>', e.name || '', 'text', 'maxlength="120" placeholder="e.g. Smith & Jones Wedding Reception"', 'w2') +
          '<label class="fa-iv-f"><span class="fa-lbl">Event type</span><select class="fa-in" name="type">' + types.map(function (t) { return '<option' + (t === e.type ? ' selected' : '') + '>' + esc(t) + '</option>'; }).join('') + '</select></label>' + fld('guests', 'Guests', e.guests, 'number', 'min="0" inputmode="numeric"') +
          fld('date', 'Start date', e.date, 'date') + fld('start', 'Start time', e.start, 'time', 'step="900"') +
          fld('end_date', 'End date', e.end_date || '', 'date', 'data-auto="' + (e.end_date && e.end_date !== e.date && !(e.end && e.start && e.end <= e.start && e.end_date === nextDay(e.date)) ? '0' : '1') + '"') + fld('end', 'End time', e.end, 'time', 'step="900"') +
          '<p class="fa-hint fa-iv-span w2" aria-live="polite"></p>' +
          fld('venue', 'Venue', e.venue) + fld('address', 'Address', e.address) + fld('city', 'City / Island', e.city) +
          '<label class="fa-iv-f w2"><span class="fa-lbl">Notes (shown on the invoice)</span><textarea class="fa-in" name="notes" rows="2">' + esc(e.notes || '') + '</textarea></label></div></div>' +
        '<div class="fa-card"><h3>Items</h3><p class="fa-hint">Hours left on <b>Auto</b> follow the event\'s start and end time.' + (B.owner ? ' Tick an item, then type in the <b>Price</b> box to charge a different price on this invoice only — leave it blank to use your price list.' : '') + '</p>' + (groups || '<p class="fa-hint">No products yet — add some in the Products tab.</p>') +
          '<div class="fa-iv-grp"><h4>Custom lines <small>anything else — travel, extra setup…</small></h4><div class="fa-iv-cls">' + (cust.length ? cust : [{}]).map(clRow).join('') + '</div><button type="button" class="fa-btn sm ghost" data-act="addcl">+ Add a line</button></div></div>' +
        (B.owner ? '<div class="fa-card fa-iv-bank"><h3>Bank transfer details <small class="fa-hint">on this invoice</small></h3><div class="fa-iv-bankbody"></div></div>' : '') +
      '</div>' +
      '<div class="fa-iv-side"><div class="fa-card fa-iv-sum"><h3>Total</h3><div class="fa-iv-live"><p class="fa-hint">Pick a package, service or add-on — the total updates as you go.</p></div>' +
        '<div class="fa-iv-opts">' +
          (+st.newclient_on ? sw('newclient', !!o.newclient, 'New client discount', num(st.newclient_pct) + '% off') : '') +
          sw('tax', taxOn, 'Add ' + (st.tax_label || 'tax'), num(st.tax_pct) + '%') +
          '<div class="fa-iv-g2">' + fld('discount_amount', 'Extra discount', o.discount_amount || '', 'number', 'min="0" step="0.01" inputmode="decimal" placeholder="0"') + fld('discount_label', 'Discount name', o.discount_label || 'Discount') + '</div>' +
          fld('deposit_pct', 'Deposit % <small>(100 = pay in full)</small>', dep, 'number', 'min="1" max="100" step="1" inputmode="numeric"') +
        '</div></div></div>' +
    '</div>';
    var foot = b ? '<button type="button" class="fa-btn red" data-save="view">Save changes</button><button type="button" class="fa-btn ghost" data-save="email">Save &amp; email to client</button><span style="flex:1"></span><button type="button" class="fa-btn ghost" data-act="close">Cancel</button>'
      : (S.payReady ? '<button type="button" class="fa-btn red" data-save="pay">Create &amp; take card payment</button>' : '') +
        '<button type="button" class="fa-btn' + (S.payReady ? ' ghost' : ' red') + '" data-save="email">Create &amp; email to client</button><button type="button" class="fa-btn ghost" data-save="view">Create only</button>';
    var m = sheet(b ? 'Edit invoice ' + esc(b.number) : 'New invoice', body, foot);
    m.querySelector('.fa-sheet').classList.add('fa-wide');
    /* ---- banks on this invoice ---- */
    var bov = b && b.bank ? b.bank : { hide: [], extra: [] };
    function bankBase() { var sel = m.querySelector('[name=issuer]'), id = sel ? sel.value : (curIss ? curIss.id : ''); if (id) { var p = ISS.filter(function (x) { return x.id === id; })[0]; return { list: (p && p.accounts) || [], warn: p ? p.warn || '' : '', who: p ? p.name : '' }; } return { list: (S.bank || {}).accounts || [], warn: (S.bank || {}).warn == null ? 'ABSOLUTELY NO CHEQUES' : S.bank.warn, who: '' }; }
    var BF = S.bankFields || {};
    function xRow(a) { a = a || {}; return '<div class="fa-iv-xb" data-xb><div class="fa-iv-xb-hd"><b>Other bank</b><button type="button" class="fa-btn sm danger" data-act="rmxb">Remove</button></div><div class="fa-w-grid">' + Object.keys(BF).map(function (k) { return '<label class="fa-w-f"><span class="fa-lbl">' + esc(BF[k]) + (k === 'bank' || k === 'number' ? ' *' : '') + '</span><input class="fa-in" data-xk="' + k + '" value="' + esc(a[k] || '') + '"></label>'; }).join('') + '</div></div>'; }
    function drawBank() {
      var box = m.querySelector('.fa-iv-bankbody'); if (!box) return; box.dataset.drawn = 1;
      var bb = bankBase(), hide = (bov.hide || []).map(String);
      box.innerHTML = (bb.list.length ? '<p class="fa-hint">Tick the banks to show on this invoice' + (bb.who ? ' (from ' + esc(bb.who) + '\'s profile)' : '') + '.</p><div class="fa-iv-banks">' + bb.list.map(function (a) { return '<label class="fa-iv-bk"><input type="checkbox" data-bkn="' + esc(a.number) + '"' + (hide.indexOf(String(a.number)) > -1 ? '' : ' checked') + '><i></i><span><b>' + esc(a.bank) + (a.branch ? ' · ' + esc(a.branch) : '') + '</b><small>' + esc(a.holder) + ' · #' + esc(a.number) + (a.type ? ' (' + esc(a.type) + ')' : '') + '</small></span></label>'; }).join('') + '</div>'
          : '<p class="fa-warn" style="margin:0 0 10px">' + (bb.who ? esc(bb.who) + ' has no bank accounts saved.' : 'You have no bank accounts saved yet.') + ' Add one below for this invoice, or save yours in Settings.</p>') +
        '<div class="fa-iv-xbs">' + (bov.extra || []).map(xRow).join('') + '</div>' +
        '<button type="button" class="fa-btn sm" data-act="addxb">+ Add another bank</button>' +
        '<label class="fa-sw fa-iv-xsave"' + ((bov.extra || []).length ? '' : ' hidden') + '><input type="checkbox" data-xsave><i></i><span><b>Save the new bank' + ((bov.extra || []).length > 1 ? 's' : '') + ' for future invoices</b><small>' + (bb.who ? 'Adds it to ' + esc(bb.who) + '\'s profile.' : 'Adds it to Settings → Bank transfer details.') + '</small></span></label>' +
        (bb.warn ? '<p class="fa-iv-redwarn">' + esc(bb.warn) + '</p><p class="fa-hint" style="margin:4px 0 0">Shown in bold red under the bank details. Change it in Settings.</p>' : '');
    }
    function bankData() {
      var box = m.querySelector('.fa-iv-bankbody'); if (!box) return null;
      var hide = $$('[data-bkn]', box).filter(function (x) { return !x.checked; }).map(function (x) { return x.dataset.bkn; });
      var extra = $$('[data-xb]', box).map(function (r) { var o = {}; $$('[data-xk]', r).forEach(function (i) { o[i.dataset.xk] = i.value.trim(); }); return o; }).filter(function (o) { return o.bank || o.number; });
      var sv = box.querySelector('[data-xsave]');
      return { hide: hide, extra: extra, save: sv && sv.checked ? 1 : 0 };
    }
    function snapBank() { var bx = m.querySelector('.fa-iv-bankbody'); if (!bx || !bx.dataset.drawn) return; var d = bankData(); if (d) bov = { hide: d.hide, extra: d.extra }; }
    function issMode() {
      snapBank(); setTimeout(drawBank, 0);
      var sel = m.querySelector('[name=issuer]'), id = sel ? sel.value : (curIss ? curIss.id : ''), p = ISS.filter(function (x) { return x.id === id; })[0];
      var other = !!id;
      m.classList.toggle('fa-iv-other', other);
      var payBtn = m.querySelector('[data-save=pay]'); if (payBtn) { payBtn.hidden = other && !(p && +p.card); payBtn.style.display = payBtn.hidden ? "none" : ""; var eb = m.querySelector("[data-save=email]"); if (eb) eb.classList.toggle("red", payBtn.hidden); if (eb) eb.classList.toggle("ghost", !payBtn.hidden); }
      var tsel = m.querySelector('[name=type]');
      if (tsel) {
        var none = tsel.querySelector('option[value=""]');
        if (other && !none) { none = document.createElement('option'); none.value = ''; none.textContent = '— No event type —'; tsel.insertBefore(none, tsel.firstChild); if (!b) tsel.value = ''; }
        if (!other && none && !b) { none.remove(); }
      }
      if (sel && !b) {
        var st0 = m.querySelector('[name=start]'), en0 = m.querySelector('[name=end]');
        if (other) { if (st0.value === '19:00' && en0.value === '23:00') { st0.value = ''; en0.value = ''; } $$('[data-it]', m).forEach(function (cb) { if (cb.checked) { cb.checked = false; cb.closest('.fa-iv-it').classList.remove('on'); } }); var nc = m.querySelector('[name=newclient]'); if (nc) nc.checked = false; }
        else if (!st0.value && !en0.value) { st0.value = '19:00'; en0.value = '23:00'; }
        var ec = m.querySelector('.fa-iv-main > .fa-card:nth-child(3) h3'); if (ec) ec.textContent = other ? 'Event / job (optional)' : 'Event';
      }
      var hint = m.querySelector('.fa-iv-fromhint'); if (hint) hint.innerHTML = other ? 'This invoice comes <b>from ' + esc(p ? p.name : '') + '</b>: their name, logo, contact details' + (p && p.accounts && p.accounts.length ? ' and bank accounts' : '') + ' — nothing of yours. It won\'t show on your calendar or to your DJs, and the customer isn\'t added to your accounts.' + (p && !(p.accounts || []).length ? ' <b>Tip:</b> add their bank details in the profile so the customer knows how to pay.' : '') : 'Choose someone else to send this invoice <b>from them</b> — their name, logo, contact details and bank accounts, with nothing of yours. Only admins can do this.';
    }
    issMode();
    var changed = false, close0 = m.close;
    m.close = function (force) { if (force !== true && changed && !confirm('Close without saving this invoice?')) return; close0(); };
    var q = function (n) { var el = m.querySelector('[name="' + n + '"]'); return el ? (el.type === 'checkbox' ? el.checked : el.value.trim()) : ''; };
    function collect() {
      var its = [];
      $$('[data-it]', m).forEach(function (cb) {
        if (!cb.checked) return;
        var id = +cb.dataset.it, h = m.querySelector('[data-h="' + id + '"]'), qn = m.querySelector('[data-q="' + id + '"]');
        var row = { id: id, qty: qn ? (+qn.value || 1) : 1 }; if (h && h.value !== '') row.hours = +h.value;
        var pe = m.querySelector('[data-p="' + id + '"]'), xe = m.querySelector('[data-x="' + id + '"]');
        if (pe && pe.value !== '') row.price = +pe.value; if (xe && xe.value !== '') row.xrate = +xe.value;
        its.push(row);
      });
      var isel = m.querySelector('[name=issuer]');
      var cl = $$('.fa-iv-cl', m).map(function (r) { return { label: r.querySelector('[data-cl=label]').value.trim(), qty: +r.querySelector('[data-cl=qty]').value || 1, price: r.querySelector('[data-cl=price]').value }; }).filter(function (x) { return x.label && +x.price; });
      return {
        client: { first: q('first'), last: q('last'), email: q('email'), phone: q('phone') },
        event: { name: q('name'), type: q('type'), date: q('date'), start: q('start'), end: q('end'), end_date: q('end_date'), guests: q('guests'), venue: q('venue'), address: q('address'), city: q('city'), notes: q('notes') },
        issuer: isel ? isel.value : '', bank: bankData(),
        items: its, opts: { newclient: q('newclient'), tax: q('tax'), discount_amount: q('discount_amount'), discount_label: q('discount_label'), deposit_pct: q('deposit_pct') || 100, custom: cl }
      };
    }
    var live = m.querySelector('.fa-iv-live'), timer = null, seq = 0;
    function drawQ(qt) {
      if (!qt.lines.length) { live.innerHTML = '<p class="fa-hint">Pick a package, service or add-on — the total updates as you go.</p>'; return; }
      live.innerHTML = qt.lines.map(function (l) { return '<div class="fa-li"><span><b>' + esc(l.label) + '</b>' + (l.desc ? '<small>' + esc(l.desc) + '</small>' : '') + '</span><span>' + money(l.total) + '</span></div>'; }).join('') +
        (qt.discounts.length || qt.tax ? '<div class="fa-li"><span>Subtotal</span><span>' + money(qt.subtotal) + '</span></div>' : '') +
        qt.discounts.map(function (d) { return '<div class="fa-li ok"><span>' + esc(d.label) + '</span><span>-' + money(d.amount) + '</span></div>'; }).join('') +
        (qt.tax > 0 ? '<div class="fa-li"><span>' + esc(qt.tax_label) + '</span><span>' + money(qt.tax) + '</span></div>' : '') +
        '<div class="fa-li tot"><span>Total</span><span>' + money(qt.total) + '</span></div>' +
        (qt.deposit < qt.total ? '<div class="fa-li due"><span>Deposit to secure the date (' + num(qt.deposit_pct) + '%)</span><span>' + money(qt.deposit) + '</span></div>' : '');
    }
    function preview() { clearTimeout(timer); timer = setTimeout(function () { var n = ++seq; api('invoice/preview', 'POST', collect()).then(function (r) { if (n === seq) drawQ(r.quote); }).catch(function () {}); }, 250); }
    function syncEnd(fromUser) {
      var dt = m.querySelector('[name=date]'), ed = m.querySelector('[name=end_date]'), st = m.querySelector('[name=start]'), en = m.querySelector('[name=end]'), hint = m.querySelector('.fa-iv-span');
      if (!dt || !ed) return;
      ed.min = dt.value || '';
      if (ed.dataset.auto === '1' && dt.value) ed.value = st.value && en.value && en.value <= st.value ? nextDay(dt.value) : dt.value;
      if (!dt.value) { hint.textContent = ''; return; }
      if (ed.value && st.value && en.value) {
        var mins = (new Date(ed.value + 'T' + en.value + ':00') - new Date(dt.value + 'T' + st.value + ':00')) / 60000;
        if (mins <= 0) { hint.innerHTML = '<span class="bad">⚠ The end is before the start — check the end date and time.</span>'; return; }
        var h = Math.ceil(mins / 30) / 2, nd = ed.value !== dt.value;
        hint.innerHTML = '🕑 Runs <b>' + num(h) + ' hr' + (h === 1 ? '' : 's') + '</b>' + (nd ? ' · ends <b>' + esc(new Date(ed.value + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'long', month: 'short', day: 'numeric' })) + '</b> at ' + esc(ftime(en.value)) : '');
      } else hint.textContent = '';
    }
    syncEnd();
    m.addEventListener('input', function (ev) {
      if (ev.target.dataset.f === 'find') return;
      var nm = ev.target.name;
      if (nm === 'end_date') ev.target.dataset.auto = ev.target.value ? '0' : '1';
      if (nm === 'date' || nm === 'start' || nm === 'end' || nm === 'end_date') syncEnd();
      changed = true; preview();
    });
    m.addEventListener('change', function (ev) {
      var t = ev.target;
      if (t.dataset.f === 'find') return fillCustomer(t.value);
      if (t.name === 'issuer') { issMode(); syncEnd(); changed = true; preview(); return; }
      if (t.name === 'end_date') t.dataset.auto = t.value ? '0' : '1';
      if (t.name === 'date' || t.name === 'start' || t.name === 'end' || t.name === 'end_date') syncEnd();
      if (t.dataset.p || t.dataset.x) { var row = t.closest('.fa-iv-it'), any = $$('[data-p],[data-x]', row).some(function (x) { return x.value !== ''; }); row.classList.toggle('priced', any); row.querySelector('.fa-iv-reset').hidden = !any; var ck = row.querySelector('[data-it]'); if (any && !ck.checked) { ck.checked = true; ck.dispatchEvent(new Event('change', { bubbles: true })); return; } }
      if (t.dataset.it) {
        if (t.checked && t.dataset.kind === 'package') $$('[data-kind=package]', m).forEach(function (x) { if (x !== t) { x.checked = false; x.closest('.fa-iv-it').classList.remove('on'); } });
        t.closest('.fa-iv-it').classList.toggle('on', t.checked);
      }
      changed = true; preview();
    });
    m.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-act=manageiss]')) { m.close(); if (!document.querySelector('.fa-iv')) { view.openIss = true; if (view.tab === 'settings') renderSettings(); else location.hash = '#settings'; } return; }
      var rs = ev.target.closest('[data-preset]'); if (rs) { var rw = rs.closest('.fa-iv-it'); $$('[data-p],[data-x]', rw).forEach(function (x) { x.value = ''; }); rw.classList.remove('priced'); rs.hidden = true; changed = true; preview(); return; }
      if (ev.target.closest('[data-act=addxb]')) { snapBank(); bov.extra = (bov.extra || []).concat([{}]); drawBank(); var xs = m.querySelectorAll('[data-xb]'); var lastX = xs[xs.length - 1]; lastX.scrollIntoView({ block: 'center', behavior: 'smooth' }); lastX.querySelector('[data-xk=bank]').focus(); changed = true; return; }
      if (ev.target.closest('[data-act=rmxb]')) { ev.target.closest('[data-xb]').remove(); snapBank(); drawBank(); changed = true; return; }
      if (ev.target.closest('[data-act=addcl]')) { var w = document.createElement('div'); w.innerHTML = clRow(); var row = w.firstChild; m.querySelector('.fa-iv-cls').appendChild(row); row.querySelector('input').focus(); return; }
      var rm = ev.target.closest('[data-act=rmcl]'); if (rm) { var rows = $$('.fa-iv-cl', m); if (rows.length > 1) rm.closest('.fa-iv-cl').remove(); else $$('input', rm.closest('.fa-iv-cl')).forEach(function (i) { i.value = i.dataset.cl === 'qty' ? 1 : ''; }); changed = true; preview(); return; }
      var sv = ev.target.closest('[data-save]'); if (sv) save(sv.dataset.save);
    });
    // existing customers
    var people = [];
    if (!b) (CU ? Promise.resolve(CU) : api('customers').then(function (r) { CU = r.customers; return CU; })).then(function (list) {
      people = list; var dl = m.querySelector('#fa-iv-people'); if (dl) dl.innerHTML = list.map(function (p) { return '<option value="' + esc(p.email) + '">' + esc(p.name + (p.phone ? ' · ' + p.phone : '')) + '</option>'; }).join('');
    }).catch(function () {});
    function fillCustomer(v) {
      v = String(v || '').trim().toLowerCase(); if (!v) return;
      var p = people.filter(function (x) { return (x.email || '').toLowerCase() === v; })[0]; if (!p) return;
      var set = function (n, val) { var el = m.querySelector('[name="' + n + '"]'); if (el) el.value = val || ''; };
      set('first', p.first || (p.name || '').split(' ')[0]); set('last', p.last || (p.name || '').split(' ').slice(1).join(' ')); set('email', p.email); set('phone', p.phone);
      changed = true; toast('Filled in ' + (p.name || p.email));
    }
    function bad(n, msg) { var el = m.querySelector('[name="' + n + '"]'); toast(msg, true); if (el) { el.focus(); el.classList.add('err'); setTimeout(function () { el.classList.remove('err'); }, 2500); } }
    function save(next) {
      var d = collect(); d.next = next;
      if (d.bank && d.bank.extra.some(function (x) { return !x.bank || !x.number; })) { toast('Each extra bank needs the bank name and account number', true); var bx = m.querySelector('.fa-iv-bank'); if (bx) bx.scrollIntoView({ block: 'center' }); return; }
      if (!d.client.first) return bad('first', 'Please enter the client\'s first name');
      if (!/^\S+@\S+\.\S+$/.test(d.client.email)) return bad('email', 'Please enter the client\'s email address');
      if (!d.items.length && !d.opts.custom.length) return toast('Add at least one package, service, add-on or custom line', true);
      var btns = $$('[data-save]', m); btns.forEach(function (x) { x.disabled = true; });
      var sb = m.querySelector('[data-save="' + next + '"]'), lbl = sb.innerHTML; sb.textContent = 'Saving…';
      if (m._allowDouble) d.allow_double = 1;
      api(b ? 'invoice/' + b.id : 'invoice', 'POST', d).then(function (r) {
        toast(r.message);
        if (r.pay) { changed = false; location.href = r.pay; return; }
        m.close(true); CU = null;
        if (!b && d.issuer) view.bf = 'others';
        loadBookings(true).then(function (R) {
          var nb = R.bookings.filter(function (x) { return x.id === r.booking.id; })[0] || r.booking;
          if (view.tab === 'bookings') drawBookings($('#fa-view'), R);
          openBooking(nb); refreshStats();
        }).catch(function () { openBooking(r.booking); });
      }).catch(function (er) {
        btns.forEach(function (x) { x.disabled = false; }); sb.innerHTML = lbl;
        if (er.code === 'djp_conflict' && er.data && er.data.conflicts) return askDouble(er.data.conflicts, function () { m._allowDouble = true; save(next); });
        fail(er);
      });
    }
    function askDouble(list, yes) {
      var q = sheet('⚠️ Time conflict', '<div class="fa-dbl"><p class="fa-dbl-lead">This time <b>overlaps</b> ' + (list.length > 1 ? list.length + ' other bookings' : 'another booking') + ':</p>' +
        list.map(function (x) { return '<div class="fa-dbl-it"><b>' + esc(x.name) + '</b> · ' + esc(x.number) + (x.event_name ? '<br>' + esc(x.event_name) : '') + '<br><span>' + esc(x.when) + '</span>' + (x.venue ? '<br><small>' + esc(x.venue) + '</small>' : '') + '<em>' + esc(x.status) + '</em></div>'; }).join('') +
        '<p class="fa-hint">Customers can\'t book overlapping times online. You can still accept this one as a <b>double booking</b> — it\'s saved, shows on your calendar, gets a ⚠ Double booking tag, and you get a <b>VIP special-attention email</b>.</p></div>',
        '<button type="button" class="fa-btn ghost" data-act="close">Change the time</button><span style="flex:1"></span><button type="button" class="fa-btn red" data-act="dblyes">Accept double booking</button>');
      q.classList.add('fa-dblmodal');
      q.querySelector('[data-act=dblyes]').addEventListener('click', function () { q.close(); yes(); });
    }
    if (b) preview(); else m.querySelector('[data-f=find]').focus();
  }

  /* =================== BOOKINGS =================== */
  var BK = null;
  function loadBookings(force) { if (BK && !force) return Promise.resolve(BK); return api('bookings').then(function (r) { BK = r; return r; }); }
  function bookingFilter(b, f, today) {
    var d = b.event.date || '';
    if (f === 'upcoming') return b.status !== 'cancelled' && d >= today;
    if (f === 'unpaid') return b.status !== 'cancelled' && b.balance > 0;
    if (f === 'paid') return b.status === 'paid';
    if (f === 'past') return b.status !== 'cancelled' && d && d < today;
    if (f === 'cancelled') return b.status === 'cancelled';
    if (f === 'requests') return b.reqOpen;
    if (f === 'receipts') return b.rcptNew > 0;
    if (f === 'others') return !!b.issuer;
    if (f === 'double') return !!(b.double && b.double.length);
    return true;
  }
  function renderBookings() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>Bookings</h1><p>Every booking and invoice. Open one to see the details, record a cash or bank payment, or cancel it.</p></div></div><div class="fa-loading">Loading bookings…</div>';
    loadBookings().then(function (R) { drawBookings(v, R); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load bookings: ' + e.message; });
  }
  function drawBookings(v, R) {
    var today = R.today, all = R.bookings;
    var F = [['upcoming', 'Upcoming'], ['requests', 'Requests'], ['receipts', '🧾 Receipts'], ['others', '📄 For others'], ['double', '⚠ Double'], ['unpaid', 'Balance due'], ['paid', 'Paid'], ['past', 'Past'], ['cancelled', 'Cancelled'], ['all', 'All']];
    if (!all.some(function (b) { return b.issuer; })) F = F.filter(function (x) { return x[0] !== 'others'; });
    if (!all.some(function (b) { return b.double && b.double.length; })) F = F.filter(function (x) { return x[0] !== 'double'; });
    var chips = F.map(function (x) { return '<button type="button" class="fa-chip' + (view.bf === x[0] ? ' on' : '') + '" data-bf="' + x[0] + '">' + x[1] + ' <em>' + all.filter(function (b) { return bookingFilter(b, x[0], today); }).length + '</em></button>'; }).join('');
    var q = view.bq.toLowerCase();
    var list = all.filter(function (b) {
      if (!bookingFilter(b, view.bf, today)) return false;
      if (q && (b.number + ' ' + b.client.first + ' ' + b.client.last + ' ' + b.client.email + ' ' + b.client.phone + ' ' + (b.event.type || '') + ' ' + (b.event.venue || '')).toLowerCase().indexOf(q) < 0) return false;
      return true;
    });
    if (view.bf === 'past' || view.bf === 'all' || view.bf === 'cancelled') list = list.slice().reverse();
    var rows = list.map(function (b) {
      var e = b.event;
      return '<div class="fa-row fa-bk" data-id="' + b.id + '"><div class="fa-cal">' + (e.date ? '<b>' + new Date(e.date + 'T12:00:00').getDate() + '</b><span>' + new Date(e.date + 'T12:00:00').toLocaleDateString(undefined, { month: 'short' }) + '</span>' : '<b>—</b>') + '</div>' +
        '<button type="button" class="fa-row-main" data-act="open"><b>' + esc(b.client.first + ' ' + b.client.last) + ' ' + pill(b.status, b.status_label) + (b.user ? '' : ' <span class="fa-tag" title="Booked without an account">Guest</span>') + (b.reqOpen ? ' <span class="fa-tag req">Request</span>' : '') + (b.rcptNew ? ' <span class="fa-tag rc">🧾 Receipt to check</span>' : '') + (b.double && b.double.length ? ' <span class="fa-tag dbl" title="Time overlaps ' + esc(b.double.map(function (x) { return x.number; }).join(', ')) + '">⚠ Double booking</span>' : '') + (b.issuer ? ' <span class="fa-tag oth" title="Invoice sent from ' + esc(b.issuer.name) + '">From ' + esc(b.issuer.name) + '</span>' : '') + (b.songs && (b.songs.must || b.songs.moments) ? ' <span class="fa-tag">♫ Songs</span>' : '') + '</b>' +
        '<span class="fa-meta">' + (e.name ? '<span class="fa-evname">' + esc(e.name) + '</span>' : '') + '<span>' + esc(e.type || 'Event') + '</span><span>' + esc(fdate(e.date)) + (e.start ? ' · ' + esc(ftime(e.start)) : '') + '</span>' + (e.venue ? '<span>' + esc(e.venue) + '</span>' : '') + '<span>' + esc(b.number) + '</span></span></button>' +
        '<div class="fa-amt"><b>' + money(b.total) + '</b>' + (b.status === 'cancelled' ? '' : (b.balance > 0 ? '<small class="due">' + money(b.balance) + ' due</small>' : '<small class="ok">Paid</small>')) + '</div>' +
        (b.status !== 'cancelled' && b.balance > 0 ? '<button type="button" class="fa-btn sm red fa-paysm" data-act="pay">Pay</button>' : '') +
        '<button type="button" class="fa-btn sm" data-act="open">Open</button></div>';
    }).join('');
    v.innerHTML = v.querySelector('.fa-head').outerHTML +
      '<div class="fa-tools"><div class="fa-chips">' + chips + '</div><div class="fa-filters"><input type="search" class="fa-in" placeholder="Search name, email, invoice…" value="' + esc(view.bq) + '" data-f="bq"></div></div>' +
      '<div class="fa-list">' + (rows || '<div class="fa-empty">No bookings here.</div>') + '</div>';
    v.onclick = function (e) {
      var c = e.target.closest('[data-bf]'); if (c) { view.bf = c.dataset.bf; drawBookings(v, R); return; }
      var row = e.target.closest('.fa-bk'); if (row && e.target.closest('[data-act=open]')) openBooking(all.filter(function (b) { return b.id === +row.dataset.id; })[0]);
      if (row && e.target.closest('[data-act=pay]')) { var pb = all.filter(function (b) { return b.id === +row.dataset.id; })[0]; openPay(pb, null, function (nb) { var i = BK.bookings.findIndex(function (x) { return x.id === nb.id; }); if (i > -1) BK.bookings[i] = nb; drawBookings(v, BK); refreshStats(); CU = null; }); }
    };
    var qi = v.querySelector('[data-f=bq]'); qi.oninput = function () { view.bq = qi.value; var pos = qi.selectionStart; drawBookings(v, R); var n = v.querySelector('[data-f=bq]'); n.focus(); n.setSelectionRange(pos, pos); };
  }
  function fsize(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
  function rcptThumb(x) {
    return /^image\/(jpeg|png|webp)$/.test(x.mime) ? '<a class="fa-rc-th" href="' + esc(x.url) + '" target="_blank" rel="noopener" title="Open full size"><img src="' + esc(x.url) + '" alt="Receipt"></a>'
      : '<a class="fa-rc-th fa-rc-doc" href="' + esc(x.url) + '" target="_blank" rel="noopener"><span>' + (x.mime === 'application/pdf' ? 'PDF' : 'FILE') + '</span><small>Open ↗</small></a>';
  }
  function rcptCard(b) {
    if (!b.receipts || !b.receipts.length) return '';
    var ST = { 'new': ['To check', 'p-unpaid'], approved: ['Accepted', 'p-paid'], rejected: ['Not accepted', 'p-cancelled'] };
    var live = b.status !== 'cancelled' && b.balance > 0;
    return '<div class="fa-card fa-rcpts"><h3>Payment receipts from the customer</h3>' + b.receipts.slice().reverse().map(function (x) {
      var st = ST[x.status] || ST['new'];
      return '<div class="fa-rc' + (x.status === 'new' ? ' is-new' : '') + '">' + rcptThumb(x) + '<div class="fa-rc-i"><div class="fa-rc-t"><b>' + (x.amount > 0 ? money(x.amount) : 'Amount not given') + '</b> <span class="fa-pill ' + st[1] + '">' + st[0] + '</span></div>' +
        '<small>' + esc(fts(x.t)) + (x.bank ? ' · into ' + esc(x.bank) : '') + '</small>' + (x.note ? '<small>“' + esc(x.note) + '”</small>' : '') + '<small class="fa-rc-f">' + esc(x.name) + ' · ' + fsize(x.size) + '</small>' +
        (x.status === 'approved' ? '<small class="ok">✓ Accepted by ' + esc(x.by || 'staff') + '</small>' : '') + (x.status === 'rejected' ? '<small class="bad">Not accepted' + (x.reason ? ': ' + esc(x.reason) : '') + '</small>' : '') +
        (x.status === 'new' && live ? '<div class="fa-rc-btns"><button type="button" class="fa-btn sm red" data-rpay="' + esc(x.id) + '">💵 Pay with this receipt</button><button type="button" class="fa-btn sm ghost" data-rrej="' + esc(x.id) + '">Not accepted</button></div>' : '') +
        '</div></div>';
    }).join('') + '</div>';
  }
  /* Pay — bank transfer, cheque, cash or other (optionally from a customer's receipt) */
  var PAYM = [['Bank transfer', '🏦'], ['Cheque', '🧾'], ['Cash', '💵'], ['Other', '✳️']];
  function openPay(b, rc, done) {
    var today = new Date(); today = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
    var accts = ((S.bank || {}).accounts || []).map(function (a) { return a.bank + (a.holder ? ' — ' + a.holder : ''); });
    var amt0 = rc && rc.amount > 0 ? Math.min(rc.amount, b.balance) : b.balance;
    var quick = [['Full balance', b.balance]];
    if (b.paid <= 0 && b.deposit > 0 && b.deposit < b.balance) quick.push(['Deposit', b.deposit]);
    if (rc && rc.amount > 0 && Math.abs(rc.amount - b.balance) > .009 && rc.amount < b.balance) quick.push(['Receipt amount', rc.amount]);
    var acctSel = function (want) { var i = accts.indexOf(want); return '<select class="fa-in" name="account">' + accts.map(function (a, k) { return '<option' + (k === i ? ' selected' : '') + '>' + esc(a) + '</option>'; }).join('') + '<option value="">Other / not sure</option></select>'; };
    var body = '<form class="fa-payx" novalidate>' +
      '<div class="fa-payx-sum"><div><small>Invoice</small><b>' + esc(b.number) + '</b></div><div><small>Total</small><b>' + money(b.total) + '</b></div><div><small>Paid</small><b>' + money(b.paid) + '</b></div><div class="due"><small>Balance due</small><b>' + money(b.balance) + '</b></div></div>' +
      (rc ? '<div class="fa-payx-rc">' + rcptThumb(rc) + '<div><b>Customer\'s receipt</b><small>' + (rc.amount > 0 ? money(rc.amount) : 'No amount given') + (rc.bank ? ' · into ' + esc(rc.bank) : '') + '</small>' + (rc.note ? '<small>“' + esc(rc.note) + '”</small>' : '') + '<small>Check it matches your bank account before you record it.</small></div></div>' : '') +
      '<span class="fa-lbl">How was it paid?</span><div class="fa-mtd" role="radiogroup">' + PAYM.map(function (m, i) { return '<label><input type="radio" name="method" value="' + m[0] + '"' + (i === 0 ? ' checked' : '') + '><span><i>' + m[1] + '</i>' + m[0] + '</span></label>'; }).join('') + '</div>' +
      '<div class="fa-payx-g">' +
        '<label class="w2">Amount received<div class="fa-amtrow"><input class="fa-in" name="amount" inputmode="decimal" value="' + amt0.toFixed(2) + '">' + quick.map(function (q) { return '<button type="button" class="fa-chip" data-amt="' + q[1].toFixed(2) + '">' + q[0] + ' · ' + money(q[1]) + '</button>'; }).join('') + '</div></label>' +
        '<label data-for="other" hidden class="w2">What kind of payment? <input class="fa-in" name="kind" placeholder="e.g. Mobile money, card in person, trade"></label>' +
        '<label data-for="bank cheque">Paid into' + acctSel(rc ? rc.bank : '') + '</label>' +
        '<label data-for="bank cheque other"><span data-reflab>Transfer reference</span><input class="fa-in" name="ref" placeholder="Optional"></label>' +
        '<label>Date received<input class="fa-in" type="date" name="date" value="' + today + '" max="' + today + '"></label>' +
        '<label>Note<input class="fa-in" name="note" placeholder="Optional"></label>' +
      '</div></form>';
    var pm = sheet('💵 Pay · ' + esc(b.client.first + ' ' + b.client.last), body, '<button type="button" class="fa-btn ghost" data-act="close">Cancel</button><span style="flex:1"></span><button type="button" class="fa-btn red" data-act="dopay">Record payment</button>');
    pm.classList.add('fa-paymodal');
    var fm = pm.querySelector('.fa-payx'), go = pm.querySelector('[data-act=dopay]');
    function val() { return parseFloat(String(fm.amount.value).replace(/[^0-9.]/g, '')) || 0; }
    function sync() {
      var m = fm.querySelector('[name=method]:checked').value, key = { 'Bank transfer': 'bank', Cheque: 'cheque', Cash: 'cash', Other: 'other' }[m];
      $$('[data-for]', fm).forEach(function (el) { el.hidden = el.dataset.for.split(' ').indexOf(key) < 0; });
      fm.querySelector('[data-reflab]').textContent = key === 'cheque' ? 'Cheque number' : (key === 'other' ? 'Reference' : 'Transfer reference');
      go.textContent = 'Record ' + money(val()) + ' · ' + m;
    }
    fm.addEventListener('change', sync); fm.addEventListener('input', sync);
    fm.addEventListener('click', function (e) { var q = e.target.closest('[data-amt]'); if (q) { fm.amount.value = q.dataset.amt; sync(); } });
    fm.addEventListener('submit', function (e) { e.preventDefault(); go.click(); });
    go.addEventListener('click', function () {
      var amt = val(), m = fm.querySelector('[name=method]:checked').value, bankish = m === 'Bank transfer' || m === 'Cheque';
      if (!(amt > 0)) { toast('Enter the amount received', true); fm.amount.focus(); return; }
      if (amt > b.balance + 0.009) { toast('That is more than the balance due (' + money(b.balance) + ')', true); fm.amount.focus(); return; }
      if (m === 'Other' && !fm.kind.value.trim()) { toast('Say what kind of payment it was', true); fm.kind.focus(); return; }
      var note = m === 'Other' ? fm.kind.value.trim() + (fm.note.value.trim() ? ' — ' + fm.note.value.trim() : '') : fm.note.value.trim();
      go.disabled = true; go.textContent = 'Saving…';
      api('booking/' + b.id + '/payment', 'POST', { amount: amt, method: m, account: bankish ? fm.account.value : '', ref: m === 'Cash' ? '' : fm.ref.value.trim(), note: note, date: fm.date.value, receipt: rc ? rc.id : '' })
        .then(function (r) { toast(money(amt) + ' ' + m.toLowerCase() + ' recorded' + (r.booking.balance <= 0 ? ' — paid in full 🎉' : ' — ' + money(r.booking.balance) + ' left')); pm.close(); done(r.booking); })
        .catch(function (er) { go.disabled = false; sync(); fail(er); });
    });
    sync();
    setTimeout(function () { fm.amount.focus(); fm.amount.select(); }, 60);
  }
  function reqCard(b) {
    if (!b.requests || !b.requests.length) return '';
    return '<div class="fa-card fa-reqs"><h3>Customer requests</h3>' + b.requests.map(function (q) {
      var f = q.fields || {}, ch = Object.keys(f).map(function (k) { return '<span>' + esc(k.charAt(0).toUpperCase() + k.slice(1)) + ': ' + esc(k === 'date' ? fdate(b.event.date) : ftime(b.event[k])) + ' → <b>' + esc(k === 'date' ? fdate(f[k]) : ftime(f[k])) + '</b></span>'; }).join('');
      return '<div class="fa-req s-' + q.status + '" data-rid="' + esc(q.id) + '"><div class="fa-req-hd"><b>' + (q.type === 'cancel' ? 'Cancel request' : 'Change request') + '</b> <span class="fa-pill p-' + (q.status === 'open' ? 'unpaid' : q.status === 'approved' ? 'paid' : 'cancelled') + '">' + (q.status === 'open' ? 'Needs a reply' : q.status === 'approved' ? 'Approved' : 'Declined') + '</span><small>' + esc(fts(q.t)) + '</small></div>' +
        (ch ? '<div class="fa-req-ch">' + ch + '</div>' : '') + (q.msg ? '<p>“' + esc(q.msg).replace(/\n/g, '<br>') + '”</p>' : '') +
        (q.status === 'open' ? '<textarea class="fa-in" rows="2" placeholder="Reply to the customer (optional — sent by email)"></textarea><div class="fa-req-btns"><button type="button" class="fa-btn red sm" data-dec="approve">' + (q.type === 'cancel' ? 'Approve & cancel booking' : (ch ? 'Approve & update booking' : 'Approve')) + '</button><button type="button" class="fa-btn sm" data-dec="decline">Decline</button></div>'
          : (q.reply ? '<p class="fa-hint">Reply by ' + esc(q.by) + ': ' + esc(q.reply) + '</p>' : '<p class="fa-hint">' + esc(q.by ? 'By ' + q.by : '') + '</p>')) + '</div>';
    }).join('') + '</div>';
  }
  function songCard(b) {
    var s = b.songs || {};
    if (!s.must && !s.dont && !s.moments) return '';
    var blk = function (t, v) { return v ? '<div class="fa-song"><b>' + t + '</b><pre>' + esc(v) + '</pre></div>' : ''; };
    return '<div class="fa-card"><h3>Song requests</h3>' + blk('Must play', s.must) + blk('Don\'t play', s.dont) + blk('Special moments', s.moments) + (s.updated ? '<p class="fa-hint">Updated ' + esc(fts(s.updated)) + '</p>' : '') + '</div>';
  }
  function openBooking(b) {
    var e = b.event, c = b.client;
    var lines = b.lines.map(function (l) { return '<div class="fa-li"><span><b>' + esc(l.label) + '</b>' + (l.desc ? '<small>' + esc(l.desc) + '</small>' : '') + '</span><span>' + money(l.total) + '</span></div>'; }).join('') +
      (b.discounts || []).map(function (d) { return '<div class="fa-li ok"><span>' + esc(d.label) + '</span><span>-' + money(d.amount) + '</span></div>'; }).join('') +
      (b.tax > 0 ? '<div class="fa-li"><span>' + esc(b.tax_label) + '</span><span>' + money(b.tax) + '</span></div>' : '') +
      '<div class="fa-li tot"><span>Total</span><span>' + money(b.total) + '</span></div><div class="fa-li"><span>Paid</span><span>' + money(b.paid) + '</span></div><div class="fa-li ' + (b.balance > 0 ? 'due' : '') + '"><span>Balance</span><span>' + money(b.balance) + '</span></div>';
    var pays = b.payments.length ? b.payments.map(function (p) { return '<div class="fa-li"><span>' + esc(fts(p.t)) + ' · ' + esc(p.method) + '</span><span>' + money(p.amount) + '</span></div>'; }).join('') : '<p class="fa-hint">No payments yet.</p>';
    var canPay = b.status !== 'cancelled' && b.balance > 0;
    var sh = b.share || {}, enc = encodeURIComponent;
    var sendRow = b.status === 'cancelled' ? '' : '<div class="fa-card fa-send"><h3>Send invoice</h3><div class="fa-send-btns">' +
      (b.edit ? '<button type="button" class="fa-sbtn" data-act="emailinv"><i>✉️</i>Email</button>' : '') +
      '<a class="fa-sbtn" data-via="sms" href="sms:' + esc(sh.tel || '') + '?&body=' + enc(sh.sms || b.invoice) + '"><i>💬</i>Text</a>' +
      '<a class="fa-sbtn" data-via="wa" href="https://wa.me/' + esc(sh.wa || '') + '?text=' + enc(sh.sms || b.invoice) + '" target="_blank" rel="noopener"><i>🟢</i>WhatsApp</a>' +
      '<button type="button" class="fa-sbtn" data-act="shareinv"><i>📤</i>Share</button>' +
      '<a class="fa-sbtn" data-via="pdf" href="' + esc(sh.pdf || b.invoice) + '" target="_blank" rel="noopener"><i>⬇️</i>Download PDF</a></div>' +
      (b.balance > 0 && b.paid > 0 ? '<p class="fa-hint" style="margin:10px 0 0">Balance reminder: <a data-via="remind_sms" href="sms:' + esc(sh.tel || '') + '?&body=' + enc(sh.remind || '') + '">by text</a> · <a data-via="remind_wa" href="https://wa.me/' + esc(sh.wa || '') + '?text=' + enc(sh.remind || '') + '" target="_blank" rel="noopener">by WhatsApp</a></p>' : '') +
      (!sh.wa ? '<p class="fa-hint" style="margin:8px 0 0">No phone number on this booking — Text and WhatsApp will ask who to send to.</p>' : '') + '</div>';
    var delNote = b.edit && !b.canDelete ? '<p class="fa-hint fa-delnote">🔒 This invoice has a payment (' + money(b.paid) + ') — it can be deleted once it\'s paid in full.</p>' : '';
    var body = sendRow + (b.hiddenByCustomer ? '<div class="fa-warn" style="margin:0 0 12px">The customer deleted this invoice from their account.</div>' : '') + delNote + (b.double && b.double.length ? '<div class="fa-warn fa-dbl-note">⚠ <b>Double booking — special attention required.</b> The time overlaps ' + b.double.map(function (x) { return '<b>' + esc(x.name) + '</b> (' + esc(x.number) + ', ' + esc(x.when) + ')'; }).join(' and ') + '.</div>' : '') + (b.issuer ? '<div class="fa-warn fa-oth-note">📄 Sent <b>from ' + esc(b.issuer.name) + '</b> — only their details are on this invoice. Hidden from your DJs, your calendar and customer accounts.</div>' : '') + '<div class="fa-bk-top">' + pill(b.status, b.status_label) + ' <span class="fa-hint">' + esc(b.number) + ' · created ' + esc(fts(b.created)) + (b.user ? ' · has an account' : ' · guest booking') + '</span></div>' +
      '<div class="fa-cols"><div class="fa-card"><h3>Client</h3><p><b>' + esc(c.first + ' ' + c.last) + '</b><br><a href="mailto:' + esc(c.email) + '">' + esc(c.email) + '</a><br><a href="tel:' + esc(c.phone) + '">' + esc(c.phone) + '</a></p></div>' +
      '<div class="fa-card"><h3>Event</h3><p>' + (e.name ? '<b class="fa-evname">' + esc(e.name) + '</b><br>' : '') + '<b>' + esc(e.type || 'Event') + '</b><br>' + esc(fdate(e.date)) + (e.start ? '<br>' + esc(ftime(e.start)) + ' – ' + esc(ftime(e.end)) + (endDateOf(e) && endDateOf(e) !== e.date ? ' <span class="fa-tag">ends ' + esc(new Date(endDateOf(e) + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' })) + '</span>' : '') + (e.hours ? ' (' + num(e.hours) + ' hrs)' : '') : '') + (e.guests ? '<br>' + esc(e.guests) + ' guests' : '') + (e.venue || e.address ? '<br>' + esc([e.venue, e.address, e.city].filter(Boolean).join(', ')) : '') + '</p></div></div>' +
      (e.notes ? '<div class="fa-card"><h3>Notes from the client</h3><p>' + esc(e.notes).replace(/\n/g, '<br>') + '</p></div>' : '') +
      reqCard(b) + songCard(b) +
      '<div class="fa-card"><div class="fa-card-hd"><h3>Invoice</h3>' + (b.edit && b.status !== 'cancelled' ? '<button type="button" class="fa-btn sm" data-act="editprices">✏️ Change prices</button>' : '') + '</div>' + lines + '</div>' +
      rcptCard(b) +
      '<div class="fa-card"><h3>Payments</h3>' + pays +
      (canPay ? '<div class="fa-paybar"><button type="button" class="fa-btn red fa-paybig" data-act="pay">💵 Pay</button><span class="fa-hint">Record a bank transfer, cheque, cash or other payment · ' + money(b.balance) + ' due</span></div>' : '') + '</div>' +
      (b.log && b.log.length ? '<details class="fa-log"><summary>History</summary>' + b.log.map(function (l) { return '<div><span>' + esc(fts(l.t)) + '</span> ' + esc(l.m) + '</div>'; }).join('') + '</details>' : '');
    var foot = '<a class="fa-btn" href="' + esc(b.invoice) + '" target="_blank" rel="noopener">View invoice ↗</a><button type="button" class="fa-btn ghost" data-act="copy">Copy invoice link</button>' +
      (b.edit && b.status !== 'cancelled' && b.balance > 0 ? '<button type="button" class="fa-btn" data-act="addsvc">＋ Add a service</button>' : '') +
      (b.edit ? '<button type="button" class="fa-btn ghost" data-act="editinv">Edit invoice</button>' : '') +
      (b.edit && b.canDelete ? '<button type="button" class="fa-btn danger" data-act="delinv">Delete invoice</button>' : '') +
      '<span style="flex:1"></span>' + (b.status === 'cancelled' ? '<button type="button" class="fa-btn" data-act="restore">Restore booking</button>' : '<button type="button" class="fa-btn danger" data-act="cancel">Cancel booking</button>');
    var m = sheet(esc(c.first + ' ' + c.last) + ' · ' + esc(e.type || 'Event'), body, foot);
    m.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-act=editprices]')) { m.close(); openInvoice(b); setTimeout(function () { var w = document.querySelector('.fa-wide'); var on = w && (w.querySelector('.fa-iv-it.on [data-p]') || w.querySelector('.fa-iv-cl [data-cl=price]')); if (on) { on.closest('.fa-iv-it, .fa-iv-cl').scrollIntoView({ block: 'center', behavior: 'smooth' }); on.focus(); on.select && on.select(); } }, 350); return; }
      if (ev.target.closest('[data-act=editinv]') || ev.target.closest('[data-act=addsvc]')) { var add = !!ev.target.closest('[data-act=addsvc]'); m.close(); openInvoice(b); if (add) setTimeout(function () { var it = document.querySelector('.fa-wide .fa-iv-grp h4'); var g = [].slice.call(document.querySelectorAll('.fa-wide .fa-iv-grp')).filter(function (x) { return /Services/.test(x.querySelector('h4').textContent); })[0] || it; if (g) g.scrollIntoView({ block: 'start', behavior: 'smooth' }); }, 350); return; }
      var dl = ev.target.closest('[data-act=delinv]');
      if (dl) {
        if (!confirm(b.paid > 0 ? 'Delete paid invoice ' + b.number + '? It is removed from DJ Admin and the customer\'s account.' : 'Delete invoice ' + b.number + '? This can\'t be undone.')) return;
        dl.disabled = true;
        api('booking/' + b.id + '/delete', 'POST', {}).then(function (r) {
          toast(r.message); m.close();
          if (BK) BK.bookings = BK.bookings.filter(function (x) { return x.id !== b.id; });
          CU = null; if (view.tab === 'bookings') drawBookings($('#fa-view'), BK); refreshStats();
        }).catch(function (er) { dl.disabled = false; fail(er); });
        return;
      }
      var em = ev.target.closest('[data-act=emailinv]');
      if (em) { var lb = em.innerHTML; em.disabled = true; em.textContent = 'Sending…'; api('booking/' + b.id + '/email', 'POST', {}).then(function (r) { toast(r.message); }).catch(fail).then(function () { em.disabled = false; em.innerHTML = lb; }); return; }
      var vs = ev.target.closest('[data-via]'); if (vs) api('booking/' + b.id + '/sent', 'POST', { via: vs.dataset.via }).catch(function () {});
      if (ev.target.closest('[data-act=shareinv]')) {
        var d = { title: 'Invoice ' + b.number, text: (b.share && b.share.sms) || '', url: b.invoice };
        if (navigator.share) navigator.share(d).then(function () { api('booking/' + b.id + '/sent', 'POST', { via: 'share' }).catch(function () {}); }).catch(function () {});
        else copy(b.invoice);
      }
    });
    function updated(nb) {
      var i = BK.bookings.findIndex(function (x) { return x.id === nb.id; }); if (i > -1) BK.bookings[i] = nb;
      m.close(); openBooking(nb); if (view.tab === 'bookings') drawBookings($('#fa-view'), BK);
      refreshStats();
      CU = null;
    }
    m.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-act=pay]')) { openPay(b, null, updated); return; }
      var rp = ev.target.closest('[data-rpay]');
      if (rp) { openPay(b, b.receipts.filter(function (x) { return x.id === rp.dataset.rpay; })[0], updated); return; }
      var rj = ev.target.closest('[data-rrej]');
      if (rj) {
        var why = prompt('Why wasn\'t this receipt accepted? The customer sees this (optional).', 'We couldn\'t find this transfer in our account yet.');
        if (why === null) return;
        var em = confirm('Email ' + (c.first || 'the customer') + ' to let them know?');
        rj.disabled = true;
        api('booking/' + b.id + '/receipt', 'POST', { rid: rj.dataset.rrej, decision: 'reject', reason: why, email: em ? 1 : 0 }).then(function (r) { toast(em ? 'Marked not accepted — the customer was emailed' : 'Marked not accepted'); updated(r.booking); }).catch(function (er) { rj.disabled = false; fail(er); });
        return;
      }
      var dec = ev.target.closest('[data-dec]');
      if (dec) {
        var box = dec.closest('.fa-req'), approve = dec.dataset.dec === 'approve';
        if (approve && box.querySelector('b').textContent === 'Cancel request' && !confirm('Approve and cancel this booking?')) return;
        box.querySelectorAll('[data-dec]').forEach(function (x) { x.disabled = true; });
        api('booking/' + b.id + '/request', 'POST', { rid: box.dataset.rid, decision: dec.dataset.dec, reply: box.querySelector('textarea').value })
          .then(function () { toast(approve ? 'Approved — the customer was emailed' : 'Declined — the customer was emailed'); return loadBookings(true); })
          .then(function (R) { var nb = R.bookings.filter(function (x) { return x.id === b.id; })[0]; if (nb) updated(nb); })
          .catch(function (er) { box.querySelectorAll('[data-dec]').forEach(function (x) { x.disabled = false; }); fail(er); });
        return;
      }
      if (ev.target.closest('[data-act=copy]')) copy(b.invoice);
      var st = ev.target.closest('[data-act=cancel],[data-act=restore]');
      if (st) {
        var to = st.dataset.act === 'cancel' ? 'cancelled' : 'restore';
        if (to === 'cancelled' && !confirm('Cancel ' + b.number + ' for ' + c.first + ' ' + c.last + '? The date frees up. Payments are not refunded automatically.')) return;
        st.disabled = true;
        api('booking/' + b.id + '/status', 'POST', { status: to }).then(function (r) { toast(to === 'cancelled' ? 'Booking cancelled' : 'Booking restored'); updated(r.booking); }).catch(function (er) { st.disabled = false; fail(er); });
      }
    });
    var pf = m.querySelector('.fa-pay');
    if (pf) pf.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var amt = parseFloat(String(pf.amount.value).replace(/[^0-9.]/g, ''));
      if (!(amt > 0)) { toast('Enter the amount received', true); pf.amount.focus(); return; }
      var btn = pf.querySelector('[type=submit]'); btn.disabled = true; btn.textContent = 'Saving…';
      api('booking/' + b.id + '/payment', 'POST', { amount: amt, method: pf.method.value, note: pf.note.value }).then(function (r) { toast('Payment of ' + money(amt) + ' recorded'); updated(r.booking); })
        .catch(function (er) { btn.disabled = false; btn.textContent = 'Record'; fail(er); });
    });
  }

  /* =================== CUSTOMERS =================== */
  var CU = null;
  function renderCustomers() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>Customers</h1><p>Everyone with an account or a booking — their contact details, bookings and what they owe.</p></div></div><div class="fa-loading">Loading customers…</div>';
    (CU ? Promise.resolve(CU) : api('customers').then(function (r) { CU = r.customers; return CU; })).then(function (list) { drawCustomers(v, list); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load customers: ' + e.message; });
  }
  function drawCustomers(v, all) {
    var q = view.cq.toLowerCase();
    var list = all.filter(function (p) { return !q || (p.name + ' ' + p.email + ' ' + p.phone).toLowerCase().indexOf(q) > -1; });
    var owed = all.reduce(function (a, p) { return a + p.balance; }, 0), acc = all.filter(function (p) { return p.user; }).length;
    var rows = list.map(function (p, i) {
      return '<div class="fa-row fa-cu" data-i="' + all.indexOf(p) + '"><span class="fa-av">' + esc((p.first || p.name || p.email || '?').charAt(0).toUpperCase()) + '</span>' +
        '<button type="button" class="fa-row-main" data-act="open"><b>' + esc(p.name || p.email) + (p.user ? ' <span class="fa-tag ok">Account</span>' : ' <span class="fa-tag">Guest</span>') + '</b>' +
        '<span class="fa-meta"><span>' + esc(p.email) + '</span>' + (p.phone ? '<span>' + esc(p.phone) + '</span>' : '') + '<span>' + p.bookings.length + ' booking' + (p.bookings.length === 1 ? '' : 's') + '</span>' + (p.last ? '<span>Last event ' + esc(fdate(p.last)) + '</span>' : '') + '</span></button>' +
        '<div class="fa-amt"><b>' + money(p.paid) + '</b><small' + (p.balance > 0 ? ' class="due">' + money(p.balance) + ' due' : '>paid') + '</small></div>' +
        '<button type="button" class="fa-btn sm" data-act="open">View</button></div>';
    }).join('');
    v.innerHTML = v.querySelector('.fa-head').outerHTML +
      '<div class="fa-tools"><div class="fa-chips"><span class="fa-chip on">' + all.length + ' customers</span><span class="fa-chip">' + acc + ' with accounts</span><span class="fa-chip">' + money(owed) + ' outstanding</span></div><div class="fa-filters"><input type="search" class="fa-in" placeholder="Search name, email, phone…" value="' + esc(view.cq) + '" data-f="cq"></div></div>' +
      '<div class="fa-list">' + (rows || '<div class="fa-empty">No customers yet — they appear here when someone creates an account or books.</div>') + '</div>';
    v.onclick = function (e) { var row = e.target.closest('.fa-cu'); if (row && e.target.closest('[data-act=open]')) openCustomer(all[+row.dataset.i]); };
    var qi = v.querySelector('[data-f=cq]'); qi.oninput = function () { view.cq = qi.value; var pos = qi.selectionStart; drawCustomers(v, all); var n = v.querySelector('[data-f=cq]'); n.focus(); n.setSelectionRange(pos, pos); };
  }
  function openCustomer(p) {
    var bks = p.bookings.length ? p.bookings.map(function (b) {
      return '<div class="fa-row fa-cbk" data-id="' + b.id + '"><button type="button" class="fa-row-main" data-act="bk"><b>' + esc(b.type || 'Event') + ' ' + pill(b.status, b.status_label) + '</b><span class="fa-meta"><span>' + esc(fdate(b.date)) + '</span><span>' + esc(b.number) + '</span></span></button><div class="fa-amt"><b>' + money(b.total) + '</b>' + (b.status !== 'cancelled' && b.balance > 0 ? '<small class="due">' + money(b.balance) + ' due</small>' : '') + '</div><a class="fa-btn sm" href="' + esc(b.invoice) + '" target="_blank" rel="noopener">Invoice ↗</a></div>';
    }).join('') : '<p class="fa-hint">No bookings yet.</p>';
    var body = '<div class="fa-cols"><div class="fa-card"><h3>Contact</h3><p><b>' + esc(p.name) + '</b><br><a href="mailto:' + esc(p.email) + '">' + esc(p.email) + '</a>' + (p.phone ? '<br><a href="tel:' + esc(p.phone) + '">' + esc(p.phone) + '</a>' : '') + '</p><p class="fa-hint">' + (p.user ? 'Account since ' + esc(fts(p.since)) : 'Booked as a guest (no account)') + '</p></div>' +
      '<div class="fa-card"><h3>Totals</h3><div class="fa-li"><span>Booked</span><span>' + money(p.total) + '</span></div><div class="fa-li"><span>Paid</span><span>' + money(p.paid) + '</span></div><div class="fa-li ' + (p.balance > 0 ? 'due' : '') + '"><span>Balance</span><span>' + money(p.balance) + '</span></div></div></div>' +
      '<div class="fa-card"><h3>Bookings</h3><div class="fa-list">' + bks + '</div></div>';
    var foot = '<a class="fa-btn" href="mailto:' + esc(p.email) + '">Email</a>' + (p.phone ? '<a class="fa-btn ghost" href="tel:' + esc(p.phone) + '">Call</a>' : '') + (p.user ? '<span style="flex:1"></span><button type="button" class="fa-btn ghost" data-act="reset">Send password reset</button>' : '');
    var m = sheet(esc(p.name || p.email), body, foot);
    m.addEventListener('click', function (e) {
      var r = e.target.closest('[data-act=reset]');
      if (r) { r.disabled = true; api('customer/' + p.user + '/reset', 'POST', {}).then(function (x) { toast(x.message); }).catch(fail).then(function () { r.disabled = false; }); }
      var bk = e.target.closest('[data-act=bk]');
      if (bk) { var id = +bk.closest('.fa-cbk').dataset.id; loadBookings().then(function (R) { var b = R.bookings.filter(function (x) { return x.id === id; })[0]; if (b) { m.close(); openBooking(b); } }); }
    });
  }

  /* =================== TEAM =================== */
  function renderTeam() {
    var v = freshView();
    function addForm(type, icon, title, btn, hint) {
      return '<form class="fa-card fa-team-add" data-type="' + type + '" novalidate><h2><span class="fa-team-ic" aria-hidden="true">' + icon + '</span>' + title + '</h2><div class="fa-grid"><label>First name<input class="fa-in" name="first" required></label><label>Last name<input class="fa-in" name="last"></label><label class="w2">Email<input class="fa-in" type="email" name="email" required><small>' + hint + '</small></label></div><p style="margin:14px 0 0"><button class="fa-btn red" type="submit" data-l="' + btn + '">' + btn + '</button></p></form>';
    }
    v.innerHTML = '<div class="fa-head"><div><h1>Team</h1><p>DJs and MCs / hosts can log in to DJ Admin to see bookings and customers and record payments. Only admins can change products, the booking form, the FAQ, settings and the team.</p></div></div>' +
      '<div class="fa-team-forms">' +
      addForm('dj', '🎧', 'Add a DJ', 'Add DJ', 'They get an email with a link to set their password.') +
      addForm('host', '🎤', 'Add an MC / host', 'Add MC / host', 'They get an email with a link to set their password.') +
      '</div>' +
      '<h2 class="fa-h2">People who can open DJ Admin</h2><div class="fa-chips fa-team-f"></div><div class="fa-list" id="fa-team"><div class="fa-loading">Loading…</div></div>';
    var LBL = { Admin: 'Admin', DJ: '🎧 DJ', Host: '🎤 MC / Host' };
    function draw(team) {
      var order = { Admin: 0, DJ: 1, Host: 2 };
      team.sort(function (a, b) { return (order[a.role] - order[b.role]) || String(a.name).localeCompare(b.name); });
      $('#fa-team').innerHTML = team.map(function (u) {
        return '<div class="fa-row" data-id="' + u.id + '"><span class="fa-av' + (u.role === 'Host' ? ' host' : '') + '">' + esc((u.first || u.name || '?').charAt(0).toUpperCase()) + '</span><div class="fa-row-main" style="cursor:default"><b>' + esc(u.name) + ' <span class="fa-tag ' + (u.role === 'Admin' ? 'red' : u.role === 'Host' ? 'host' : 'ok') + '">' + (LBL[u.role] || u.role) + '</span>' + (u.me ? ' <span class="fa-tag">You</span>' : '') + '</b><span class="fa-meta"><span>' + esc(u.email) + '</span></span></div>' +
          (u.role !== 'Admin' ? '<button type="button" class="fa-btn sm danger" data-act="rm">Remove access</button>' : '') + '</div>';
      }).join('') || '<div class="fa-empty">No one yet.</div>';
      var n = function (r) { return team.filter(function (u) { return u.role === r; }).length; };
      $('.fa-team-f', v).innerHTML = '<span class="fa-chip">Admins <em>' + n('Admin') + '</em></span><span class="fa-chip">DJs <em>' + n('DJ') + '</em></span><span class="fa-chip">MCs / hosts <em>' + n('Host') + '</em></span>';
    }
    var team = [];
    api('team').then(function (r) { team = r.team; draw(team); }).catch(fail);
    $$('.fa-team-add', v).forEach(function (f) {
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Adding…';
        api('team', 'POST', { first: f.first.value.trim(), last: f.last.value.trim(), email: f.email.value.trim(), type: f.dataset.type }).then(function (r) { toast(r.message); f.reset(); team = team.filter(function (x) { return x.id !== r.member.id; }).concat([r.member]); draw(team); CU = null; })
          .catch(fail).then(function () { btn.disabled = false; btn.textContent = btn.dataset.l; });
      });
    });
    v.addEventListener('click', function (e) {
      var b = e.target.closest('[data-act=rm]'); if (!b) return;
      var id = +b.closest('.fa-row').dataset.id, u = team.filter(function (x) { return x.id === id; })[0];
      if (!confirm('Remove DJ Admin access for ' + u.name + ' (' + (u.role === 'Host' ? 'MC / host' : u.role) + ')? Their login becomes a normal customer account.')) return;
      api('team/' + id, 'DELETE').then(function () { toast(u.name + ' no longer has DJ Admin access'); team = team.filter(function (x) { return x.id !== id; }); draw(team); CU = null; }).catch(fail);
    });
  }

  /* =================== PRODUCTS =================== */
  function visibleItems() {
    var q = view.q.toLowerCase();
    return S.items.filter(function (it) {
      if (view.kind && it.kind !== view.kind) return false;
      if (view.cat && it.cat_id !== +view.cat && it.parent_id !== +view.cat) return false;
      if (q && (it.title + ' ' + catLabel(it) + ' ' + it.short).toLowerCase().indexOf(q) < 0) return false;
      return true;
    });
  }
  function renderProducts() {
    var v = freshView();
    var chips = [['', 'All'], ['package', 'Packages'], ['service', 'Services'], ['addon', 'Add-ons']].map(function (k) {
      return '<button type="button" class="fa-chip' + (view.kind === k[0] ? ' on' : '') + '" data-kind="' + k[0] + '">' + k[1] + ' <em>' + (k[0] ? S.items.filter(function (i) { return i.kind === k[0]; }).length : S.items.length) + '</em></button>';
    }).join('');
    v.innerHTML = '<div class="fa-head"><div><h1>Products &amp; packages</h1><p>Packages, services and add-ons customers can book. Changes show on the site right away.</p></div><button class="fa-btn red" data-act="add">+ Add item</button></div>' +
      '<div class="fa-tools"><div class="fa-chips">' + chips + '</div><div class="fa-filters"><input type="search" class="fa-in" placeholder="Search…" value="' + esc(view.q) + '" data-f="q"><select class="fa-in" data-f="cat">' + catOptions(view.cat, 'All categories') + '</select></div></div>' +
      '<div class="fa-list" id="fa-items"></div>';
    var list = $('#fa-items'), items = visibleItems();
    if (!items.length) list.innerHTML = '<div class="fa-empty">No items here yet. <button class="fa-btn" data-act="add">Add one</button></div>';
    items.forEach(function (it, i) {
      var row = document.createElement('div'); row.className = 'fa-row' + (it.active ? '' : ' off'); row.dataset.id = it.id;
      row.innerHTML = '<div class="fa-move"><button type="button" data-mv="-1" aria-label="Move up"' + (i === 0 ? ' disabled' : '') + '>▲</button><button type="button" data-mv="1" aria-label="Move down"' + (i === items.length - 1 ? ' disabled' : '') + '>▼</button></div>' +
        '<div class="fa-thumb"' + (it.image ? ' style="background-image:url(' + esc(it.image) + ')"' : '') + '></div>' +
        '<button type="button" class="fa-row-main" data-act="edit"><b>' + esc(it.title) + (it.featured ? ' <span class="fa-tag red">★ Highlighted</span>' : '') + (it.active ? '' : ' <span class="fa-tag">Hidden</span>') + '</b>' +
        '<span class="fa-meta"><span class="fa-tag k-' + it.kind + '">' + KINDS[it.kind] + '</span>' + (catLabel(it) ? '<span>' + esc(catLabel(it)) + '</span>' : '') + '</span></button>' +
        '<div class="fa-price">' + esc(priceLabel(it)) + '</div>' +
        '<label class="fa-sw sm" title="Show on site"><input type="checkbox" data-act="toggle"' + (it.active ? ' checked' : '') + '><i></i></label>' +
        '<button type="button" class="fa-btn sm" data-act="edit">Edit</button>';
      list.appendChild(row);
    });
    v.addEventListener('click', function (e) {
      var b = e.target.closest('[data-kind]'); if (b) { view.kind = b.dataset.kind; renderProducts(); return; }
      if (e.target.closest('[data-act=add]')) { openItem(null); return; }
      var row = e.target.closest('.fa-row'); if (!row) return;
      var it = S.items.filter(function (x) { return x.id === +row.dataset.id; })[0];
      if (e.target.closest('[data-act=edit]')) openItem(it);
      var mv = e.target.closest('[data-mv]'); if (mv) moveItem(it, +mv.dataset.mv);
    });
    v.addEventListener('change', function (e) {
      if (e.target.dataset.act === 'toggle') {
        var row = e.target.closest('.fa-row'), it = S.items.filter(function (x) { return x.id === +row.dataset.id; })[0];
        var data = Object.assign({}, it, { active: e.target.checked }); delete data.image_id;
        api('item', 'POST', data).then(function (r) { replaceItem(r.item); toast(it.title + (e.target.checked ? ' is now showing on the site' : ' is now hidden')); renderProducts(); }).catch(function (er) { e.target.checked = !e.target.checked; fail(er); });
      }
      if (e.target.dataset.f === 'cat') { view.cat = e.target.value; renderProducts(); }
    });
    var qi = $('[data-f=q]', v); qi.addEventListener('input', function () { view.q = qi.value; var pos = qi.selectionStart; renderProducts(); var n = $('[data-f=q]'); n.focus(); n.setSelectionRange(pos, pos); });
  }
  function replaceItem(it) { if (!it) return; var i = S.items.findIndex(function (x) { return x.id === it.id; }); if (i > -1) S.items[i] = it; else S.items.push(it); S.items.sort(function (a, b) { return a.order - b.order; }); }
  function moveItem(it, dir) {
    var vis = visibleItems(), i = vis.indexOf(it), other = vis[i + dir]; if (!other) return;
    var all = S.items.slice(), a = all.indexOf(it), b = all.indexOf(other);
    all.splice(a, 1); all.splice(all.indexOf(other) + (dir > 0 ? 1 : 0), 0, it);
    all.forEach(function (x, n) { x.order = (n + 1) * 10; }); S.items = all; renderProducts();
    api('items/order', 'POST', { ids: all.map(function (x) { return x.id; }) }).then(function () { toast('Order saved'); }).catch(fail);
  }

  /* item editor */
  function openItem(it) {
    var isNew = !it;
    it = it || { id: 0, title: '', kind: view.kind || 'service', unit: 'event', price: '', min_hours: 0, included_hours: 4, extra_hour: 175, max_qty: 1, price_note: '', badge: '', featured: 0, short: '', description: '', features: [], cat_id: +view.cat || 0, image: '', image_id: 0, active: true };
    var m = document.createElement('div'); m.className = 'fa-modal';
    m.innerHTML = '<form class="fa-sheet" novalidate><div class="fa-sheet-hd"><h2>' + (isNew ? 'Add item' : 'Edit ' + esc(it.title)) + '</h2><button type="button" class="fa-x" data-act="close" aria-label="Close">×</button></div><div class="fa-sheet-bd">' +
      '<div class="fa-grid">' +
      '<label class="w2">Name<input class="fa-in" name="title" value="' + esc(it.title) + '" required placeholder="e.g. Platinum Wedding Package"></label>' +
      '<label>Type<select class="fa-in" name="kind">' + Object.keys(KINDS).map(function (k) { return '<option value="' + k + '"' + (it.kind === k ? ' selected' : '') + '>' + KINDS[k] + (k === 'package' ? ' (bundle with hours)' : k === 'service' ? ' (DJ, MC, booths…)' : ' (effects, lighting…)') + '</option>'; }).join('') + '</select></label>' +
      '<label>Category<select class="fa-in" name="cat_id">' + catOptions(it.cat_id) + '</select><small><a href="#categories" data-act="close">Manage categories</a></small></label>' +
      '<label class="p-unit">How it\'s charged<select class="fa-in" name="unit"><option value="event"' + (it.unit !== 'hour' ? ' selected' : '') + '>Flat price per event</option><option value="hour"' + (it.unit === 'hour' ? ' selected' : '') + '>Per hour of the event</option></select></label>' +
      '<label>Price (' + esc(S.currency) + ')<input class="fa-in" name="price" type="number" min="0" step="0.01" inputmode="decimal" value="' + esc(it.price) + '" required></label>' +
      '<label class="p-hour">Minimum hours<input class="fa-in" name="min_hours" type="number" min="0" step="0.5" value="' + esc(it.min_hours) + '"></label>' +
      '<label class="p-pkg">Hours included<input class="fa-in" name="included_hours" type="number" min="0" step="0.5" value="' + esc(it.included_hours) + '"></label>' +
      '<label class="p-pkg">Extra hour price (' + esc(S.currency) + ')<input class="fa-in" name="extra_hour" type="number" min="0" step="0.01" value="' + esc(it.extra_hour) + '"></label>' +
      '<label class="p-flat">Max quantity a customer can pick<input class="fa-in" name="max_qty" type="number" min="1" max="50" value="' + esc(it.max_qty) + '"></label>' +
      '<label class="p-flat">Price note <small>(optional, e.g. "15x15 floor")</small><input class="fa-in" name="price_note" value="' + esc(it.price_note) + '"></label>' +
      '<div class="fa-preview w2"></div>' +
      '<label class="w2">Short description <small>(shown on cards)</small><input class="fa-in" name="short" maxlength="200" value="' + esc(it.short) + '"></label>' +
      '<label class="w2 p-pkgf">What\'s included <small>(one per line)</small><textarea class="fa-in" name="features" rows="5">' + esc((it.features || []).join('\n')) + '</textarea></label>' +
      '<label class="w2">Full description <small>(optional)</small><textarea class="fa-in" name="description" rows="3">' + esc(it.description) + '</textarea></label>' +
      '<label class="p-pkgf">Badge <small>(optional, e.g. "Most popular")</small><input class="fa-in" name="badge" value="' + esc(it.badge) + '"></label>' +
      '<div class="p-pkgf fa-swbox">' + sw('featured', +it.featured, 'Highlight this package', 'Shown with a red border and button') + '</div>' +
      '<div class="w2 fa-photo"><div class="fa-photo-img"' + (it.image ? ' style="background-image:url(' + esc(it.image) + ')"' : '') + '>' + (it.image ? '' : '<span>No photo</span>') + '</div><div><b>Photo</b><p>Use a wide photo (landscape works best).</p><label class="fa-btn sm">Upload photo<input type="file" accept="image/*" hidden name="photo"></label> <button type="button" class="fa-btn sm ghost" data-act="nophoto"' + (it.image_id ? '' : ' hidden') + '>Use default photo</button></div></div>' +
      '<div class="w2 fa-swbox">' + sw('active', it.active, 'Show on the website', 'Turn off to hide it from customers without deleting it') + '</div>' +
      '</div></div><div class="fa-sheet-ft">' + (isNew ? '' : '<button type="button" class="fa-btn ghost danger" data-act="delete">Delete</button><button type="button" class="fa-btn ghost" data-act="dup">Duplicate</button>') + '<span class="fa-sp"></span><button type="button" class="fa-btn ghost" data-act="close">Cancel</button><button class="fa-btn red" type="submit">' + (isNew ? 'Add item' : 'Save changes') + '</button></div></form>';
    document.body.appendChild(m); document.body.classList.add('fa-noscroll');
    var f = $('form', m), imageId = it.image_id || 0, imageChanged = false;
    function sync() {
      var k = f.kind.value, unit = k === 'package' ? 'event' : f.unit.value;
      $$('.p-unit', f).forEach(function (e) { e.hidden = k === 'package'; });
      $$('.p-hour', f).forEach(function (e) { e.hidden = !(k !== 'package' && unit === 'hour'); });
      $$('.p-pkg', f).forEach(function (e) { e.hidden = k !== 'package'; });
      $$('.p-flat', f).forEach(function (e) { e.hidden = !(k !== 'package' && unit === 'event'); });
      $$('.p-pkgf', f).forEach(function (e) { e.hidden = k !== 'package'; });
      var p = +f.price.value || 0, txt;
      if (k === 'package') txt = money(p) + ' for ' + num(f.included_hours.value) + ' hours, then ' + money(f.extra_hour.value) + ' per extra hour';
      else if (unit === 'hour') txt = money(p) + ' per hour' + (+f.min_hours.value ? ' (minimum ' + num(f.min_hours.value) + ' hrs = ' + money(p * f.min_hours.value) + ')' : '');
      else txt = money(p) + (f.price_note.value ? ' ' + f.price_note.value : '') + ' per event' + (+f.max_qty.value > 1 ? ' — customers can pick up to ' + f.max_qty.value : '');
      $('.fa-preview', f).innerHTML = 'Customers will see: <b>' + esc(txt) + '</b>';
    }
    f.addEventListener('input', sync); f.addEventListener('change', sync); sync();
    function close() { m.remove(); document.body.classList.remove('fa-noscroll'); }
    m.addEventListener('click', function (e) {
      if (e.target === m || e.target.closest('[data-act=close]')) { close(); return; }
      if (e.target.closest('[data-act=nophoto]')) { imageId = 0; imageChanged = true; $('.fa-photo-img', f).style.backgroundImage = ''; $('.fa-photo-img', f).innerHTML = '<span>Default photo</span>'; e.target.hidden = true; }
      if (e.target.closest('[data-act=delete]')) {
        if (!confirm('Delete "' + it.title + '"? It will be removed from the site. (Past invoices keep their lines.)')) return;
        api('item/' + it.id, 'DELETE').then(function () { S.items = S.items.filter(function (x) { return x.id !== it.id; }); close(); renderProducts(); toast('Deleted'); }).catch(fail);
      }
      if (e.target.closest('[data-act=dup]')) {
        api('item/' + it.id + '/duplicate', 'POST').then(function (r) { replaceItem(r.item); close(); renderProducts(); toast('Copy created (hidden until you switch it on)'); openItem(r.item); }).catch(fail);
      }
    });
    f.photo.addEventListener('change', function () {
      var file = f.photo.files[0]; if (!file) return;
      var box = $('.fa-photo-img', f); box.innerHTML = '<span>Uploading…</span>';
      var fd = new FormData(); fd.append('file', file);
      api('upload', 'POST', fd, true).then(function (r) { imageId = r.id; imageChanged = true; box.innerHTML = ''; box.style.backgroundImage = 'url(' + r.url + ')'; $('[data-act=nophoto]', f).hidden = false; toast('Photo uploaded — remember to save'); })
        .catch(function (e) { box.innerHTML = '<span>Upload failed</span>'; fail(e); });
      f.photo.value = '';
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!f.title.value.trim()) { f.title.focus(); toast('Give the item a name.', true); return; }
      if (f.price.value === '' || +f.price.value < 0) { f.price.focus(); toast('Enter a price.', true); return; }
      var d = {
        id: it.id, title: f.title.value.trim(), kind: f.kind.value, cat_id: +f.cat_id.value, unit: f.unit.value, price: +f.price.value,
        min_hours: +f.min_hours.value, included_hours: +f.included_hours.value, extra_hour: +f.extra_hour.value, max_qty: +f.max_qty.value,
        price_note: f.price_note.value, short: f.short.value, features: f.features.value.split('\n'), description: f.description.value,
        badge: f.badge.value, featured: f.featured.checked, active: f.active.checked
      };
      if (imageChanged || isNew) d.image_id = imageId;
      var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Saving…';
      api('item', 'POST', d).then(function (r) { replaceItem(r.item); close(); renderProducts(); toast(isNew ? 'Item added' : 'Saved'); })
        .catch(function (er) { btn.disabled = false; btn.textContent = isNew ? 'Add item' : 'Save changes'; fail(er); });
    });
    setTimeout(function () { (isNew ? f.title : f.price).focus(); }, 50);
  }

  /* =================== CATEGORIES =================== */
  function renderCategories() {
    var v = freshView(), mains = S.categories.filter(function (c) { return !c.depth; });
    v.innerHTML = '<div class="fa-head"><div><h1>Categories</h1><p>Group your services and add-ons into categories and subcategories. The booking form and Services page show them in this order.</p></div></div>' +
      '<form class="fa-card fa-addcat"><input class="fa-in" name="name" placeholder="New category name, e.g. Lighting" required><select class="fa-in" name="parent"><option value="0">Main category</option>' + mains.map(function (c) { return '<option value="' + c.id + '">Subcategory of ' + esc(c.name) + '</option>'; }).join('') + '</select><button class="fa-btn red">Add</button></form>' +
      '<div class="fa-list" id="fa-cats"></div>';
    var list = $('#fa-cats');
    if (!S.categories.length) list.innerHTML = '<div class="fa-empty">No categories yet.</div>';
    S.categories.forEach(function (c) {
      var sibs = S.categories.filter(function (x) { return x.depth === c.depth && x.parent === c.parent; }), i = sibs.indexOf(c);
      var used = S.items.filter(function (it) { return it.cat_id === c.id; }).length;
      var row = document.createElement('div'); row.className = 'fa-row fa-cat' + (c.depth ? ' sub' : ''); row.dataset.id = c.id;
      row.innerHTML = '<div class="fa-move"><button type="button" data-mv="-1"' + (i === 0 ? ' disabled' : '') + ' aria-label="Move up">▲</button><button type="button" data-mv="1"' + (i === sibs.length - 1 ? ' disabled' : '') + ' aria-label="Move down">▼</button></div>' +
        '<div class="fa-row-main"><input class="fa-in fa-catname" value="' + esc(c.name) + '" aria-label="Category name"><span class="fa-meta"><span>' + (c.depth ? 'Subcategory' : 'Main category') + ' · ' + used + ' item' + (used === 1 ? '' : 's') + '</span></span></div>' +
        '<select class="fa-in fa-catparent" aria-label="Parent"><option value="0">Main category</option>' + mains.filter(function (p) { return p.id !== c.id; }).map(function (p) { return '<option value="' + p.id + '"' + (c.parent === p.id ? ' selected' : '') + '>Under ' + esc(p.name) + '</option>'; }).join('') + '</select>' +
        '<button type="button" class="fa-btn sm ghost danger" data-act="del">Delete</button>';
      list.appendChild(row);
    });
    $('.fa-addcat', v).addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.target;
      api('category', 'POST', { name: f.name.value, parent: +f.parent.value }).then(function (r) { S.categories = r.categories; renderCategories(); toast('Category added'); }).catch(fail);
    });
    list.addEventListener('change', function (e) {
      var row = e.target.closest('.fa-cat'); if (!row) return;
      var id = +row.dataset.id;
      api('category', 'POST', { id: id, name: $('.fa-catname', row).value, parent: +$('.fa-catparent', row).value })
        .then(function (r) { S.categories = r.categories; refreshItems().then(renderCategories); toast('Category saved'); }).catch(function (er) { fail(er); renderCategories(); });
    });
    list.addEventListener('click', function (e) {
      var row = e.target.closest('.fa-cat'); if (!row) return;
      var c = S.categories.filter(function (x) { return x.id === +row.dataset.id; })[0];
      if (e.target.closest('[data-act=del]')) {
        if (!confirm('Delete category "' + c.name + '"? Its items move ' + (c.parent ? 'up to the main category' : 'to "No category"') + (c.depth ? '' : ' and its subcategories become main categories') + '.')) return;
        api('category/' + c.id, 'DELETE').then(function (r) { S.categories = r.categories; S.items = r.items; renderCategories(); toast('Category deleted'); }).catch(fail);
      }
      var mv = e.target.closest('[data-mv]');
      if (mv) {
        var sibs = S.categories.filter(function (x) { return x.depth === c.depth && x.parent === c.parent; }), i = sibs.indexOf(c), j = i + +mv.dataset.mv;
        if (!sibs[j]) return; var t = sibs[i]; sibs[i] = sibs[j]; sibs[j] = t;
        var order = []; // rebuild full order: mains, then children of each
        var mainsNow = c.depth ? S.categories.filter(function (x) { return !x.depth; }) : sibs;
        mainsNow.forEach(function (p) { order.push(p.id); (c.depth && p.id === c.parent ? sibs : S.categories.filter(function (x) { return x.parent === p.id; })).forEach(function (k) { order.push(k.id); }); });
        S.categories.forEach(function (x) { if (order.indexOf(x.id) < 0) order.push(x.id); });
        api('categories/order', 'POST', { ids: order }).then(function (r) { S.categories = r.categories; refreshItems().then(renderCategories); }).catch(fail);
      }
    });
  }
  function refreshItems() { return api('state').then(function (r) { S.items = r.items; S.categories = r.categories; }); }

  /* =================== BOOKING FORM =================== */
  function renderForm() {
    var v = freshView(), s = S.settings;
    function inp(name, label, type, extra, hint) { return '<label>' + esc(label) + (hint ? ' <small>' + esc(hint) + '</small>' : '') + '<input class="fa-in" name="' + name + '" type="' + (type || 'text') + '" value="' + esc(s[name]) + '" ' + (extra || '') + '></label>'; }
    function area(name, label, rows, hint) { return '<label class="w2">' + esc(label) + (hint ? ' <small>' + esc(hint) + '</small>' : '') + '<textarea class="fa-in" name="' + name + '" rows="' + (rows || 3) + '">' + esc(s[name]) + '</textarea></label>'; }
    v.innerHTML = '<div class="fa-head"><div><h1>Booking form</h1><p>Control what customers fill in, deposits, discounts and which dates can be booked.</p></div><a class="fa-btn" href="' + esc(B.links.book) + '" target="_blank" rel="noopener">Preview form ↗</a></div>' +
      '<form id="fa-form" class="fa-cards" novalidate>' +
      '<section class="fa-card"><h2>Form fields</h2><div class="fa-grid">' +
      '<div class="w2 fa-swbox">' + sw('require_account', +s.require_account, 'Customers must create an account to book', 'They get a dashboard with their bookings, invoices and payments. Turn off to allow guest bookings.') + '</div>' +
      '<div class="w2 fa-lbl" style="margin-top:6px"><b>Customer dashboard — what customers can do</b></div>' +
      '<div class="w2 fa-swbox">' + sw('cd_addons', +s.cd_addons, 'Add add-ons & extra hours', 'Added straight to their invoice; you get an email.') + sw('cd_changes', +s.cd_changes, 'Request changes (date, time, anything)', 'You approve or decline in Bookings.') + sw('cd_cancel', +s.cd_cancel, 'Request to cancel', 'You approve or decline; your terms are shown first.') + sw('cd_songs', +s.cd_songs, 'Song requests', 'Must play, don\'t play and special moments — editable until the event day.') + sw('cd_payments', +s.cd_payments, 'Show payment history', 'The Payments tab and "Paid to date".') + '</div>' +
      '<label>Close online changes<input class="fa-in" type="number" min="0" max="90" name="cd_lock_days" value="' + esc(s.cd_lock_days) + '"><small>Days before the event when add-ons, change and cancel requests stop (0 = until the event day).</small></label>' +
      '<div class="w2 fa-swbox">' + sw('f_guests', +s.f_guests, 'Ask for number of guests') + sw('f_venue', +s.f_venue, 'Ask for venue and address') + sw('f_address_req', +s.f_address_req, 'Address is required', 'Only when venue & address is on') + sw('f_notes', +s.f_notes, 'Show "Anything we should know?" notes box') + '</div>' +
      area('event_types', 'Event types', 6, '(one per line — shown in the Event type menu)') + area('form_intro', 'Message at the top of the form', 2, '(optional, e.g. a holiday special)') + '</div></section>' +
      '<section class="fa-card"><h2>Deposits, discounts &amp; tax</h2><div class="fa-grid">' +
      '<div class="w2 fa-swbox">' + sw('deposit_on', +s.deposit_on, 'Let customers pay a deposit to secure the date') + '</div>' + inp('deposit_pct', 'Deposit %', 'number', 'min="1" max="99"') + inp('due_days', 'Invoice due after (days)', 'number', 'min="0"') +
      '<div class="w2 fa-swbox">' + sw('newclient_on', +s.newclient_on, 'Offer a new-client discount') + '</div>' + inp('newclient_pct', 'New-client discount %', 'number', 'min="0" max="100"') + '<span></span>' +
      '<div class="w2 fa-swbox">' + sw('tax_on', +s.tax_on, 'Add tax to bookings') + '</div>' + inp('tax_label', 'Tax name') + inp('tax_pct', 'Tax %', 'number', 'min="0" max="100" step="0.01"') + '</div></section>' +
      '<section class="fa-card"><h2>Availability</h2><div class="fa-grid">' + inp('per_day', 'Bookings per day', 'number', 'min="1"', '(a date closes once this many are paid)') + inp('min_notice_days', 'Minimum notice (days)', 'number', 'min="0"') +
      '<div class="w2"><b class="fa-lbl">Blocked dates</b><p class="fa-hint">Days you are not taking bookings.</p><div class="fa-dates" id="fa-dates"></div><div class="fa-adddate"><input type="date" class="fa-in" id="fa-newdate"><button type="button" class="fa-btn sm" id="fa-adddate">Block date</button></div></div></div></section>' +
      '<section class="fa-card"><h2>Terms &amp; messages</h2><div class="fa-grid">' + area('terms', 'Booking terms', 4, '(customers must agree; shown on invoices)') + area('thanks', 'Message on paid invoices', 2) + '</div></section>' +
      '<section class="fa-card"><h2>Business details</h2><div class="fa-grid">' + inp('business_name', 'Business name') + inp('business_phone', 'Phone') + inp('business_email', 'Email', 'email') + inp('notify_email', 'Send booking alerts to', 'email') + area('business_addr', 'Address (on invoices)', 2) + inp('invoice_prefix', 'Invoice number prefix', 'text', 'maxlength="8"') + '</div></section>' +
      '<div class="fa-savebar"><span class="fa-dirty">Unsaved changes</span><button class="fa-btn red" type="submit">Save booking form</button></div></form>';
    var blocked = S.blocked.slice();
    function drawDates() {
      $('#fa-dates').innerHTML = blocked.length ? blocked.map(function (d) { return '<span class="fa-datechip">' + esc(new Date(d + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })) + '<button type="button" data-d="' + d + '" aria-label="Unblock">×</button></span>'; }).join('') : '<span class="fa-hint">No blocked dates.</span>';
    }
    drawDates();
    var f = $('#fa-form');
    function mark() { dirty.form = true; f.classList.add('is-dirty'); }
    f.addEventListener('input', mark); f.addEventListener('change', mark);
    $('#fa-adddate').addEventListener('click', function () { var d = $('#fa-newdate').value; if (d && blocked.indexOf(d) < 0) { blocked.push(d); blocked.sort(); drawDates(); mark(); } $('#fa-newdate').value = ''; });
    $('#fa-dates').addEventListener('click', function (e) { var b = e.target.closest('[data-d]'); if (b) { blocked = blocked.filter(function (x) { return x !== b.dataset.d; }); drawDates(); mark(); } });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var out = {};
      $$('input[name], textarea[name]', f).forEach(function (el) { out[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; });
      var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Saving…';
      api('settings', 'POST', { settings: out, blocked: blocked }).then(function (r) {
        S.settings = r.settings; S.blocked = r.blocked; dirty.form = false; f.classList.remove('is-dirty'); toast('Booking form saved');
      }).catch(fail).then(function () { btn.disabled = false; btn.textContent = 'Save booking form'; });
    });
  }

  /* =================== SETTINGS: shared bits =================== */
  /* =================== ⚡ SPEED =================== */
  var SP = null;
  function renderSpeed() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>⚡ Speed</h1><p>Make the website load fast for your visitors. The recommended settings are already on — test your speed, clear the cache after big changes, and tidy the database now and then.</p></div></div>' + setNav('speed') + '<div class="fa-loading">Loading…</div>';
    api('speed').then(function (r) { SP = r; drawSpeed(v); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load: ' + e.message; });
  }
  var SPOPT = [
    ['woo', 'Load shop files only on shop pages', 'WooCommerce\'s styles and scripts load only on checkout, cart and account pages instead of every page (saves ~150 KB).'],
    ['blocks', 'Skip unused WordPress block styles', 'Pages built with the theme or Elementor don\'t need the block-editor stylesheet (saves ~140 KB).'],
    ['webp', 'Serve WebP photos', 'Your site photos in the modern WebP format — the same look, about 40% smaller.'],
    ['lazy', 'Lazy-load images', 'Photos further down the page load as visitors scroll, so the top shows up sooner.'],
    ['migrate', 'Remove jQuery Migrate', 'An old compatibility script that modern themes and Elementor don\'t need.'],
    ['emoji', 'Remove emoji & embed scripts', 'WordPress adds these to every page; your site doesn\'t use them.'],
    ['attribution', 'Turn off WooCommerce order tracking script', 'Stops the "order attribution" tracker loading on every page.'],
    ['heartbeat', 'Quieter background checks', 'Stops WordPress\'s "heartbeat" pinging the server from visitors\' browsers.'],
    ['revisions', 'Keep 8 revisions per page', 'Stops the database growing with hundreds of old page versions.']
  ];
  function drawSpeed(v) {
    var st = SP.settings, lsc = SP.lsc, ca = SP.cache, db = SP.db, dbn = db.revisions + db.autodrafts + db.spam + db.transients + db.trash;
    var cacheLine = lsc.active ? '<span class="fa-pill p-paid">LiteSpeed Cache is on</span> <span class="fa-hint">Your pages are cached by LiteSpeed Cache. <a href="' + esc(lsc.settings) + '">Its settings ↗</a></span>'
      : (+st.cache ? '<span class="fa-pill p-paid">Built-in cache is on</span> <span class="fa-hint">' + ca.pages + ' page' + (ca.pages === 1 ? '' : 's') + ' saved (' + ca.kb + ' KB) · refreshed every ' + st.ttl + ' hr' + (st.ttl > 1 ? 's' : '') + ' and whenever you change something.</span>' : '<span class="fa-pill p-cancelled">Page cache is off</span> <span class="fa-hint">Every visit rebuilds the page — turn the cache on.</span>');
    v.innerHTML = v.querySelector('.fa-head').outerHTML + setNav('speed') +
      '<section class="fa-card fa-sp-test"><div class="fa-sp-hd"><div><h2>Speed test</h2><p class="fa-hint">Loads your main pages like a visitor would — the first visit, then the fast cached visit.</p></div><div class="fa-set-btns"><button type="button" class="fa-btn red" data-act="sptest">▶ Test my site speed</button><a class="fa-btn ghost" href="' + esc(SP.pagespeed) + '" target="_blank" rel="noopener">Google PageSpeed ↗</a></div></div><div class="fa-sp-res"></div></section>' +
      '<section class="fa-card"><h2>Page cache</h2><p>' + cacheLine + '</p>' +
        (!lsc.active ? '<label class="fa-sw"><input type="checkbox" data-sp="cache"' + (+st.cache ? ' checked' : '') + '><i></i><span><b>Built-in page cache</b><small>Saves a ready-made copy of each page for visitors, so it loads instantly. Logged-in customers, your account pages, checkout, invoices and DJ Admin are never cached.</small></span></label>' +
          '<label class="fa-w-f" style="max-width:260px;margin-top:10px"><span class="fa-lbl">Refresh saved pages every</span><select class="fa-in" data-sp="ttl">' + [1, 3, 6, 12].map(function (h) { return '<option value="' + h + '"' + (+st.ttl === h ? ' selected' : '') + '>' + h + ' hour' + (h > 1 ? 's' : '') + '</option>'; }).join('') + '</select></label>' : '') +
        '<div class="fa-set-btns" style="margin-top:14px"><button type="button" class="fa-btn" data-act="sppurge">🧹 Clear cache now</button>' +
        (!lsc.active && lsc.canInstall ? '<button type="button" class="fa-btn ghost" data-act="splsc">' + (lsc.installed ? 'Switch on LiteSpeed Cache' : 'Install LiteSpeed Cache (free)') + '</button>' : '') + '</div>' +
        (!lsc.active && ca.server === 'LiteSpeed' ? '<p class="fa-hint" style="margin:10px 0 0">💡 Your host runs a LiteSpeed server, so the free <b>LiteSpeed Cache</b> plugin is the fastest option of all. One click installs it; the built-in cache then steps aside.</p>' : '') + '</section>' +
      '<section class="fa-card"><h2>Optimizations <small class="fa-hint">recommended — all on</small></h2><div class="fa-sp-opts">' +
        SPOPT.map(function (o) { return '<label class="fa-sw"><input type="checkbox" data-sp="' + o[0] + '"' + (+st[o[0]] ? ' checked' : '') + '><i></i><span><b>' + esc(o[1]) + '</b><small>' + esc(o[2]) + (o[0] === 'webp' ? ' (' + SP.webp.done + ' of ' + SP.webp.of + ' theme photos ready)' : '') + '</small></span></label>'; }).join('') +
        '</div><div class="fa-w-actions"><button type="button" class="fa-btn red" data-act="spsave">Save speed settings</button><span class="fa-dirty" hidden>Unsaved changes</span></div></section>' +
      '<section class="fa-card"><h2>Database clean-up</h2><p class="fa-hint">' + (dbn ? 'Found <b>' + db.revisions + '</b> page revisions, <b>' + db.autodrafts + '</b> auto-drafts, <b>' + db.trash + '</b> items in the trash, <b>' + db.spam + '</b> spam comments and <b>' + db.transients + '</b> expired temporary records.' : 'Your database is tidy.') + ' Bookings, invoices and customers are never touched; the latest 5 versions of each page are kept.</p>' +
        '<button type="button" class="fa-btn" data-act="spclean"' + (dbn ? '' : ' disabled') + '>Clean up database</button></section>' +
      '<p class="fa-hint">Server: ' + esc(ca.server || '—') + ' · PHP ' + esc(SP.php) + ' · WordPress ' + esc(SP.wp) + '</p>';
    var dirty = v.querySelector('.fa-dirty');
    v.onchange = function (e) { if (e.target.dataset.sp) { dirty.hidden = false; if (e.target.dataset.sp === 'cache' || e.target.dataset.sp === 'ttl') saveSp(); } };
    function vals() { var o = {}; $$('[data-sp]', v).forEach(function (el) { o[el.dataset.sp] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; }); Object.keys(st).forEach(function (k) { if (!(k in o)) o[k] = st[k]; }); return o; }
    function saveSp() { var b = v.querySelector('[data-act=spsave]'); b.disabled = true; api('speed', 'POST', vals()).then(function (r) { SP = r; toast('Speed settings saved — cache cleared'); drawSpeed(v); }).catch(function (er) { b.disabled = false; fail(er); }); }
    v.onclick = function (e) {
      var a = e.target.closest('[data-act]'); if (!a) return;
      var act = a.dataset.act;
      if (act === 'spsave') return saveSp();
      if (act === 'sppurge' || act === 'spclean' || act === 'splsc') {
        if (act === 'splsc' && !confirm('Install and switch on the free LiteSpeed Cache plugin from WordPress.org?')) return;
        a.disabled = true; var l = a.textContent; a.textContent = act === 'splsc' ? 'Installing…' : 'Working…';
        api({ sppurge: 'speed/purge', spclean: 'speed/clean', splsc: 'speed/lscache' }[act], 'POST', {}).then(function (r) { SP = r; toast(r.message); drawSpeed(v); }).catch(function (er) { a.disabled = false; a.textContent = l; fail(er); });
        return;
      }
      if (act === 'sptest') {
        a.disabled = true; a.textContent = 'Testing… (about 20 seconds)';
        var box = v.querySelector('.fa-sp-res'); box.innerHTML = '<div class="fa-loading">Loading your pages…</div>';
        api('speed/test', 'POST', {}).then(function (r) {
          a.disabled = false; a.textContent = '▶ Test again';
          var grade = function (ms) { return ms < 600 ? 'g' : (ms < 1500 ? 'y' : 'r'); };
          box.innerHTML = '<div class="fa-sp-rows"><div class="fa-sp-row th"><span>Page</span><span>First visit</span><span>Cached visit</span><span>Size</span><span>Files</span></div>' + r.rows.map(function (x) {
            var a1 = x.runs[0] || {}, a2 = x.runs[1] || a1;
            if (a1.err) return '<div class="fa-sp-row"><span><b>' + esc(x.page) + '</b></span><span class="r" style="grid-column:span 4">Couldn\'t load: ' + esc(a1.err) + '</span></div>';
            return '<div class="fa-sp-row"><span><b>' + esc(x.page) + '</b></span><span class="' + grade(a1.ms) + '">' + (a1.ms / 1000).toFixed(2) + ' s</span><span class="' + grade(a2.ms) + '">' + (a2.ms / 1000).toFixed(2) + ' s <small>' + esc(a2.cache) + '</small></span><span>' + a2.kb + ' KB</span><span><small>' + a2.css + ' css · ' + a2.js + ' js · ' + a2.img + ' img</small></span></div>';
          }).join('') + '</div><p class="fa-hint" style="margin:8px 0 0">Measured from your server. <span class="g">Green</span> under 0.6 s · <span class="y">yellow</span> under 1.5 s · <span class="r">red</span> slower. For the full picture on phones, use Google PageSpeed.</p>';
        }).catch(function (er) { a.disabled = false; a.textContent = '▶ Test my site speed'; box.innerHTML = ''; fail(er); });
      }
    };
  }
  function setNav(on) {
    return '<nav class="fa-seg fa-setnav" aria-label="Settings sections">' + [['settings', 'General & widgets'], ['security', 'SSL & security'], ['messages', 'Emails & texts'], ['seo', 'SEO'], ['speed', '⚡ Speed']].map(function (x) { return '<a href="#' + x[0] + '" class="' + (x[0] === on ? 'on' : '') + '">' + x[1] + '</a>'; }).join('') + '</nav>';
  }
  function ckList(ck) {
    var col = ck.score >= 85 ? 'ok' : ck.score >= 60 ? 'mid' : 'bad';
    return '<div class="fa-score"><div class="fa-score-n s-' + col + '"><b>' + ck.score + '</b><small>/ 100</small></div><ul class="fa-ck">' + ck.items.map(function (i) {
      return '<li class="ck-' + i.level + '"><i aria-hidden="true">' + (i.ok ? '✓' : i.level === 'info' ? 'i' : '!') + '</i><div><b>' + esc(i.title) + '</b><span>' + esc(i.detail) + '</span>' + (!i.ok && i.fix ? '<em>' + esc(i.fix) + '</em>' : '') + '</div></li>';
    }).join('') + '</ul></div>';
  }
  function num2(name, val, label, hint, attr) { return '<label class="fa-w-f"><span class="fa-lbl">' + esc(label) + '</span><input class="fa-in" type="number" name="' + name + '" value="' + esc(val) + '" ' + (attr || 'min="0"') + '>' + (hint ? '<small class="fa-hint">' + esc(hint) + '</small>' : '') + '</label>'; }
  function txt2(name, val, label, hint, wide, ph) { return '<label class="fa-w-f' + (wide ? ' w2' : '') + '"><span class="fa-lbl">' + esc(label) + '</span><input class="fa-in" name="' + name + '" value="' + esc(val || '') + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '') + '>' + (hint ? '<small class="fa-hint">' + esc(hint) + '</small>' : '') + '</label>'; }
  function area2(name, val, label, hint, rows, cnt) { return '<label class="fa-w-f w2"><span class="fa-lbl">' + esc(label) + (cnt ? ' <small class="fa-cnt" data-cnt="' + cnt + '"></small>' : '') + '</span><textarea class="fa-in" name="' + name + '" rows="' + (rows || 3) + '">' + esc(val || '') + '</textarea>' + (hint ? '<small class="fa-hint">' + esc(hint) + '</small>' : '') + '</label>'; }
  function counters(root) { $$('[data-cnt]', root).forEach(function (c) { var el = c.closest('label').querySelector('input,textarea'), lim = c.dataset.cnt.split('-'), n = el.value.length; c.textContent = n + ' characters' + (n ? (n < +lim[0] ? ' · a bit short' : n > +lim[1] ? ' · too long, Google cuts it' : ' · good') : ''); c.className = 'fa-cnt ' + (n && n >= +lim[0] && n <= +lim[1] ? 'good' : n ? 'warn' : ''); }); }
  function formVals(fm) { var o = {}; $$('[name]', fm).forEach(function (el) { if (el.name.indexOf('pg-') === 0) return; o[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; }); return o; }
  function uploadInto(inputEl, file, done) {
    var fd = new FormData(); fd.append('file', file);
    api('upload', 'POST', fd, true).then(function (r) { inputEl.value = r.url; inputEl.dispatchEvent(new Event('input', { bubbles: true })); toast('Photo uploaded — remember to save'); if (done) done(r.url); }).catch(fail);
  }
  function imgField(name, val, label, hint) {
    return '<div class="fa-w-f w2 fa-w-img"><span class="fa-lbl">' + esc(label) + '</span><div class="fa-w-imgrow"><span class="fa-w-thumb"' + (val ? ' style="background-image:url(\'' + esc(val) + '\')"' : '') + '>' + (val ? '' : 'No photo') + '</span><div class="fa-w-imgctl"><input class="fa-in" name="' + name + '" placeholder="Photo link (or upload)" value="' + esc(val || '') + '" data-img><label class="fa-btn sm">Upload photo<input type="file" accept="image/*" data-up hidden></label>' + (hint ? '<small class="fa-hint">' + esc(hint) + '</small>' : '') + '</div></div></div>';
  }
  function bindImgs(root, markFn) {
    root.addEventListener('change', function (e) { var t = e.target; if (t.dataset.up !== undefined && t.files && t.files[0]) { var inp = t.closest('.fa-w-img').querySelector('[data-img]'); uploadInto(inp, t.files[0]); t.value = ''; } });
    root.addEventListener('input', function (e) { var t = e.target; if (t.dataset.img !== undefined) { var th = t.closest('.fa-w-img').querySelector('.fa-w-thumb'); th.style.backgroundImage = t.value ? 'url(' + t.value + ')' : ''; th.textContent = t.value ? '' : 'No photo'; } });
  }

  /* =================== SSL & SECURITY =================== */
  var SEC = null, secLog = 'all';
  function renderSecurity() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>SSL &amp; security</h1><p>Keep the site on a secure address and stop hackers, password guessers and spammers. Changes go live as soon as you save.</p></div></div>' + setNav('security') + '<div class="fa-loading">Checking your site…</div>';
    api('security').then(function (r) { SEC = r; drawSecurity(v); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load: ' + e.message; });
  }
  function drawSecurity(v) {
    var st = SEC.settings, c = SEC.cert, https = /^https:/.test(SEC.home);
    var days = c.days, dcls = days == null ? '' : days > 30 ? 'ok' : days > 14 ? 'mid' : 'bad';
    var ssl = '<section class="fa-card"><h2>SSL certificate</h2><div class="fa-ssl">' +
      '<div class="fa-ssl-st ' + (c.valid || SEC.https ? 's-ok' : 's-bad') + '"><span class="fa-lock" aria-hidden="true"></span><div><b>' + (c.valid ? 'Secure — HTTPS is working' : SEC.https ? 'HTTPS is working' : (c.error && /test copy/.test(c.error) ? 'Test copy — no certificate' : 'No valid certificate found')) + '</b><small>' + esc(c.host) + (https ? ' · site address uses https://' : ' · site address uses http://') + '</small></div></div>' +
      (c.valid ? '<div class="fa-ssl-grid"><div><small>Issued by</small><b>' + esc(c.issuer || '—') + '</b></div><div><small>Expires</small><b>' + esc(new Date(c.expires * 1000).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })) + '</b></div><div><small>Days left</small><b class="d-' + dcls + '">' + days + '</b></div></div>' : (c.error ? '<p class="fa-hint">' + esc(c.error) + '</p>' : '')) +
      '<p class="fa-hint">Your certificate comes free from your web host (Let\'s Encrypt) and renews by itself every 90 days. If it ever fails: hosting control panel → <b>SSL/TLS</b> → Issue / Renew.</p>' +
      '<button type="button" class="fa-btn sm" data-act="recheck">Check again</button></div>' +
      '<div class="fa-swbox">' + sw('force_https', +st.force_https, 'Always use HTTPS', 'Sends every visitor to the secure https:// address.') + sw('hsts', +st.hsts, 'Tell browsers to only use HTTPS (HSTS)', 'Browsers remember for a year — stops downgrade attacks on public Wi-Fi.') + sw('mixed_fix', +st.mixed_fix, 'Fix insecure links and photos', 'Rewrites old http:// links to this site so the padlock never breaks.') + sw('ssl_alert', +st.ssl_alert, 'Email me if the certificate is about to expire', '14 days before, to your booking-alert email.') + '</div></section>';
    var prot = '<section class="fa-card"><h2>Hacker protection</h2><div class="fa-swbox">' +
      sw('firewall', +st.firewall, 'Firewall', 'Blocks requests that try SQL injection, script injection, folder tricks or reading secret files.') +
      sw('bad_bots', +st.bad_bots, 'Block hacking tools', 'Stops known scanners (WPScan, sqlmap, Nikto…).') +
      sw('headers', +st.headers, 'Browser security headers', 'Stops your pages being framed by other sites (click-jacking) and file-type tricks.') +
      sw('block_enum', +st.block_enum, 'Hide usernames', 'Hackers can\'t list your login names from the public user list or ?author= links.') +
      sw('hide_version', +st.hide_version, 'Hide software versions', 'Removes WordPress, WooCommerce, Elementor and PHP version numbers from your pages.') +
      sw('no_xmlrpc', +st.no_xmlrpc, 'Switch off XML-RPC', 'An old remote-login door that bots use to guess passwords.') +
      sw('no_file_edit', +st.no_file_edit, 'Switch off the code editor', 'Nobody — not even someone who steals a password — can edit plugin or theme code from the dashboard.') +
      sw('no_comments', +st.no_comments, 'Switch off blog comments', 'Your site doesn\'t use comments; this removes a big spam target.') + '</div></section>';
    var login = '<section class="fa-card"><h2>Login protection</h2><div class="fa-swbox">' + sw('login_limit', +st.login_limit, 'Lock out after too many wrong passwords', 'Works on the customer login and the WordPress login.') + '</div><div class="fa-w-grid">' +
      num2('login_max', st.login_max, 'Wrong passwords allowed', 'Then that address is locked out.', 'min="3" max="50"') + num2('lockout_min', st.lockout_min, 'Lockout time (minutes)', '', 'min="1" max="1440"') + '</div><div class="fa-swbox">' +
      sw('generic_errors', +st.generic_errors, 'Don\'t say whether the username exists', 'The WordPress login just says "not right" instead of "unknown username".') + sw('lock_email', +st.lock_email, 'Email me when someone is locked out') + '</div></section>';
    var spam = '<section class="fa-card"><h2>Spam protection</h2><div class="fa-swbox">' + sw('spam', +st.spam, 'Spam filter', 'Checks the booking form, contact form and account sign-up. Hidden robot traps are always on.') + '</div><div class="fa-w-grid">' +
      num2('spam_links', st.spam_links, 'Most links allowed in a message', 'Spammers paste lots of links.', 'min="0" max="20"') + num2('spam_min_secs', st.spam_min_secs, 'Fastest a person can send the contact form (seconds)', 'Robots fill forms instantly.', 'min="0" max="60"') +
      area2('spam_words', st.spam_words, 'Blocked words (one per line)', 'Messages containing any of these are stopped.', 4) + '</div></section>';
    var fw = '<section class="fa-card"><h2>Blocked IP addresses</h2><p class="fa-hint">Visitors from these addresses can\'t open the site. Your address right now is <b>' + esc(SEC.ip) + '</b> (never block it).</p>' + area2('blocked_ips', st.blocked_ips, 'One per line', '', 3) + '</section>';
    var types = { blocked: 'Blocked', lockout: 'Lockout', login: 'Wrong password', spam: 'Spam', ssl: 'SSL' };
    var logs = SEC.log.filter(function (l) { return secLog === 'all' || l.type === secLog || (secLog === 'login' && l.type === 'lockout'); });
    var logCard = '<section class="fa-card"><div class="fa-log-hd"><h2>Security log</h2><button type="button" class="fa-btn sm ghost" data-act="clrlog"' + (SEC.log.length ? '' : ' hidden') + '>Clear log</button></div><div class="fa-chips">' +
      [['all', 'All'], ['blocked', 'Blocked'], ['login', 'Logins'], ['spam', 'Spam']].map(function (x) { var n = x[0] === 'all' ? SEC.log.length : SEC.log.filter(function (l) { return l.type === x[0] || (x[0] === 'login' && l.type === 'lockout'); }).length; return '<button type="button" class="fa-chip' + (secLog === x[0] ? ' on' : '') + '" data-lf="' + x[0] + '">' + x[1] + ' <em>' + n + '</em></button>'; }).join('') + '</div>' +
      (logs.length ? '<div class="fa-slog">' + logs.slice(0, 60).map(function (l) {
        var bl = SEC.settings.blocked_ips.split('\n').indexOf(l.ip) > -1;
        return '<div class="fa-slog-r"><span class="fa-slog-t">' + esc(new Date(l.t * 1000).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })) + '</span><span class="fa-pill p-' + (l.type === 'blocked' || l.type === 'lockout' ? 'cancelled' : l.type === 'spam' ? 'unpaid' : 'deposit') + '">' + esc(types[l.type] || l.type) + '</span><span class="fa-slog-d">' + esc(l.d) + '</span><span class="fa-slog-ip">' + esc(l.ip || '') + (l.ip && l.ip !== SEC.ip ? ' <button type="button" class="fa-btn sm ' + (bl ? 'ghost' : 'danger') + '" data-ip="' + esc(l.ip) + '" data-un="' + (bl ? 1 : 0) + '">' + (bl ? 'Unblock' : 'Block') + '</button>' : '') + '</span></div>';
      }).join('') + '</div>' : '<p class="fa-hint" style="margin-top:12px">Nothing here yet — blocked attacks, lockouts and stopped spam will show up here.</p>') + '</section>';
    v.innerHTML = '<div class="fa-head"><div><h1>SSL &amp; security</h1><p>Keep the site on a secure address and stop hackers, password guessers and spammers. Changes go live as soon as you save.</p></div></div>' + setNav('security') +
      '<section class="fa-card"><h2>Security check</h2>' + ckList(SEC.check) + '</section>' +
      '<form id="fa-sec" class="fa-cards fa-sec" novalidate>' + ssl + prot + login + spam + fw + '<div class="fa-savebar"><span class="fa-dirty">Unsaved changes</span><button class="fa-btn red" type="submit">Save security settings</button></div></form>' + logCard;
    var fm = $('#fa-sec', v);
    function mark() { dirty.sec = true; fm.classList.add('is-dirty'); }
    fm.addEventListener('input', mark); fm.addEventListener('change', mark);
    fm.addEventListener('submit', function (e) {
      e.preventDefault(); var b = $('[type=submit]', fm); b.disabled = true; b.textContent = 'Saving…';
      api('security', 'POST', { settings: formVals(fm) }).then(function (r) { SEC = r; dirty.sec = false; drawSecurity(v); toast(r.notice || 'Security settings saved', !!r.notice); }).catch(function (er) { b.disabled = false; b.textContent = 'Save security settings'; fail(er); });
    });
    v.onclick = function (e) {
      var t = e.target;
      if (t.closest('[data-act=recheck]')) { t.disabled = true; t.textContent = 'Checking…'; api('security/recheck', 'POST', {}).then(function (r) { SEC = r; drawSecurity(v); toast('Certificate checked'); }).catch(function (er) { t.disabled = false; t.textContent = 'Check again'; fail(er); }); return; }
      var lf = t.closest('[data-lf]'); if (lf) { secLog = lf.dataset.lf; var y = window.scrollY; drawSecurity(v); window.scrollTo(0, y); return; }
      var ipb = t.closest('[data-ip]');
      if (ipb) { if (dirty.sec && !confirm('Save your other changes first? Unsaved changes will be lost.')) return; ipb.disabled = true; api('security/block', 'POST', { ip: ipb.dataset.ip, unblock: +ipb.dataset.un }).then(function (r) { SEC = r; dirty.sec = false; var y = window.scrollY; drawSecurity(v); window.scrollTo(0, y); toast(+ipb.dataset.un ? 'Unblocked ' + ipb.dataset.ip : 'Blocked ' + ipb.dataset.ip); }).catch(function (er) { ipb.disabled = false; fail(er); }); return; }
      if (t.closest('[data-act=clrlog]')) { if (!confirm('Clear the security log?')) return; api('security/clear-log', 'POST', {}).then(function (r) { SEC = r; drawSecurity(v); toast('Log cleared'); }).catch(fail); }
    };
  }

  /* =================== SEO =================== */
  var SEO = null, seoOpen = -1;
  function renderSeo() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>SEO</h1><p>How your site shows up on Google, Facebook, WhatsApp and X — page titles, descriptions, business details and search-engine connections.</p></div></div>' + setNav('seo') + '<div class="fa-loading">Loading SEO…</div>';
    api('seo').then(function (r) { SEO = r; drawSeo(v); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load: ' + e.message; });
  }
  function gPreview(title, url, desc) { return '<div class="fa-gp"><small>' + esc(url.replace(/^https?:\/\//, '').replace(/\/$/, '').replace(/\//g, ' › ')) + '</small><b>' + esc(title.length > 62 ? title.slice(0, 60) + '…' : title) + '</b><p>' + esc(desc.length > 158 ? desc.slice(0, 156) + '…' : desc) + '</p></div>'; }
  function drawSeo(v) {
    var st = SEO.settings;
    var site = '<section class="fa-card"><h2>Home page on Google</h2>' + (SEO.other ? '<div class="fa-warn">' + esc(SEO.other) + ' is active, so it handles titles and descriptions. The business info, sitemap and verification settings below still work.</div>' : '') +
      '<div class="fa-swbox">' + sw('public', +SEO.public, 'Let search engines find the site', 'Turn off only while the site is being built.') + sw('on', +st.on, 'Use these SEO settings', 'Titles, descriptions and share previews.') + '</div>' +
      '<div class="fa-gp-wrap" data-gp="home">' + gPreview(st.home_title, SEO.site, st.home_desc) + '</div><div class="fa-w-grid">' +
      '<label class="fa-w-f w2"><span class="fa-lbl">Home page title <small class="fa-cnt" data-cnt="30-65"></small></span><input class="fa-in" name="home_title" value="' + esc(st.home_title) + '"></label>' +
      area2('home_desc', st.home_desc, 'Home page description', 'The grey text under your link on Google.', 3, '70-160') +
      area2('default_desc', st.default_desc, 'Description for other pages', 'Used on any page without its own description.', 2, '70-160') +
      txt2('sep', st.sep, 'Title separator', 'Between page name and site name, e.g. "About – Dj Payne Live".') + txt2('twitter', st.twitter, 'X / Twitter username', '', false, '@djpaynedaledgen') +
      imgField('share_image', st.share_image, 'Share image', 'Shown when someone shares your site on Facebook, WhatsApp or X. Best size 1200 × 630.') + '</div></section>';
    var biz = '<section class="fa-card"><h2>Business info for Google</h2><p class="fa-hint">Helps Google show your phone, address, hours and prices in search and Maps. Phone, email and social links come from Settings → General.</p><div class="fa-swbox">' +
      sw('schema', +st.schema, 'Share business info with Google') + sw('offers_schema', +st.offers_schema, 'Include packages & prices', 'From Products & packages.') + sw('faq_schema', +st.faq_schema, 'FAQ answers in Google results', 'From the FAQ page.') + '</div><div class="fa-w-grid">' +
      '<label class="fa-w-f"><span class="fa-lbl">Business type</span><select class="fa-in" name="biz_type">' + Object.keys(SEO.types).map(function (k) { return '<option value="' + k + '"' + (st.biz_type === k ? ' selected' : '') + '>' + esc(SEO.types[k]) + '</option>'; }).join('') + '</select></label>' +
      txt2('price_range', st.price_range, 'Price range', '$ to $$$$') + txt2('street', st.street, 'Street', '', true) + txt2('city', st.city, 'City') + txt2('region', st.region, 'Island / region') + txt2('postal', st.postal, 'Postal code') + txt2('country', st.country, 'Country code', 'BS = The Bahamas') + txt2('area', st.area, 'Area you serve') +
      area2('hours', st.hours, 'Opening hours (one line each)', 'Format: Mo-Sa 08:00-20:00 · Su 12:00-17:00', 2) + txt2('lat', st.lat, 'Map latitude (optional)', 'Right-click your spot in Google Maps to copy it.') + txt2('lng', st.lng, 'Map longitude (optional)') + '</div></section>';
    var eng = '<section class="fa-card"><h2>Search engines &amp; analytics</h2><div class="fa-swbox">' + sw('sitemap', +st.sitemap, 'XML sitemap', 'A list of your pages for Google: ' + SEO.sitemap) + '</div><div class="fa-w-grid">' +
      txt2('google_verify', st.google_verify, 'Google Search Console code', 'Search Console → Add property → HTML tag → paste the code (or the whole tag).', true) +
      txt2('bing_verify', st.bing_verify, 'Bing Webmaster code', '', true) + txt2('ga4', st.ga4, 'Google Analytics ID', 'Starts with G- (visits from logged-in staff aren\'t counted).', false, 'G-XXXXXXX') + '</div>' +
      '<p class="fa-hint" style="margin-top:10px"><a href="' + esc(SEO.sitemap) + '" target="_blank" rel="noopener">Open sitemap ↗</a> · <a href="' + esc(SEO.site) + 'robots.txt" target="_blank" rel="noopener">robots.txt ↗</a> · <a href="https://search.google.com/test/rich-results?url=' + encodeURIComponent(SEO.site) + '" target="_blank" rel="noopener">Test with Google ↗</a></p></section>';
    var pages = '<section class="fa-card"><h2>Pages</h2><p class="fa-hint">Give each page its own Google title and description. Leave empty to use the page name and the general description.</p><div class="fa-seo-pages">' + SEO.pages.map(function (p, i) {
      var on = seoOpen === i;
      return '<div class="fa-w' + (on ? ' open' : '') + '" data-pi="' + i + '"><button type="button" class="fa-w-hd" data-act="ptoggle"><span class="fa-w-t"><b>' + esc(p.name) + '</b><small>' + esc((p.title || '') + (p.title && p.desc ? ' · ' : '') + (p.desc || (p.home ? 'Uses the home page settings above' : 'Uses the general description'))) + '</small></span><span class="fa-w-p">' + (p.noindex ? '<span class="fa-pill p-cancelled">Hidden from Google</span>' : p.desc ? '<span class="fa-pill p-paid">Done</span>' : '') + '</span><i class="fa-w-chev"></i></button>' +
        '<div class="fa-w-bd"' + (on ? '' : ' hidden') + '><div class="fa-gp-wrap" data-gp="' + i + '">' + gPreview(p.title || (p.home ? st.home_title : p.name + ' ' + st.sep + ' Dj Payne Live'), p.url, p.desc || (p.home ? st.home_desc : st.default_desc)) + '</div><div class="fa-w-grid">' +
        '<label class="fa-w-f w2"><span class="fa-lbl">Google title <small class="fa-cnt" data-cnt="30-65"></small></span><input class="fa-in" name="pg-title-' + i + '" value="' + esc(p.title) + '" placeholder="' + esc(p.home ? st.home_title : p.name + ' ' + st.sep + ' Dj Payne Live') + '"></label>' +
        '<label class="fa-w-f w2"><span class="fa-lbl">Description <small class="fa-cnt" data-cnt="70-160"></small></span><textarea class="fa-in" name="pg-desc-' + i + '" rows="2" placeholder="' + esc(p.home ? st.home_desc : st.default_desc) + '">' + esc(p.desc) + '</textarea></label>' +
        '<div class="fa-w-f w2 fa-w-img"><span class="fa-lbl">Share image for this page (optional)</span><div class="fa-w-imgrow"><span class="fa-w-thumb"' + (p.image ? ' style="background-image:url(\'' + esc(p.image) + '\')"' : '') + '>' + (p.image ? '' : 'Default') + '</span><div class="fa-w-imgctl"><input class="fa-in" name="pg-image-' + i + '" value="' + esc(p.image) + '" placeholder="Uses the main share image" data-img><label class="fa-btn sm">Upload photo<input type="file" accept="image/*" data-up hidden></label></div></div></div>' +
        '<label class="fa-sw fa-w-f"><input type="checkbox" name="pg-noindex-' + i + '"' + (p.noindex ? ' checked' : '') + '><i></i><span><b>Hide this page from Google</b><small>For thank-you or private pages.</small></span></label>' +
        '<a class="fa-link" href="' + esc(p.url) + '" target="_blank" rel="noopener">View page ↗</a></div></div></div>';
    }).join('') + '</div></section>';
    v.innerHTML = '<div class="fa-head"><div><h1>SEO</h1><p>How your site shows up on Google, Facebook, WhatsApp and X — page titles, descriptions, business details and search-engine connections.</p></div></div>' + setNav('seo') +
      '<section class="fa-card"><h2>SEO check</h2>' + ckList(SEO.check) + '</section>' +
      '<form id="fa-seo" class="fa-cards" novalidate>' + site + pages + biz + eng + '<div class="fa-savebar"><span class="fa-dirty">Unsaved changes</span><button class="fa-btn red" type="submit">Save SEO settings</button></div></form>';
    var fm = $('#fa-seo', v);
    counters(fm); bindImgs(fm);
    function mark() { dirty.seo = true; fm.classList.add('is-dirty'); }
    function preview(el) {
      var w = el.closest('[data-pi]');
      if (!w) { if (/home_title|home_desc/.test(el.name)) $('[data-gp=home]', fm).innerHTML = gPreview(fm.home_title.value, SEO.site, fm.home_desc.value); return; }
      var i = +w.dataset.pi, p = SEO.pages[i], t = fm['pg-title-' + i], d = fm['pg-desc-' + i];
      $('[data-gp="' + i + '"]', fm).innerHTML = gPreview(t.value || t.placeholder, p.url, d.value || d.placeholder);
    }
    fm.addEventListener('input', function (e) { mark(); counters(fm); if (e.target.name) preview(e.target); });
    fm.addEventListener('change', mark);
    fm.addEventListener('click', function (e) {
      var tg = e.target.closest('[data-act=ptoggle]'); if (!tg) return;
      var w = tg.closest('[data-pi]'), bd = w.querySelector('.fa-w-bd'), open = bd.hidden;
      bd.hidden = !open; w.classList.toggle('open', open); seoOpen = open ? +w.dataset.pi : -1;
    });
    fm.addEventListener('submit', function (e) {
      e.preventDefault();
      var settings = formVals(fm), pages = SEO.pages.map(function (p, i) { return { id: p.id, title: fm['pg-title-' + i].value, desc: fm['pg-desc-' + i].value, image: fm['pg-image-' + i].value, noindex: fm['pg-noindex-' + i].checked ? 1 : 0 }; });
      var b = $('[type=submit]', fm); b.disabled = true; b.textContent = 'Saving…';
      api('seo', 'POST', { settings: settings, pages: pages }).then(function (r) { SEO = r; dirty.seo = false; var y = window.scrollY; drawSeo(v); window.scrollTo(0, y); toast('SEO settings saved'); }).catch(function (er) { b.disabled = false; b.textContent = 'Save SEO settings'; fail(er); });
    });
  }

  /* =================== EMAILS & TEXTS =================== */
  var MSG = null;
  var PH = [['{first}', 'First name'], ['{name}', 'Full name'], ['{number}', 'Invoice number'], ['{total}', 'Total'], ['{deposit}', 'Deposit'], ['{balance}', 'Balance due'], ['{event}', 'Event type'], ['{date}', 'Event date'], ['{venue}', 'Venue'], ['{link}', 'Invoice link'], ['{business}', 'Business name'], ['{phone}', 'Your phone'], ['{email}', 'Your email']];
  var SAMPLE = { '{first}': 'Kim', '{last}': 'Rolle', '{name}': 'Kim Rolle', '{number}': 'DJP-2027-0042', '{total}': '$1,450', '{deposit}': '$725', '{balance}': '$725', '{paid}': '$725', '{amount}': '$725', '{event}': 'Wedding', '{date}': 'Saturday, March 20, 2027', '{venue}': 'Baha Mar', '{link}': location.origin + '/invoice/…', '{phone}': '(242) 820-4246', '{email}': 'info@djpayne.live', '{pay_line}': 'Pay a $725 deposit by card to lock in your date, or pay in full.', '{pay_short}': 'A $725 deposit secures your date.', '{paid_line}': 'Your date is secured. Remaining balance: $725.', '{what}': 'New booking request' };
  function sample(t) { SAMPLE['{business}'] = MSG.business; return String(t || '').replace(/\{[a-z_]+\}/g, function (k) { return SAMPLE[k] != null ? SAMPLE[k] : k; }); }
  function renderMessages() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>Emails &amp; texts</h1><p>The emails your customers get, and the messages for sending invoices by text or WhatsApp.</p></div></div>' + setNav('messages') + '<div class="fa-loading">Loading…</div>';
    api('messages').then(function (r) { MSG = r; drawMessages(v); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load: ' + e.message; });
  }
  function drawMessages(v) {
    var st = MSG.settings, d = MSG.defaults;
    var ph = '<div class="fa-ph"><span class="fa-lbl">Tap to insert:</span>' + PH.map(function (p) { return '<button type="button" class="fa-chip" data-ph="' + p[0] + '" title="' + esc(p[0]) + '">' + esc(p[1]) + '</button>'; }).join('') + '</div>';
    function tpl(name, label, rows, kind) {
      return '<div class="fa-tpl" data-tpl="' + name + '" data-kind="' + (kind || 'text') + '"><label class="fa-w-f w2"><span class="fa-lbl">' + esc(label) + ' <button type="button" class="fa-link fa-reset1" data-reset="' + name + '">Reset</button></span>' + (rows ? '<textarea class="fa-in" name="' + name + '" rows="' + rows + '">' + esc(st[name]) + '</textarea>' : '<input class="fa-in" name="' + name + '" value="' + esc(st[name]) + '">') + '</label>' + (kind === 'none' ? '' : '<div class="fa-tpl-pv" data-pv="' + name + '"></div>') + '</div>';
    }
    var send = '<section class="fa-card"><h2>Sending email</h2>' +
      (MSG.smtp ? '<div class="fa-ok-note">✓ ' + esc(MSG.smtp) + ' is connected, so emails go out through your email account.</div>' : '<div class="fa-warn"><b>Emails may not be arriving.</b> Your website sends email by itself, and many inboxes reject or junk that. Install the free <b>FluentSMTP</b> plugin (WordPress → Plugins → Add New) and connect your Gmail, Outlook or hosting mailbox — then send a test below.</div>') +
      (MSG.last_error ? '<p class="fa-hint" style="color:#ff8a8d">Last email error (' + esc(new Date(MSG.last_error.t * 1000).toLocaleString()) + '): ' + esc(MSG.last_error.m) + '</p>' : '') +
      '<div class="fa-w-grid">' + txt2('from_name', st.from_name, 'Send emails as (name)', 'Empty = ' + MSG.business, false, MSG.business) + txt2('from_email', st.from_email, 'Send emails from (address)', 'Empty = ' + MSG.site_from + '. Use an address on your own domain, e.g. info@djpayne.live.', false, MSG.site_from) + '</div>' +
      '<p class="fa-hint">Booking alerts go to <b>' + esc(MSG.notify || '—') + '</b> (change it in Booking form → Business details).</p>' +
      '<div class="fa-test"><input class="fa-in" type="email" id="fa-testto" value="' + esc(MSG.me) + '" aria-label="Send test to"><button type="button" class="fa-btn" data-act="testmail">Send a test email</button></div></section>';
    var inv = '<section class="fa-card"><h2>Invoice email</h2><p class="fa-hint">Sent when a customer books online and when you click Email on a booking. The invoice table and a button to pay are added below your text.</p>' + ph +
      tpl('inv_subject', 'Subject', 0) + tpl('inv_body', 'Message', 7) + tpl('inv_btn', 'Button text', 0, 'none') + '</section>';
    var pay = '<section class="fa-card"><h2>Payment receipt email</h2><p class="fa-hint">Sent after each payment. Extra: {amount} = amount paid.</p>' + tpl('pay_subject', 'Subject', 0) + tpl('pay_body', 'Message', 5) + tpl('pay_btn', 'Button text', 0, 'none') + '</section>';
    var alert = '<section class="fa-card"><h2>Booking alert to you</h2>' + tpl('alert_subject', 'Subject', 0) + '<p class="fa-hint">{what} = "New booking request" or "Payment $… (Card)".</p></section>';
    var texts = '<section class="fa-card"><h2>Text &amp; WhatsApp messages</h2><p class="fa-hint">Used by the Text and WhatsApp buttons on each booking. Keep them short — {link} opens the invoice.</p>' + ph +
      tpl('sms_invoice', 'Invoice message', 3, 'sms') + tpl('sms_reminder', 'Balance reminder', 3, 'sms') + '</section>';
    v.innerHTML = '<div class="fa-head"><div><h1>Emails &amp; texts</h1><p>The emails your customers get, and the messages for sending invoices by text or WhatsApp.</p></div></div>' + setNav('messages') +
      '<form id="fa-msg" class="fa-cards" novalidate>' + send + inv + pay + alert + texts + '<div class="fa-savebar"><span class="fa-dirty">Unsaved changes</span><button class="fa-btn red" type="submit">Save emails &amp; texts</button></div></form>';
    var fm = $('#fa-msg', v), lastEl = null;
    function pv() { $$('[data-pv]', fm).forEach(function (p) { var k = p.dataset.pv, val = fm[k].value, kind = p.closest('[data-tpl]').dataset.kind; p.innerHTML = '<small>Preview</small>' + (kind === 'sms' ? '<div class="fa-bubble">' + esc(sample(val)) + '<em>' + sample(val).length + ' characters</em></div>' : '<div>' + esc(sample(val)).replace(/\n/g, '<br>') + '</div>'); }); }
    pv();
    function mark() { dirty.msg = true; fm.classList.add('is-dirty'); }
    fm.addEventListener('focusin', function (e) { if (e.target.matches('[data-tpl] input, [data-tpl] textarea')) lastEl = e.target; });
    fm.addEventListener('input', function () { mark(); pv(); });
    fm.addEventListener('click', function (e) {
      var c = e.target.closest('[data-ph]');
      if (c) { var sec = c.closest('section'), el = lastEl && sec.contains(lastEl) ? lastEl : sec.querySelector('[data-tpl] textarea, [data-tpl] input'); var a = el.selectionStart != null ? el.selectionStart : el.value.length; el.value = el.value.slice(0, a) + c.dataset.ph + el.value.slice(el.selectionEnd != null ? el.selectionEnd : a); el.focus(); el.setSelectionRange(a + c.dataset.ph.length, a + c.dataset.ph.length); mark(); pv(); return; }
      var rs = e.target.closest('[data-reset]'); if (rs) { e.preventDefault(); fm[rs.dataset.reset].value = d[rs.dataset.reset]; mark(); pv(); return; }
      var t = e.target.closest('[data-act=testmail]');
      if (t) { t.disabled = true; t.textContent = 'Sending…'; api('messages/test', 'POST', { to: $('#fa-testto', v).value.trim() }).then(function (r) { toast(r.message); }).catch(function (er) { toast(er.message, true); api('messages').then(function (r) { MSG.last_error = r.last_error; }); }).then(function () { t.disabled = false; t.textContent = 'Send a test email'; }); }
    });
    fm.addEventListener('submit', function (e) {
      e.preventDefault(); var b = $('[type=submit]', fm); b.disabled = true; b.textContent = 'Saving…';
      api('messages', 'POST', { settings: formVals(fm) }).then(function (r) { MSG = r; dirty.msg = false; BK = null; var y = window.scrollY; drawMessages(v); window.scrollTo(0, y); toast('Emails & texts saved'); }).catch(function (er) { b.disabled = false; b.textContent = 'Save emails & texts'; fail(er); });
    });
  }

  /* =================== SETTINGS =================== */
  var SITE = null, openW = '', wTab = 'content', wPage = {};
  var URL_HINT = 'Shortcuts: {book} booking page · {tel} phone · {youtube} · {home}/services/';
  function loadSite(force) { if (SITE && !force) return Promise.resolve(SITE); return api('site').then(function (r) { SITE = r; return r; }); }
  function renderSettings() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>Settings</h1><p>Your main settings first, then every website widget A–Z. Changes here are the same as Appearance → Customize and the Elementor widgets\' shared content.</p></div></div><div class="fa-loading">Loading settings…</div>';
    loadSite().then(function () { drawSettings(v); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load settings: ' + e.message; });
  }
  function fieldHTML(fd, val, attr) {
    var t = fd.type, a = attr + ' data-t="' + t + '"', lab = '<span class="fa-lbl">' + esc(fd.label) + '</span>';
    val = val == null ? '' : val;
    if (t === 'html') val = String(val).replace(/<em>([\s\S]*?)<\/em>/gi, '*$1*');
    if (t === 'toggle') return '<label class="fa-sw fa-w-f"><input type="checkbox" ' + a + (+val ? ' checked' : '') + '><i></i><span><b>' + esc(fd.label) + '</b></span></label>';
    if (t === 'select') return '<label class="fa-w-f">' + lab + '<select class="fa-in" ' + a + '>' + Object.keys(fd.options).map(function (k) { return '<option value="' + esc(k) + '"' + (String(val) === k ? ' selected' : '') + '>' + esc(fd.options[k]) + '</option>'; }).join('') + '</select></label>';
    if (t === 'textarea' || t === 'html' || t === 'css') return '<label class="fa-w-f w2">' + lab + '<textarea class="fa-in' + (t === 'css' ? ' fa-mono' : '') + '" rows="' + (t === 'css' ? 4 : (String(val).length > 140 ? 4 : 2)) + '" ' + a + '>' + esc(val) + '</textarea></label>';
    if (t === 'number') return '<label class="fa-w-f">' + lab + '<input class="fa-in" type="number" min="0" inputmode="numeric" value="' + esc(val) + '" ' + a + '></label>';
    if (t === 'color') return '<label class="fa-w-f">' + lab + '<span class="fa-color"><input type="color" value="' + esc(/^#[0-9a-f]{6}$/i.test(val) ? val : '#e31b23') + '" data-pick aria-label="Pick colour"><input class="fa-in" placeholder="Default" value="' + esc(val) + '" ' + a + '><button type="button" class="fa-btn sm ghost" data-act="clrcolor">Default</button></span></label>';
    if (t === 'image') return '<div class="fa-w-f w2 fa-w-img">' + lab + '<div class="fa-w-imgrow"><span class="fa-w-thumb"' + (val ? ' style="background-image:url(\'' + esc(val) + '\')"' : '') + '>' + (val ? '' : 'No photo') + '</span><div class="fa-w-imgctl"><input class="fa-in" placeholder="Photo link" value="' + esc(val) + '" ' + a + '><label class="fa-btn sm">Upload photo<input type="file" accept="image/*" data-upload hidden></label></div></div></div>';
    return '<label class="fa-w-f' + (t === 'url' ? '' : '') + '">' + lab + '<input class="fa-in" value="' + esc(val) + '" ' + a + '>' + (t === 'url' ? '<small class="fa-hint">' + esc(URL_HINT) + '</small>' : '') + '</label>';
  }
  function listItemHTML(fd, it, i) {
    var name = fd.label.replace(/s$/, '');
    return '<div class="fa-w-item" data-item><div class="fa-w-item-hd"><b>' + esc(name) + ' ' + (i + 1) + '</b><span><button type="button" class="fa-btn sm ghost" data-act="up" aria-label="Move up">↑</button><button type="button" class="fa-btn sm ghost" data-act="down" aria-label="Move down">↓</button><button type="button" class="fa-btn sm danger" data-act="rmitem">Remove</button></span></div><div class="fa-w-grid">' +
      fd.sub.map(function (sf) { return fieldHTML(sf, it[sf.key], 'data-sk="' + sf.key + '"'); }).join('') + '</div></div>';
  }
  function contentHTML(sec, vals) {
    return '<div class="fa-w-grid">' + sec.fields.map(function (fd) {
      if (fd.type !== 'list') return fieldHTML(fd, vals[fd.key], 'data-k="' + fd.key + '"');
      var items = vals[fd.key] || [];
      return '<div class="fa-w-list w2" data-list="' + fd.key + '" data-max="' + fd.max + '"><div class="fa-w-list-hd"><b>' + esc(fd.label) + '</b><small class="fa-hint">up to ' + fd.max + '</small></div><div class="fa-w-items">' + items.map(function (it, i) { return listItemHTML(fd, it, i); }).join('') + '</div>' +
        '<button type="button" class="fa-btn sm" data-act="additem"' + (items.length >= fd.max ? ' hidden' : '') + '>+ Add ' + esc(fd.label.replace(/s$/, '').toLowerCase()) + '</button></div>';
    }).join('') + '</div>';
  }
  function advHTML(sec) {
    return '<p class="fa-hint">These apply wherever this widget appears on the site (theme pages and Elementor).</p><div class="fa-w-grid">' + SITE.advanced.map(function (fd) { return fieldHTML(fd, sec.adv[fd.key], 'data-a="' + fd.key + '"'); }).join('') + '</div>';
  }
  function advPills(sec) {
    var a = sec.adv, p = [];
    if (!+a.show) p.push('<span class="fa-pill p-cancelled">Hidden</span>');
    else { if (+a.hide_phone) p.push('<span class="fa-pill">Hidden on phones</span>'); if (+a.hide_desktop) p.push('<span class="fa-pill">Hidden on computers</span>'); }
    if (a.bg_color || a.text_color || a.accent_color || a.custom_css || a.pad_top !== '' || a.pad_bottom !== '') p.push('<span class="fa-pill p-deposit">Custom style</span>');
    return p.join(' ');
  }
  function drawSettings(v) {
    var menuCard = '<section class="fa-card fa-set-main"><h2>Main settings</h2>' +
      '<div class="fa-set-row"><div><b>Menu position</b><p class="fa-hint">Where the DJ Admin menu sits on computers. On phones it\'s always along the top.</p></div><div class="fa-seg">' +
        '<label><input type="radio" name="fa-menupos" value="left"' + (B.menu !== 'top' ? ' checked' : '') + '><span><i class="fa-mi-left"></i>Left side</span></label>' +
        '<label><input type="radio" name="fa-menupos" value="top"' + (B.menu === 'top' ? ' checked' : '') + '><span><i class="fa-mi-top"></i>Top</span></label></div></div>' +
      '<div class="fa-set-row"><div><b>WordPress</b><p class="fa-hint">The full WordPress dashboard — plugins, updates, users, WooCommerce and everything else.</p></div><div class="fa-set-btns"><a class="fa-btn red" href="' + esc(B.wp) + '">Open WordPress dashboard ↗</a>' +
        (SITE.available ? '<a class="fa-btn ghost" href="' + esc(SITE.links.customize) + '">Customizer</a><a class="fa-btn ghost" href="' + esc(SITE.links.elementor) + '">Elementor pages</a>' : '') + '</div></div>' +
      (SITE.available ? '<form class="fa-set-gen" id="fa-gen" novalidate><div class="fa-set-row fa-set-row-col"><div><b>Contact details &amp; social links</b><p class="fa-hint">Used in the header, footer, Visit or call and the Contact page.</p></div><div class="fa-w-grid">' +
        SITE.general.map(function (g) { return fieldHTML(g, g.value, 'data-g="' + g.key + '"'); }).join('') + '</div><div class="fa-w-actions"><button class="fa-btn red" type="submit">Save contact details</button></div></div></form>' : '') +
      '</section>';
    var widgets;
    if (!SITE.available) widgets = '<section class="fa-card"><h2>Website widgets</h2><p>' + esc(SITE.message || 'Website widgets need the DJ Payne Live theme.') + '</p></section>';
    else widgets = '<section class="fa-w-wrap"><div class="fa-w-head"><div><h2>Website widgets <small>A–Z</small></h2><p class="fa-hint">Every section of the website. Open one to change its content, or its Advanced settings (show/hide, phones, spacing, colours, custom CSS).</p></div><input class="fa-in" data-f="wq" placeholder="Find a widget…" value="' + esc(view.wq || '') + '"></div><div class="fa-w-list-all">' +
      SITE.sections.map(function (sec) { return widgetHTML(sec); }).join('') + '</div></section>';
    v.innerHTML = '<div class="fa-head"><div><h1>Settings</h1><p>Your main settings first, then every website widget A–Z. Changes here are the same as Appearance → Customize and the Elementor widgets\' shared content.</p></div></div>' + setNav('settings') + menuCard + bankCard() + issCard() + widgets;
    bindBank(v); bindIss(v);
    filterW(v);
    bindSettings(v);
  }
  function bankRow(a, i) {
    var F = S.bankFields || {};
    return '<div class="fa-w-item" data-acct><div class="fa-w-item-hd"><b>Account ' + (i + 1) + '</b><span><button type="button" class="fa-btn sm danger" data-act="rmacct">Remove</button></span></div><div class="fa-w-grid">' +
      Object.keys(F).map(function (k) { return '<label class="fa-w-f"><span class="fa-lbl">' + esc(F[k]) + '</span><input class="fa-in" data-bk="' + k + '" value="' + esc(a[k] || '') + '"></label>'; }).join('') + '</div></div>';
  }
  function bankCard() {
    var bk = S.bank || { accounts: [], note: '' };
    return '<section class="fa-card fa-set-main fa-bankset" id="fa-bank"><h2>Bank transfer details</h2><p class="fa-hint">Shown on every invoice (and invoice emails) that has a balance due. Customers can upload their transfer receipt there, and you\'ll see it in Bookings with a <b>Pay</b> button.</p>' +
      '<form novalidate><div class="fa-bank-list">' + (bk.accounts.length ? bk.accounts : [{}]).map(bankRow).join('') + '</div>' + (bk.accounts.length ? '' : '<p class="fa-warn" style="margin:10px 0 0">No bank accounts yet — add yours and save, and they\'ll appear on every invoice with a balance due.</p>') +
      '<button type="button" class="fa-btn sm" data-act="addacct">+ Add a bank account</button>' +
      '<label class="fa-w-f w2" style="margin-top:14px"><span class="fa-lbl">Instructions under the accounts ({number} = invoice number)</span><textarea class="fa-in" rows="2" data-bnote>' + esc(bk.note || '') + '</textarea></label>' +
      '<label class="fa-w-f w2" style="margin-top:10px"><span class="fa-lbl">Warning in <b style="color:#ff5a5f">bold red</b> on every invoice (leave empty for none)</span><input class="fa-in fa-redwarn" data-bwarn value="' + esc(bk.warn == null ? 'ABSOLUTELY NO CHEQUES' : bk.warn) + '"></label>' +
      '<div class="fa-w-actions"><button class="fa-btn red" type="submit">Save bank details</button></div></form></section>';
  }
  function bindBank(v) {
    var box = $('#fa-bank', v); if (!box) return;
    if (view.openBank) { view.openBank = false; setTimeout(function () { box.scrollIntoView({ block: 'start', behavior: 'smooth' }); var i = box.querySelector('[data-bk=bank]'); if (i) i.focus(); }, 80); }
    var list = box.querySelector('.fa-bank-list'), fm = box.querySelector('form');
    function renum() { $$('[data-acct]', list).forEach(function (el, i) { el.querySelector('.fa-w-item-hd b').textContent = 'Account ' + (i + 1); }); box.querySelector('[data-act=addacct]').hidden = $$('[data-acct]', list).length >= 6; }
    box.addEventListener('click', function (e) {
      if (e.target.closest('[data-act=addacct]')) { var d = document.createElement('div'); d.innerHTML = bankRow({}, 0); list.appendChild(d.firstChild); renum(); list.lastChild.querySelector('input').focus(); }
      var rm = e.target.closest('[data-act=rmacct]'); if (rm && confirm('Remove this bank account from your invoices?')) { rm.closest('[data-acct]').remove(); renum(); }
    });
    fm.addEventListener('submit', function (e) {
      e.preventDefault();
      var out = { note: fm.querySelector('[data-bnote]').value, warn: fm.querySelector('[data-bwarn]').value.trim(), accounts: $$('[data-acct]', list).map(function (el) { var o = {}; $$('[data-bk]', el).forEach(function (i) { o[i.dataset.bk] = i.value.trim(); }); return o; }) };
      var bt = fm.querySelector('[type=submit]'); bt.disabled = true; bt.textContent = 'Saving…';
      api('bank', 'POST', out).then(function (r) { S.bank = r.bank; list.innerHTML = r.bank.accounts.map(bankRow).join(''); renum(); toast('Bank details saved — shown on your invoices'); }).catch(fail).then(function () { bt.disabled = false; bt.textContent = 'Save bank details'; });
    });
    renum();
  }
  function issForm(p) {
    p = p || { accounts: [] };
    var F = S.issuerFields, t = function (k, ta, ph) { return '<label class="fa-w-f' + (ta ? ' w2' : '') + '"><span class="fa-lbl">' + esc(F[k]) + '</span>' + (ta ? '<textarea class="fa-in" rows="2" data-ik="' + k + '" placeholder="' + esc(ph || '') + '">' + esc(p[k] || '') + '</textarea>' : '<input class="fa-in" data-ik="' + k + '" value="' + esc(p[k] || '') + '" placeholder="' + esc(ph || '') + '">') + '</label>'; };
    return '<form class="fa-iss-f" data-iid="' + esc(p.id || '') + '" novalidate><div class="fa-w-grid">' + t('name', 0, 'e.g. Ticket Junkies') + t('prefix', 0, 'Auto, e.g. TJ → TJ-2027-0001') +
      '<div class="fa-w-f w2 fa-w-img"><span class="fa-lbl">Logo</span><div class="fa-w-imgrow"><span class="fa-w-thumb"' + (p.logo ? ' style="background-image:url(\'' + esc(p.logo) + '\')"' : '') + '>' + (p.logo ? '' : 'No logo') + '</span><div class="fa-w-imgctl"><input class="fa-in" data-ik="logo" placeholder="Logo link" value="' + esc(p.logo || '') + '"><label class="fa-btn sm">Upload logo<input type="file" accept="image/*" data-isslogo hidden></label></div></div></div>' +
      t('phone') + t('email') + t('website', 0, 'https://') + t('addr', 1) + '</div>' +
      '<h4 class="fa-iss-h">Their bank accounts <small class="fa-hint">shown on their invoices so customers can pay them</small></h4><div class="fa-iss-accts">' + (p.accounts || []).map(bankRow).join('') + '</div><button type="button" class="fa-btn sm" data-act="issaddacct">+ Add a bank account</button>' +
      '<div class="fa-w-grid" style="margin-top:12px">' + t('note', 1, 'e.g. Use invoice number {number} as the reference.') + t('warn', 0, 'e.g. ABSOLUTELY NO CHEQUES') + t('terms', 1) + t('thanks', 1) + '</div>' +
      '<label class="fa-sw" style="margin-top:12px"><input type="checkbox" data-ik="card"' + (+p.card ? ' checked' : '') + '><i></i><span><b>Allow card payments through my checkout</b><small>Off = bank transfer only. On = card money goes to <u>your</u> WooCommerce account.</small></span></label>' +
      '<div class="fa-w-actions"><button class="fa-btn red" type="submit">' + (p.id ? 'Save profile' : 'Add profile') + '</button>' + (p.id ? '<button type="button" class="fa-btn danger" data-act="issdel">Delete profile</button>' : '<button type="button" class="fa-btn ghost" data-act="isscancel">Cancel</button>') + '</div></form>';
  }
  function issCard() {
    var L = S.issuers || [];
    return '<section class="fa-card fa-set-main" id="fa-iss"><h2>Invoice for others <span class="fa-tag oth">Admins only</span></h2><p class="fa-hint">Save the people or businesses you invoice for. In <b>+ New invoice</b>, pick one under <b>Invoice from</b> and the invoice carries only their name, logo, contact details, bank accounts and terms — none of yours. These invoices are hidden from your DJs / hosts, your public calendar and customer accounts.</p>' +
      '<div class="fa-iss-list">' + (L.length ? L.map(function (p) { return '<div class="fa-iss" data-iss="' + esc(p.id) + '"><button type="button" class="fa-iss-hd" data-act="isstoggle">' + (p.logo ? '<span class="fa-iss-logo" style="background-image:url(\'' + esc(p.logo) + '\')"></span>' : '<span class="fa-iss-logo fa-iss-ini">' + esc((p.name || '?').slice(0, 1)) + '</span>') + '<span class="fa-iss-t"><b>' + esc(p.name) + '</b><small>' + esc(p.prefix) + '-… · ' + ((p.accounts || []).length ? (p.accounts.length + ' bank account' + (p.accounts.length > 1 ? 's' : '')) : 'no bank details yet') + (+p.card ? ' · card on' : '') + ' · ' + p.used + ' invoice' + (p.used === 1 ? '' : 's') + '</small></span><i class="fa-w-chev"></i></button><div class="fa-iss-bd" hidden></div></div>'; }).join('') : '<p class="fa-hint fa-iss-empty">No one yet.</p>') + '</div>' +
      '<div class="fa-iss-new"></div><button type="button" class="fa-btn red sm" data-act="issnew">+ Add someone to invoice for</button></section>';
  }
  function bindIss(v) {
    var box = $('#fa-iss', v); if (!box) return;
    if (view.openIss) { view.openIss = false; setTimeout(function () { box.scrollIntoView({ block: 'start', behavior: 'smooth' }); if (!(S.issuers || []).length) box.querySelector('[data-act=issnew]').click(); }, 80); }
    function redraw(openId) { var w = document.createElement('div'); w.innerHTML = issCard(); box.replaceWith(w.firstChild); bindIss(v); if (openId) { var it = $('#fa-iss [data-iss="' + openId + '"] [data-act=isstoggle]', v); if (it) it.click(); } }
    function collectIss(f) {
      var o = { id: f.dataset.iid };
      $$('[data-ik]', f).forEach(function (el) { o[el.dataset.ik] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value.trim(); });
      o.accounts = $$('[data-acct]', f).map(function (el) { var a = {}; $$('[data-bk]', el).forEach(function (i) { a[i.dataset.bk] = i.value.trim(); }); return a; });
      return o;
    }
    box.addEventListener('click', function (e) {
      var tg = e.target.closest('[data-act=isstoggle]');
      if (tg) { var it = tg.closest('[data-iss]'), bd = it.querySelector('.fa-iss-bd'), p = (S.issuers || []).filter(function (x) { return x.id === it.dataset.iss; })[0]; if (bd.hidden) { bd.innerHTML = issForm(p); bd.hidden = false; it.classList.add('open'); } else { bd.hidden = true; bd.innerHTML = ''; it.classList.remove('open'); } return; }
      if (e.target.closest('[data-act=issnew]')) { var nw = box.querySelector('.fa-iss-new'); nw.innerHTML = '<div class="fa-iss open"><div class="fa-iss-bd">' + issForm(null) + '</div></div>'; e.target.closest('[data-act=issnew]').hidden = true; nw.querySelector('[data-ik=name]').focus(); return; }
      if (e.target.closest('[data-act=isscancel]')) { box.querySelector('.fa-iss-new').innerHTML = ''; box.querySelector('[data-act=issnew]').hidden = false; return; }
      if (e.target.closest('[data-act=issaddacct]')) { var f = e.target.closest('form'), wr = document.createElement('div'); wr.innerHTML = bankRow({}, $$('[data-acct]', f).length); f.querySelector('.fa-iss-accts').appendChild(wr.firstChild); return; }
      var rm = e.target.closest('[data-act=rmacct]'); if (rm) { if (confirm('Remove this bank account?')) rm.closest('[data-acct]').remove(); return; }
      var dl = e.target.closest('[data-act=issdel]');
      if (dl) {
        var fm = dl.closest('form'), p = (S.issuers || []).filter(function (x) { return x.id === fm.dataset.iid; })[0];
        if (!confirm('Delete the profile "' + p.name + '"?' + (p.used ? ' Its ' + p.used + ' invoice' + (p.used > 1 ? 's keep' : ' keeps') + ' showing their details as they are now.' : ''))) return;
        dl.disabled = true;
        api('issuer/' + p.id, 'DELETE').then(function (r) { S.issuers = r.issuers; toast('Profile deleted'); redraw(); }).catch(function (er) { dl.disabled = false; fail(er); });
      }
    });
    box.addEventListener('change', function (e) {
      var up = e.target.closest('[data-isslogo]');
      if (up && up.files && up.files[0]) { var f = up.closest('form'), inp = f.querySelector('[data-ik=logo]'), th = f.querySelector('.fa-w-thumb'); th.textContent = 'Uploading…'; uploadInto(inp, up.files[0], function (u) { th.textContent = ''; th.style.backgroundImage = 'url(' + u + ')'; }); up.value = ''; }
    });
    box.addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.target, o = collectIss(f);
      if (!o.name) { toast('Enter the business or person name', true); f.querySelector('[data-ik=name]').focus(); return; }
      var bt = f.querySelector('[type=submit]'), lb = bt.textContent; bt.disabled = true; bt.textContent = 'Saving…';
      api('issuer', 'POST', o).then(function (r) { S.issuers = r.issuers; toast(o.id ? 'Profile saved' : 'Profile added — pick it under "Invoice from" in + New invoice'); redraw(r.id); }).catch(function (er) { bt.disabled = false; bt.textContent = lb; fail(er); });
    });
  }
  function widgetHTML(sec) {
    var on = openW === sec.key;
    return '<div class="fa-w' + (on ? ' open' : '') + '" data-sec="' + sec.key + '"><button type="button" class="fa-w-hd" data-act="toggle" aria-expanded="' + on + '"><span class="fa-w-t"><b>' + esc(sec.title) + '</b>' + (sec.desc ? '<small>' + esc(sec.desc) + '</small>' : '') + '</span><span class="fa-w-p">' + advPills(sec) + '</span><i class="fa-w-chev" aria-hidden="true"></i></button>' +
      (on ? '<div class="fa-w-bd">' + widgetBody(sec) + '</div>' : '') + '</div>';
  }
  function widgetBody(sec) {
    var pg = '', vals = sec.values;
    if (sec.key === 'page_hero') {
      var keys = Object.keys(sec.pages); var cur = wPage[sec.key] && sec.pages[wPage[sec.key]] ? wPage[sec.key] : keys[0]; wPage[sec.key] = cur;
      vals = sec.pages[cur].values;
      pg = '<div class="fa-w-pages"><span class="fa-lbl">Page</span>' + keys.map(function (k) { return '<button type="button" class="fa-chip' + (k === cur ? ' on' : '') + '" data-page="' + k + '">' + esc(sec.pages[k].label) + '</button>'; }).join('') + '<a class="fa-link" href="' + esc(sec.pages[cur].url) + '" target="_blank" rel="noopener">View page ↗</a></div>' +
        (sec.pages[cur].elementor ? '<div class="fa-warn">This page is built with Elementor — its banner is edited in Elementor. Changes here apply when the page uses the theme layout.</div>' : '');
    }
    return pg + '<div class="fa-seg fa-w-tabs"><button type="button" data-wt="content" class="' + (wTab === 'content' ? 'on' : '') + '">Content</button><button type="button" data-wt="advanced" class="' + (wTab === 'advanced' ? 'on' : '') + '">Advanced</button></div>' +
      '<form class="fa-w-form" novalidate><div data-pane="content"' + (wTab === 'content' ? '' : ' hidden') + '>' + contentHTML(sec, vals) + '</div><div data-pane="advanced"' + (wTab === 'advanced' ? '' : ' hidden') + '>' + advHTML(sec) + '</div>' +
      '<div class="fa-w-actions"><button type="submit" class="fa-btn red">Save ' + esc(sec.title) + '</button><button type="button" class="fa-btn ghost" data-act="wreset">Reset to original</button><span class="fa-dirty">Unsaved changes</span></div></form>';
  }
  function fval(el) { return el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value; }
  function collectW(w) {
    var vals = {}, adv = {};
    $$('[data-k]', w).forEach(function (el) { if (!el.closest('[data-item]')) vals[el.dataset.k] = fval(el); });
    $$('[data-list]', w).forEach(function (l) { vals[l.dataset.list] = $$('[data-item]', l).map(function (it) { var o = {}; $$('[data-sk]', it).forEach(function (el) { o[el.dataset.sk] = fval(el); }); return o; }); });
    $$('[data-a]', w).forEach(function (el) { adv[el.dataset.a] = fval(el); });
    return { values: vals, adv: adv };
  }
  function findSec(k) { return SITE.sections.filter(function (x) { return x.key === k; })[0]; }
  function filterW(v) { var q = (view.wq || '').toLowerCase(); $$('.fa-w', v).forEach(function (w) { var s = findSec(w.dataset.sec); w.hidden = !!q && (s.title + ' ' + s.desc).toLowerCase().indexOf(q) < 0; }); }
  function renumber(list) { $$('[data-item]', list).forEach(function (it, i) { var b = it.querySelector('.fa-w-item-hd b'); b.textContent = b.textContent.replace(/\d+$/, i + 1); }); var add = list.querySelector('[data-act=additem]'); add.hidden = $$('[data-item]', list).length >= +list.dataset.max; }
  function redrawW(v, key, keepScroll) {
    var old = v.querySelector('.fa-w[data-sec="' + key + '"]'); if (!old) return;
    var w = document.createElement('div'); w.innerHTML = widgetHTML(findSec(key)); old.replaceWith(w.firstChild);
  }
  function bindSettings(v) {
    var gen = $('#fa-gen', v);
    if (gen) gen.addEventListener('submit', function (e) {
      e.preventDefault(); var out = {}; $$('[data-g]', gen).forEach(function (el) { out[el.dataset.g] = el.value; });
      var b = $('[type=submit]', gen); b.disabled = true; b.textContent = 'Saving…';
      api('site-general', 'POST', { values: out }).then(function (r) { SITE = r.site; toast('Contact details saved — live on the site'); }).catch(fail).then(function () { b.disabled = false; b.textContent = 'Save contact details'; });
    });
    v.addEventListener('change', function (e) {
      var t = e.target;
      if (t.name === 'fa-menupos') return setMenu(t.value);
      if (t.dataset.pick !== undefined) { var tx = t.parentNode.querySelector('[data-t=color]'); tx.value = t.value; markW(t); return; }
      if (t.dataset.upload !== undefined && t.files && t.files[0]) {
        var box = t.closest('.fa-w-img'), inp = box.querySelector('input.fa-in'), th = box.querySelector('.fa-w-thumb'), lb = t.closest('label');
        var fd = new FormData(); fd.append('file', t.files[0]); lb.classList.add('busy'); th.textContent = 'Uploading…';
        api('upload', 'POST', fd, true).then(function (r) { inp.value = r.url; th.textContent = ''; th.style.backgroundImage = 'url(' + r.url + ')'; markW(inp); toast('Photo uploaded — remember to save'); })
          .catch(function (er) { th.textContent = ''; fail(er); }).then(function () { lb.classList.remove('busy'); t.value = ''; });
        return;
      }
      if (t.closest('.fa-w-form')) markW(t);
    });
    v.addEventListener('input', function (e) {
      var t = e.target;
      if (t.dataset.f === 'wq') { view.wq = t.value; filterW(v); return; }
      if (t.dataset.t === 'image') { var th = t.closest('.fa-w-img').querySelector('.fa-w-thumb'); th.style.backgroundImage = t.value ? 'url(' + t.value + ')' : ''; th.textContent = t.value ? '' : 'No photo'; }
      if (t.dataset.t === 'color' && /^#[0-9a-f]{6}$/i.test(t.value)) t.parentNode.querySelector('[data-pick]').value = t.value;
      if (t.closest('.fa-w-form')) markW(t);
    });
    v.addEventListener('click', function (e) {
      var t = e.target, w = t.closest('.fa-w');
      var tg = t.closest('[data-act=toggle]');
      if (tg) {
        if (dirty.site && !confirm('You have unsaved changes in ' + findSec(openW).title + '. Close without saving?')) return;
        dirty.site = false; var k = w.dataset.sec, prev = openW; openW = openW === k ? '' : k; wTab = 'content';
        if (prev) redrawW(v, prev); redrawW(v, k);
        if (openW) { var nw = v.querySelector('.fa-w[data-sec="' + k + '"]'); nw.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
        return;
      }
      if (!w) return;
      var sec = findSec(w.dataset.sec);
      var wt = t.closest('[data-wt]');
      if (wt) { wTab = wt.dataset.wt; $$('[data-wt]', w).forEach(function (b) { b.classList.toggle('on', b === wt); }); $$('[data-pane]', w).forEach(function (p) { p.hidden = p.dataset.pane !== wTab; }); return; }
      var pg = t.closest('[data-page]');
      if (pg) { if (dirty.site && !confirm('Switch page without saving?')) return; dirty.site = false; wPage[sec.key] = pg.dataset.page; redrawW(v, sec.key); return; }
      if (t.closest('[data-act=clrcolor]')) { var c = t.closest('.fa-color'); c.querySelector('[data-t=color]').value = ''; markW(t); return; }
      if (t.closest('[data-act=additem]')) {
        var list = t.closest('[data-list]'), fd = sec.fields.filter(function (x) { return x.key === list.dataset.list; })[0];
        var n = $$('[data-item]', list).length; if (n >= fd.max) return;
        var tmp = document.createElement('div'); tmp.innerHTML = listItemHTML(fd, {}, n); var it = tmp.firstChild; list.querySelector('.fa-w-items').appendChild(it); renumber(list); markW(list);
        var first = it.querySelector('input,textarea,select'); if (first) first.focus(); return;
      }
      var item = t.closest('[data-item]');
      if (item && t.closest('[data-act=rmitem]')) { var l = item.closest('[data-list]'); item.remove(); renumber(l); markW(l); return; }
      if (item && t.closest('[data-act=up]') && item.previousElementSibling) { item.parentNode.insertBefore(item, item.previousElementSibling); renumber(item.closest('[data-list]')); markW(item); return; }
      if (item && t.closest('[data-act=down]') && item.nextElementSibling) { item.parentNode.insertBefore(item.nextElementSibling, item); renumber(item.closest('[data-list]')); markW(item); return; }
      if (t.closest('[data-act=wreset]')) {
        if (!confirm('Put ' + sec.title + (sec.key === 'page_hero' ? ' (' + sec.pages[wPage.page_hero].label + ')' : '') + ' back to its original content and style?')) return;
        api('site/' + sec.key + '/reset', 'POST', { page: wPage[sec.key] || '' }).then(function (r) { SITE = r.site; dirty.site = false; redrawW(v, sec.key); toast(sec.title + ' reset'); }).catch(fail);
      }
    });
    v.addEventListener('submit', function (e) {
      var form = e.target.closest('.fa-w-form'); if (!form) return; e.preventDefault();
      var w = form.closest('.fa-w'), sec = findSec(w.dataset.sec), d = collectW(w), b = $('[type=submit]', form), lbl = b.textContent;
      d.page = wPage[sec.key] || ''; b.disabled = true; b.textContent = 'Saving…';
      api('site/' + sec.key, 'POST', d).then(function (r) { SITE = r.site; dirty.site = false; redrawW(v, sec.key); toast(sec.title + ' saved — live on the site'); })
        .catch(function (er) { b.disabled = false; b.textContent = lbl; fail(er); });
    });
  }
  function markW(el) { var f = el.closest('.fa-w-form'); if (f) { f.classList.add('is-dirty'); dirty.site = true; } }

  /* =================== FAQ =================== */
  function renderFaq() {
    var v = freshView();
    var items = S.faq.map(function (x) { return { q: x.q, a: x.a }; });
    v.innerHTML = '<div class="fa-head"><div><h1>FAQ page</h1><p>Questions and answers shown on your FAQ page (the first 6 also appear on the Services page).</p></div><a class="fa-btn" href="' + esc(B.links.faq) + '" target="_blank" rel="noopener">View FAQ page ↗</a></div>' +
      '<form id="fa-faq" novalidate><div class="fa-list" id="fa-qs"></div><button type="button" class="fa-btn" data-act="addq">+ Add question</button>' +
      '<div class="fa-savebar"><span class="fa-dirty">Unsaved changes</span><button class="fa-btn red" type="submit">Save FAQ</button></div></form>';
    var f = $('#fa-faq'), list = $('#fa-qs');
    function draw() {
      list.innerHTML = items.length ? '' : '<div class="fa-empty">No questions yet.</div>';
      items.forEach(function (it, i) {
        var c = document.createElement('div'); c.className = 'fa-card fa-q'; c.dataset.i = i;
        c.innerHTML = '<div class="fa-q-hd"><span class="fa-q-n">' + (i + 1) + '</span><div class="fa-move row"><button type="button" data-mv="-1"' + (i === 0 ? ' disabled' : '') + ' aria-label="Move up">▲</button><button type="button" data-mv="1"' + (i === items.length - 1 ? ' disabled' : '') + ' aria-label="Move down">▼</button></div><button type="button" class="fa-btn sm ghost danger" data-act="delq">Delete</button></div>' +
          '<label>Question<input class="fa-in" data-k="q" value="' + esc(it.q) + '" placeholder="e.g. Do you bring your own equipment?"></label><label>Answer<textarea class="fa-in" data-k="a" rows="3">' + esc(it.a) + '</textarea></label>';
        list.appendChild(c);
      });
    }
    draw();
    function mark() { dirty.faq = true; f.classList.add('is-dirty'); }
    list.addEventListener('input', function (e) { var c = e.target.closest('.fa-q'); if (c && e.target.dataset.k) { items[+c.dataset.i][e.target.dataset.k] = e.target.value; mark(); } });
    f.addEventListener('click', function (e) {
      if (e.target.closest('[data-act=addq]')) { items.push({ q: '', a: '' }); draw(); mark(); var all = $$('.fa-q [data-k=q]'); all[all.length - 1].focus(); return; }
      var c = e.target.closest('.fa-q'); if (!c) return; var i = +c.dataset.i;
      if (e.target.closest('[data-act=delq]')) { if (items[i].q && !confirm('Delete this question?')) return; items.splice(i, 1); draw(); mark(); }
      var mv = e.target.closest('[data-mv]'); if (mv) { var j = i + +mv.dataset.mv; var t = items[i]; items[i] = items[j]; items[j] = t; draw(); mark(); }
    });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Saving…';
      api('faq', 'POST', { items: items }).then(function (r) { S.faq = r.faq; items = r.faq.map(function (x) { return { q: x.q, a: x.a }; }); draw(); dirty.faq = false; f.classList.remove('is-dirty'); toast('FAQ saved'); })
        .catch(fail).then(function () { btn.disabled = false; btn.textContent = 'Save FAQ'; });
    });
  }

  /* ---------- start ---------- */
  $$('.fa-tabs a').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if ((dirty.form && view.tab === 'form') || (dirty.faq && view.tab === 'faq')) { if (!confirm('You have unsaved changes. Leave without saving?')) { e.preventDefault(); return; } dirty.form = dirty.faq = false; }
    });
  });
  api('state').then(function (r) { S = r; setTab(location.hash.slice(1) || 'bookings'); })
    .catch(function (e) { app.innerHTML = '<div class="fa-empty">Could not load: ' + esc(e.message) + ' <button class="fa-btn" onclick="location.reload()">Try again</button></div>'; });
})();
