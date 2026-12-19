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

  // hero crossfade
  var slides = document.querySelectorAll('.hb');
  if (slides.length > 1 && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var i = 0; setInterval(function () { slides[i].classList.remove('on'); i = (i + 1) % slides.length; slides[i].classList.add('on'); }, 6000);
  }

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
