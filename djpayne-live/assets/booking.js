/* DJ Payne Live — booking wizard. Prices shown here mirror DJP_Pricing (PHP); the server recalculates on submit. */
(function () {
  'use strict';
  var root = document.getElementById('djp-book');
  if (!root || !window.DJP_BOOK) return;
  var D = window.DJP_BOOK, S = D.settings, items = D.items || [];
  var form = root.querySelector('.djp-main');
  var state = { step: 1, pkg: null, picks: {}, hrs: {}, tset: false }; // picks: id -> qty; hrs: id -> hours the customer picked
  var byId = {}; items.forEach(function (i) { byId[i.id] = i; });

  /* ---------- helpers ---------- */
  function money(n) { n = Math.round(n * 100) / 100; var s = Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); return (n < 0 ? '-' : '') + S.currency + s; }
  function short(n) { return money(n).replace(/\.00$/, ''); }
  function num(n) { return (Math.round(n * 100) / 100).toString(); }
  function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function val(n) { var f = form.elements[n]; return f ? (f.type === 'checkbox' ? f.checked : f.value.trim()) : ''; }
  function hours() {
    var a = /^(\d{1,2}):(\d{2})$/.exec(val('start')), b = /^(\d{1,2}):(\d{2})$/.exec(val('end'));
    if (!a || !b) return 0;
    var s = +a[1] * 60 + +a[2], e = +b[1] * 60 + +b[2]; if (e <= s) e += 1440;
    return Math.ceil(((e - s) / 60) * 2) / 2;
  }
  /* ---------- hours per package / hourly item ---------- */
  var MAXH = 24;
  function minH(i) { return i.kind === 'package' ? Math.max(1, +i.included_hours || 0) : Math.max(1, +i.min_hours || 0); }
  function hasHours(i) { return i.kind === 'package' || i.unit === 'hour'; }
  /** Hours for this item: what the customer picked, else the event length (never below the item's minimum). */
  function itemH(i) {
    if (state.hrs[i.id]) return Math.max(minH(i), Math.min(MAXH, state.hrs[i.id]));
    return Math.max(minH(i), Math.min(MAXH, state.tset ? Math.ceil(hours()) : 0)); // starts at the first hour until the customer sets event times
  }
  function stepH(i, d) { state.hrs[i.id] = Math.max(minH(i), Math.min(MAXH, itemH(i) + d)); sync(); }
  function hrsCtl(i) {
    return '<span class="o-hrs" data-hid="' + i.id + '"><span class="o-hl">Hours</span>' +
      '<span role="button" tabindex="0" class="o-hb" data-h="-1" aria-label="One hour less">−</span><b aria-live="polite">' + minH(i) + '</b>' +
      '<span role="button" tabindex="0" class="o-hb" data-h="1" aria-label="One hour more">+</span><small class="o-hn"></small></span>';
  }
  function bindHrs(box, i) {
    box.querySelectorAll('[data-h]').forEach(function (b) {
      function go(e) { e.preventDefault(); e.stopPropagation(); if (i.kind === 'package' && state.pkg !== i.id) state.pkg = i.id; else if (i.kind !== 'package' && !state.picks[i.id]) state.picks[i.id] = 1; stepH(i, +b.dataset.h); }
      b.addEventListener('click', go);
      b.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') go(e); });
    });
  }
  form.addEventListener('input', function (e) { if (e.target && (e.target.name === 'start' || e.target.name === 'end')) state.tset = true; }, true);
  form.addEventListener('change', function (e) { if (e.target && (e.target.name === 'start' || e.target.name === 'end')) state.tset = true; }, true);
  function unitLabel(i) { return i.unit === 'hour' ? short(i.price) + ' / hr' : short(i.price) + (i.price_note ? ' ' + i.price_note : ''); }

  /* ---------- quote (mirror of PHP) ---------- */
  function quote() {
    var H = hours(), lines = [];
    if (state.pkg && byId[state.pkg]) {
      var p = byId[state.pkg];
      lines.push({ label: p.title + ' · ' + num(itemH(p)) + ' hrs', desc: num(p.included_hours) + ' hrs included', total: +p.price });
      var extra = Math.max(0, itemH(p) - p.included_hours);
      if (extra > 0 && p.extra_hour > 0) lines.push({ label: 'Additional hours', desc: num(extra) + ' × ' + short(p.extra_hour), total: extra * p.extra_hour });
    }
    Object.keys(state.picks).forEach(function (id) {
      var i = byId[id]; if (!i) return; var q = state.picks[id];
      if (i.unit === 'hour') { var h = itemH(i); lines.push({ label: i.title, desc: num(h) + ' hrs × ' + short(i.price), total: h * i.price }); }
      else lines.push({ label: i.title + (q > 1 ? ' × ' + q : ''), desc: i.price_note || '', total: q * i.price });
    });
    var sub = lines.reduce(function (a, l) { return a + Math.round(l.total * 100) / 100; }, 0);
    var disc = val('newclient') && S.newclient_pct > 0 ? Math.round(sub * S.newclient_pct) / 100 : 0;
    var tax = S.tax_pct > 0 ? Math.round((sub - disc) * S.tax_pct) / 100 : 0;
    var total = Math.round((sub - disc + tax) * 100) / 100;
    var dep = S.deposit_pct > 0 && S.deposit_pct < 100 ? Math.round(total * S.deposit_pct) / 100 : total;
    return { H: H, lines: lines, sub: sub, disc: disc, tax: tax, total: total, dep: dep };
  }

  /* ---------- render catalog ---------- */
  function renderLists() {
    var pk = root.querySelector('[data-list=package]'), sv = root.querySelector('[data-list=service]'), ad = root.querySelector('[data-list=addon]');
    items.forEach(function (i) {
      if (i.kind === 'package') {
        var c = el('button', 'djp-opt-pk' + (i.featured ? ' feat' : ''));
        c.type = 'button'; c.dataset.id = i.id; c.setAttribute('aria-pressed', 'false');
        c.innerHTML = (i.image ? '<span class="o-img" style="background-image:url(' + esc(i.image) + ')"></span>' : '') +
          '<span class="o-body">' + (i.badge ? '<span class="o-badge">' + esc(i.badge) + '</span>' : '') +
          '<span class="o-t">' + esc(i.title) + '</span><span class="o-p">' + short(i.price) + '<small> · ' + num(i.included_hours) + ' hrs</small></span>' +
          '<span class="o-d">' + esc(i.short) + '</span>' +
          (i.features.length ? '<span class="o-f">' + i.features.slice(0, 5).map(function (f) { return '<span>' + esc(f) + '</span>'; }).join('') + '</span>' : '') +
          hrsCtl(i) + '<span class="o-sel"><i></i><b class="o-on">Selected</b><b class="o-off">Select package</b></span></span>';
        c.addEventListener('click', function () { state.pkg = state.pkg === i.id ? null : i.id; sync(); });
        bindHrs(c, i);
        pk.appendChild(c);
      } else {
        var r = el('div', 'djp-opt'); r.dataset.id = i.id;
        r.innerHTML = '<button type="button" class="o-tog" aria-pressed="false">' + (i.image ? '<span class="o-thumb" style="background-image:url(' + esc(i.image) + ')"></span>' : '') +
          '<span class="o-txt"><span class="o-t">' + esc(i.title) + '</span><span class="o-d">' + esc(i.short) + '</span></span>' +
          '<span class="o-pr">' + (i.unit === 'hour' ? short(i.price) + ' / hr' : short(i.price)) + (i.unit === 'hour' && i.min_hours ? '<small>min ' + num(i.min_hours) + ' hrs</small>' : (i.unit !== 'hour' && i.price_note ? '<small>' + esc(i.price_note) + '</small>' : '')) + '</span><span class="o-chk" aria-hidden="true"></span></button>' +
          (i.unit === 'hour' ? '<span class="o-hwrap" hidden>' + hrsCtl(i) + '</span>' : '') + (i.unit === 'event' && i.max_qty > 1 ? '<span class="o-qty" hidden><button type="button" data-q="-1" aria-label="Less">−</button><b>1</b><button type="button" data-q="1" aria-label="More">+</button></span>' : '');
        r.querySelector('.o-tog').addEventListener('click', function () { if (state.picks[i.id]) delete state.picks[i.id]; else state.picks[i.id] = 1; sync(); });
        if (i.unit === 'hour') bindHrs(r, i);
        r.querySelectorAll('[data-q]').forEach(function (b) {
          b.addEventListener('click', function () { var q = (state.picks[i.id] || 1) + +b.dataset.q; state.picks[i.id] = Math.max(1, Math.min(i.max_qty, q)); sync(); });
        });
        r.dataset.grp = i.cat_id || 0;
        (i.kind === 'addon' ? ad : sv).appendChild(r);
      }
    });
    // Group services and add-ons under their category / subcategory headings.
    [sv, ad].forEach(function (list) {
      var rows = [].slice.call(list.children);
      if (!rows.some(function (x) { return +x.dataset.grp; })) return;
      rows.sort(function (a, b) { var A = byId[a.dataset.id], B = byId[b.dataset.id]; return (A.cat_rank || 9999) - (B.cat_rank || 9999) || (A.order || 0) - (B.order || 0); });
      var lastMain = null, lastGrp = null;
      rows.forEach(function (row) {
        var it = byId[row.dataset.id], main = it.parent || it.cat || 'More', sub = it.parent ? it.cat : '';
        if (main !== lastMain) { list.appendChild(el('div', 'djp-grp', esc(main))); lastMain = main; lastGrp = null; }
        if (sub && row.dataset.grp !== lastGrp) list.appendChild(el('div', 'djp-grp-sub', esc(sub)));
        lastGrp = row.dataset.grp;
        list.appendChild(row);
      });
    });
    [pk, sv, ad].forEach(function (l) { if (!l.children.length) { l.previousElementSibling.hidden = true; l.hidden = true; } });
  }

  /* ---------- summary & state sync ---------- */
  function sync() {
    root.querySelectorAll('.djp-opt-pk').forEach(function (c) { var on = +c.dataset.id === state.pkg; c.classList.toggle('on', on); c.setAttribute('aria-pressed', on); });
    root.querySelectorAll('.djp-opt').forEach(function (r) {
      var id = r.dataset.id, on = !!state.picks[id]; r.classList.toggle('on', on); r.querySelector('.o-tog').setAttribute('aria-pressed', on);
      var q = r.querySelector('.o-qty'); if (q) { q.hidden = !on; q.querySelector('b').textContent = state.picks[id] || 1; }
      var hw = r.querySelector('.o-hwrap'); if (hw) hw.hidden = !on;
    });
    root.querySelectorAll('.o-hrs').forEach(function (box) {
      var i = byId[box.dataset.hid], h = itemH(i);
      box.querySelector('b').textContent = h;
      box.querySelector('[data-h="-1"]').setAttribute('aria-disabled', h <= minH(i));
      box.querySelector('[data-h="1"]').setAttribute('aria-disabled', h >= MAXH);
      var n = '';
      if (i.kind === 'package') { var x = h - i.included_hours; n = x > 0 && i.extra_hour > 0 ? '+' + num(x) + ' extra × ' + short(i.extra_hour) : num(i.included_hours) + ' included'; }
      else n = short(h * i.price);
      box.querySelector('.o-hn').textContent = n;
    });
    var Q = quote(), ul = root.querySelector('.djp-sum-lines');
    ul.innerHTML = Q.lines.length ? Q.lines.map(function (l) { return '<li><span><b>' + esc(l.label) + '</b>' + (l.desc ? '<small>' + esc(l.desc) + '</small>' : '') + '</span><em>' + money(l.total) + '</em></li>'; }).join('')
      : '<li class="empty">Choose a package, service or add-on to see your price.</li>';
    var t = '';
    if (Q.lines.length) {
      t += '<div><span>Subtotal</span><span>' + money(Q.sub) + '</span></div>';
      if (Q.disc) t += '<div class="disc"><span>New client (' + num(S.newclient_pct) + '%)</span><span>-' + money(Q.disc) + '</span></div>';
      if (Q.tax) t += '<div><span>' + esc(S.tax_label) + ' (' + num(S.tax_pct) + '%)</span><span>' + money(Q.tax) + '</span></div>';
      t += '<div class="tot"><span>Total</span><span>' + money(Q.total) + '</span></div>';
      if (Q.dep < Q.total) t += '<div class="dep"><span>Deposit to secure your date (' + num(S.deposit_pct) + '%)</span><span>' + money(Q.dep) + '</span></div>';
    }
    root.querySelector('.djp-sum-tot').innerHTML = t;
    root.querySelector('.djp-mtot').textContent = Q.lines.length ? money(Q.total) : '—';
    var ev = [];
    if (val('type')) ev.push(esc(val('type')));
    if (val('date')) { var d = new Date(val('date') + 'T12:00:00'); ev.push(d.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })); }
    var evH = state.tset ? Q.H : (state.pkg && byId[state.pkg] ? itemH(byId[state.pkg]) : 0);
    if (evH) ev.push(num(evH) + ' hrs');
    root.querySelector('.djp-sum-ev').innerHTML = ev.length ? ev.join(' · ') : '<span>Event details in step 2</span>';
    var hb = root.querySelector('.djp-hours');
    if (hb) { var pp = state.pkg && byId[state.pkg], ph = pp ? itemH(pp) : 0; hb.innerHTML = Q.H ? 'Event length: <b>' + num(Q.H) + ' hours</b>' + (pp && ph !== Math.ceil(Q.H) ? ' — your package is set to ' + num(ph) + ' hrs (change it on step 1)' : '') : ''; }
  }

  /* ---------- steps ---------- */
  function showErr(msg, field) {
    var b = root.querySelector('.djp-err'); b.textContent = msg || ''; b.hidden = !msg;
    form.querySelectorAll('.bad').forEach(function (x) { x.classList.remove('bad'); });
    if (field && form.elements[field]) { form.elements[field].classList.add('bad'); try { form.elements[field].focus({ preventScroll: false }); } catch (e) {} }
  }
  function validate(step) {
    if (step === 1 && !state.pkg && !Object.keys(state.picks).length) return ['Choose a package or at least one service to continue.'];
    if (step === 2) {
      if (!val('type')) return ['Choose your event type.', 'type'];
      if (!val('date')) return ['Choose your event date.', 'date'];
      if (val('date') < S.min_date) return ['Online bookings need a little notice — choose ' + new Date(S.min_date + 'T12:00:00').toLocaleDateString() + ' or later, or call us.', 'date'];
      if ((S.full || []).indexOf(val('date')) > -1) return ['Sorry, that date is fully booked. Please pick another date.', 'date'];
      if (val('start') && val('end') && S.busy && S.busy.length) {
        var pad = function (t) { return t.length === 4 ? '0' + t : t; }, st = pad(val('start')), en = pad(val('end')), d0 = val('date');
        var d1 = d0; if (en <= st) { var nx = new Date(d0 + 'T12:00:00'); nx.setDate(nx.getDate() + 1); d1 = nx.getFullYear() + '-' + ('0' + (nx.getMonth() + 1)).slice(-2) + '-' + ('0' + nx.getDate()).slice(-2); }
        var a = d0 + ' ' + st, b = d1 + ' ' + en;
        var hit = S.busy.filter(function (x) { return a < x[1] && x[0] < b; });
        if (hit.length) {
          var t12 = function (s) { var p = s.slice(11).split(':'), h = +p[0]; return (h % 12 || 12) + ':' + p[1] + ' ' + (h >= 12 ? 'PM' : 'AM'); };
          return ['Sorry — we\'re already booked ' + hit.map(function (x) { return t12(x[0]) + ' – ' + t12(x[1]); }).join(' and ') + ' around that date, so this time overlaps. Please choose a time that doesn\'t overlap, or call us and we\'ll see what we can do.', 'start'];
        }
      }
      if (!hours()) return ['Choose your start and end times.', 'start'];
      var ad = form.elements.address; if (ad && ad.required && !val('address')) return ['Enter the event address.', 'address'];
    }
    if (step === 3) {
      if (!val('first')) return ['Enter your first name.', 'first'];
      if (!val('last')) return ['Enter your last name.', 'last'];
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val('email'))) return ['Enter a valid email — your invoice is sent there.', 'email'];
      if (val('phone').replace(/\D/g, '').length < 7) return ['Enter a phone number we can reach you on.', 'phone'];
      if (!D.user && D.requireAccount && (form.elements.password.value || '').length < 8) return ['Create a password with at least 8 characters for your account — or tap "I have an account" to log in.', 'password'];
      if (!D.user && !D.requireAccount && form.elements.password.value && form.elements.password.value.length < 8) return ['Your password needs at least 8 characters (or leave it empty).', 'password'];
      if (!val('agree')) return ['Please agree to the booking terms.', 'agree'];
    }
    return null;
  }
  function go(n) {
    state.step = n; root.dataset.step = n;
    root.querySelectorAll('.djp-pane').forEach(function (p) { p.hidden = +p.dataset.pane !== n; });
    root.querySelectorAll('.djp-steps li').forEach(function (li) { var s = +li.dataset.go; li.classList.toggle('on', s === n); li.classList.toggle('done', s < n); });
    root.querySelector('[data-act=back]').hidden = n === 1;
    root.querySelectorAll('[data-act=next]').forEach(function (b) { b.textContent = n === 3 ? 'Get my invoice' : 'Continue'; });
    showErr('');
    var top = root.getBoundingClientRect().top + window.scrollY - 110;
    if (window.scrollY > top) window.scrollTo({ top: top, behavior: 'smooth' });
  }
  function next() {
    var e = validate(state.step);
    if (e) { showErr(e[0], e[1]); return; }
    if (state.step < 3) go(state.step + 1); else submit();
  }
  function submit() {
    var btns = root.querySelectorAll('[data-act=next]');
    btns.forEach(function (b) { b.disabled = true; b.textContent = 'Creating your invoice…'; });
    var picks = []; if (state.pkg) picks.push({ id: state.pkg, qty: 1, hours: itemH(byId[state.pkg]) });
    Object.keys(state.picks).forEach(function (id) { var it = byId[id], p = { id: +id, qty: state.picks[id] }; if (it && it.unit === 'hour') p.hours = itemH(it); picks.push(p); });
    var body = {
      items: picks, newclient: val('newclient'), website: val('website'),
      client: { first: val('first'), last: val('last'), email: val('email'), phone: val('phone') }, password: D.user ? '' : form.elements.password.value,
      event: { type: val('type'), date: val('date'), start: val('start'), end: val('end'), guests: val('guests'), venue: val('venue'), address: val('address'), city: val('city'), notes: val('notes') }
    };
    var hdr = { 'Content-Type': 'application/json' }; if (D.user) hdr['X-WP-Nonce'] = D.nonce; // visitors' pages may be cached, so only logged-in users send a nonce
    fetch(D.rest + 'book', { method: 'POST', headers: hdr, credentials: 'same-origin', body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (res.ok && res.j.invoice) { root.classList.add('done'); try { sessionStorage.removeItem(SKEY); } catch (e) {} window.location.href = res.j.invoice; return; }
        if (res.j && res.j.code === 'djp_account_exists') { showErr(res.j.message, 'email'); openLogin(val('email')); btns.forEach(function (b) { b.disabled = false; b.textContent = 'Get my invoice'; }); return; }
        var f = res.j && res.j.data && res.j.data.fields ? Object.keys(res.j.data.fields)[0] : null;
        var stepOf = { items: 1, type: 2, date: 2, start: 2, address: 2, first: 3, last: 3, email: 3, phone: 3, password: 3 };
        if (f && stepOf[f] && stepOf[f] !== state.step) go(stepOf[f]);
        showErr((res.j && res.j.message) || 'Something went wrong — please try again.', f === 'items' ? null : f);
        btns.forEach(function (b) { b.disabled = false; b.textContent = 'Get my invoice'; });
      })
      .catch(function () { showErr('Network problem — please check your connection and try again.'); btns.forEach(function (b) { b.disabled = false; b.textContent = 'Get my invoice'; }); });
  }

  /* ---------- init ---------- */
  var sel = form.elements.type;
  (S.event_types || []).forEach(function (t) { var o = document.createElement('option'); o.value = o.textContent = t; sel.appendChild(o); });
  form.elements.date.min = S.min_date;
  if (S.newclient_pct > 0) root.querySelector('.djp-nc-pct').textContent = num(S.newclient_pct) + '%'; else root.querySelector('.djp-nc-wrap').remove();
  root.querySelector('.djp-terms').textContent = D.terms || '';
  renderLists();

  var qs = new URLSearchParams(location.search);
  items.forEach(function (i) {
    if (qs.get('package') === i.slug && i.kind === 'package') state.pkg = i.id;
    if ((qs.get('add') || '').split(',').indexOf(i.slug) > -1 && i.kind !== 'package') state.picks[i.id] = 1;
  });
  ['type', 'date', 'guests'].forEach(function (k) {
    var v = qs.get(k); if (!v) return;
    if (k === 'type' && ![].some.call(sel.options, function (o) { return o.value === v; })) return;
    form.elements[k].value = v;
  });

  /* ---------- accounts ---------- */
  var SKEY = 'djp_book_v1', KEEP = ['type', 'date', 'start', 'end', 'guests', 'venue', 'address', 'city', 'notes', 'first', 'last', 'phone', 'email'];
  function saveState() {
    var f = {}; KEEP.forEach(function (k) { if (form.elements[k]) f[k] = form.elements[k].value; });
    f.newclient = val('newclient');
    try { sessionStorage.setItem(SKEY, JSON.stringify({ pkg: state.pkg, picks: state.picks, hrs: state.hrs, tset: state.tset, step: state.step, f: f })); } catch (e) {}
  }
  function restoreState() {
    var raw; try { raw = sessionStorage.getItem(SKEY); sessionStorage.removeItem(SKEY); } catch (e) {}
    if (!raw) return 0;
    var o; try { o = JSON.parse(raw); } catch (e) { return 0; }
    state.pkg = o.pkg && byId[o.pkg] ? o.pkg : null; state.picks = {}; state.hrs = o.hrs || {}; state.tset = !!o.tset;
    Object.keys(o.picks || {}).forEach(function (id) { if (byId[id]) state.picks[id] = o.picks[id]; });
    Object.keys(o.f || {}).forEach(function (k) {
      var el = form.elements[k]; if (!el) return;
      if (el.type === 'checkbox') el.checked = !!o.f[k];
      else if (!(D.user && k === 'email') && o.f[k] !== '') el.value = o.f[k];
    });
    return o.step || 1;
  }
  var acct = root.querySelector('.djp-acct'), pass = root.querySelector('.djp-pass');
  function openLogin(email) {
    var box = acct.querySelector('.djp-login'); if (!box) return;
    box.hidden = false; var e = box.querySelector('[data-l=login]'); if (email) e.value = email;
    (email ? box.querySelector('[data-l=password]') : e).focus();
  }
  if (D.user) {
    acct.hidden = false;
    acct.innerHTML = '<div class="djp-acct-in"><span class="djp-acct-av">' + esc((D.user.first || D.user.name || '?').charAt(0).toUpperCase()) + '</span>' +
      '<div>Booking as <b>' + esc(D.user.name || D.user.email) + '</b><small>' + esc(D.user.email) + ' · saved to <a href="' + esc(D.accountUrl) + '">your account</a></small></div>' +
      '<a class="djp-acct-out" href="' + esc(D.logoutUrl) + '">Not you?</a></div>';
    ['first', 'last', 'email', 'phone'].forEach(function (k) { if (form.elements[k] && D.user[k] && !form.elements[k].value) form.elements[k].value = D.user[k]; });
    form.elements.email.readOnly = true; form.elements.email.title = 'Your account email';
  } else {
    acct.hidden = false; pass.hidden = false;
    if (!D.requireAccount) {
      pass.querySelector('.djp-pass-l').textContent = 'Create a password (optional)';
      pass.querySelector('small').textContent = 'Add one to save this booking to a free account where you can see your invoices and pay online.';
    }
    acct.innerHTML = '<div class="djp-acct-in"><span class="djp-acct-av">★</span><div><b>' + (D.requireAccount ? 'Your free account is created with this booking.' : 'Save your booking to an account.') + '</b>' +
      '<small>See your bookings and invoices and pay online anytime.</small></div><button type="button" class="djp-acct-out" data-act="login">I have an account</button></div>' +
      '<div class="djp-login" hidden><div class="djp-login-f">' +
      '<label>Email<input type="text" data-l="login" autocomplete="username"></label>' +
      '<label>Password<span class="djp-pw"><input type="password" data-l="password" autocomplete="current-password"><button type="button" class="djp-eye" aria-label="Show password">Show</button></span></label>' +
      '<button type="button" class="djp-btn gold" data-act="dologin">Log in</button></div>' +
      '<div class="djp-login-m"><a href="' + esc(D.lostUrl) + '" target="_blank" rel="noopener">Forgot password?</a><span class="djp-login-err" role="alert"></span></div></div>';
    acct.querySelector('[data-act=login]').addEventListener('click', function () { var b = acct.querySelector('.djp-login'); if (b.hidden) openLogin(val('email')); else b.hidden = true; });
    var doLogin = function () {
      var box = acct.querySelector('.djp-login'), btn = box.querySelector('[data-act=dologin]'), er = box.querySelector('.djp-login-err');
      var l = box.querySelector('[data-l=login]').value.trim(), p = box.querySelector('[data-l=password]').value;
      if (!l || !p) { er.textContent = 'Enter your email and password.'; return; }
      btn.disabled = true; btn.textContent = 'Logging in…'; er.textContent = '';
      fetch(D.rest + 'account/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin', body: JSON.stringify({ login: l, password: p, remember: true }) })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          if (res.ok) { saveState(); location.reload(); return; }
          er.textContent = (res.j && res.j.message) || 'Could not log in.'; btn.disabled = false; btn.textContent = 'Log in';
        }).catch(function () { er.textContent = 'Network problem — please try again.'; btn.disabled = false; btn.textContent = 'Log in'; });
    };
    acct.querySelector('[data-act=dologin]').addEventListener('click', doLogin);
    acct.querySelectorAll('.djp-login input').forEach(function (i) { i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); doLogin(); } }); });
  }
  root.addEventListener('click', function (e) {
    var eye = e.target.closest('.djp-eye'); if (!eye) return;
    var i = eye.previousElementSibling, show = i.type === 'password'; i.type = show ? 'text' : 'password'; eye.textContent = show ? 'Hide' : 'Show';
  });
  var resumeStep = restoreState();

  form.addEventListener('input', sync);
  form.addEventListener('change', sync);
  form.addEventListener('submit', function (e) { e.preventDefault(); next(); });
  root.querySelectorAll('[data-act=next]').forEach(function (b) { b.addEventListener('click', next); });
  root.querySelector('[data-act=back]').addEventListener('click', function () { go(Math.max(1, state.step - 1)); });
  root.querySelectorAll('.djp-steps li').forEach(function (li) {
    li.addEventListener('click', function () { var t = +li.dataset.go; if (t < state.step) go(t); else if (t > state.step) { for (var s = state.step; s < t; s++) { var e = validate(s); if (e) { go(s); showErr(e[0], e[1]); return; } } go(t); } });
  });
  sync();
  if (resumeStep > 1) go(resumeStep);
  if (state.pkg || Object.keys(state.picks).length) {
    var first = root.querySelector('.djp-opt-pk.on, .djp-opt.on');
    if (first && qs.get('add')) setTimeout(function () { first.scrollIntoView({ block: 'center', behavior: 'smooth' }); }, 300);
  }
})();
