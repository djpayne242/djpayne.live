(function () {
  'use strict';
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-copy');
      (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { b.textContent = 'Copied!'; }, function () { b.previousElementSibling.select(); document.execCommand('copy'); b.textContent = 'Copied!'; });
      setTimeout(function () { b.textContent = 'Copy'; }, 1800);
    });
  });
  var f = document.getElementById('djp-edit'), A = window.DJP_ADMIN;
  if (!f || !A) return;
  var byId = {}; A.items.forEach(function (i) { byId[i.id] = i; });
  var S = A.settings, cur = A.currency;
  function money(n) { return (n < 0 ? '-' : '') + cur + Math.abs(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
  function v(n) { var e = f.elements[n]; return e ? (e.type === 'checkbox' ? e.checked : e.value) : ''; }
  function hours() {
    var a = /^(\d{1,2}):(\d{2})/.exec(v('event[start]')), b = /^(\d{1,2}):(\d{2})/.exec(v('event[end]'));
    if (!a || !b) return 0; var s = +a[1] * 60 + +a[2], e = +b[1] * 60 + +b[2]; if (e <= s) e += 1440; return Math.ceil(((e - s) / 60) * 2) / 2;
  }
  function calc() {
    var H = hours(), rows = [], sub = 0;
    f.querySelectorAll('input[data-id]:checked').forEach(function (c) {
      var i = byId[c.dataset.id]; if (!i) return; var t;
      if (i.kind === 'package') { t = +i.price; rows.push([i.title, t]); var x = Math.max(0, H - i.included_hours); if (x > 0 && i.extra_hour > 0) rows.push(['Additional hours (' + x + ')', x * i.extra_hour]); }
      else if (i.unit === 'hour') { var h = Math.max(H, i.min_hours, 1); rows.push([i.title + ' (' + h + ' hrs)', h * i.price]); }
      else { var q = f.querySelector('[data-qty="' + i.id + '"]'); q = q ? Math.max(1, +q.value || 1) : 1; rows.push([i.title + (q > 1 ? ' × ' + q : ''), q * i.price]); }
    });
    f.querySelectorAll('.djp-custom tbody tr').forEach(function (tr) {
      var ins = tr.querySelectorAll('input'), l = ins[0].value.trim(), q = +ins[1].value || 1, p = +ins[2].value || 0;
      if (l && p) rows.push([l, q * p]);
    });
    rows.forEach(function (r) { sub += Math.round(r[1] * 100) / 100; });
    var disc = 0;
    if (v('opts[newclient]') && S.newclient_pct >= 0) disc += Math.round(sub * (window.DJP_ADMIN.settings.newclient_pct || 0)) / 100;
    disc += Math.max(0, +v('opts[discount_amount]') || 0); disc = Math.min(disc, sub);
    var taxPct = 0; var tl = f.querySelector('[name="opts[tax]"]'); if (tl && tl.checked) { var m = /\(([\d.]+)%\)/.exec(tl.parentNode.textContent); taxPct = m ? +m[1] : 0; }
    var tax = Math.round((sub - disc) * taxPct) / 100, total = Math.round((sub - disc + tax) * 100) / 100;
    var dp = +v('opts[deposit_pct]') || 100, dep = dp < 100 ? Math.round(total * dp) / 100 : total;
    var h = '<table>' + rows.map(function (r) { return '<tr><td>' + r[0].replace(/</g, '&lt;') + '</td><td>' + money(r[1]) + '</td></tr>'; }).join('') + '</table>';
    h += '<div class="l"><span>Subtotal</span><span>' + money(sub) + '</span></div>';
    if (disc) h += '<div class="l g"><span>Discounts</span><span>-' + money(disc) + '</span></div>';
    if (tax) h += '<div class="l"><span>Tax</span><span>' + money(tax) + '</span></div>';
    h += '<div class="l t"><span>Total</span><span>' + money(total) + '</span></div>';
    if (dep < total) h += '<div class="l d"><span>Deposit (' + dp + '%)</span><span>' + money(dep) + '</span></div>';
    h += '<div class="l m"><span>Event length</span><span>' + (H ? H + ' hrs' : '—') + '</span></div>';
    document.getElementById('djp-live').innerHTML = h;
  }
  f.addEventListener('change', function (e) {
    if (e.target.dataset && e.target.dataset.pkg && e.target.checked) f.querySelectorAll('input[data-pkg]').forEach(function (o) { if (o !== e.target) o.checked = false; });
    calc();
  });
  f.addEventListener('input', calc);
  calc();
})();
