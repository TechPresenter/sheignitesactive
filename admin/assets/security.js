/* Admin safety helpers: sign out after inactivity (with a warning) and stop files that are too large before they upload. */
(function () {
  var S = window.SI_SEC || {};

  /* ---------------------------------------------------------------- upload size */
  function note(input, text) {
    var box = input.parentNode.querySelector('.upload-note');
    if (!text) { if (box) box.remove(); return; }
    if (!box) {
      box = document.createElement('div');
      box.className = 'upload-note';
      box.setAttribute('role', 'alert');
      input.parentNode.appendChild(box);
    }
    box.textContent = text;
  }
  function mb(n) { return n >= 1048576 ? (Math.round(n / 104857.6) / 10) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
  function chunked(input) { return input.hasAttribute('data-chunked') || /video/i.test(input.getAttribute('accept') || '') || !!input.closest('[data-no-size-check]'); }

  document.addEventListener('change', function (e) {
    var el = e.target;
    if (!el || el.type !== 'file' || !S.uploadMax || chunked(el)) return;
    var big = Array.prototype.filter.call(el.files || [], function (f) { return f.size > S.uploadMax; });
    if (big.length) {
      note(el, '“' + big[0].name + '” is ' + mb(big[0].size) + '. The limit is ' + S.uploadMaxText + ' per file. Choose a smaller file.');
      el.value = '';
    } else {
      note(el, '');
    }
  }, true);

  document.addEventListener('submit', function (e) {
    if (!S.postMax) return;
    var total = 0, first = null;
    Array.prototype.forEach.call(e.target.querySelectorAll('input[type=file]'), function (el) {
      if (chunked(el)) return;
      Array.prototype.forEach.call(el.files || [], function (f) { total += f.size; first = first || el; });
    });
    if (first && total > S.postMax * 0.97) {
      e.preventDefault();
      note(first, 'These files add up to ' + mb(total) + '. The server accepts ' + mb(S.postMax) + ' per save. Upload fewer files at a time.');
      first.scrollIntoView({ block: 'center' });
    }
  }, true);

  /* ---------------------------------------------------------------- idle sign-out */
  if (!S.idle) return;
  var WARN = S.warn || 60;
  var deadline = Date.now() + S.idle * 1000;
  var active = false, lastPing = Date.now(), box = null, tick = null;

  function ask(method) {
    return fetch('ping.php' + (method === 'GET' ? '?check=1' : ''), { method: method, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { deadline = Date.now() + (j.left || 0) * 1000; return j.left || 0; });
  }
  function leave() { window.location.href = 'logout.php?why=idle'; }
  function hide() { if (box) { box.remove(); box = null; } if (tick) { clearInterval(tick); tick = null; } }
  function show() {
    if (box) return;
    box = document.createElement('div');
    box.className = 'idle-overlay';
    box.innerHTML = '<div class="idle-card" role="alertdialog" aria-modal="true" aria-labelledby="idleTitle"><h3 id="idleTitle">Still there?</h3>'
      + '<p>For safety you will be signed out in <strong id="idleLeft"></strong> because there has been no activity.</p>'
      + '<div class="idle-actions"><button type="button" class="btn btn-primary" id="idleStay">Stay signed in</button><a class="btn" href="logout.php">Sign out now</a></div></div>';
    document.body.appendChild(box);
    var left = box.querySelector('#idleLeft');
    var paint = function () {
      var s = Math.max(0, Math.round((deadline - Date.now()) / 1000));
      left.textContent = s + ' second' + (s === 1 ? '' : 's');
      if (s <= 0) { clearInterval(tick); tick = null; ask('GET').then(function (l) { if (l > 0) hide(); else leave(); }).catch(leave); }
    };
    paint();
    tick = setInterval(paint, 1000);
    box.querySelector('#idleStay').addEventListener('click', function () { ask('POST').then(function (l) { if (l > 0) hide(); else leave(); }).catch(hide); });
    box.querySelector('#idleStay').focus();
  }

  ['mousedown', 'keydown', 'scroll', 'touchstart', 'input'].forEach(function (ev) {
    document.addEventListener(ev, function () { active = true; }, { passive: true, capture: true });
  });

  setInterval(function () {
    var left = (deadline - Date.now()) / 1000;
    if (box) return;
    // working in this tab: tell the server every couple of minutes so the session follows real activity
    if (active && Date.now() - lastPing > 120000) {
      active = false;
      lastPing = Date.now();
      ask('POST').catch(function () {});
      return;
    }
    if (left <= WARN) {
      // another tab may have been active: ask the server before warning
      ask('GET').then(function (l) { if (l <= 0) leave(); else if (l <= WARN) show(); }).catch(function () {});
    }
  }, 5000);
})();
