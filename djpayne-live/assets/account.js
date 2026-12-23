/* DJ Payne Live — customer account page: log in, create account, dashboard tabs, profile. */
(function () {
  'use strict';
  var root = document.getElementById('djp-acc');
  if (!root || !window.DJP_ACC) return;
  var A = window.DJP_ACC;

  function post(path, body) {
    var h = { 'Content-Type': 'application/json' };
    if (A.nonce) h['X-WP-Nonce'] = A.nonce;
    return fetch(A.rest + path, { method: 'POST', headers: h, credentials: 'same-origin', body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); });
  }
  function data(f) {
    var o = {};
    [].forEach.call(f.elements, function (el) { if (!el.name) return; o[el.name] = el.type === 'checkbox' ? el.checked : el.value.trim(); });
    if (f.elements.password) o.password = f.elements.password.value; // keep spaces in passwords
    if (f.elements.current) o.current = f.elements.current.value;
    return o;
  }
  function err(f, msg, field) {
    var b = f.querySelector('.acc-err'); b.textContent = msg || ''; b.hidden = !msg;
    f.querySelectorAll('.bad').forEach(function (x) { x.classList.remove('bad'); });
    if (field && f.elements[field]) { f.elements[field].classList.add('bad'); f.elements[field].focus(); }
  }
  function busy(f, on, label) {
    var b = f.querySelector('[type=submit]');
    if (on) { b.dataset.l = b.textContent; b.textContent = label; b.disabled = true; } else { b.textContent = b.dataset.l || b.textContent; b.disabled = false; }
  }

  /* show / hide password */
  root.addEventListener('click', function (e) {
    var eye = e.target.closest('.acc-eye'); if (!eye) return;
    var i = eye.previousElementSibling, show = i.type === 'password';
    i.type = show ? 'text' : 'password'; eye.textContent = show ? 'Hide' : 'Show';
  });

  /* log in / create account tabs */
  function tab(t) {
    root.querySelectorAll('.acc-tabs [data-tab]').forEach(function (b) { var on = b.dataset.tab === t; b.classList.toggle('on', on); b.setAttribute('aria-selected', on); });
    root.querySelectorAll('.acc-auth [data-form]').forEach(function (f) { f.hidden = f.dataset.form !== t; });
    var f = root.querySelector('[data-form="' + t + '"]'); if (f) { var first = f.querySelector('input:not([type=hidden])'); if (first) first.focus(); }
  }
  root.querySelectorAll('[data-tab]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); tab(b.dataset.tab); }); });

  var lf = root.querySelector('[data-form=login]');
  if (lf) lf.addEventListener('submit', function (e) {
    e.preventDefault();
    var d = data(lf);
    if (!d.login) return err(lf, 'Enter your email.', 'login');
    if (!d.password) return err(lf, 'Enter your password.', 'password');
    err(lf, ''); busy(lf, true, 'Logging in…');
    d.redirect = A.redirect;
    post('login', d).then(function (r) {
      if (r.ok) { location.href = r.j.redirect || location.href; return; }
      busy(lf, false); err(lf, (r.j && r.j.message) || 'Could not log in — please try again.', 'password');
    }).catch(function () { busy(lf, false); err(lf, 'Network problem — please try again.'); });
  });

  var rf = root.querySelector('[data-form=register]');
  if (rf) rf.addEventListener('submit', function (e) {
    e.preventDefault();
    var d = data(rf);
    if (!d.first) return err(rf, 'Enter your first name.', 'first');
    if (!d.last) return err(rf, 'Enter your last name.', 'last');
    if (!/^\S+@\S+\.\S+$/.test(d.email)) return err(rf, 'Enter a valid email.', 'email');
    if (d.phone.replace(/\D/g, '').length < 7) return err(rf, 'Enter a valid phone number.', 'phone');
    if (d.password.length < 8) return err(rf, 'Choose a password with at least 8 characters.', 'password');
    err(rf, ''); busy(rf, true, 'Creating your account…');
    d.redirect = A.redirect;
    post('register', d).then(function (r) {
      if (r.ok) { location.href = r.j.redirect || location.href; return; }
      busy(rf, false);
      var f = r.j && r.j.data && r.j.data.fields ? Object.keys(r.j.data.fields)[0] : null;
      err(rf, (r.j && r.j.message) || 'Could not create your account — please try again.', f);
    }).catch(function () { busy(rf, false); err(rf, 'Network problem — please try again.'); });
  });

  /* dashboard sections */
  var nav = root.querySelectorAll('.acc-nav a');
  function sec(id) {
    if (!root.querySelector('#' + id + '[data-sec]')) id = 'bookings';
    root.querySelectorAll('[data-sec]').forEach(function (s) { s.hidden = s.id !== id; });
    nav.forEach(function (a) { a.classList.toggle('on', a.getAttribute('href') === '#' + id); });
  }
  root.addEventListener('click', function (e) { var g = e.target.closest('[data-accgo]'); if (!g || !nav.length) return; e.preventDefault(); history.replaceState(null, '', '#' + g.dataset.accgo); sec(g.dataset.accgo); var n = root.querySelector('.acc-nav'); if (n) n.scrollIntoView({ block: 'start', behavior: 'smooth' }); });
  window.addEventListener('hashchange', function () { if (nav.length) sec(location.hash.slice(1) || 'bookings'); });
  if (nav.length) {
    nav.forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); history.replaceState(null, '', a.getAttribute('href')); sec(a.getAttribute('href').slice(1)); }); });
    sec(location.hash.slice(1) || 'bookings');
  }

  var pf = root.querySelector('[data-form=profile]');
  if (pf) pf.addEventListener('submit', function (e) {
    e.preventDefault();
    var d = data(pf), ok = pf.querySelector('.acc-ok'); ok.hidden = true;
    err(pf, ''); busy(pf, true, 'Saving…');
    post('profile', d).then(function (r) {
      busy(pf, false);
      if (r.ok) { ok.textContent = r.j.message || 'Saved.'; ok.hidden = false; pf.elements.password.value = ''; pf.elements.current.value = ''; var h = root.querySelector('.acc-hd h1 em'); if (h && d.first) h.textContent = d.first + '.'; return; }
      var f = r.j && r.j.data && r.j.data.fields ? Object.keys(r.j.data.fields)[0] : null;
      err(pf, (r.j && r.j.message) || 'Could not save — please try again.', f);
    }).catch(function () { busy(pf, false); err(pf, 'Network problem — please try again.'); });
  });

  /* pay buttons: show progress */
  root.querySelectorAll('.acc-bk-act form').forEach(function (f) {
    f.addEventListener('submit', function (e) { var b = e.submitter; if (b) setTimeout(function () { b.disabled = true; b.textContent = 'Opening secure payment…'; }, 0); });
  });
})();
/* 1.7: phone "Manage booking" menu + jump from the next-event card */
(function () {
  var root = document.getElementById('djp-acc'); if (!root) return;
  root.addEventListener('click', function (e) {
    var m = e.target.closest('.acc-manage');
    if (m) { var box = m.parentNode, open = !box.classList.contains('open'); box.classList.toggle('open', open); m.setAttribute('aria-expanded', open); return; }
    var j = e.target.closest('[data-jump]');
    if (j) {
      e.preventDefault();
      var card = document.getElementById('bk-' + j.dataset.jump); if (!card) return;
      var past = card.closest('details'); if (past) past.open = true;
      var x = card.querySelector('.acc-bk-x'), mb = card.querySelector('.acc-manage');
      if (x && mb && getComputedStyle(mb).display !== 'none') { x.classList.add('open'); mb.setAttribute('aria-expanded', 'true'); }
      card.scrollIntoView({ behavior: 'smooth', block: 'start' });
      card.classList.remove('flash'); void card.offsetWidth; card.classList.add('flash');
    }
  });
})();
