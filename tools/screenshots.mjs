// Captures full-page screenshots of the storefront and admin with headless Edge/Chrome (no npm packages).
//   node tools/screenshots.mjs                 -> everything
//   node tools/screenshots.mjs admin           -> admin pages only
//   node tools/screenshots.mjs store           -> storefront pages only
// Output: screenshots/*.png
import { spawn } from 'node:child_process';
import { readFileSync, mkdirSync, writeFileSync, existsSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { tmpdir } from 'node:os';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const BASE = process.env.SI_BASE || 'http://localhost/Sheignites';
const only = process.argv[2] || 'all';
const outDir = join(root, 'screenshots');
mkdirSync(outDir, { recursive: true });

const browsers = [
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
  'C:/Program Files/Google/Chrome/Application/chrome.exe',
];
const exe = browsers.find((p) => existsSync(p));
if (!exe) throw new Error('Edge or Chrome not found.');

const port = 9333 + Math.floor(Math.random() * 300);
const profile = join(tmpdir(), 'si-shots-' + Date.now());
const proc = spawn(exe, ['--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, '--hide-scrollbars', '--no-first-run', '--disable-extensions', '--disable-sync', '--force-device-scale-factor=1', '--window-size=1440,900', 'about:blank'], { stdio: 'ignore' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function connect() {
  for (let i = 0; i < 40; i++) {
    try {
      const list = await (await fetch(`http://127.0.0.1:${port}/json`)).json();
      const page = list.find((t) => t.type === 'page');
      if (page) return page.webSocketDebuggerUrl;
    } catch {}
    await sleep(250);
  }
  throw new Error('Browser did not start.');
}

const ws = new WebSocket(await connect());
await new Promise((r) => ws.addEventListener('open', r, { once: true }));
let seq = 0;
const pending = new Map();
const waiters = [];
const log = [];   // page errors, for the run mode
ws.addEventListener('message', (ev) => {
  const msg = JSON.parse(ev.data);
  if (msg.id && pending.has(msg.id)) {
    const { resolve, reject } = pending.get(msg.id);
    pending.delete(msg.id);
    msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result);
  } else if (msg.method) {
    if (msg.method === 'Runtime.exceptionThrown') log.push(String(msg.params.exceptionDetails?.exception?.description || msg.params.exceptionDetails?.text).slice(0, 400));
    if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') log.push(msg.params.args.map((a) => a.value || a.description || '').join(' ').slice(0, 400));
    for (let i = waiters.length - 1; i >= 0; i--) if (waiters[i].method === msg.method) waiters.splice(i, 1)[0].resolve(msg.params);
  }
});
const send = (method, params = {}) => new Promise((resolve, reject) => { const id = ++seq; pending.set(id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); });
const once = (method, timeout = 20000) => Promise.race([new Promise((resolve) => waiters.push({ method, resolve })), sleep(timeout)]);
const evaluate = async (expression) => (await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })).result?.value;

await send('Page.enable');
await send('Runtime.enable');

async function goto(url, settle = 1200) {
  const loaded = once('Page.loadEventFired');
  await send('Page.navigate', { url });
  await loaded;
  await sleep(settle);
}

async function shot(name, { width = 1440, mobile = false, fullPage = true, maxHeight = 16000 } = {}) {
  await send('Emulation.setDeviceMetricsOverride', { width, height: mobile ? 844 : 900, deviceScaleFactor: mobile ? 2 : 1, mobile });
  await sleep(500);
  if (fullPage) {
    // Freeze motion, reveal scroll-animated sections and un-fix the header so a tall capture is faithful
    await evaluate(`(() => { if (document.getElementById('shot-css')) return; const st = document.createElement('style'); st.id = 'shot-css';
      st.textContent = '*,*::before,*::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}.reveal,.stagger>*,.img-fade{opacity:1!important;transform:none!important}header.fixed,header[class*="fixed"],.fixed.top-0,[data-fixed-header]{position:absolute!important}.tabbar{display:none!important}header.sticky{position:static!important}.shell .side{position:relative!important;height:auto!important;overflow:visible!important}.shell .top,.sticky-actions{position:static!important}';
      document.head.appendChild(st); })()`);
    // Walk the page so lazy images load; the page can grow while we scroll
    await evaluate(`(async () => { let y = 0; for (let i = 0; i < 200; i++) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 120)); y += 600; if (y > document.documentElement.scrollHeight) break; }
      await Promise.all(Array.from(document.images).filter(im => !im.complete).map(im => new Promise(r => { im.onload = im.onerror = r; setTimeout(r, 4000); })));
      window.scrollTo(0, 0); await new Promise(r => setTimeout(r, 500)); })()`);
  }
  const metrics = await send('Page.getLayoutMetrics');
  const size = metrics.cssContentSize || metrics.contentSize;
  const height = fullPage ? Math.min(Math.ceil(size.height), maxHeight) : (mobile ? 844 : 900);
  const { data } = fullPage
    ? await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width, height, scale: 1 } })
    : await send('Page.captureScreenshot', { format: 'png' }); // plain viewport capture keeps masks, blur and animations as painted
  const file = join(outDir, name + '.png');
  writeFileSync(file, Buffer.from(data, 'base64'));
  console.log('saved', name + '.png', `${width}x${height}`);
}

