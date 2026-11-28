(function () {
  var app = document.getElementById('swipe-app');
  if (!app) return;

  var csrf = app.dataset.csrf;
  var deck = document.getElementById('deck');
  var emptyBox = document.getElementById('empty');
  var actions = document.getElementById('actions');
  var modal = document.getElementById('match-modal');
  var cards = [];
  var busy = false;
  var dealt = false;

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function say(msg, type) { if (window.HS && HS.toast) HS.toast(msg, type || 'error'); else window.alert(msg); }

  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(data || {})
    }).then(function (r) {
      if (r.status === 401) { location.replace('login.php'); throw new Error('login'); }
      return r.json();
    });
  }

  function cardHTML(c) {
    var img = c.image
      ? '<img class="card-img" draggable="false" src="' + esc(c.image) + '" alt="">'
      : '<div class="card-img card-img-text">' + esc(c.initials) + '</div>';
    var tags = (c.tags || []).filter(Boolean).map(function (t) { return '<span class="tag">' + esc(t) + '</span>'; }).join('');
    var facts = (c.facts || []).map(function (f) {
      return '<div class="fact"><span>' + esc(f[0]) + '</span><strong>' + esc(f[1]) + '</strong></div>';
    }).join('');
    return '' +
      '<div class="stamp stamp-like">LIKE</div><div class="stamp stamp-nope">PASS</div>' +
      img +
      '<div class="card-body">' +
        '<div class="score" title="How well you fit each other">' + c.score + '% fit</div>' +
        '<h3>' + esc(c.title) + '</h3>' +
        '<p class="card-sub">' + esc(c.subtitle) + ' · ' + esc(c.location) + '</p>' +
        '<div class="tags">' + tags + '</div>' +
        '<div class="facts">' + facts + '</div>' +
        (c.text ? '<p class="card-text">' + esc(c.text) + '</p>' : '') +
      '</div>';
  }

  function render() {
    deck.style.setProperty('--drag', 0);
    deck.innerHTML = '';
    if (!cards.length) {
      emptyBox.hidden = false;
      actions.hidden = true;
      return;
    }
    emptyBox.hidden = true;
    actions.hidden = false;
    if (!dealt) { dealt = true; deck.classList.add('deal'); setTimeout(function () { deck.classList.remove('deal'); }, 1000); }
    // Show up to three cards stacked; the first one is on top
    cards.slice(0, 3).reverse().forEach(function (c, i, arr) {
      var depth = arr.length - 1 - i;
      var el = document.createElement('div');
      el.className = 'swipe-card';
      el.dataset.depth = depth;
      el.style.setProperty('--k', depth);
      el.innerHTML = cardHTML(c);
      deck.appendChild(el);
      if (depth === 0) attachDrag(el);
    });
  }

  function attachDrag(el) {
    var sx = 0, sy = 0, dx = 0, dy = 0, lx = 0, lt = 0, vx = 0, dragging = false;
    var likeStamp = el.querySelector('.stamp-like'), nopeStamp = el.querySelector('.stamp-nope');
    function paint() {
      var p = Math.min(1, Math.abs(dx) / 160);
      el.style.transform = 'translate3d(' + dx + 'px, ' + (dy * 0.35 - Math.abs(dx) / 12) + 'px, ' + (p * 60) + 'px) rotateZ(' + (dx / 22) + 'deg) rotateY(' + (dx / 12) + 'deg) rotateX(' + (-dy / 18) + 'deg)';
      deck.style.setProperty('--drag', p.toFixed(3));
      var l = Math.max(0, Math.min(1, dx / 100)), n = Math.max(0, Math.min(1, -dx / 100));
      el.style.setProperty('--dx', dx); el.style.setProperty('--like', l); el.style.setProperty('--nope', n);
      likeStamp.style.opacity = l; nopeStamp.style.opacity = n;
    }
    function reset() {
      el.style.transform = '';
      el.style.removeProperty('--dx'); el.style.removeProperty('--like'); el.style.removeProperty('--nope');
      likeStamp.style.opacity = 0; nopeStamp.style.opacity = 0;
      deck.style.setProperty('--drag', 0);
    }
    el.addEventListener('pointerdown', function (e) {
      if (busy || (e.pointerType === 'mouse' && e.button !== 0)) return;
      dragging = true; sx = lx = e.clientX; sy = e.clientY; lt = performance.now(); vx = 0; dx = dy = 0;
      el.classList.add('dragging'); deck.classList.add('is-dragging'); deck.classList.remove('deal');
      el.setPointerCapture(e.pointerId);
    });
    el.addEventListener('pointermove', function (e) {
      if (!dragging) return;
      dx = e.clientX - sx; dy = e.clientY - sy;
      var now = performance.now(), dt = now - lt;
      if (dt > 0) vx = 0.8 * vx + 0.2 * ((e.clientX - lx) / dt);
      lx = e.clientX; lt = now;
      paint();
    });
    function end() {
      if (!dragging) return;
      dragging = false;
      el.classList.remove('dragging'); deck.classList.remove('is-dragging');
      if (dx > 110 || (vx > 0.7 && dx > 30)) decide('like', vx);
      else if (dx < -110 || (vx < -0.7 && dx < -30)) decide('pass', vx);
      else reset();
    }
    el.addEventListener('pointerup', end);
    el.addEventListener('pointercancel', end);
  }

  function decide(direction, vx) {
    if (busy || !cards.length) return;
    busy = true;
    deck.style.setProperty('--drag', 1); deck.classList.remove('deal');
    try { navigator.vibrate && navigator.vibrate(10); } catch (e) {}
    var card = cards[0];
    var top = deck.querySelector('.swipe-card[data-depth="0"]');
    if (top) {
      top.classList.remove('dragging');
      top.classList.add('fly');
      var stamp = top.querySelector(direction === 'like' ? '.stamp-like' : '.stamp-nope');
      if (stamp) stamp.style.opacity = 1;
      var s = direction === 'like' ? 1 : -1;
      var fast = Math.min(2.2, Math.abs(vx || 0) + 0.6);
      top.style.setProperty('--like', 1); top.style.setProperty('--nope', 1);
      top.style.transform = 'translate3d(' + (s * 700 * fast) + 'px, -60px, 120px) rotateZ(' + (s * 30) + 'deg) rotateY(' + (s * 55) + 'deg)';
      top.style.opacity = 0;
    }
    post('api/swipe.php', { target_id: card.id, direction: direction }).then(function (res) {
      if (res.error) { say(res.error); }
      else if (res.matched) showMatch(res);
    }).catch(function (err) {
      if (!err || err.message !== 'login') say('Could not save your swipe. Check your connection and try again.');
    }).then(function () {
      setTimeout(function () {
        cards.shift();
        busy = false;
        render();
      }, 250);
    });
  }

  function burst() {
    var old = modal.querySelector('.burst'); if (old) old.remove();
    var b = document.createElement('div'); b.className = 'burst'; b.setAttribute('aria-hidden', 'true');
    var g = ['\u2665', '\u2726', '\u25CF', '\u2665'], c = ['#f43f5e', '#a855f7', '#38bdf8', '#fbbf24'];
    for (var i = 0; i < 24; i++) {
      var p = document.createElement('i'), a = Math.random() * 6.283, d = 120 + Math.random() * 190;
      p.textContent = g[i % 4];
      p.style.cssText = '--x:' + Math.round(Math.cos(a) * d) + 'px;--y:' + Math.round(Math.sin(a) * d - 60) + 'px;--z:' + Math.round(Math.random() * 260 - 60) + 'px;--r:' + Math.round(Math.random() * 720 - 360) + 'deg;--r2:' + Math.round(Math.random() * 90 - 45) + 'deg;--s:' + Math.round(14 + Math.random() * 20) + 'px;color:' + c[i % 4] + ';animation-delay:' + Math.round(Math.random() * 120) + 'ms';
      b.appendChild(p);
    }
    modal.appendChild(b);
    setTimeout(function () { if (b.parentNode) b.parentNode.removeChild(b); }, 1800);
    try { navigator.vibrate && navigator.vibrate([20, 40, 30]); } catch (e) {}
  }

  function showMatch(res) {
    document.getElementById('match-text').textContent = 'You and ' + res.name + ' liked each other.';
    document.getElementById('match-chat').href = 'chat.php?match=' + res.match_id;
    modal.hidden = false;
    burst();
    // Give the pop-up its own history step, so the Back button closes it instead of leaving the page
    try { history.pushState({ hsModal: true }, ''); } catch (e) {}
    var first = document.getElementById('match-chat'); if (first) first.focus();
  }

  function closeModal() {
    if (modal.hidden) return;
    modal.hidden = true;
    if (history.state && history.state.hsModal) { try { history.back(); } catch (e) {} }
  }
  window.addEventListener('popstate', function () { modal.hidden = true; });
  // Arriving back here (for example from the chat) must not leave a stale pop-up step behind
  if (history.state && history.state.hsModal) { try { history.replaceState(null, ''); } catch (e) {} }

  document.getElementById('btn-like').addEventListener('click', function () { decide('like'); });
  document.getElementById('btn-pass').addEventListener('click', function () { decide('pass'); });
  document.getElementById('match-close').addEventListener('click', closeModal);
  modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
  // "Say hello" leaves the page: replace the pop-up step so Back from the chat lands on the deck
  document.getElementById('match-chat').addEventListener('click', function (e) {
    if (history.state && history.state.hsModal) {
      e.preventDefault();
      var href = this.href;
      try { history.replaceState(null, ''); } catch (x) {}
      location.href = href;
    }
  });
  document.getElementById('reset-btn').addEventListener('click', function () {
    post('api/reset.php').then(load).catch(function () { say('Could not reload profiles. Please try again.'); });
  });
  document.addEventListener('keydown', function (e) {
    if (!modal.hidden) { if (e.key === 'Escape') closeModal(); return; }
    var tag = (e.target && e.target.tagName) || '';
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
    if (e.key === 'ArrowRight') decide('like');
    if (e.key === 'ArrowLeft') decide('pass');
  });

  function load() {
    deck.innerHTML = '<div class="skeleton" aria-label="Loading profiles"></div>';
    emptyBox.hidden = true; actions.hidden = true;
    fetch('api/deck.php', { credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 401) { location.replace('login.php'); throw new Error('login'); }
        return r.json();
      })
      .then(function (d) {
        if (d.error && !(d.cards || []).length) {
          deck.innerHTML = '<p class="alert alert-error">' + esc(d.error) + '</p>';
          actions.hidden = true;
          return;
        }
        cards = d.cards || []; render();
      })
      .catch(function (err) {
        if (err && err.message === 'login') return;
        deck.innerHTML = '<p class="alert alert-error">Could not load profiles. Please refresh.</p>';
      });
  }
  load();
})();
