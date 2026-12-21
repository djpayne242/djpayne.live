/* DJ Payne Live — front-end admin (/dj-admin/) */
(function () {
  'use strict';
  var B = window.DJP_FA, app = document.getElementById('fa-app');
  var S = null; // state from the server
  var dirty = { form: false, faq: false, site: false };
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
        if (!r.ok) { var e = new Error((j && j.message) || ('Something went wrong (' + r.status + ')')); e.status = r.status; throw e; }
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
    var ok = B.owner ? /^(bookings|customers|products|categories|form|faq|team|settings)$/ : /^(bookings|customers)$/;
    if (!ok.test(t)) t = 'bookings';
    if (view.tab === 'settings' && t !== 'settings' && dirty.site) { if (!confirm('You have unsaved changes in Settings. Leave without saving?')) { history.replaceState(null, '', '#settings'); return; } dirty.site = false; }
    view.tab = t;
    $$('.fa-tabs a').forEach(function (a) { a.classList.toggle('on', a.dataset.tab === t); });
    render();
  }
  window.addEventListener('hashchange', function () { setTab(location.hash.slice(1)); });
  app.addEventListener('click', function (e) { if (e.target.closest('[data-act=newinv]')) openInvoice(null); });
  window.addEventListener('beforeunload', function (e) { if (dirty.form || dirty.faq || dirty.site) { e.preventDefault(); e.returnValue = ''; } });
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
    app.innerHTML = stats + warn + '<div id="fa-view"></div>';
    ({ bookings: renderBookings, customers: renderCustomers, team: renderTeam, products: renderProducts, categories: renderCategories, form: renderForm, faq: renderFaq, settings: renderSettings })[view.tab]();
  }

  /* =================== shared bits =================== */
  var STATUS = { unpaid: 'Awaiting payment', deposit: 'Deposit paid', paid: 'Paid in full', cancelled: 'Cancelled' };
  function pill(st, label) { return '<span class="fa-pill p-' + esc(st) + '">' + esc(label || STATUS[st] || st) + '</span>'; }
  function fdate(d) { if (!d) return 'No date'; var x = new Date(d + 'T12:00:00'); return x.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }); }
  function ftime(t) { if (!t) return ''; var p = t.split(':'), h = +p[0], ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12; return h + ':' + p[1] + ' ' + ap; }
  function fts(t) { return t ? new Date(t * 1000).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) : ''; }
  function sheet(title, body, foot) {
    var m = document.createElement('div'); m.className = 'fa-modal';
    m.innerHTML = '<div class="fa-sheet" role="dialog" aria-modal="true"><div class="fa-sheet-hd"><h2>' + title + '</h2><button type="button" class="fa-x" data-act="close" aria-label="Close">×</button></div><div class="fa-sheet-bd">' + body + '</div>' + (foot ? '<div class="fa-sheet-ft">' + foot + '</div>' : '') + '</div>';
    document.body.appendChild(m); document.body.classList.add('fa-noscroll');
    m.close = function () { m.remove(); document.body.classList.remove('fa-noscroll'); document.removeEventListener('keydown', esck); };
    function esck(e) { if (e.key === 'Escape') m.close(); }
    document.addEventListener('keydown', esck);
    m.addEventListener('click', function (e) { if (e.target === m || e.target.closest('[data-act=close]')) m.close(); });
    return m;
  }
  function copy(text) { (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { toast('Link copied'); }).catch(function () { prompt('Copy this link:', text); }); }

  /* =================== INVOICE EDITOR (create / edit) =================== */
  function refreshStats() {
    api('state').then(function (r) { S.stats = r.stats; var st = $('.fa-stats'); if (st) { var bs = st.querySelectorAll('b'); bs[0].textContent = r.stats.upcoming; bs[1].textContent = r.stats.waiting; bs[2].textContent = money(r.stats.owed); } }).catch(function () {});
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
        return '<div class="fa-iv-it' + (on ? ' on' : '') + '"><label class="fa-iv-ck"><input type="checkbox" data-it="' + it.id + '" data-kind="' + it.kind + '"' + (on ? ' checked' : '') + '><i></i><span><b>' + esc(it.title) + (it.active ? '' : ' (hidden)') + '</b><small>' + esc(priceLabel(it)) + '</small></span></label>' + ctl + '</div>';
      }).join('') + '</div>';
    }).join('');
    var clRow = function (cl) { cl = cl || {}; return '<div class="fa-iv-cl"><input class="fa-in" data-cl="label" placeholder="e.g. Travel to Paradise Island" value="' + esc(cl.label || '') + '" aria-label="Description"><input class="fa-in" data-cl="qty" type="number" inputmode="decimal" min="0.5" step="0.5" value="' + esc(cl.qty || 1) + '" aria-label="Qty"><input class="fa-in" data-cl="price" type="number" inputmode="decimal" step="0.01" placeholder="Price" value="' + esc(cl.price != null ? cl.price : '') + '" aria-label="Price"><button type="button" class="fa-x" data-act="rmcl" aria-label="Remove line">×</button></div>'; };
    var cust = (o.custom || []);
    var body = '<div class="fa-iv">' +
      '<div class="fa-iv-main">' +
        '<div class="fa-card"><h3>Client</h3>' +
          (b ? '' : '<label class="fa-iv-f fa-iv-find"><span class="fa-lbl">Existing customer? Start typing a name or email</span><input class="fa-in" data-f="find" list="fa-iv-people" placeholder="Search customers…" autocomplete="off"><datalist id="fa-iv-people"></datalist></label>') +
          '<div class="fa-iv-g2">' + fld('first', 'First name *', c.first, 'text', 'autocomplete="off"') + fld('last', 'Last name', c.last) + fld('email', 'Email *', c.email, 'email', 'autocomplete="off"') + fld('phone', 'Phone', c.phone, 'tel') + '</div></div>' +
        '<div class="fa-card"><h3>Event</h3><div class="fa-iv-g2">' +
          '<label class="fa-iv-f"><span class="fa-lbl">Event type</span><select class="fa-in" name="type">' + types.map(function (t) { return '<option' + (t === e.type ? ' selected' : '') + '>' + esc(t) + '</option>'; }).join('') + '</select></label>' +
          fld('date', 'Date', e.date, 'date') + fld('start', 'Start time', e.start, 'time', 'step="900"') + fld('end', 'End time', e.end, 'time', 'step="900"') +
          fld('guests', 'Guests', e.guests, 'number', 'min="0" inputmode="numeric"') + fld('venue', 'Venue', e.venue) + fld('address', 'Address', e.address) + fld('city', 'City / Island', e.city) +
          '<label class="fa-iv-f w2"><span class="fa-lbl">Notes (shown on the invoice)</span><textarea class="fa-in" name="notes" rows="2">' + esc(e.notes || '') + '</textarea></label></div></div>' +
        '<div class="fa-card"><h3>Items</h3><p class="fa-hint">Hours left on <b>Auto</b> follow the event\'s start and end time.</p>' + (groups || '<p class="fa-hint">No products yet — add some in the Products tab.</p>') +
          '<div class="fa-iv-grp"><h4>Custom lines <small>anything else — travel, extra setup…</small></h4><div class="fa-iv-cls">' + (cust.length ? cust : [{}]).map(clRow).join('') + '</div><button type="button" class="fa-btn sm ghost" data-act="addcl">+ Add a line</button></div></div>' +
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
    var changed = false, close0 = m.close;
    m.close = function (force) { if (force !== true && changed && !confirm('Close without saving this invoice?')) return; close0(); };
    var q = function (n) { var el = m.querySelector('[name="' + n + '"]'); return el ? (el.type === 'checkbox' ? el.checked : el.value.trim()) : ''; };
    function collect() {
      var its = [];
      $$('[data-it]', m).forEach(function (cb) {
        if (!cb.checked) return;
        var id = +cb.dataset.it, h = m.querySelector('[data-h="' + id + '"]'), qn = m.querySelector('[data-q="' + id + '"]');
        var row = { id: id, qty: qn ? (+qn.value || 1) : 1 }; if (h && h.value !== '') row.hours = +h.value; its.push(row);
      });
      var cl = $$('.fa-iv-cl', m).map(function (r) { return { label: r.querySelector('[data-cl=label]').value.trim(), qty: +r.querySelector('[data-cl=qty]').value || 1, price: r.querySelector('[data-cl=price]').value }; }).filter(function (x) { return x.label && +x.price; });
      return {
        client: { first: q('first'), last: q('last'), email: q('email'), phone: q('phone') },
        event: { type: q('type'), date: q('date'), start: q('start'), end: q('end'), guests: q('guests'), venue: q('venue'), address: q('address'), city: q('city'), notes: q('notes') },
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
    m.addEventListener('input', function (ev) { if (ev.target.dataset.f === 'find') return; changed = true; preview(); });
    m.addEventListener('change', function (ev) {
      var t = ev.target;
      if (t.dataset.f === 'find') return fillCustomer(t.value);
      if (t.dataset.it) {
        if (t.checked && t.dataset.kind === 'package') $$('[data-kind=package]', m).forEach(function (x) { if (x !== t) { x.checked = false; x.closest('.fa-iv-it').classList.remove('on'); } });
        t.closest('.fa-iv-it').classList.toggle('on', t.checked);
      }
      changed = true; preview();
    });
    m.addEventListener('click', function (ev) {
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
      if (!d.client.first) return bad('first', 'Please enter the client\'s first name');
      if (!/^\S+@\S+\.\S+$/.test(d.client.email)) return bad('email', 'Please enter the client\'s email address');
      if (!d.items.length && !d.opts.custom.length) return toast('Add at least one package, service, add-on or custom line', true);
      var btns = $$('[data-save]', m); btns.forEach(function (x) { x.disabled = true; });
      var sb = m.querySelector('[data-save="' + next + '"]'), lbl = sb.innerHTML; sb.textContent = 'Saving…';
      api(b ? 'invoice/' + b.id : 'invoice', 'POST', d).then(function (r) {
        toast(r.message);
        if (r.pay) { changed = false; location.href = r.pay; return; }
        m.close(true); CU = null;
        loadBookings(true).then(function (R) {
          var nb = R.bookings.filter(function (x) { return x.id === r.booking.id; })[0] || r.booking;
          if (view.tab === 'bookings') drawBookings($('#fa-view'), R);
          openBooking(nb); refreshStats();
        }).catch(function () { openBooking(r.booking); });
      }).catch(function (er) { btns.forEach(function (x) { x.disabled = false; }); sb.innerHTML = lbl; fail(er); });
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
    return true;
  }
  function renderBookings() {
    var v = freshView();
    v.innerHTML = '<div class="fa-head"><div><h1>Bookings</h1><p>Every booking and invoice. Open one to see the details, record a cash or bank payment, or cancel it.</p></div></div><div class="fa-loading">Loading bookings…</div>';
    loadBookings().then(function (R) { drawBookings(v, R); }).catch(function (e) { v.querySelector('.fa-loading').textContent = 'Could not load bookings: ' + e.message; });
  }
  function drawBookings(v, R) {
    var today = R.today, all = R.bookings;
    var F = [['upcoming', 'Upcoming'], ['requests', 'Requests'], ['unpaid', 'Balance due'], ['paid', 'Paid'], ['past', 'Past'], ['cancelled', 'Cancelled'], ['all', 'All']];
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
        '<button type="button" class="fa-row-main" data-act="open"><b>' + esc(b.client.first + ' ' + b.client.last) + ' ' + pill(b.status, b.status_label) + (b.user ? '' : ' <span class="fa-tag" title="Booked without an account">Guest</span>') + (b.reqOpen ? ' <span class="fa-tag req">Request</span>' : '') + (b.songs && (b.songs.must || b.songs.moments) ? ' <span class="fa-tag">♫ Songs</span>' : '') + '</b>' +
        '<span class="fa-meta"><span>' + esc(e.type || 'Event') + '</span><span>' + esc(fdate(e.date)) + (e.start ? ' · ' + esc(ftime(e.start)) : '') + '</span>' + (e.venue ? '<span>' + esc(e.venue) + '</span>' : '') + '<span>' + esc(b.number) + '</span></span></button>' +
        '<div class="fa-amt"><b>' + money(b.total) + '</b>' + (b.status === 'cancelled' ? '' : (b.balance > 0 ? '<small class="due">' + money(b.balance) + ' due</small>' : '<small class="ok">Paid</small>')) + '</div>' +
        '<button type="button" class="fa-btn sm" data-act="open">Open</button></div>';
    }).join('');
    v.innerHTML = v.querySelector('.fa-head').outerHTML +
      '<div class="fa-tools"><div class="fa-chips">' + chips + '</div><div class="fa-filters"><input type="search" class="fa-in" placeholder="Search name, email, invoice…" value="' + esc(view.bq) + '" data-f="bq"></div></div>' +
      '<div class="fa-list">' + (rows || '<div class="fa-empty">No bookings here.</div>') + '</div>';
    v.onclick = function (e) {
      var c = e.target.closest('[data-bf]'); if (c) { view.bf = c.dataset.bf; drawBookings(v, R); return; }
      var row = e.target.closest('.fa-bk'); if (row && e.target.closest('[data-act=open]')) openBooking(all.filter(function (b) { return b.id === +row.dataset.id; })[0]);
    };
    var qi = v.querySelector('[data-f=bq]'); qi.oninput = function () { view.bq = qi.value; var pos = qi.selectionStart; drawBookings(v, R); var n = v.querySelector('[data-f=bq]'); n.focus(); n.setSelectionRange(pos, pos); };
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
    var body = '<div class="fa-bk-top">' + pill(b.status, b.status_label) + ' <span class="fa-hint">' + esc(b.number) + ' · created ' + esc(fts(b.created)) + (b.user ? ' · has an account' : ' · guest booking') + '</span></div>' +
      '<div class="fa-cols"><div class="fa-card"><h3>Client</h3><p><b>' + esc(c.first + ' ' + c.last) + '</b><br><a href="mailto:' + esc(c.email) + '">' + esc(c.email) + '</a><br><a href="tel:' + esc(c.phone) + '">' + esc(c.phone) + '</a></p></div>' +
      '<div class="fa-card"><h3>Event</h3><p><b>' + esc(e.type || 'Event') + '</b><br>' + esc(fdate(e.date)) + (e.start ? '<br>' + esc(ftime(e.start)) + ' – ' + esc(ftime(e.end)) + (e.hours ? ' (' + num(e.hours) + ' hrs)' : '') : '') + (e.guests ? '<br>' + esc(e.guests) + ' guests' : '') + (e.venue || e.address ? '<br>' + esc([e.venue, e.address, e.city].filter(Boolean).join(', ')) : '') + '</p></div></div>' +
      (e.notes ? '<div class="fa-card"><h3>Notes from the client</h3><p>' + esc(e.notes).replace(/\n/g, '<br>') + '</p></div>' : '') +
      reqCard(b) + songCard(b) +
      '<div class="fa-card"><h3>Invoice</h3>' + lines + '</div>' +
      '<div class="fa-card"><h3>Payments</h3>' + pays +
      (canPay ? '<form class="fa-pay" novalidate><b>Record a payment</b><div class="fa-pay-f"><label>Amount<input class="fa-in" name="amount" inputmode="decimal" value="' + b.balance.toFixed(2) + '"></label><label>Method<select class="fa-in" name="method"><option>Cash</option><option>Bank transfer</option><option>Card (in person)</option><option>Cheque</option><option>Other</option></select></label><label>Note<input class="fa-in" name="note" placeholder="Optional"></label><button class="fa-btn red" type="submit">Record</button></div></form>' : '') + '</div>' +
      (b.log && b.log.length ? '<details class="fa-log"><summary>History</summary>' + b.log.map(function (l) { return '<div><span>' + esc(fts(l.t)) + '</span> ' + esc(l.m) + '</div>'; }).join('') + '</details>' : '');
    var foot = '<a class="fa-btn" href="' + esc(b.invoice) + '" target="_blank" rel="noopener">View invoice ↗</a><button type="button" class="fa-btn ghost" data-act="copy">Copy invoice link</button>' +
      (b.edit ? '<button type="button" class="fa-btn ghost" data-act="editinv">Edit invoice</button><button type="button" class="fa-btn ghost" data-act="emailinv">Email to client</button>' : '') +
      '<span style="flex:1"></span>' + (b.status === 'cancelled' ? '<button type="button" class="fa-btn" data-act="restore">Restore booking</button>' : '<button type="button" class="fa-btn danger" data-act="cancel">Cancel booking</button>');
    var m = sheet(esc(c.first + ' ' + c.last) + ' · ' + esc(e.type || 'Event'), body, foot);
    m.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-act=editinv]')) { m.close(); openInvoice(b); return; }
      var em = ev.target.closest('[data-act=emailinv]');
      if (em) { em.disabled = true; em.textContent = 'Sending…'; api('booking/' + b.id + '/email', 'POST', {}).then(function (r) { toast(r.message); }).catch(fail).then(function () { em.disabled = false; em.textContent = 'Email to client'; }); }
    });
    function updated(nb) {
      var i = BK.bookings.findIndex(function (x) { return x.id === nb.id; }); if (i > -1) BK.bookings[i] = nb;
      m.close(); openBooking(nb); if (view.tab === 'bookings') drawBookings($('#fa-view'), BK);
      api('state').then(function (r) { S.stats = r.stats; var st = $('.fa-stats'); if (st) { var bs = st.querySelectorAll('b'); bs[0].textContent = r.stats.upcoming; bs[1].textContent = r.stats.waiting; bs[2].textContent = money(r.stats.owed); } });
      CU = null;
    }
    m.addEventListener('click', function (ev) {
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
    v.innerHTML = '<div class="fa-head"><div><h1>Team</h1><p>DJs can log in to DJ Admin to see bookings and customers and record payments. Only admins can change products, the booking form, the FAQ and the team.</p></div></div>' +
      '<form class="fa-card fa-team-add" novalidate><h2>Add a DJ</h2><div class="fa-grid"><label>First name<input class="fa-in" name="first" required></label><label>Last name<input class="fa-in" name="last"></label><label class="w2">Email<input class="fa-in" type="email" name="email" required><small>They get an email with a link to set their password.</small></label></div><p style="margin:14px 0 0"><button class="fa-btn red" type="submit">Add DJ</button></p></form>' +
      '<h2 class="fa-h2">People who can open DJ Admin</h2><div class="fa-list" id="fa-team"><div class="fa-loading">Loading…</div></div>';
    function draw(team) {
      $('#fa-team').innerHTML = team.map(function (u) {
        return '<div class="fa-row" data-id="' + u.id + '"><span class="fa-av">' + esc((u.first || u.name || '?').charAt(0).toUpperCase()) + '</span><div class="fa-row-main" style="cursor:default"><b>' + esc(u.name) + ' <span class="fa-tag ' + (u.role === 'Admin' ? 'red' : 'ok') + '">' + u.role + '</span>' + (u.me ? ' <span class="fa-tag">You</span>' : '') + '</b><span class="fa-meta"><span>' + esc(u.email) + '</span></span></div>' +
          (u.role === 'DJ' ? '<button type="button" class="fa-btn sm danger" data-act="rm">Remove access</button>' : '') + '</div>';
      }).join('') || '<div class="fa-empty">No one yet.</div>';
    }
    var team = [];
    api('team').then(function (r) { team = r.team; draw(team); }).catch(fail);
    var f = $('.fa-team-add', v);
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = $('[type=submit]', f); btn.disabled = true; btn.textContent = 'Adding…';
      api('team', 'POST', { first: f.first.value.trim(), last: f.last.value.trim(), email: f.email.value.trim() }).then(function (r) { toast(r.message); f.reset(); team = team.filter(function (x) { return x.id !== r.member.id; }).concat([r.member]); draw(team); CU = null; })
        .catch(fail).then(function () { btn.disabled = false; btn.textContent = 'Add DJ'; });
    });
    v.addEventListener('click', function (e) {
      var b = e.target.closest('[data-act=rm]'); if (!b) return;
      var id = +b.closest('.fa-row').dataset.id, u = team.filter(function (x) { return x.id === id; })[0];
      if (!confirm('Remove DJ Admin access for ' + u.name + '? Their login becomes a normal customer account.')) return;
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
    v.innerHTML = '<div class="fa-head"><div><h1>Settings</h1><p>Your main settings first, then every website widget A–Z. Changes here are the same as Appearance → Customize and the Elementor widgets\' shared content.</p></div></div>' + menuCard + widgets;
    filterW(v);
    bindSettings(v);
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