try {
  if (only === 'all' || only === 'store') {
    await goto(BASE + '/', 4500);
    await shot('02-home-fold', { fullPage: false });
    await shot('01-home');
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 2, mobile: true });
    await goto(BASE + '/', 2500);
    await shot('03-home-mobile-fold', { width: 390, mobile: true, fullPage: false });
    await shot('03-home-mobile', { width: 390, mobile: true, maxHeight: 9000 });
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto(BASE + '/shop', 1800);
    await shot('04-shop');
    await goto(BASE + '/product/halter-contrast-coord-set', 2000);
    await shot('05-product');
    await shot('06-product-mobile', { width: 390, mobile: true, maxHeight: 6000 });
    await goto(BASE + '/pages/shipping-delivery-policy', 1500);
    await shot('07-policy-page', { maxHeight: 2600 });
    await goto(BASE + '/track', 1500);
    await shot('08-track-order', { maxHeight: 2000 });
  }
  // The studio home page in slices (desktop, phone, dark) plus inner pages, with a sideways-scroll check.  node tools/screenshots.mjs studio [desktop,phone,dark,pages]
  if (only === 'studio') {
    const want = (process.argv[3] || 'desktop,phone,pages').split(',');
    const slices = async (name, width, mobile, step, extra = '') => {
      await send('Emulation.setDeviceMetricsOverride', { width, height: mobile ? 844 : 900, deviceScaleFactor: 1, mobile });
      await goto(BASE + '/track', 300);
      await evaluate(`localStorage.setItem('si_consent','essential'); document.cookie='si_consent=essential; path=/'; localStorage.setItem('si_theme', ${JSON.stringify(extra || 'light')});`);
      await goto(BASE + '/', 2500);
      await shot(name + '-fold', { width, mobile, fullPage: false });
      await shot(name, { width, mobile });
      const size = (await send('Page.getLayoutMetrics')).cssContentSize;
      for (let y = 0, i = 0; y < size.height; y += step, i++) {
        const { data } = await send('Page.captureScreenshot', { format: 'jpeg', quality: 80, captureBeyondViewport: true, clip: { x: 0, y, width, height: Math.min(step, size.height - y), scale: 1 } });
        writeFileSync(join(outDir, `${name}-s${i}.jpg`), Buffer.from(data, 'base64'));
      }
      console.log(name, 'height', size.height);
    };
    if (want.includes('desktop')) await slices('70-studio', 1440, false, 1900);
    if (want.includes('phone')) await slices('71-studio-phone', 390, true, 1700);
    if (want.includes('dark')) await slices('72-studio-dark', 1440, false, 1900, 'dark');
    const paths = ['/', '/shop', '/product/halter-contrast-coord-set', '/about', '/contact', '/blog', '/faqs', '/cart', '/account', '/track', '/size-guide', '/wishlist', '/reels', '/sitemap'];
    for (const w of [360, 390, 768, 1024, 1280]) {
      await send('Emulation.setDeviceMetricsOverride', { width: w, height: 844, deviceScaleFactor: 1, mobile: w < 768 });
      for (const p of paths) {
        await goto(BASE + p, 900);
        const r = await evaluate(`(() => { const w = innerWidth, sw = document.documentElement.scrollWidth; const bad = []; if (sw > w) document.querySelectorAll('body *').forEach((e) => { const b = e.getBoundingClientRect(); if (b.right > w + 1 && bad.length < 4) bad.push(e.tagName + '.' + String(e.className).slice(0, 60) + ' ' + Math.round(b.right)); }); return sw > w ? 'OVERFLOW ' + sw + ' ' + bad.join(' | ') : ''; })()`);
        if (r) console.log(w, p, r);
      }
    }
    if (want.includes('pages')) {
      for (const [n, p] of [['shop', '/shop'], ['product', '/product/halter-contrast-coord-set'], ['about', '/about'], ['contact', '/contact'], ['account', '/account']]) {
        await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
        await goto(BASE + p, 1500);
        await shot('73-studio-' + n, { fullPage: false });
      }
    }
  }
  // Any pages in a given theme and language.  node tools/screenshots.mjs views "name=/path,…" light|dark en|hi [width]
  if (only === 'views') {
    const [theme, lang, w] = [process.argv[4] || 'light', process.argv[5] || 'en', Number(process.argv[6] || 1440)];
    const mobile = w < 768;
    await send('Emulation.setDeviceMetricsOverride', { width: w, height: mobile ? 844 : 900, deviceScaleFactor: 1, mobile });
    await goto(BASE + '/track', 300);
    await evaluate(`localStorage.setItem('si_consent','essential'); document.cookie='si_consent=essential; path=/'; localStorage.setItem('si_theme', '${theme}'); localStorage.setItem('si_lang', '${lang}'); document.cookie='si_lang=${lang}; path=/';`);
    // in Git Bash set MSYS2_ARG_CONV_EXCL="*" first, or "/" turns into a Windows path
    for (const p of process.argv[3].split(',')) {
      const i = p.indexOf('=');
      await goto(BASE + p.slice(i + 1), 2500);
      await shot(p.slice(0, i), { width: w, mobile, maxHeight: 5000 });
    }
  }
  // Where the logo shows: storefront header (desktop and phone), an order email and the admin sign-in page.  node tools/screenshots.mjs logo
  if (only === 'logo') {
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto(BASE + '/', 4000);
    await evaluate(`localStorage.setItem('si_consent', 'essential');`);
    await goto(BASE + '/', 4000);
    await shot('57-logo-home-desktop', { fullPage: false });
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 2, mobile: true });
    await goto(BASE + '/', 3000);
    await shot('58-logo-home-phone', { width: 390, mobile: true, fullPage: false });
    await send('Emulation.setDeviceMetricsOverride', { width: 700, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto('file:///' + join(root, 'screenshots', 'email-preview.html').replace(/\\/g, '/'), 2500);
    await shot('59-logo-order-email', { width: 700, maxHeight: 1300 });
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto(BASE + '/admin/login.php', 2000);
    await shot('60-logo-admin-login', { fullPage: false });
  }
  // Phone checks: footer newsletter box and the bag drawer (60% wide).  node tools/screenshots.mjs phone
  if (only === 'phone') {
    const cart = JSON.stringify({ lines: [
      { product_id: 14, variant_id: 198, qty: 1, name: 'Halter Open-back Sports Bra', slug: 'halter-open-back-sports-bra', image: new URL(BASE).pathname + '/uploads/products/ph-13.svg', price: 1099, mrp: 1499, size: 'M', color: 'Black' },
      { product_id: 1, variant_id: 1, qty: 2, name: 'Halter Contrast Co-ord Set — Shrug, Cami & Wide-leg Pant', slug: 'halter-contrast-co-ord-set', image: new URL(BASE).pathname + '/uploads/products/ph-13.svg', price: 2899, mrp: 3499, size: 'S', color: 'Maroon' },
    ], coupon: '', token: '' });
    for (const [w, tag] of [[360, '360'], [412, '412']]) {
      await send('Emulation.setDeviceMetricsOverride', { width: w, height: 800, deviceScaleFactor: 2, mobile: true });
      await goto(BASE + '/', 2500);
      await evaluate(`localStorage.setItem('si_cart_v1', ${JSON.stringify(cart)}); localStorage.setItem('si_consent', 'essential'); document.cookie = 'si_consent=essential;path=/';`);
      await goto(BASE + '/', 3500);
      const box = await evaluate(`(() => { const f = document.querySelector('#footer-email'); if (!f) return 'no newsletter form'; const card = f.closest('.rounded-\\\\[1\\\\.25rem\\\\]'); card.scrollIntoView({ block: 'center' }); const c = card.getBoundingClientRect(); const b = f.form.querySelector('button').getBoundingClientRect(); const h = card.querySelector('p').getBoundingClientRect(); return JSON.stringify({ vw: innerWidth, card: [Math.round(c.left), Math.round(c.right)], button: [Math.round(b.left), Math.round(b.right), Math.round(b.width)], heading: [Math.round(h.left), Math.round(h.right)], pageOverflow: document.documentElement.scrollWidth > innerWidth }); })()`);
      console.log('newsletter ' + tag + ': ' + box);
      await sleep(600);
      await shot('63-newsletter-phone-' + tag, { width: w, mobile: true, fullPage: false });
      await evaluate(`window.scrollTo(0, 0)`);
      const opened = await evaluate(`(() => { const b = [...document.querySelectorAll('header button')].find((x) => /^bag/i.test(x.getAttribute('aria-label') || '')); if (!b) return 'no bag button'; b.click(); return 'clicked'; })()`);
      await sleep(1800);
      const d = await evaluate(`(() => { const a = document.querySelector('aside[role=dialog]'); if (!a) return 'no drawer'; const r = a.getBoundingClientRect(); const over = [...a.querySelectorAll('*')].filter((e) => { const q = e.getBoundingClientRect(); return q.width > 0 && (q.right > r.right + 1 || q.left < r.left - 1); }).length; return JSON.stringify({ vw: innerWidth, left: Math.round(r.left), width: Math.round(r.width), pct: Math.round(r.width / innerWidth * 100), spilling: over, lines: a.querySelectorAll('li').length }); })()`);
      console.log('bag drawer ' + tag + ': ' + opened + ' ' + d);
      await shot('64-bag-drawer-phone-' + tag, { width: w, mobile: true, fullPage: false });
    }
  }
  // Footer wordmark, live viewers badge and the 70% bag drawer.  node tools/screenshots.mjs ui3
  if (only === 'ui3') {
    const show = `document.querySelectorAll('.reveal,.stagger>*,.img-fade').forEach((e) => { e.style.opacity = 1; e.style.transform = 'none'; e.classList.add('in', 'is-in', 'visible'); });`;
    const cart = JSON.stringify({ lines: [
      { product_id: 14, variant_id: 198, qty: 1, name: 'Halter Open-back Sports Bra', slug: 'halter-open-back-sports-bra', image: new URL(BASE).pathname + '/uploads/products/ph-13.svg', price: 1099, mrp: 1499, size: 'M', color: 'Black' },
      { product_id: 1, variant_id: 1, qty: 2, name: 'Halter Contrast Co-ord Set — Shrug, Cami & Wide-leg Pant', slug: 'halter-contrast-coord-set', image: new URL(BASE).pathname + '/uploads/products/ph-13.svg', price: 2899, mrp: 3499, size: 'S', color: 'Maroon' },
    ], coupon: '', token: '' });
    for (const [w, h, mobile, tag] of [[1440, 900, false, 'desktop'], [390, 844, true, 'phone']]) {
      await send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: mobile ? 2 : 1, mobile });
      await goto(BASE + '/', 2500);
      await evaluate(`localStorage.setItem('si_consent', 'essential'); document.cookie = 'si_consent=essential;path=/'; localStorage.setItem('si_cart_v1', ${JSON.stringify(cart)});`);
      await goto(BASE + '/about', 3000);
      await evaluate(`window.scrollTo(0, document.documentElement.scrollHeight)`);
      await sleep(900);
      await evaluate(show);
      const fm = await evaluate(`(() => { const m = document.querySelector('.foot-mark'); const wd = document.querySelector('.foot-mark-word'); if (!m) return 'no wordmark'; const a = m.getBoundingClientRect(), b = wd.getBoundingClientRect(); return JSON.stringify({ vw: innerWidth, band: [Math.round(a.top), Math.round(a.height)], word: [Math.round(b.left), Math.round(b.right), Math.round(b.height)], overflowX: document.documentElement.scrollWidth > innerWidth }); })()`);
      console.log('footer ' + tag + ': ' + fm);
      await sleep(500);
      await shot('65-footer-wordmark-' + tag, { width: w, mobile, fullPage: false });
      await goto(BASE + '/product/halter-contrast-coord-set', 4500);
      const lv = await evaluate(`(() => { const e = document.querySelector('.live-viewers'); if (!e) return 'no badge'; e.scrollIntoView({ block: 'center' }); return e.innerText.replace(/\\s+/g, ' '); })()`);
      console.log('viewers ' + tag + ': ' + lv);
      await sleep(700);
      await shot('66-live-viewers-' + tag, { width: w, mobile, fullPage: false });
      if (mobile) {
        await evaluate(`window.scrollTo(0, 0)`);
        await evaluate(`(() => { const b = [...document.querySelectorAll('header button')].find((x) => /^bag/i.test(x.getAttribute('aria-label') || '')); if (b) b.click(); })()`);
        await sleep(1800);
        const d = await evaluate(`(() => { const a = document.querySelector('aside[role=dialog]'); if (!a) return 'no drawer'; const r = a.getBoundingClientRect(); return JSON.stringify({ vw: innerWidth, width: Math.round(r.width), pct: Math.round(r.width / innerWidth * 100) }); })()`);
        console.log('bag drawer: ' + d);
        await shot('67-bag-drawer-70', { width: w, mobile, fullPage: false });
      }
    }
  }
  // Security screens: Security page, two-step setup with its QR code, the idle warning and the code step.  node tools/screenshots.mjs sec
  if (only === 'sec') {
    const seed = readFileSync(join(root, 'config', 'seed-admin.php'), 'utf8');
    const email = /'email' => '([^']+)'/.exec(seed)[1];
    const pass = /'password' => '([^']+)'/.exec(seed)[1];
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto(BASE + '/admin/login.php', 800);
    await evaluate(`document.querySelector('[name=email]').value = ${JSON.stringify(email)}; document.querySelector('[name=password]').value = ${JSON.stringify(pass)}; document.querySelector('form').submit();`);
    await once('Page.loadEventFired');
    await sleep(1200);
    await goto(BASE + '/admin/security.php', 1500);
    await shot('70-admin-security');
    await goto(BASE + '/admin/profile.php', 1200);
    await evaluate(`document.querySelector('#twostep form button').click()`);
    await once('Page.loadEventFired');
    await sleep(1200);
    await evaluate(`document.querySelector('#twostep').scrollIntoView({ block: 'start' }); window.scrollBy(0, -80);`);
    const qr = await evaluate(`(() => { const s = document.querySelector('.twofa-qr svg'); const k = document.querySelector('.twofa-key'); return JSON.stringify({ qr: !!s, viewBox: s && s.getAttribute('viewBox'), keyChars: k ? k.textContent.replace(/\\s/g, '').length : 0 }); })()`);
    console.log('two-step setup: ' + qr);
    await sleep(400);
    await shot('71-admin-two-step-setup', { fullPage: false });
    await evaluate(`[...document.querySelectorAll('#twostep button')].find((b) => /cancel/i.test(b.textContent)).click()`);
    await once('Page.loadEventFired');
    await sleep(800);
    // The page believes one minute is left (test override) and the server session is set to match, so the warning appears now.
    await send('Emulation.setDeviceMetricsOverride', { width: 1100, height: 700, deviceScaleFactor: 1, mobile: false });
    const hook = await send('Page.addScriptToEvaluateOnNewDocument', { source: `(() => { let v; Object.defineProperty(window, 'SI_SEC', { configurable: true, get() { return v; }, set(x) { x.idle = 63; v = x; } }); })();` });
    await send('Page.navigate', { url: BASE + '/admin/orders.php' });
    await sleep(1500);
    const { cookies } = await send('Network.getCookies', { urls: [BASE + '/'] });
    const sid = (cookies.find((c) => c.name === 'SIACTIVE') || {}).value;
    const file = join(root, 'storage', 'sessions', 'sess_' + sid);
    if (sid && existsSync(file)) {
      writeFileSync(file, readFileSync(file, 'utf8').replace(/admin_seen\|i:\d+;/, 'admin_seen|i:' + (Math.floor(Date.now() / 1000) - 1745) + ';'));
    }
    await sleep(9000);
    await send('Page.removeScriptToEvaluateOnNewDocument', { identifier: hook.identifier });
    console.log('idle warning: ' + await evaluate(`(() => { const o = document.querySelector('.idle-card'); return o ? o.innerText.replace(/\\s+/g, ' ') : 'not shown (SI_SEC.idle=' + (window.SI_SEC && window.SI_SEC.idle) + ')'; })()`));
    await shot('72-admin-idle-warning', { width: 1100, fullPage: false });
    await evaluate(`(() => { const b = document.querySelector('#idleStay'); if (b) b.click(); })()`);
    await sleep(1500);
    console.log('after "Stay signed in": warning ' + (await evaluate(`document.querySelector('.idle-card') ? 'still shown' : 'closed'`)) + ', ' + await evaluate(`fetch('ping.php?check=1').then((r) => r.text())`));
    await goto(BASE + '/admin/logout.php', 800);
  }
  // Analytics events in a real browser: product view, add to bag, checkout start, purchase.  node tools/screenshots.mjs events
  if (only === 'events') {
    const names = `JSON.stringify((window.dataLayer || []).filter((e) => e && e.event && !/^gtm\\./.test(e.event)).map((e) => e.event + (e.ecommerce ? ' [' + (e.ecommerce.items || []).map((i) => i.item_id + ' x' + i.quantity + ' @' + i.price).join(', ') + ' value=' + e.ecommerce.value + (e.ecommerce.transaction_id ? ' txn=' + e.ecommerce.transaction_id + ' tax=' + e.ecommerce.tax + ' shipping=' + e.ecommerce.shipping + ' pay=' + e.ecommerce.payment_type : '') + ']' : e.search_term ? ' [' + e.search_term + ']' : '')))`;
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto(BASE + '/', 2000);
    await evaluate(`localStorage.clear(); localStorage.setItem('si_consent', 'essential'); document.cookie = 'si_consent=essential;path=/';`);
    await goto(BASE + '/product/halter-open-back-sports-bra', 4000);
    console.log('product page: ' + await evaluate(names));
    await evaluate(`(() => { const b = [...document.querySelectorAll('button')].find((x) => x.textContent.trim() === 'XS' && !x.disabled); if (b) b.click(); })()`);
    await sleep(500);
    await evaluate(`(() => { const b = [...document.querySelectorAll('main button')].find((x) => /add to bag/i.test(x.textContent)); if (b) b.click(); })()`);
    await sleep(1500);
    console.log('after add to bag: ' + await evaluate(names));
    await goto(BASE + '/shop?q=leggings', 3000);
    console.log('search page: ' + await evaluate(names));
    await goto(BASE + '/checkout', 4000);
    console.log('checkout page: ' + await evaluate(names));
    const placed = await evaluate(`(async () => { const cart = JSON.parse(localStorage.getItem('si_cart_v1') || '{}'); const items = (cart.lines || []).map((l) => ({ product_id: l.product_id, variant_id: l.variant_id, qty: l.qty })); const r = await fetch(${JSON.stringify(new URL(BASE).pathname + '/api/orders')}, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ items, payment_method: 'cod', address: { name: 'Analytics Test', email: 'sectest-analytics@example.test', phone: '9876501234', phone_country: 'IN', address1: '12 Test Lane', city: 'Mumbai', state: 'Maharashtra', pincode: '400050', country: 'IN' } }) }); const j = await r.json(); return j.ok ? j.data.order.order_no : 'FAILED: ' + JSON.stringify(j).slice(0, 200); })()`);
    console.log('test order: ' + placed);
    if (!/^FAILED/.test(placed)) {
      await goto(BASE + '/order/' + placed + '?placed=1', 3500);
      console.log('order page: ' + await evaluate(names));
      await goto(BASE + '/order/' + placed + '?placed=1', 3000);
      console.log('same order opened again (no second purchase): ' + await evaluate(names));
    }
  }
  // Account pages and other main pages at phone widths: reports anything wider than the screen.  node tools/screenshots.mjs account
  if (only === 'account') {
    const base = new URL(BASE).pathname;
    const over = `(() => { const vw = innerWidth; const scrolls = (e) => { for (let p = e.parentElement; p && p !== document.body; p = p.parentElement) { const o = getComputedStyle(p); if (/auto|scroll|hidden|clip/.test(o.overflowX) && p.getBoundingClientRect().right <= vw + 1) return true; } return false; }; const bad = [...document.querySelectorAll('main *')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && r.right > vw + 1 && getComputedStyle(e).position !== 'fixed' && !scrolls(e); }); return bad.length ? bad.length + ' too wide, e.g. ' + bad.slice(0, 2).map((e) => e.tagName.toLowerCase() + '.' + String(e.className.baseVal ?? e.className).slice(0, 50) + ' right=' + Math.round(e.getBoundingClientRect().right)).join(' | ') : 'ok'; })()`;
    await send('Emulation.setDeviceMetricsOverride', { width: 360, height: 780, deviceScaleFactor: 2, mobile: true });
    await goto(BASE + '/', 2500);
    const made = await evaluate(`(async () => { const post = async (p, b) => (await (await fetch('${base}/api/' + p, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(b) })).json()); document.cookie = 'si_consent=essential;path=/'; localStorage.setItem('si_consent', 'essential'); const r = await post('auth/register', { name: 'Prashant Test', email: 'sectest-account@example.test', phone: '9876501234', password: 'T' + crypto.randomUUID() }); const addr = { name: 'Prashant Test', email: 'sectest-account@example.test', phone: '9876501234', phone_country: 'IN', address1: '12 Test Lane, Building With A Rather Long Name', city: 'Mumbai', state: 'Maharashtra', pincode: '400050', country: 'IN' }; const o = await post('orders', { items: [{ product_id: 14, variant_id: 181, qty: 1 }], payment_method: 'cod', save_address: true, address: addr }); return (r.ok ? 'signed in' : JSON.stringify(r)) + ', ' + (o.ok ? o.data.order.order_no : JSON.stringify(o)); })()`);
    console.log(made);
    const no = made.split(', ')[1];
    const pages = [['orders', '/account/orders'], ['addresses', '/account/addresses'], ['profile', '/account/profile'], ['preferences', '/account/preferences'], ['order', '/order/' + no], ['cart', '/cart'], ['checkout', '/checkout'], ['shop', '/shop'], ['product', '/product/halter-contrast-coord-set'], ['policy', '/pages/privacy-policy'], ['contact', '/contact'], ['about', '/about'], ['blog', '/blog'], ['post', '/blog/what-squat-proof-means'], ['size-guide', '/size-guide'], ['track', '/track'], ['sitemap', '/sitemap'], ['home', '/']];
    for (const w of [360, 390]) {
      await send('Emulation.setDeviceMetricsOverride', { width: w, height: 780, deviceScaleFactor: 2, mobile: true });
      for (const [name, path] of pages) {
        if (name === 'cart') await evaluate(`localStorage.setItem('si_cart_v1', JSON.stringify({ lines: [{ product_id: 14, variant_id: 181, qty: 1, name: 'Halter Open-back Sports Bra', slug: 'halter-open-back-sports-bra', price: 1099, mrp: 1499, size: 'XS', color: 'Plum' }], coupon: '', token: '' }))`);
        await goto(BASE + path, name === 'preferences' ? 5000 : 2300);
        console.log(w + ' ' + name + ': ' + await evaluate(over));
        if (w === 390 && /^(orders|addresses|profile|preferences|order)$/.test(name)) await shot('80-account-' + name, { width: w, mobile: true, fullPage: false });
      }
    }
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto(BASE + '/account/orders', 2500);
    await shot('81-account-desktop', { fullPage: false });
  }
  // Checks that need a real browser: "Detect my location" with a granted, simulated position, then the inner pages in dark + Hindi.
  //   node tools/screenshots.mjs verify
  if (only === 'verify') {
    const cart = JSON.stringify({ lines: [{ product_id: 14, variant_id: 198, qty: 1, name: 'Halter Open-back Sports Bra', slug: 'halter-open-back-sports-bra', image: new URL(BASE).pathname + '/uploads/products/ph-13.svg', price: 1099, mrp: 1499, size: 'M', color: 'Black' }], coupon: '', token: '' });
    await send('Browser.grantPermissions', { permissions: ['geolocation'], origin: new URL(BASE).origin });
    await send('Emulation.setGeolocationOverride', { latitude: 28.6315, longitude: 77.2167, accuracy: 25 });
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    await goto(BASE + '/shop', 1500);
    await evaluate(`localStorage.setItem('si_cart_v1', ${JSON.stringify(cart)}); localStorage.setItem('si_consent', 'essential'); document.cookie = 'si_consent=essential;path=/';`);
    await goto(BASE + '/checkout', 3000);
    const clicked = await evaluate(`(() => { const b = [...document.querySelectorAll('main button')].find((x) => /detect my location/i.test(x.textContent)); if (!b) return 'button not found'; b.click(); return 'clicked'; })()`);
    await sleep(7000);
    const filled = await evaluate(`JSON.stringify([...document.querySelectorAll('main input, main select')].filter((i) => i.type !== 'checkbox' && i.type !== 'radio' && i.value).map((i) => (i.name || i.placeholder || '').slice(0, 16) + '=' + i.value))`);
    const note = await evaluate(`(() => { const b = [...document.querySelectorAll('main button')].find((x) => /detect|location/i.test(x.textContent)); const box = b && b.closest('div'); return box ? box.parentElement.innerText.replace(/\\s+/g, ' ').slice(0, 220) : ''; })()`);
    console.log('location button:', clicked);
    console.log('fields now filled:', filled);
    console.log('text by the button:', note);
    await shot('52-checkout-location', { maxHeight: 1800 });
    await evaluate(`localStorage.setItem('si_theme', 'dark'); localStorage.setItem('si_lang', 'hi'); document.cookie = 'si_lang=hi;path=/';`);
    await goto(BASE + '/product/halter-contrast-coord-set', 3000);
    await shot('53-product-dark-hindi', { maxHeight: 2300 });
    await goto(BASE + '/checkout', 3000);
    await shot('54-checkout-dark-hindi', { maxHeight: 2500 });
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 2, mobile: true });
    await goto(BASE + '/shop', 3000);
    await shot('55-shop-mobile-dark-hindi', { width: 390, mobile: true, maxHeight: 2400 });
    await goto(BASE + '/cart', 2500);
    await shot('56-cart-mobile-dark-hindi', { width: 390, mobile: true, maxHeight: 2000 });
    await evaluate(`localStorage.clear(); document.cookie = 'si_lang=;path=/;max-age=0';`);
  }
  // Header account dropdown, signed out and signed in (a throwaway local test customer; remove it afterwards):  node tools/screenshots.mjs menu
  if (only === 'menu') {
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 2, mobile: false });
    const hoverShot = async (name) => {
      await evaluate(`localStorage.setItem('si_consent', 'essential'); document.cookie = 'si_consent=essential;path=/';`);
      await goto(BASE + '/shop', 2500);
      const box = JSON.parse(await evaluate(`(() => { const a = document.querySelector('header a[aria-haspopup][href$="/account"]'); const r = a.getBoundingClientRect(); return JSON.stringify({ x: r.left + r.width / 2, y: r.top + r.height / 2 }); })()`));
      await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: 10, y: 400 });
      await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: box.x, y: box.y });
      await sleep(900);
      const { data } = await send('Page.captureScreenshot', { format: 'png', clip: { x: 880, y: 0, width: 560, height: 640, scale: 1 } });
      writeFileSync(join(outDir, name + '.png'), Buffer.from(data, 'base64'));
      console.log('saved', name + '.png');
    };
    await goto(BASE + '/shop', 1500);
    await hoverShot('50-account-menu-signed-out');
    await evaluate(`fetch('${BASE}/api/auth/register', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ name: 'Aanya Sharma', email: 'menu-shot@example.com', phone: '9811122277', phone_country: 'IN', password: crypto.randomUUID() }) }).then((r) => r.json())`);
    await hoverShot('51-account-menu-signed-in');
    await evaluate(`fetch('${BASE}/api/auth/logout', { method: 'POST', credentials: 'same-origin' })`);
  }
  if (only === 'all' || only === 'store' || only === 'extra') {
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    console.log('extra: reels'); await goto(BASE + '/reels', 2500);
    await shot('09-reels', { maxHeight: 2200 });
    console.log('extra: account'); await goto(BASE + '/account', 1800);
    await shot('10-account-sign-in', { maxHeight: 1300 });
    // Dark theme + Hindi, as a shopper who picked both
    await evaluate(`localStorage.setItem('si_theme', 'dark'); localStorage.setItem('si_lang', 'hi'); document.cookie = 'si_lang=hi;path=/';`);
    console.log('extra: dark + Hindi home'); await goto(BASE + '/', 4500);
    await shot('11-home-dark-hindi', { maxHeight: 5200 });
    await evaluate(`localStorage.removeItem('si_theme'); localStorage.removeItem('si_lang'); document.cookie = 'si_lang=;path=/;max-age=0';`);
  }
  if (only === 'all' || only === 'admin') {
    // Sign in with the seeded local test admin (values read from the project's seed file)
    const seed = readFileSync(join(root, 'config', 'seed-admin.php'), 'utf8');
    const email = /'email' => '([^']+)'/.exec(seed)[1];
    const pass = /'password' => '([^']+)'/.exec(seed)[1];
    await goto(BASE + '/admin/login.php', 800);
    await shot('20-admin-login', { fullPage: false });
    await evaluate(`document.querySelector('[name=email]').value = ${JSON.stringify(email)}; document.querySelector('[name=password]').value = ${JSON.stringify(pass)}; document.querySelector('form').submit();`);
    await once('Page.loadEventFired');
    await sleep(1200);
    // node tools/screenshots.mjs admin run:C:/path/steps.mjs  -> runs your own steps while signed in
    const steps = (process.argv[3] || '').startsWith('run:') ? process.argv[3].slice(4) : '';
    if (steps) await (await import('file:///' + steps)).default({ goto, shot, evaluate, send, sleep, once, BASE, log });
    // Optional third argument: name=path pairs, e.g.  node tools/screenshots.mjs admin "40-reels=reels.php,41-reels-design=reels.php?tab=design"
    const custom = process.argv[3] ? process.argv[3].split(',').map((p) => { const i = p.indexOf('='); return [p.slice(0, i), p.slice(i + 1)]; }) : null;
    const pages = steps ? [] : custom || [
      ['21-admin-dashboard', 'index.php'], ['22-admin-analytics', 'analytics.php'], ['23-admin-orders', 'orders.php'],
      ['24-admin-products', 'products.php'], ['25-admin-product-edit', 'product.php?id=1'], ['26-admin-inventory', 'inventory.php'],
      ['27-admin-reports-gst', 'reports.php?tab=tax'], ['28-admin-reviews', 'reviews.php?status=all'], ['29-admin-customers', 'customers.php'],
      ['30-admin-automations', 'automations.php'], ['31-admin-integrations', 'integrations.php'], ['32-admin-customize', 'customize.php'],
      ['33-admin-seo', 'seo.php'], ['34-admin-whatsapp', 'whatsapp.php'], ['35-admin-chatbot', 'chatbot.php'], ['36-admin-features', 'features.php'], ['37-admin-status', 'status.php'],
    ];
    for (const [name, path] of pages) {
      if (!existsSync(join(root, 'admin', path.split('?')[0]))) { console.log('skip (not built yet)', path); continue; }
      await goto(BASE + '/admin/' + path, 900);
      await shot(name, { maxHeight: 3200 });
    }
  }
} finally {
  try { await send('Browser.close'); } catch {}
  ws.close();
  proc.kill();
  await sleep(700);
  try { rmSync(profile, { recursive: true, force: true, maxRetries: 8, retryDelay: 250 }); } catch { /* still locked: a few MB stay in the temp folder */ }
}
process.exit(0);
