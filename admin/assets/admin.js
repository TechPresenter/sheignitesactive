/* SHE IGNITES admin — dependency-free charts and small UI behaviours */
(function () {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg';
  var PALETTE = ['#ca2329', '#182643', '#9fb3a0', '#e0a63c', '#b8a7d9', '#6b4f45', '#a9cbe8', '#5c4150'];

  function el(name, attrs, parent) {
    var n = document.createElementNS(NS, name);
    for (var k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }
  function fmt(n, money) {
    if (money) return '₹' + Math.round(n).toLocaleString('en-IN');
    return (Math.round(n * 100) / 100).toLocaleString('en-IN');
  }
  function short(n) {
    if (n >= 1e7) return (n / 1e7).toFixed(1).replace(/\.0$/, '') + 'Cr';
    if (n >= 1e5) return (n / 1e5).toFixed(1).replace(/\.0$/, '') + 'L';
    if (n >= 1e3) return (n / 1e3).toFixed(1).replace(/\.0$/, '') + 'k';
    return String(Math.round(n));
  }
  function niceMax(v) {
    if (v <= 0) return 1;
    var p = Math.pow(10, Math.floor(Math.log10(v)));
    var f = v / p;
    return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p;
  }

  function cartesian(box, type, labels, series, opts) {
    var W = box.clientWidth || 600, H = box.clientHeight || 260;
    var m = { l: 46, r: 12, t: 12, b: 28 };
    var iw = W - m.l - m.r, ih = H - m.t - m.b;
    var max = 0;
    series.forEach(function (s) { s.data.forEach(function (v) { if (+v > max) max = +v; }); });
    max = niceMax(max);
    var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, preserveAspectRatio: 'none' }, box);
    var axis = el('g', { 'class': 'axis' }, svg);
    for (var i = 0; i <= 4; i++) {
      var y = m.t + ih - (ih * i / 4);
      el('line', { x1: m.l, x2: W - m.r, y1: y, y2: y, 'class': 'gridline' }, svg);
      var t = el('text', { x: m.l - 8, y: y + 4, 'text-anchor': 'end' }, axis);
      t.textContent = (opts.money ? '₹' : '') + short(max * i / 4);
    }
    var n = labels.length;
    var step = n > 1 ? iw / (type === 'bar' ? n : n - 1) : iw;
    var every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(iw / 64))));
    labels.forEach(function (lb, idx) {
      if (idx % every !== 0 && idx !== n - 1) return;
      var x = type === 'bar' ? m.l + step * idx + step / 2 : m.l + step * idx;
      var t = el('text', { x: x, y: H - 8, 'text-anchor': 'middle' }, axis);
      t.textContent = lb;
    });
    var X = function (idx) { return type === 'bar' ? m.l + step * idx + step / 2 : m.l + (n > 1 ? step * idx : iw / 2); };
    var Y = function (v) { return m.t + ih - (ih * (+v) / max); };

    if (type === 'bar') {
      var groupW = Math.min(step * 0.72, 46 * series.length);
      var bw = groupW / series.length;
      series.forEach(function (s, si) {
        var color = s.color || PALETTE[si % PALETTE.length];
        s.data.forEach(function (v, idx) {
          var h = Math.max(0, m.t + ih - Y(v));
          el('rect', { x: X(idx) - groupW / 2 + bw * si + 1, y: Y(v), width: Math.max(1, bw - 2), height: h, rx: Math.min(5, bw / 3), fill: color }, svg);
        });
      });
    } else {
      series.forEach(function (s, si) {
        var color = s.color || PALETTE[si % PALETTE.length];
        var d = '';
        s.data.forEach(function (v, idx) { d += (idx ? 'L' : 'M') + X(idx).toFixed(1) + ' ' + Y(v).toFixed(1) + ' '; });
        if (si === 0 && n > 1) {
          var gid = 'g' + Math.random().toString(36).slice(2, 8);
          var defs = el('defs', {}, svg);
          var lg = el('linearGradient', { id: gid, x1: 0, x2: 0, y1: 0, y2: 1 }, defs);
          el('stop', { offset: '0', 'stop-color': color, 'stop-opacity': '.28' }, lg);
          el('stop', { offset: '1', 'stop-color': color, 'stop-opacity': '0' }, lg);
          el('path', { d: d + 'L' + X(n - 1).toFixed(1) + ' ' + (m.t + ih) + ' L' + X(0).toFixed(1) + ' ' + (m.t + ih) + ' Z', fill: 'url(#' + gid + ')' }, svg);
        }
        el('path', { d: d, fill: 'none', stroke: color, 'stroke-width': 2.4, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', 'vector-effect': 'non-scaling-stroke' }, svg);
        if (n === 1) el('circle', { cx: X(0), cy: Y(s.data[0]), r: 4, fill: color }, svg);
      });
    }
    // hover
    var tip = document.createElement('div');
    tip.className = 'chart-tip';
    box.appendChild(tip);
    var guide = el('line', { y1: m.t, y2: m.t + ih, stroke: '#d9cfc8', 'stroke-dasharray': '3 3', opacity: 0 }, svg);
    box.addEventListener('mousemove', function (ev) {
      var r = box.getBoundingClientRect();
      var px = (ev.clientX - r.left) * (W / r.width);
      var idx = type === 'bar' ? Math.floor((px - m.l) / step) : Math.round((px - m.l) / (step || 1));
      idx = Math.max(0, Math.min(n - 1, idx));
      var html = '<b>' + labels[idx] + '</b>';
      series.forEach(function (s) { html += '<i>' + (s.name ? s.name + ': ' : '') + fmt(+s.data[idx], s.money !== undefined ? s.money : opts.money) + '</i>'; });
      tip.innerHTML = html;
      var top = 1e9;
      series.forEach(function (s) { top = Math.min(top, Y(s.data[idx])); });
      tip.style.left = (X(idx) / W * r.width) + 'px';
      tip.style.top = (top / H * r.height) + 'px';
      tip.style.opacity = 1;
      guide.setAttribute('x1', X(idx)); guide.setAttribute('x2', X(idx)); guide.setAttribute('opacity', type === 'bar' ? 0 : 1);
    });
    box.addEventListener('mouseleave', function () { tip.style.opacity = 0; guide.setAttribute('opacity', 0); });
  }

  function donut(box, labels, series, opts) {
    var data = (series[0] && series[0].data) || [];
    var total = data.reduce(function (a, b) { return a + (+b); }, 0);
    var S = 170, r = 62, c = 2 * Math.PI * r, off = 0;
    var svg = el('svg', { viewBox: '0 0 ' + S + ' ' + S }, box);
    el('circle', { cx: S / 2, cy: S / 2, r: r, fill: 'none', stroke: '#f0e9e3', 'stroke-width': 20 }, svg);
    data.forEach(function (v, i) {
      if (!total || +v <= 0) return;
      var len = c * (+v) / total;
      el('circle', { cx: S / 2, cy: S / 2, r: r, fill: 'none', stroke: (opts.colors && opts.colors[i]) || PALETTE[i % PALETTE.length], 'stroke-width': 20,
        'stroke-dasharray': len + ' ' + (c - len), 'stroke-dashoffset': -off, transform: 'rotate(-90 ' + S / 2 + ' ' + S / 2 + ')' }, svg);
      off += len;
    });
    var t1 = el('text', { x: S / 2, y: S / 2 - 2, 'text-anchor': 'middle', 'font-size': 20, 'font-weight': 700, fill: '#231f20' }, svg);
    t1.textContent = opts.money ? '₹' + short(total) : short(total);
    var t2 = el('text', { x: S / 2, y: S / 2 + 16, 'text-anchor': 'middle', 'font-size': 10.5, fill: '#8b8083' }, svg);
    t2.textContent = opts.center || 'total';
  }

  function spark(box) {
    var data = JSON.parse(box.getAttribute('data-spark') || '[]');
    if (data.length < 2) return;
    var W = 120, H = 42, max = Math.max.apply(null, data.concat([1])), d = '';
    data.forEach(function (v, i) { d += (i ? 'L' : 'M') + (i * W / (data.length - 1)).toFixed(1) + ' ' + (H - 4 - (H - 8) * v / max).toFixed(1) + ' '; });
    var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, preserveAspectRatio: 'none', width: '100%', height: '100%' }, box);
    el('path', { d: d + 'L' + W + ' ' + H + ' L0 ' + H + ' Z', fill: 'rgba(183,110,121,.12)' }, svg);
    el('path', { d: d, fill: 'none', stroke: '#ca2329', 'stroke-width': 1.8, 'vector-effect': 'non-scaling-stroke' }, svg);
  }

  function renderCharts() {
    document.querySelectorAll('.chart').forEach(function (box) {
      box.innerHTML = '';
      var type = box.getAttribute('data-type');
      var labels = JSON.parse(box.getAttribute('data-labels') || '[]');
      var series = JSON.parse(box.getAttribute('data-series') || '[]');
      var opts = JSON.parse(box.getAttribute('data-opts') || '{}');
      if (type === 'donut') donut(box, labels, series, opts); else cartesian(box, type, labels, series, opts);
    });
    document.querySelectorAll('.spark').forEach(function (s) { s.innerHTML = ''; spark(s); });
  }

  document.addEventListener('DOMContentLoaded', function () {
    renderCharts();
    var rt;
    window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(renderCharts, 150); });

    document.querySelectorAll('[data-toggle-side]').forEach(function (b) {
      b.addEventListener('click', function () { document.body.classList.toggle('side-open'); });
    });

    document.addEventListener('submit', function (ev) {
      var msg = ev.target.getAttribute('data-confirm') || (ev.submitter && ev.submitter.getAttribute('data-confirm'));
      if (msg && !window.confirm(msg)) ev.preventDefault();
    });
    document.addEventListener('click', function (ev) {
      var a = ev.target.closest('a[data-confirm]');
      if (a && !window.confirm(a.getAttribute('data-confirm'))) ev.preventDefault();

      var copy = ev.target.closest('[data-copy]');
      if (copy) {
        navigator.clipboard.writeText(copy.getAttribute('data-copy')).then(function () {
          var old = copy.innerHTML; copy.textContent = 'Copied'; setTimeout(function () { copy.innerHTML = old; }, 1200);
        });
      }
      // reorder list items
      var mv = ev.target.closest('[data-move]');
      if (mv) {
        ev.preventDefault();
        var li = mv.closest('li');
        if (mv.getAttribute('data-move') === 'up' && li.previousElementSibling) li.parentNode.insertBefore(li, li.previousElementSibling);
        if (mv.getAttribute('data-move') === 'down' && li.nextElementSibling) li.parentNode.insertBefore(li.nextElementSibling, li);
      }
      // add / remove repeatable rows
      var add = ev.target.closest('[data-add-row]');
      if (add) {
        ev.preventDefault();
        var tpl = document.getElementById(add.getAttribute('data-add-row'));
        var target = document.querySelector(add.getAttribute('data-target'));
        if (tpl && target) target.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, 'n' + Date.now()));
      }
      var rm = ev.target.closest('[data-remove-row]');
      if (rm) { ev.preventDefault(); var row = rm.closest('tr, li, .repeat-row'); if (row) row.remove(); }
    });

    // select-all
    document.querySelectorAll('[data-check-all]').forEach(function (master) {
      master.addEventListener('change', function () {
        document.querySelectorAll(master.getAttribute('data-check-all')).forEach(function (c) { c.checked = master.checked; });
      });
    });
    // auto-submit filters
    document.querySelectorAll('[data-autosubmit]').forEach(function (s) {
      s.addEventListener('change', function () { s.form.submit(); });
    });
    // image preview
    document.querySelectorAll('input[type=file][data-preview]').forEach(function (inp) {
      inp.addEventListener('change', function () {
        var box = document.querySelector(inp.getAttribute('data-preview'));
        if (!box) return;
        box.innerHTML = '';
        Array.prototype.forEach.call(inp.files, function (f) {
          var img = document.createElement('img');
          img.src = URL.createObjectURL(f);
          img.style.cssText = 'width:74px;height:92px;object-fit:cover;border-radius:8px;margin:6px 6px 0 0';
          box.appendChild(img);
        });
      });
    });
    // slug helper
    document.querySelectorAll('[data-slug-from]').forEach(function (slug) {
      var src = document.querySelector(slug.getAttribute('data-slug-from'));
      if (!src || slug.value) return;
      src.addEventListener('input', function () {
        slug.value = src.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
      });
    });
    // character counters
    document.querySelectorAll('[data-count]').forEach(function (inp) {
      var out = document.querySelector(inp.getAttribute('data-count'));
      var up = function () { if (out) out.textContent = inp.value.length; };
      inp.addEventListener('input', up); up();
    });
    setTimeout(function () {
      document.querySelectorAll('.flash-success').forEach(function (f) { f.style.transition = 'opacity .5s'; f.style.opacity = 0; setTimeout(function () { f.remove(); }, 500); });
    }, 5000);
  });
})();
