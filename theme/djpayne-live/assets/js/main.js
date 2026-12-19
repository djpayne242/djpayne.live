(function () {
  'use strict';
  var hd = document.querySelector('.site-header');
  var onScroll = function () { if (hd) hd.classList.toggle('scrolled', window.scrollY > 30); };
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();

  // mobile menu
  var burger = document.querySelector('.burger');
  if (burger) burger.addEventListener('click', function () {
    var open = hd.classList.toggle('open'); burger.setAttribute('aria-expanded', open); document.body.style.overflow = open ? 'hidden' : '';
  });
  document.querySelectorAll('.nav a').forEach(function (a) { a.addEventListener('click', function () { hd.classList.remove('open'); document.body.style.overflow = ''; }); });


  // reveal + counters
  var els = document.querySelectorAll('.reveal');
  var count = function (b) {
    var to = parseFloat(b.dataset.count), suf = b.dataset.suffix || '', dec = String(to).indexOf('.') > -1 ? 1 : 0, t0 = null;
    var step = function (t) { if (!t0) t0 = t; var p = Math.min(1, (t - t0) / 1400), e = 1 - Math.pow(1 - p, 3); b.textContent = (to * e).toFixed(dec) + suf; if (p < 1) requestAnimationFrame(step); };
    requestAnimationFrame(step);
  };
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (en) {
      en.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('in'); x.target.querySelectorAll('[data-count]').forEach(count); io.unobserve(x.target); } });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    els.forEach(function (e) { io.observe(e); });
  } else els.forEach(function (e) { e.classList.add('in'); });
})();

/* Day / Night / Auto */
(function () {
  'use strict';
  var html = document.documentElement, KEY = 'djl-theme';
  var mq = window.matchMedia ? matchMedia('(prefers-color-scheme: light)') : null;
  var order = ['day', 'night', 'auto'];
  function get() { try { return localStorage.getItem(KEY) || 'auto'; } catch (e) { return 'auto'; } }
  function apply(mode) {
    var dark = mode === 'night' || (mode === 'auto' && !(mq && mq.matches));
    html.setAttribute('data-theme', dark ? 'dark' : 'light');
    html.setAttribute('data-theme-mode', mode);
    document.querySelectorAll('.ms-btn').forEach(function (b) { b.setAttribute('aria-checked', b.dataset.mode === mode ? 'true' : 'false'); });
    var meta = document.querySelector('meta[name="theme-color"]'); if (meta) meta.setAttribute('content', dark ? '#0a0a0b' : '#f7f5f1');
  }
  function set(mode) { try { localStorage.setItem(KEY, mode); } catch (e) {} apply(mode); }
  document.querySelectorAll('.ms-btn').forEach(function (b) {
    b.addEventListener('click', function () {
      // On phones the switch shows one button that cycles Day → Night → Auto.
      var compact = getComputedStyle(b.parentNode).getPropertyValue('--ms-compact').trim() === '1';
      set(compact ? order[(order.indexOf(get()) + 1) % 3] : b.dataset.mode);
    });
  });
  if (mq) { var on = function () { if (get() === 'auto') apply('auto'); }; mq.addEventListener ? mq.addEventListener('change', on) : mq.addListener(on); }
  apply(get());

  /* account menu */
  var at = document.querySelector('.acct-toggle'), am = document.getElementById('acct-menu');
  if (at && am) {
    var setA = function (open) { am.hidden = !open; at.setAttribute('aria-expanded', open); at.parentNode.classList.toggle('on', open); };
    at.addEventListener('click', function (e) { e.stopPropagation(); setA(am.hidden); if (!am.hidden) { var f = am.querySelector('a'); if (f) f.focus({ preventScroll: true }); } });
    document.addEventListener('click', function (e) { if (!am.hidden && !am.contains(e.target)) setA(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !am.hidden) { setA(false); at.focus(); } });
  }
})();

/* Hero slider: photos + text crossfade, dots, pauses on hover. Safe to call again (Elementor re-renders). */
window.djlHero = function (h) {
  if (!h || h.dataset.ready) return;
  h.dataset.ready = '1';
  var bgs = h.querySelectorAll('.hb'), copies = h.querySelectorAll('.hero-copy'), dots = h.querySelectorAll('.hero-dots button');
  var n = Math.min(bgs.length, copies.length); if (n < 2) return;
  var i = 0, t = null, wait = (parseInt(h.dataset.autoplay, 10) || 7) * 1000;
  var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  function go(k) {
    i = (k + n) % n;
    for (var j = 0; j < n; j++) {
      bgs[j].classList.toggle('on', j === i); copies[j].classList.toggle('on', j === i);
      if (j === i) copies[j].removeAttribute('aria-hidden'); else copies[j].setAttribute('aria-hidden', 'true');
      if (dots[j]) dots[j].classList.toggle('on', j === i);
    }
  }
  function play() { stop(); if (!still) t = setInterval(function () { go(i + 1); }, wait); }
  function stop() { if (t) clearInterval(t); t = null; }
  dots.forEach(function (d) { d.addEventListener('click', function () { go(+d.dataset.go); play(); }); });
  h.addEventListener('mouseenter', stop); h.addEventListener('mouseleave', play);
  h.addEventListener('focusin', stop); h.addEventListener('focusout', play);
  play();
};
window.addEventListener('elementor/frontend/init', function () {
  if (!window.elementorFrontend || !elementorFrontend.hooks) return;
  elementorFrontend.hooks.addAction('frontend/element_ready/djl-hero.default', function ($s) { var h = ($s[0] || $s).querySelector('.djl-hero'); if (h) window.djlHero(h); });
});
document.querySelectorAll('.djl-hero').forEach(function (h) { window.djlHero(h); });
