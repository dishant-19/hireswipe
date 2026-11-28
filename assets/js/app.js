/* HireSwipe – shared front-end behaviour
   1. Light / dark theme toggle          5. 3D tilt + hero parallax
   2. Toast messages                     6. Back button + browser back-stack safety
   3. Account menu                       7. Double-submit protection + unsaved-changes warning
   4. Form validation (live, per field)
*/
(function () {
  'use strict';
  var HS = window.HS = window.HS || {};
  var doc = document, root = doc.documentElement;
  function $(s, c) { return (c || doc).querySelector(s); }
  function $$(s, c) { return Array.prototype.slice.call((c || doc).querySelectorAll(s)); }
  var reduceMotion = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ------------------------------------------------------------ 2. Toasts */
  HS.toast = function (msg, type) {
    var box = $('#toasts');
    if (!box) { window.alert(msg); return; }
    var same = $$('.toast', box).some(function (x) { return x.textContent === msg; });
    if (same) return;                                   // don't stack identical messages
    var t = doc.createElement('div');
    t.className = 'toast ' + (type || '');
    t.textContent = msg;
    box.appendChild(t);
    setTimeout(function () {
      t.classList.add('out');
      setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 300);
    }, 4000);
  };

  /* ------------------------------------------------------------ 1. Theme */
  function applyTheme(t, save) {
    root.setAttribute('data-theme', t);
    var m = $('meta[name="theme-color"]');
    if (m) m.setAttribute('content', t === 'dark' ? '#0f0c1c' : '#7c3aed');
    if (save) { try { localStorage.setItem('hs-theme', t); } catch (e) {} }
  }
  applyTheme(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light', false);

  var themeBtn = $('#theme-toggle');
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      root.classList.add('theme-anim');
      applyTheme(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark', true);
      setTimeout(function () { root.classList.remove('theme-anim'); }, 400);
    });
  }
  // Follow the device setting until the person picks a theme themselves
  if (window.matchMedia) {
    var mq = matchMedia('(prefers-color-scheme: dark)');
    var onSys = function (e) {
      var saved = null;
      try { saved = localStorage.getItem('hs-theme'); } catch (x) {}
      if (!saved) applyTheme(e.matches ? 'dark' : 'light', false);
    };
    if (mq.addEventListener) mq.addEventListener('change', onSys);
  }
  // Keep several open tabs in step
  window.addEventListener('storage', function (e) {
    if (e.key === 'hs-theme' && (e.newValue === 'dark' || e.newValue === 'light')) applyTheme(e.newValue, false);
  });

  /* ------------------------------------------------------------ 3. Account menu */
  var menu = $('.user-menu');
  if (menu) {
    doc.addEventListener('click', function (e) { if (menu.open && !menu.contains(e.target)) menu.open = false; });
    doc.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && menu.open) { menu.open = false; $('summary', menu).focus(); }
    });
  }

  /* ------------------------------------------------------------ 4. Validation */
  var NAME_RE = /^[\p{L}\p{M}][\p{L}\p{M} .'’-]*$/u;
  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

  function isSkippable(el) {
    var t = (el.type || '').toLowerCase();
    return el.disabled || t === 'hidden' || t === 'submit' || t === 'button' || t === 'checkbox' || t === 'radio' || t === 'reset';
  }
  function fieldLabel(el) { return el.getAttribute('data-label') || 'this field'; }
  function plural(n, w) { return n + ' ' + w + (n === 1 ? '' : 's'); }

  /** Returns an error message for one field, or '' when it is fine. */
  function check(el, form) {
    var tag = el.tagName;

    // A group of check boxes (industries)
    if (tag === 'FIELDSET') {
      var need = parseInt(el.getAttribute('data-min-checked'), 10) || 1;
      var n = $$('input[type=checkbox]:checked', el).length;
      return n < need ? 'Please choose ' + (need === 1 ? 'at least one option' : 'at least ' + need + ' options') + '.' : '';
    }

    var type = (el.type || '').toLowerCase();
    var kind = el.getAttribute('data-kind') || '';

    // Files
    if (type === 'file') {
      var f = el.files && el.files[0];
      if (!f) return el.required ? 'Please choose ' + fieldLabel(el) + '.' : '';
      var maxMb = parseFloat(el.getAttribute('data-max-mb')) || 0;
      if (maxMb && f.size > maxMb * 1048576) return 'That file is too big (maximum ' + maxMb + ' MB).';
      if (f.size === 0) return 'That file is empty.';
      var exts = (el.getAttribute('data-ext') || '').split(',').filter(Boolean);
      var ext = (f.name.split('.').pop() || '').toLowerCase();
      if (exts.length && exts.indexOf(ext) === -1) return 'Please use one of: ' + exts.join(', ').toUpperCase() + '.';
      return el._fileError || '';
    }

    var raw = el.value;
    var v = type === 'password' ? raw : raw.trim();

    if (v === '') {
      if (!el.required) return '';
      if (tag === 'SELECT') return 'Please choose ' + fieldLabel(el) + '.';
      return 'Please enter ' + fieldLabel(el) + '.';
    }

    var min = parseInt(el.getAttribute('minlength'), 10);
    var max = parseInt(el.getAttribute('maxlength'), 10);
    if (min && v.length < min && kind !== 'password' && !el.hasAttribute('data-match')) return 'Please use at least ' + plural(min, 'character') + ' (you typed ' + v.length + ').';
    if (max && v.length > max) return 'Please use at most ' + plural(max, 'character') + '.';

    if (type === 'email' && !EMAIL_RE.test(v)) return 'Enter a valid email like name@example.com.';

    if (kind === 'mobile') {
      var m = v.replace(/[\s\-().]/g, '');
      if (!/^\+?[0-9]{10,15}$/.test(m)) return 'Enter a valid mobile number (10 to 15 digits).';
    }
    if (kind === 'name') {
      if (v.length < 2) return 'Please use at least 2 letters.';
      if (!NAME_RE.test(v)) return 'Use letters only (no numbers or symbols).';
    }
    if (kind === 'otp' && !/^[0-9]{6}$/.test(v)) return 'Enter the 6-digit code.';
    if (kind === 'password') {
      if (v.length < 8) return 'Use at least 8 characters.';
      if (v.length > 72) return 'Use at most 72 characters.';
      if (/\s/.test(v)) return 'Password cannot contain spaces.';
      if (!/[A-Za-z]/.test(v)) return 'Add at least one letter.';
      if (!/[0-9]/.test(v)) return 'Add at least one number.';
    }

    if (type === 'number') {
      var num = Number(v);
      if (!isFinite(num)) return 'Enter a number.';
      if (el.hasAttribute('data-int') && !/^[0-9]+$/.test(v)) return 'Enter a whole number, digits only.';
      var lo = el.getAttribute('min'), hi = el.getAttribute('max');
      if (lo !== null && lo !== '' && num < Number(lo)) return 'Must be ' + Number(lo).toLocaleString() + ' or more.';
      if (hi !== null && hi !== '' && num > Number(hi)) return 'Must be ' + Number(hi).toLocaleString() + ' or less.';
      var step = parseFloat(el.getAttribute('step'));
      if (step && step < 1 && Math.abs(num / step - Math.round(num / step)) > 1e-6) return 'Use steps of ' + step + '.';
    }

    var matchName = el.getAttribute('data-match');
    if (matchName && form) {
      var other = form.elements[matchName];
      if (other && other.value !== raw) return 'The two passwords do not match.';
    }

    var pat = el.getAttribute('pattern');
    if (pat && kind !== 'otp') {
      try { if (!new RegExp('^(?:' + pat + ')$').test(v)) return el.getAttribute('data-msg') || 'Please match the requested format.'; } catch (e) {}
    }
    return '';
  }

  var idSeq = 0;
  function holder(el) {
    if (el.tagName === 'FIELDSET') return el;
    return el.closest('label, fieldset, .loc-field') || el.parentNode;
  }
  function errorBox(el) {
    var h = holder(el);
    var box = $(':scope > .field-error', h);
    if (!box) {
      box = doc.createElement('div');
      box.className = 'field-error';
      box.id = 'err-' + (++idSeq);
      box.setAttribute('aria-live', 'polite');
      var after = el.closest('.loc-search');
      if (after && after.parentNode === h) after.parentNode.insertBefore(box, after.nextSibling);
      else h.appendChild(box);
    }
    return box;
  }
  function show(el, msg) {
    var h = holder(el), box = errorBox(el);
    if (msg) {
      box.textContent = msg;
      h.classList.add('is-invalid'); h.classList.remove('is-valid');
      el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', box.id);
    } else {
      box.textContent = '';
      h.classList.remove('is-invalid');
      el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby');
      var empty = el.tagName !== 'FIELDSET' && el.type !== 'file' && String(el.value).trim() === '';
      h.classList.toggle('is-valid', !!el._touched && !empty && el.tagName !== 'FIELDSET');
    }
  }
  function validateField(el, form) {
    var msg = check(el, form);
    show(el, msg);
    return msg;
  }
  function fieldsOf(form) {
    var out = [];
    $$('input, select, textarea, fieldset[data-min-checked]', form).forEach(function (el) {
      if (el.tagName === 'FIELDSET' || !isSkippable(el)) out.push(el);
    });
    return out;
  }

  function setupForm(form) {
    var fields = fieldsOf(form);

    // Password: show/hide button + strength meter
    $$('input[type=password]', form).forEach(function (pw) {
      var wrap = doc.createElement('span');
      wrap.className = 'pw-wrap';
      pw.parentNode.insertBefore(wrap, pw);
      wrap.appendChild(pw);
      var b = doc.createElement('button');
      b.type = 'button'; b.className = 'pw-toggle'; b.setAttribute('aria-label', 'Show password'); b.setAttribute('aria-pressed', 'false');
      b.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.5 12S5.5 5 12 5s10.5 7 10.5 7-4 7-10.5 7S1.5 12 1.5 12z"/><circle cx="12" cy="12" r="3"/></svg>';
      b.addEventListener('click', function () {
        var showing = pw.type === 'text';
        pw.type = showing ? 'password' : 'text';
        b.setAttribute('aria-pressed', String(!showing));
        b.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
      });
      wrap.appendChild(b);

      if (pw.hasAttribute('data-strength')) {
        var meter = doc.createElement('div');
        meter.className = 'strength'; meter.setAttribute('data-level', '0'); meter.innerHTML = '<i></i><i></i><i></i><i></i>';
        var txt = doc.createElement('span');
        txt.className = 'strength-text'; txt.setAttribute('aria-live', 'polite');
        wrap.parentNode.insertBefore(meter, wrap.nextSibling);
        meter.parentNode.insertBefore(txt, meter.nextSibling);
        pw.addEventListener('input', function () {
          var v = pw.value, s = 0;
          if (v.length >= 8) s++;
          if (/[A-Za-z]/.test(v) && /[0-9]/.test(v)) s++;
          if (v.length >= 12) s++;
          if (/[^A-Za-z0-9]/.test(v) && /[A-Z]/.test(v)) s++;
          if (!v) s = 0;
          meter.setAttribute('data-level', String(s));
          txt.textContent = v ? ['Too weak', 'Weak', 'Okay', 'Good', 'Strong'][s] : '';
        });
      }
    });

    // Character counters
    $$('[data-counter]', form).forEach(function (el) {
      var max = parseInt(el.getAttribute('maxlength'), 10);
      if (!max) return;
      var c = doc.createElement('span');
      c.className = 'field-counter'; c.setAttribute('aria-hidden', 'true');
      holder(el).appendChild(c);
      var upd = function () {
        c.textContent = el.value.length + ' / ' + max;
        c.classList.toggle('near', el.value.length > max * 0.9);
      };
      el.addEventListener('input', upd); upd();
    });

    // Typing helpers
    $$('[data-kind=otp]', form).forEach(function (el) {
      el.addEventListener('input', function () { el.value = el.value.replace(/\D/g, '').slice(0, 6); });
    });
    $$('[data-kind=mobile]', form).forEach(function (el) {
      el.addEventListener('input', function () { el.value = el.value.replace(/[^0-9+\s\-().]/g, ''); });
    });
    $$('[data-int]', form).forEach(function (el) {
      el.addEventListener('keydown', function (e) { if (['e', 'E', '+', '-', '.', ','].indexOf(e.key) !== -1) e.preventDefault(); });
    });

    // Picture checks (type, size and a minimum of 100 x 100 pixels)
    $$('input[type=file]', form).forEach(function (el) {
      el.addEventListener('change', function () {
        el._fileError = '';
        var f = el.files && el.files[0];
        if (f && /^image\//.test(f.type) && window.URL && URL.createObjectURL) {
          var img = new Image(), url = URL.createObjectURL(f);
          img.onload = function () {
            URL.revokeObjectURL(url);
            if (img.naturalWidth < 100 || img.naturalHeight < 100) { el._fileError = 'That picture is too small (at least 100 × 100 pixels).'; el._touched = true; validateField(el, form); }
          };
          img.onerror = function () { URL.revokeObjectURL(url); el._fileError = 'That file is not a readable picture.'; el._touched = true; validateField(el, form); };
          img.src = url;
        }
        el._touched = true; validateField(el, form);
      });
    });

    // Live feedback: check when leaving a field, then on every keystroke
    fields.forEach(function (el) {
      var evOut = (el.tagName === 'FIELDSET') ? 'change' : 'blur';
      el.addEventListener(evOut, function () { el._touched = true; validateField(el, form); });
      if (el.tagName !== 'FIELDSET') {
        el.addEventListener('input', function () { if (el._touched) validateField(el, form); });
        el.addEventListener('change', function () { if (el._touched) validateField(el, form); });
        // keep "confirm password" in step
        if (el.getAttribute('data-kind') === 'password') {
          el.addEventListener('input', function () {
            var c = $('[data-match="' + el.name + '"]', form);
            if (c && c._touched) validateField(c, form);
          });
        }
      }
    });

    form.addEventListener('submit', function (e) {
      if (form._submitting) { e.preventDefault(); return; }
      var firstBad = null, count = 0;
      fields.forEach(function (el) {
        el._touched = true;
        if (validateField(el, form)) { count++; if (!firstBad) firstBad = el; }
      });
      if (firstBad) {
        e.preventDefault();
        var target = firstBad.tagName === 'FIELDSET' ? $('input', firstBad) : firstBad;
        var h = holder(firstBad);
        try { h.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' }); } catch (x) {}
        if (target && target.focus) { try { target.focus({ preventScroll: true }); } catch (x) { target.focus(); } }
        $$('.is-invalid', form).forEach(function (h2) { h2.classList.remove('shake'); void h2.offsetWidth; h2.classList.add('shake'); });
        HS.toast(count === 1 ? 'Please fix the highlighted field.' : 'Please fix the ' + count + ' highlighted fields.', 'error');
        return;
      }
      lock(form);
    });
  }

  /* ------------------------------------------------------------ 7. Double submit + unsaved changes */
  function lock(form) {
    form._submitting = true;
    var subs = $$('button.btn:not([type=button])', form);
    subs.forEach(function (s) { s.classList.add('is-busy'); s.setAttribute('aria-disabled', 'true'); });
    // safety net: if the browser stays on this page (e.g. server error), allow another try
    setTimeout(function () { unlock(form); }, 15000);
  }
  function unlock(form) {
    form._submitting = false;
    $$('button.btn.is-busy', form).forEach(function (s) { s.classList.remove('is-busy'); s.removeAttribute('aria-disabled'); });
  }

  function snapshot(form) {
    var parts = [];
    new FormData(form).forEach(function (v, k) {
      if (k === 'csrf') return;
      parts.push(k + '=' + (window.File && v instanceof File ? v.name + ':' + v.size : v));
    });
    return parts.join('&');
  }

  $$('form').forEach(function (form) {
    var mode = form.getAttribute('data-validate');
    if (mode === 'quiet') return;                         // the chat form is handled in chat.js
    if (form.hasAttribute('data-validate')) setupForm(form);
    else if (form.hasAttribute('data-once')) {
      form.addEventListener('submit', function (e) { if (form._submitting) e.preventDefault(); else lock(form); });
    }
    if (form.hasAttribute('data-dirty-guard')) {
      var initial = snapshot(form);
      window.addEventListener('beforeunload', function (e) {
        if (!form._submitting && snapshot(form) !== initial) { e.preventDefault(); e.returnValue = ''; }
      });
    }
  });

  /* ------------------------------------------------------------ 6. Back button + back-stack */
  function samePath(a, b) {
    try {
      var ua = new URL(a, location.href), ub = new URL(b, location.href);
      return ua.origin === ub.origin && ua.pathname === ub.pathname;
    } catch (e) { return false; }
  }
  doc.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-back]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    // If the page before this one IS the parent page, go back in history (keeps scroll position, no extra history entries).
    // Otherwise open the parent page and replace this one, so the Back button never bounces between two screens.
    if (document.referrer && samePath(document.referrer, a.href) && history.length > 1) history.back();
    else location.replace(a.href);
  });

  // Coming back to a page from the browser's back/forward cache: re-check the session
  // (stops private pages showing after logging out, and stale "busy" buttons)
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) {
      $$('form').forEach(unlock);
      if (doc.body.classList.contains('has-tabbar') || $('.user-menu')) location.reload();
    }
  });

  /* 5. 3D tilt + hero parallax now live in fx3d.js */
})();
