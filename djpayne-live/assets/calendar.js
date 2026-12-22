/* DJ Payne Live — public availability calendar */
(function () {
  'use strict';
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function ym(y, m) { return y + '-' + pad(m + 1); }
  function nice(d) { return new Date(d + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }); }

  function Cal(el) {
    var C = JSON.parse(el.dataset.cfg), cache = {}, now = new Date(C.today + 'T12:00:00');
    var cur = { y: now.getFullYear(), m: now.getMonth() }, start = { y: cur.y, m: cur.m }, sel = null;
    cache[C.first.month] = C.first;
    function idx(p) { return (p.y - start.y) * 12 + p.m - start.m; }
    function load(key) {
      if (cache[key]) return Promise.resolve(cache[key]);
      return fetch(C.rest + '?month=' + key, { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (j) { cache[key] = j; return j; });
    }
    function state(d, data) {
      var slots = (data.days && data.days[d]) || [];
      if (d < C.today) return { s: 'past', slots: slots };
      if ((data.blocked || []).indexOf(d) > -1) return { s: 'booked', slots: slots, blocked: true };
      if ((data.full || []).indexOf(d) > -1) return { s: 'booked', slots: slots };
      if (slots.some(function (x) { return x.s === 'booked'; })) return { s: 'booked', slots: slots };
      if (slots.length) return { s: 'pending', slots: slots };
      if (d < C.minDate) return { s: 'soon', slots: slots };
      return { s: 'open', slots: slots };
    }
    var LBL = { booked: 'Booked', pending: 'Pending', open: 'Open', part: 'Some times booked', past: '', soon: 'Call us' };
    function draw(data) {
      var key = ym(cur.y, cur.m), first = new Date(cur.y, cur.m, 1), lead = first.getDay(), n = new Date(cur.y, cur.m + 1, 0).getDate();
      var cells = '';
      for (var i = 0; i < lead; i++) cells += '<span class="c-pad" aria-hidden="true"></span>';
      for (var d = 1; d <= n; d++) {
        var ds = key + '-' + pad(d), st = state(ds, data), times = st.slots.slice(0, 2).map(function (x) { return '<i class="t-' + x.s + '">' + esc(x.from) + '</i>'; }).join('') + (st.slots.length > 2 ? '<i>+' + (st.slots.length - 2) + '</i>' : '');
        cells += '<button type="button" class="c-day d-' + st.s + (ds === C.today ? ' is-today' : '') + (ds === sel ? ' is-sel' : '') + '" data-d="' + ds + '"' + (st.s === 'past' ? ' disabled' : '') + ' aria-label="' + esc(nice(ds) + (LBL[st.s] ? ', ' + LBL[st.s] : '')) + '"><b>' + d + '</b><span class="c-st">' + (LBL[st.s] || '') + '</span><span class="c-times">' + times + '</span></button>';
      }
      var prevOk = idx(cur) > 0, nextOk = idx(cur) < C.months - 1;
      el.innerHTML = '<div class="djp-cal-hd"><button type="button" class="c-nav" data-nav="-1" aria-label="Previous month"' + (prevOk ? '' : ' disabled') + '>‹</button><h3>' + MONTHS[cur.m] + ' ' + cur.y + '</h3><button type="button" class="c-nav" data-nav="1" aria-label="Next month"' + (nextOk ? '' : ' disabled') + '>›</button></div>' +
        '<div class="djp-cal-legend"><span><i class="l-open"></i>Open</span><span><i class="l-pending"></i>Invoice not paid yet</span><span><i class="l-booked"></i>Booked</span></div>' +
        '<div class="djp-cal-grid" role="grid">' + DOW.map(function (w) { return '<span class="c-dow">' + w + '</span>'; }).join('') + cells + '</div>' +
        '<div class="djp-cal-info" aria-live="polite">' + info(sel, data) + '</div>';
    }
    function info(d, data) {
      if (!d || d.slice(0, 7) !== ym(cur.y, cur.m)) return '<p class="c-hint">Tap a date to see its times.</p>';
      var st = state(d, data), list = st.slots.length ? '<ul>' + st.slots.map(function (x) { return '<li class="t-' + x.s + '"><i></i>' + esc(x.from + (x.to ? ' – ' + x.to : '')) + '<em>' + (x.s === 'booked' ? 'Booked' : 'Pending payment') + '</em></li>'; }).join('') + '</ul>' : '';
      var msg = '', btn = '';
      if (st.blocked) msg = 'Not available on this date.';
      else if (st.s === 'booked') msg = 'This date is booked.';
      else if (st.s === 'pending') msg = 'Held by an invoice that isn\'t paid yet — it may still open up.';
      else if (st.s === 'soon') msg = 'Too soon to book online — call ' + esc(C.phone) + '.';
      else msg = 'This date is open.';
      if (C.book && (st.s === 'open' || st.s === 'pending')) btn = '<a class="c-book" href="' + esc(C.book + (C.book.indexOf('?') > -1 ? '&' : '?') + 'date=' + d) + '">' + (st.s === 'open' ? 'Book this date' : 'Check this date') + ' →</a>';
      return '<div class="c-sel d-' + st.s + '"><div><b>' + esc(nice(d)) + '</b><p>' + msg + '</p>' + list + '</div>' + btn + '</div>';
    }
    function go() {
      var key = ym(cur.y, cur.m);
      el.classList.add('is-busy');
      load(key).then(function (data) { el.classList.remove('is-busy'); draw(data); }).catch(function () { el.classList.remove('is-busy'); el.innerHTML = '<p class="c-hint">Couldn\'t load the calendar — call ' + esc(C.phone) + ' to check a date.</p>'; });
    }
    el.addEventListener('click', function (e) {
      var nv = e.target.closest('[data-nav]');
      if (nv && !nv.disabled) { cur.m += +nv.dataset.nav; if (cur.m < 0) { cur.m = 11; cur.y--; } if (cur.m > 11) { cur.m = 0; cur.y++; } go(); return; }
      var day = e.target.closest('[data-d]');
      if (day && !day.disabled) { sel = day.dataset.d; draw(cache[ym(cur.y, cur.m)]); var i = el.querySelector('.djp-cal-info'); if (i && window.innerWidth < 700) i.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
    });
    go();
  }
  function boot() { [].forEach.call(document.querySelectorAll('.djp-cal:not([data-ready])'), function (el) { el.dataset.ready = 1; Cal(el); }); }
  if (document.readyState !== 'loading') boot(); else document.addEventListener('DOMContentLoaded', boot);
  window.addEventListener('elementor/frontend/init', function () { if (window.elementorFrontend && elementorFrontend.hooks) elementorFrontend.hooks.addAction('frontend/element_ready/djl-calendar.default', boot); });
})();
