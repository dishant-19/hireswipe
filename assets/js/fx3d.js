/* HireSwipe — 3D motion layer (visual only, no app logic).
   Ambient depth scene, spring-smoothed tilt + glare on every card, magnetic buttons,
   3D page enter/leave, hero parallax, deck lean. Off for reduced motion; pointer effects off on touch. */
(function () {
  'use strict';
  var doc = document, root = doc.documentElement;
  if (!window.matchMedia || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var fine = matchMedia('(hover: hover) and (pointer: fine)').matches;
  root.classList.add('fx-on');
  if ((navigator.deviceMemory || 8) <= 2 || (navigator.hardwareConcurrency || 8) <= 2) root.classList.add('fx-lite');
  function $$(s) { return Array.prototype.slice.call(doc.querySelectorAll(s)); }

  /* 1) Ambient scene behind every page: perspective grid floor + floating cubes, rings, orbs at different depths */
  var amb = doc.createElement('div'); amb.className = 'ambient'; amb.setAttribute('aria-hidden', 'true');
  var html = '<div class="amb-grid"></div>', kind = ['', 'r', '', 'r', 'o', 'o'];
  for (var i = 0; i < 6; i++) html += '<div class="amb-s s' + i + (kind[i] ? ' ' + kind[i] : '') + '"><div class="amb-o"><i></i><i></i><i></i><i></i><i></i><i></i></div></div>';
  amb.innerHTML = html; doc.body.insertBefore(amb, doc.body.firstChild);

  var tb = $$('.topbar')[0], tick = false;
  function onScroll() {
    if (tick) return; tick = true;
    requestAnimationFrame(function () {
      tick = false; var y = window.pageYOffset || 0;
      amb.style.setProperty('--sy', y.toFixed(0));
      if (tb) tb.classList.toggle('scrolled', y > 8);
    });
  }
  addEventListener('scroll', onScroll, { passive: true }); onScroll();
  doc.addEventListener('visibilitychange', function () { root.classList.toggle('fx-paused', doc.hidden); });

  /* 2) Page enter order + page leave */
  $$('#main > *').forEach(function (el, n) { el.style.setProperty('--i', Math.min(n, 5)); });
  doc.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.target || a.hasAttribute('download') || a.hasAttribute('data-back')) return;
    var u; try { u = new URL(a.href, location.href); } catch (x) { return; }
    if (u.origin !== location.origin || !/(\.php|\/)$/.test(u.pathname) || /file\.php$/.test(u.pathname)) return;
    if (u.pathname === location.pathname && u.search === location.search) return;
    e.preventDefault(); root.classList.add('leaving');
    setTimeout(function () { location.href = u.href; }, 230);
  });
  addEventListener('pageshow', function (e) { if (e.persisted) root.classList.remove('leaving'); });

  var themeBtn = doc.getElementById('theme-toggle');
  if (themeBtn) themeBtn.addEventListener('click', function () {
    themeBtn.classList.remove('flip'); void themeBtn.offsetWidth; themeBtn.classList.add('flip');
  });

  if (!fine) return;

  /* 3) Spring-smoothed tilt + glare, and magnetic buttons (one shared animation loop) */
  var SEL = '.tilt,.card,.form-card,.insta-head,.insta-panel,.modal-box';
  $$(SEL).forEach(function (el) { if (!el.querySelector('#loc-map,#view-map')) el.classList.add('t3d'); });
  var items = new Map(), active = null, mag = null, raf = 0;
  function state(el, btn) {
    var s = items.get(el);
    if (!s) { s = { x: 0, y: 0, tx: 0, ty: 0, btn: btn, max: btn ? 0 : (el.offsetWidth > 420 ? 3.5 : 9) }; items.set(el, s); }
    return s;
  }
  function kick() { if (!raf) raf = requestAnimationFrame(loop); }
  function loop() {
    raf = 0; var busy = false;
    items.forEach(function (s, el) {
      s.x += (s.tx - s.x) * 0.16; s.y += (s.ty - s.y) * 0.16;
      var done = Math.abs(s.x - s.tx) < 0.01 && Math.abs(s.y - s.ty) < 0.01 && !s.tx && !s.ty;
      if (s.btn) el.style.translate = done ? '' : s.y.toFixed(2) + 'px ' + s.x.toFixed(2) + 'px';
      else if (done) { el.style.removeProperty('--tx'); el.style.removeProperty('--ty'); el.classList.remove('tilting'); }
      else { el.style.setProperty('--tx', s.x.toFixed(2) + 'deg'); el.style.setProperty('--ty', s.y.toFixed(2) + 'deg'); }
      if (done) items.delete(el); else busy = true;
    });
    if (busy) raf = requestAnimationFrame(loop);
  }
  function release(el) { var s = el && items.get(el); if (s) { s.tx = 0; s.ty = 0; kick(); } }

  var deck = doc.getElementById('deck'), hero = doc.querySelector('.hero'), scene = doc.querySelector('.scene-inner');
  var move = null, pend = false;
  function frame() {
    pend = false; var e = move; if (!e) return;
    root.style.setProperty('--bx', (e.clientX / innerWidth - 0.5).toFixed(3));
    root.style.setProperty('--by', (e.clientY / innerHeight - 0.5).toFixed(3));

    var t = e.target.closest && e.target.closest(SEL);
    if (active && active !== t) { release(active); active = null; }
    if (t && t.classList.contains('t3d') && !t.closest('.swipe-card')) {
      var r = t.getBoundingClientRect(), px = (e.clientX - r.left) / r.width - 0.5, py = (e.clientY - r.top) / r.height - 0.5;
      var typing = t.contains(doc.activeElement) && /^(INPUT|TEXTAREA|SELECT)$/.test(doc.activeElement.tagName);
      var s = state(t, false);
      s.tx = typing ? 0 : -py * s.max * 2; s.ty = typing ? 0 : px * s.max * 2;
      t.style.setProperty('--mx', ((px + 0.5) * 100).toFixed(1) + '%'); t.style.setProperty('--my', ((py + 0.5) * 100).toFixed(1) + '%');
      t.classList.add('tilting'); active = t; kick();
    }

    var b = e.target.closest && e.target.closest('.btn,.round,.theme-toggle');
    if (mag && mag !== b) { release(mag); mag = null; }
    if (b && !b.disabled) {
      var br = b.getBoundingClientRect(), bs = state(b, true);
      bs.tx = ((e.clientY - br.top) / br.height - 0.5) * 8; bs.ty = ((e.clientX - br.left) / br.width - 0.5) * 10;
      mag = b; kick();
    }

    if (hero && scene && hero.contains(e.target)) {
      var h = hero.getBoundingClientRect(), hx = (e.clientX - h.left) / h.width - 0.5, hy = (e.clientY - h.top) / h.height - 0.5;
      scene.style.setProperty('--ry', (-14 + hx * 26).toFixed(1) + 'deg'); scene.style.setProperty('--rx', (10 - hy * 18).toFixed(1) + 'deg');
    }

    if (deck) {
      var d = deck.getBoundingClientRect(), dx = (e.clientX - d.left) / d.width - 0.5, dy = (e.clientY - d.top) / d.height - 0.5;
      if (Math.abs(dx) < 0.9 && Math.abs(dy) < 0.9) {
        deck.style.setProperty('--hy', (dx * 9).toFixed(2) + 'deg'); deck.style.setProperty('--hx', (-dy * 7).toFixed(2) + 'deg'); deck.style.setProperty('--px', (dx * 2).toFixed(2));
        var top = deck.querySelector('.swipe-card[data-depth="0"]');
        if (top) { top.style.setProperty('--mx', ((dx + 0.5) * 100).toFixed(1) + '%'); top.style.setProperty('--my', ((dy + 0.5) * 100).toFixed(1) + '%'); }
      } else resetDeck();
    }
  }
  function resetDeck() { if (deck) { deck.style.removeProperty('--hx'); deck.style.removeProperty('--hy'); deck.style.removeProperty('--px'); } }
  doc.addEventListener('mousemove', function (e) { move = e; if (!pend) { pend = true; requestAnimationFrame(frame); } }, { passive: true });
  doc.addEventListener('mouseleave', function () { release(active); release(mag); active = mag = null; resetDeck(); if (scene) { scene.style.removeProperty('--rx'); scene.style.removeProperty('--ry'); } });
})();
