/* DJ Payne Live — customer self-service: add-ons & hours, change / cancel requests, song requests. */
(function () {
  'use strict';
  var A = window.DJP_ACC, root = document.getElementById('djp-acc');
  if (!root || !A || !A.bk) return;

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function post(path, body) {
    return fetch(A.rest + path, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': A.nonce }, credentials: 'same-origin', body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); });
  }
  function fdate(d) { return d ? new Date(d + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }) : ''; }

  /* flash message after reload */
  try { var fm = sessionStorage.getItem('djp_acc_msg'); if (fm) { sessionStorage.removeItem('djp_acc_msg'); var bn = document.createElement('div'); bn.className = 'acc-flash'; bn.setAttribute('role', 'status'); bn.textContent = fm; root.prepend(bn); setTimeout(function () { bn.classList.add('out'); }, 6000); } } catch (e) {}
  function done(msg) { try { sessionStorage.setItem('djp_acc_msg', msg); } catch (e) {} location.hash = 'bookings'; location.reload(); }

  function sheet(title, sub, body, foot) {
    var m = document.createElement('div'); m.className = 'acc-modal';
    m.innerHTML = '<div class="acc-sheet" role="dialog" aria-modal="true" aria-label="' + esc(title) + '"><div class="acc-sheet-hd"><div><h3>' + esc(title) + '</h3>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div><button type="button" class="acc-x" data-x aria-label="Close">×</button></div><div class="acc-sheet-bd">' + body + '</div><div class="acc-sheet-ft">' + foot + '</div></div>';
    document.body.appendChild(m); document.documentElement.classList.add('acc-noscroll');
    function close() { m.remove(); document.documentElement.classList.remove('acc-noscroll'); document.removeEventListener('keydown', k); }
    function k(e) { if (e.key === 'Escape') close(); }
    document.addEventListener('keydown', k);
    m.addEventListener('click', function (e) { if (e.target === m || e.target.closest('[data-x]')) close(); });
    m.close = close;
    m.err = function (msg) { var b = m.querySelector('.acc-err'); if (b) { b.textContent = msg || ''; b.hidden = !msg; } };
    var f = m.querySelector('input:not([type=checkbox]),textarea'); if (f && window.innerWidth > 700) f.focus();
    return m;
  }
  function busy(btn, on, label) { if (on) { btn.dataset.l = btn.textContent; btn.textContent = label; btn.disabled = true; } else { btn.textContent = btn.dataset.l; btn.disabled = false; } }
  function stepper(val, min, max, unit) {
    return '<span class="acc-step" data-min="' + min + '" data-max="' + max + '"><button type="button" data-d="-1" aria-label="Less">−</button><b>' + val + '</b><button type="button" data-d="1" aria-label="More">+</button>' + (unit ? '<small>' + unit + '</small>' : '') + '</span>';
  }
  function bump(st, d) { var b = st.querySelector('b'), v = Math.max(+st.dataset.min, Math.min(+st.dataset.max, +b.textContent + d)); b.textContent = v; st.querySelector('[data-d="-1"]').disabled = v <= +st.dataset.min; st.querySelector('[data-d="1"]').disabled = v >= +st.dataset.max; return v; }

  /* ---------- add-ons & hours ---------- */
  function addons(bk) {
    var have = {}; bk.items.forEach(function (it) { have[it.id] = it; });
    var body = '';
    if (bk.pkg) {
      var cur = Math.max(bk.pkg.hours || 0, bk.pkg.included || 0);
      body += '<div class="acc-add-pk"><div><b>More time on ' + esc(bk.pkg.title) + '</b><small>Now ' + cur + ' hrs · extra hours ' + esc(bk.pkg.extra_label) + ' each</small></div>' + stepper(cur, cur, 24, 'hrs').replace('acc-step"', 'acc-step" data-pkg="1"') + '</div>';
    }
    body += '<div class="acc-add-list">' + A.addable.map(function (it) {
      var h = have[it.id], on = !!h;
      var ctl = '';
      if (it.unit === 'hour') { var cv = on ? (h.hours || it.min_hours) : it.min_hours; ctl = stepper(cv, on ? cv : it.min_hours, 24, 'hrs'); }
      else if (it.max_qty > 1) { var q = on ? h.qty : 1; ctl = stepper(q, on ? q : 1, it.max_qty, ''); }
      return '<label class="acc-add' + (on ? ' have' : '') + '" data-id="' + it.id + '"><span class="acc-add-img"' + (it.image ? ' style="background-image:url(' + esc(it.image) + ')"' : '') + '></span>' +
        '<span class="acc-add-t"><b>' + esc(it.title) + '</b><small>' + esc(it.price) + (on ? ' · <em>on your booking</em>' : '') + '</small></span>' +
        '<span class="acc-add-c">' + (on ? '' : '<input type="checkbox" aria-label="Add ' + esc(it.title) + '">') + (ctl ? '<span class="acc-add-ctl"' + (on ? '' : ' hidden') + '>' + ctl + '</span>' : (on ? '<span class="acc-add-ok">Added</span>' : '')) + '</span></label>';
    }).join('') + '</div><div class="acc-err" role="alert" hidden></div>';
    var foot = '<div class="acc-add-sum"><small>Adds</small><b data-more>$0.00</b><span data-tot>Total now ' + esc(bk.total) + '</span></div><button type="button" class="acc-btn red" data-go disabled>Add to my booking</button>';
    var m = sheet('Add-ons & extra hours', bk.type + ' · ' + fdate(bk.date) + ' · ' + bk.number, body, foot);
    var go = m.querySelector('[data-go]'), timer = null, seq = 0;
    m.querySelectorAll('.acc-step').forEach(function (st) { bump(st, 0); });
    function payload() {
      var add = [], pk = 0;
      m.querySelectorAll('.acc-add').forEach(function (row) {
        var id = +row.dataset.id, it = A.addable.filter(function (x) { return x.id === id; })[0], h = have[id];
        var cb = row.querySelector('input[type=checkbox]'), st = row.querySelector('.acc-step'), v = st ? +st.querySelector('b').textContent : 1;
        if (h) { if (st && v > (it.unit === 'hour' ? (h.hours || 0) : h.qty)) add.push(it.unit === 'hour' ? { id: id, hours: v, qty: h.qty } : { id: id, qty: v }); }
        else if (cb && cb.checked) add.push(it.unit === 'hour' ? { id: id, hours: v, qty: 1 } : { id: id, qty: v });
      });
      var ps = m.querySelector('[data-pkg]'); if (ps) pk = +ps.querySelector('b').textContent;
      return { add: add, pkg_hours: pk };
    }
    function preview() {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var p = payload(), my = ++seq; p.preview = 1;
        if (!p.add.length && (!bk.pkg || p.pkg_hours <= Math.max(bk.pkg.hours || 0, bk.pkg.included))) { m.querySelector('[data-more]').textContent = '$0.00'; m.querySelector('[data-tot]').textContent = 'Total now ' + bk.total; go.disabled = true; return; }
        post('booking/' + bk.id + '/addons', p).then(function (r) {
          if (my !== seq) return;
          if (!r.ok) { m.err(r.j.message || 'Could not price that.'); go.disabled = true; return; }
          m.err(''); m.querySelector('[data-more]').textContent = '+' + r.j.more; m.querySelector('[data-tot]').textContent = 'New total ' + r.j.total + ' · balance ' + r.j.balance; go.disabled = !(r.j.moreRaw > 0);
        });
      }, 250);
    }
    m.addEventListener('click', function (e) {
      var d = e.target.closest('[data-d]'); if (d) { e.preventDefault(); var st = d.closest('.acc-step'), row = d.closest('.acc-add'); bump(st, +d.dataset.d); if (row) { var cb = row.querySelector('input[type=checkbox]'); if (cb && !cb.checked) { cb.checked = true; row.classList.add('on'); var c = row.querySelector('.acc-add-ctl'); if (c) c.hidden = false; } } preview(); }
    });
    m.addEventListener('change', function (e) {
      if (e.target.type !== 'checkbox') return;
      var row = e.target.closest('.acc-add'), c = row.querySelector('.acc-add-ctl'); row.classList.toggle('on', e.target.checked); if (c) c.hidden = !e.target.checked; preview();
    });
    go.addEventListener('click', function () {
      busy(go, true, 'Adding…');
      post('booking/' + bk.id + '/addons', payload()).then(function (r) {
        if (r.ok) return done(r.j.message || 'Added to your booking.');
        busy(go, false); m.err(r.j.message || 'Could not add — please try again.');
      }).catch(function () { busy(go, false); m.err('Network problem — please try again.'); });
    });
  }

  /* ---------- change request ---------- */
  function change(bk) {
    var body = '<p class="acc-hint">Ask for a new date or time, or tell us what you\'d like to change. We\'ll confirm by email — nothing changes until we approve it.</p>' +
      '<div class="acc-form"><div class="acc-two"><label>Date<input type="date" name="date" min="' + esc(A.minDate) + '" value="' + esc(bk.date) + '"></label><span></span></div>' +
      '<div class="acc-two"><label>Start time<input type="time" name="start" value="' + esc(bk.start) + '"></label><label>End time<input type="time" name="end" value="' + esc(bk.end) + '"></label></div>' +
      '<label>Message<textarea name="msg" rows="4" maxlength="1500" placeholder="e.g. Can we move to the Saturday, or swap uplighting for the photo booth?"></textarea></label></div><div class="acc-err" role="alert" hidden></div>';
    var m = sheet('Request a change', bk.type + ' · ' + fdate(bk.date) + ' · ' + bk.number, body, '<button type="button" class="acc-btn ghost" data-x>Close</button><button type="button" class="acc-btn red" data-go>Send request</button>');
    var go = m.querySelector('[data-go]');
    go.addEventListener('click', function () {
      var v = function (n) { return m.querySelector('[name=' + n + ']').value.trim(); };
      if (v('date') === bk.date && v('start') === bk.start && v('end') === bk.end && v('msg').length < 3) { m.err('Change the date or time, or tell us what you\'d like to change.'); return; }
      busy(go, true, 'Sending…');
      post('booking/' + bk.id + '/request', { type: 'change', date: v('date'), start: v('start'), end: v('end'), msg: v('msg') }).then(function (r) {
        if (r.ok) return done(r.j.message || 'Request sent.');
        busy(go, false); m.err(r.j.message || 'Could not send — please try again.');
      }).catch(function () { busy(go, false); m.err('Network problem — please try again.'); });
    });
  }

  /* ---------- cancel request ---------- */
  function cancel(bk) {
    var body = '<div class="acc-warn"><b>Before you cancel</b><p>' + esc(A.terms) + '</p></div>' +
      '<div class="acc-form"><label>Why do you need to cancel?<textarea name="msg" rows="4" maxlength="1500" placeholder="Let us know — we may be able to move your date instead."></textarea></label></div>' +
      '<p class="acc-hint">This sends a request. Your booking stays active until we confirm by email. Questions? Call ' + esc(A.phone) + '.</p><div class="acc-err" role="alert" hidden></div>';
    var m = sheet('Cancel this booking?', bk.type + ' · ' + fdate(bk.date) + ' · ' + bk.number, body, '<button type="button" class="acc-btn ghost" data-x>Keep my booking</button><button type="button" class="acc-btn red" data-go>Send cancel request</button>');
    var go = m.querySelector('[data-go]');
    go.addEventListener('click', function () {
      var msg = m.querySelector('[name=msg]').value.trim();
      if (msg.length < 3) { m.err('Please tell us why you need to cancel.'); return; }
      busy(go, true, 'Sending…');
      post('booking/' + bk.id + '/request', { type: 'cancel', msg: msg }).then(function (r) {
        if (r.ok) return done('Cancel request sent — we\'ll reply by email.');
        busy(go, false); m.err(r.j.message || 'Could not send — please try again.');
      }).catch(function () { busy(go, false); m.err('Network problem — please try again.'); });
    });
  }

  /* ---------- song requests ---------- */
  function songs(bk) {
    var s = bk.songs || {};
    var body = '<p class="acc-hint">Help your DJ read the room. One song per line — artist and title is perfect. You can edit this until your event day.</p><div class="acc-form">' +
      '<label>Must play<textarea name="must" rows="5" maxlength="3000" placeholder="Bob Marley – Could You Be Loved&#10;Rihanna – Pon de Replay">' + esc(s.must) + '</textarea></label>' +
      '<label>Please don\'t play<textarea name="dont" rows="3" maxlength="3000" placeholder="Songs or styles to skip">' + esc(s.dont) + '</textarea></label>' +
      '<label>Special moments<textarea name="moments" rows="4" maxlength="3000" placeholder="Grand entrance, first dance, cake cutting, last song…">' + esc(s.moments) + '</textarea></label></div><div class="acc-err" role="alert" hidden></div>';
    var m = sheet('Song requests', bk.type + ' · ' + fdate(bk.date), body, '<button type="button" class="acc-btn ghost" data-x>Close</button><button type="button" class="acc-btn red" data-go>Save songs</button>');
    var go = m.querySelector('[data-go]');
    go.addEventListener('click', function () {
      var v = function (n) { return m.querySelector('[name=' + n + ']').value; };
      busy(go, true, 'Saving…');
      post('booking/' + bk.id + '/songs', { must: v('must'), dont: v('dont'), moments: v('moments') }).then(function (r) {
        if (r.ok) return done('Song requests saved — thank you!');
        busy(go, false); m.err(r.j.message || 'Could not save — please try again.');
      }).catch(function () { busy(go, false); m.err('Network problem — please try again.'); });
    });
  }

  var ACTS = { addons: addons, change: change, cancel: cancel, songs: songs };
  root.addEventListener('click', function (e) {
    var b = e.target.closest('.acc-act'); if (!b) return;
    if (b.dataset.act === 'delete') { delInv(b); return; }
    var bk = A.bk[b.dataset.id]; if (bk && ACTS[b.dataset.act]) ACTS[b.dataset.act](bk);
  });
})();

/* 1.9.1: delete an unpaid or fully paid invoice */
function delInv(b) {
  var paid = b.dataset.paid === '1';
  if (!confirm(paid ? 'Remove this paid invoice from your list? Your receipt stays in your email.' : 'Cancel this booking and delete the invoice? This can\'t be undone.')) return;
  b.disabled = true;
  fetch(window.DJP_ACC.rest + 'booking/' + b.dataset.id + '/delete', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.DJP_ACC.nonce }, credentials: 'same-origin', body: '{}' })
    .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
    .then(function (r) { if (!r.ok) { b.disabled = false; alert((r.j && r.j.message) || 'Could not delete — please try again.'); return; } try { sessionStorage.setItem('djp_acc_msg', r.j.message); } catch (e) {} location.hash = 'bookings'; location.reload(); })
    .catch(function () { b.disabled = false; alert('Network problem — please try again.'); });
}
