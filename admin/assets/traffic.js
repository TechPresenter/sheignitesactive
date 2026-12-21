/* Admin → Website traffic: the chart, tooltips, live numbers and the campaign link builder. All text is set with textContent. */
(function () {
  'use strict';
  var NS = 'http://www.w3.org/2000/svg', RED = '#ca2329', GREY = '#a3a7b1';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var all = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var num = function (n) { return Number(n).toLocaleString('en-IN'); };
  function svg(name, attrs, parent) { var n = document.createElementNS(NS, name); for (var k in attrs) n.setAttribute(k, attrs[k]); if (parent) parent.appendChild(n); return n; }
  function make(tag, text, cls) { var n = document.createElement(tag); if (text !== undefined && text !== null) n.textContent = text; if (cls) n.className = cls; return n; }

  /* ---------- tooltip: one per chart box ---------- */
  function tipFor(box) {
    var tip = make('div', null, 'tf-tip'); tip.hidden = true; box.appendChild(tip);
    return {
      show: function (title, rows, x, y) {
        tip.textContent = ''; tip.appendChild(make('em', title));
        rows.forEach(function (r) { var d = make('div'); d.style.setProperty('--c', r[2] || 'transparent'); d.appendChild(make('b', r[0])); d.appendChild(make('span', r[1])); tip.appendChild(d); });
        tip.hidden = false;
        var w = tip.offsetWidth, h = tip.offsetHeight;
        tip.style.left = Math.max(0, Math.min(box.clientWidth - w, x - w / 2)) + 'px';
        tip.style.top = (y - h - 12 < -20 ? y + 16 : y - h - 12) + 'px';
      },
      hide: function () { tip.hidden = true; }
    };
  }

  /* ---------- line chart ---------- */
  /** Round steps for whole numbers: 0 1 2 3, 0 5 10, 0 20 40 ... */
  function ticks(max) {
    if (max <= 4) { var s = []; for (var i = 0; i <= Math.max(1, max); i++) s.push(i); return s; }
    var raw = max / 4, p = Math.pow(10, Math.floor(Math.log(raw) / Math.LN10)), f = raw / p;
    var step = Math.max(1, (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p), out = [];
    for (var v = 0; v < max + step; v += step) out.push(v);
    return out;
  }
  function line(box) {
    var d = JSON.parse(box.getAttribute('data-tf-line')), metric = 'visitors', at = -1, draw;
    draw = function () {
      box.textContent = ''; at = -1;
      var W = box.clientWidth, H = box.clientHeight, cur = d.cur[metric], prev = d.prev ? d.prev[metric] : null, n = cur.length;
      var max = Math.max.apply(null, cur.concat(prev || [], [0]).map(function (v) { return v || 0; })), T = ticks(max), top = T[T.length - 1];
      var m = { l: 14 + String(num(top)).length * 7, r: 14, t: 10, b: 26 }, iw = W - m.l - m.r, ih = H - m.t - m.b;
      var X = function (i) { return m.l + (n > 1 ? iw * i / (n - 1) : iw / 2); }, Y = function (v) { return m.t + ih - ih * v / top; };
      var s = svg('svg', { viewBox: '0 0 ' + W + ' ' + H, 'aria-hidden': 'true' }, box);
      T.forEach(function (v) { svg('line', { x1: m.l, x2: W - m.r, y1: Y(v), y2: Y(v), stroke: v ? '#eceef2' : '#d5d8de' }, s); svg('text', { x: m.l - 8, y: Y(v) + 4, 'text-anchor': 'end' }, s).textContent = num(v); });
      var every = Math.ceil(n / Math.max(2, Math.floor(iw / 62)));
      d.labels.forEach(function (l, i) { if (i % every) return; svg('text', { x: X(i), y: H - 6, 'text-anchor': n > 1 && i === 0 && m.l < 30 ? 'start' : 'middle' }, s).textContent = l; });
      var path = function (data, color, w) {
        var p = '', first = -1, last = -1, count = 0;
        data.forEach(function (v, i) { if (v === null) return; if (first < 0) first = i; p += (last < 0 ? 'M' : 'L') + X(i).toFixed(1) + ' ' + Y(v).toFixed(1); last = i; count++; });
        if (count > 1) svg('path', { d: p, fill: 'none', stroke: color, 'stroke-width': w, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, s);
        return [p, last, count, first];
      };
      if (prev) { var q = path(prev, GREY, 2); if (q[2] === 1) svg('circle', { cx: X(q[1]), cy: Y(prev[q[1]]), r: 4, fill: GREY }, s); }
      var c = path(cur, RED, 2);
      if (c[2] > 1) svg('path', { d: c[0] + 'L' + X(c[1]).toFixed(1) + ' ' + Y(0) + 'L' + X(c[3]).toFixed(1) + ' ' + Y(0) + 'Z', fill: RED, 'fill-opacity': '.09' }, s);
      if (c[1] >= 0) svg('circle', { cx: X(c[1]), cy: Y(cur[c[1]]), r: 4.5, fill: RED, stroke: '#fff', 'stroke-width': 2 }, s);
      var guide = svg('line', { y1: m.t, y2: m.t + ih, stroke: '#8f939e', visibility: 'hidden' }, s);
      var dot = svg('circle', { r: 5, fill: RED, stroke: '#fff', 'stroke-width': 2, visibility: 'hidden' }, s), tip = tipFor(box);
      box._go = function (i) {
        at = Math.max(0, Math.min(n - 1, i));
        var rows = [], v = cur[at], p = prev ? prev[at] : null;
        if (v !== null) rows.push([num(v), d.names[metric], RED]);
        if (p !== null) rows.push([num(p), 'period before', GREY]);
        if (!rows.length) rows.push(['', 'Nothing counted']);
        guide.setAttribute('x1', X(at)); guide.setAttribute('x2', X(at)); guide.setAttribute('visibility', 'visible');
        dot.setAttribute('visibility', v === null ? 'hidden' : 'visible'); if (v !== null) { dot.setAttribute('cx', X(at)); dot.setAttribute('cy', Y(v)); }
        tip.show(d.full[at], rows, X(at), Math.min(Y(v || 0), Y(p || 0)));
      };
      box._near = function (x) { return n > 1 ? Math.round((x - m.l) / iw * (n - 1)) : 0; };
      box._off = function () { tip.hide(); guide.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden'); at = -1; };
    };
    var move = function (e) { box._go(box._near(e.clientX - box.getBoundingClientRect().left)); };
    box.addEventListener('pointermove', move); box.addEventListener('pointerdown', move);
    box.addEventListener('pointerleave', function () { box._off(); }); box.addEventListener('blur', function () { box._off(); });
    box.addEventListener('keydown', function (e) {
      var step = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
      if (step) { e.preventDefault(); box._go(at < 0 ? (step > 0 ? 0 : d.labels.length - 1) : at + step); } else if (e.key === 'Escape') box._off();
    });
    all('[data-tf-metric]').forEach(function (b) {
      b.addEventListener('click', function () {
        metric = b.getAttribute('data-tf-metric');
        all('[data-tf-metric]').forEach(function (o) { o.setAttribute('aria-pressed', String(o === b)); });
        draw();
      });
    });
    var w = 0;
    new ResizeObserver(function () { if (box.clientWidth !== w) { w = box.clientWidth; draw(); } }).observe(box);
  }

  /* ---------- small cells with a tooltip (heatmap, minutes) ---------- */
  function cells(box) {
    var tip = null;
    var over = function (e) {
      var c = e.target.closest && e.target.closest('[data-tip]');
      if (!c || !box.contains(c)) { if (tip) tip.hide(); return; }
      if (!tip || !box.querySelector('.tf-tip')) tip = tipFor(box);
      var r = c.getBoundingClientRect(), b = box.getBoundingClientRect(), t = c.getAttribute('data-tip').split('|');
      tip.show(t[0], [[t[1], '']], r.left - b.left + r.width / 2, r.top - b.top);
    };
    box.addEventListener('pointerover', over); box.addEventListener('pointerdown', over);
    box.addEventListener('pointerleave', function () { if (tip) tip.hide(); });
  }

  /* ---------- live ---------- */
  function live(root) {
    var el = {}, timer = 0, failed = 0;
    all('[data-l]', root).forEach(function (n) { el[n.getAttribute('data-l')] = n; });
    var rows = function (ul, list, empty, build) {
      ul.textContent = '';
      if (!list.length) { ul.appendChild(make('li', empty, 'muted')); return; }
      list.forEach(function (r) { ul.appendChild(build(r)); });
    };
    var pair = function (r) { var li = make('li'); li.appendChild(make('span', r[0])); li.appendChild(make('b', num(r[1]))); return li; };
    var paint = function (d) {
      el.now.textContent = num(d.now); el.half.textContent = num(d.half); el.views.textContent = num(d.views); el.bags.textContent = num(d.bags); el.from.textContent = d.mins[0];
      var max = Math.max.apply(null, d.bars.concat([1])), tip = $('.tf-tip', el.bars);
      if (!tip || tip.hidden) {   // do not pull the bars away from under an open tooltip
        el.bars.textContent = '';
        d.bars.forEach(function (n, i) { var b = make('i'); b.style.setProperty('--h', n ? Math.max(4, n / max * 100) + '%' : '0'); b.setAttribute('data-tip', d.mins[i] + '|' + n + (n === 1 ? ' page' : ' pages')); el.bars.appendChild(b); });
      }
      rows(el.pages, d.pages, 'Nobody is on the site at this moment.', function (r) { var li = make('li'), s = make('span', r[0]); if (r[0] !== r[1]) { s.appendChild(make('br')); s.appendChild(make('small', r[1], 'muted')); } li.appendChild(s); li.appendChild(make('b', num(r[2]))); return li; });
      rows(el.sources, d.sources, 'Nobody is on the site at this moment.', pair); rows(el.devices, d.devices, 'Nobody is on the site at this moment.', pair);
      rows(el.feed, d.feed, 'Nothing in the last 30 minutes.', function (r) { var li = make('li', null, ['order', 'add_to_cart', 'begin_checkout'].indexOf(r.kind) >= 0 ? 'hot' : ''), b = make('div'); li.appendChild(make('time', r.at)); b.appendChild(make('b', r.what)); b.appendChild(make('small', r.who)); li.appendChild(b); return li; });
    };
    var state = function (text, off) { el.state.textContent = text; root.classList.toggle('tf-off', !!off); };
    var load = function () {
      clearTimeout(timer);
      if (document.hidden) return;
      fetch(root.getAttribute('data-url'), { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
        if (r.status === 401 || r.status === 403) { state('You are signed out. Reload the page to continue.', true); return null; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json().then(function (d) { failed = 0; paint(d); state('Updated ' + d.at + '. Refreshes by itself.'); return true; });
      }).catch(function () { failed++; state('Connection problem. Trying again…', true); return true; })
        .then(function (again) { if (again) { clearTimeout(timer); timer = setTimeout(load, Math.min(60000, 10000 * (failed + 1))); } });
    };
    document.addEventListener('visibilitychange', function () { if (document.hidden) clearTimeout(timer); else load(); });
    cells(el.bars);
    load();
  }

  /* ---------- campaign link builder ---------- */
  function utm(form) {
    var keys = ['source', 'medium', 'campaign', 'content'], out = $('#utm_out'), page = $('#utm_page'), get = function (k) { return $('#f_utm_' + k); };
    var clean = function (v) { return v.trim().toLowerCase().replace(/\s+/g, '_'); };
    var link = function () {
      var q = keys.map(function (k) { var v = clean(get(k).value); return v ? 'utm_' + k + '=' + encodeURIComponent(v) : ''; }).filter(Boolean).join('&');
      out.textContent = form.getAttribute('data-utm') + page.value + (q ? (page.value.indexOf('?') < 0 ? '?' : '&') + q : '');
      var now = clean(get('source').value) + '|' + clean(get('medium').value);
      all('[data-utm-preset]').forEach(function (b) { var on = b.getAttribute('data-utm-preset') === now; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); });
    };
    form.addEventListener('input', link); form.addEventListener('change', link);
    all('[data-utm-preset]').forEach(function (b) { b.addEventListener('click', function () { var p = b.getAttribute('data-utm-preset').split('|'); get('source').value = p[0]; get('medium').value = p[1]; link(); }); });
    $('#utm_copy').addEventListener('click', function () {
      var b = this, old = b.innerHTML, done = function (t) { b.textContent = t; setTimeout(function () { b.innerHTML = old; }, 1400); };
      if (!navigator.clipboard) { getSelection().selectAllChildren(out); done('Press Ctrl+C'); return; }
      navigator.clipboard.writeText(out.textContent).then(function () { done('Copied'); }, function () { getSelection().selectAllChildren(out); done('Press Ctrl+C'); });
    });
    link();
  }

  var tab = $('.tabs .on, .tabs .active, .tabs [aria-current]');
  if (tab) tab.parentNode.scrollLeft = tab.offsetLeft - (tab.parentNode.clientWidth - tab.offsetWidth) / 2;   // keep the open tab in sight on a phone
  all('[data-tf-line]').forEach(line);
  all('.tf-heat').forEach(cells);
  all('[data-tf-more]').forEach(function (b) { b.addEventListener('click', function () { all('.tf-more', b.parentNode).forEach(function (r) { r.hidden = false; }); b.remove(); }); });
  if ($('#tfLive')) live($('#tfLive'));
  if ($('[data-utm]')) utm($('[data-utm]'));
})();
