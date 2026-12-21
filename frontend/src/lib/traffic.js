/**
 * First-party visit counter for Admin → Website traffic: pages seen, visible time, scroll depth and shopping steps,
 * sent in small batches to the store's own server. It never throws, never waits and never blocks the page.
 *
 * Privacy: Do Not Track and Global Privacy Control switch it off completely. Only an allow-list of address parameters
 * leaves the browser, and private addresses (orders, links with a code) are shortened first. A random visitor id is kept
 * only after "Accept all" in the cookie notice; with any other choice nothing is stored in the browser.
 */
const SEND_TO = import.meta.env.BASE_URL + 'api/visit'
const BASE = import.meta.env.BASE_URL.replace(/\/$/, '')
const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term']
const CLICK = ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid']   // only whether one is present, never its value
const LISTS = ['new', 'best', 'sale', 'series']                     // shop links that act as pages of their own
const FILTERS = ['size', 'color', 'sort', 'min', 'max', 'in_stock']
const EVENTS = ['view_item', 'add_to_cart', 'begin_checkout', 'search', 'sign_up']
const IDLE = 120000          // visible but untouched for this long: stop counting time
const SESSION = 29 * 60000   // after this long without a message the server starts a new visit

const VID = 'si_vid'
const hex = (n) => Array.from(crypto.getRandomValues(new Uint8Array(n)), (b) => b.toString(16).padStart(2, '0')).join('')

const off = (() => {
  try {
    if (new URLSearchParams(window.location.search).has('si_edit')) return true   // page open inside the designer
    if (/(?:^|;\s*)si_traffic_off=1(?:;|$)/.test(document.cookie)) return true      // this browser is excluded in the admin
    return navigator.globalPrivacyControl === true || [navigator.doNotTrack, window.doNotTrack].includes('1')
  } catch { return true }
})()

let stopped = off
let queue = []
let page = null        // { id, path, time, depth, sent, sentDepth, hidden }
let filters = ''
let landing = null     // where the visit came from: sent with the first message of this page load
let lastSent = 0
let lastTouch = 0
let lastTick = 0
let scrolled = true
let saidBye = false
let timer = 0
let ticker = 0

function visitor() {
  try {
    if (!/(?:^|;\s*)si_consent=all(?:;|$)/.test(document.cookie)) { localStorage.removeItem(VID); return '' }
    let id = localStorage.getItem(VID)
    if (!/^[a-f0-9]{32}$/.test(id || '')) { id = hex(16); localStorage.setItem(VID, id) }
    return id
  } catch { return '' }
}

/** Drop order numbers, codes, emails and phone numbers from an address before it leaves the browser. The server checks again. */
function cleanPath(pathname) {
  let p = pathname.startsWith(BASE) ? pathname.slice(BASE.length) : pathname
  try { p = decodeURIComponent(p) } catch { /* keep it as it is */ }
  const parts = p.split('/').filter(Boolean).slice(0, 6)
  if (parts[0] === 'order' && parts.length > 1) return '/order/:number'
  return '/' + parts.map((s) => (s.includes('@') || s.length > 100 || /\d{6}|[a-f0-9]{16}/i.test(s.replace(/[\s+()-]/g, '')) ? ':private' : s)).join('/')
}

function readDepth() {
  const full = Math.max(document.documentElement.scrollHeight, 1)
  return Math.min(100, Math.round(((window.scrollY + window.innerHeight) / full) * 100))
}

function tick() {
  const now = performance.now()
  const step = Math.min(now - lastTick, 2000)
  lastTick = now
  if (!page || document.visibilityState !== 'visible') return
  if (Date.now() - lastTouch < IDLE) page.time += step
  if (scrolled && page.time > 900) { scrolled = false; page.depth = Math.max(page.depth, readDepth()) }
  // one message after 10 seconds, then one a minute while the visitor is active
  if (Math.round(page.time / 1000) - page.sent >= (page.sent < 10 ? 10 : 60)) flush()
}

/** The time and depth reached on the open page, when they changed since the last message. */
function progress() {
  if (!page || page.hidden) return
  const s = Math.round(page.time / 1000)
  if (s === page.sent && page.depth === page.sentDepth) return
  page.sent = s
  page.sentDepth = page.depth
  queue.push({ k: 'time', i: page.id, s, d: page.depth, at: Date.now() })
}

function flush(leaving = false) {
  clearTimeout(timer); timer = 0
  if (stopped || !page || page.hidden) return
  if (lastSent && Date.now() - lastSent > SESSION) reopen()
  progress()
  if (!queue.length && (!leaving || saidBye)) return
  saidBye = leaving
  const now = Date.now()
  const body = JSON.stringify({
    v: visitor(),
    w: window.screen ? window.screen.width : 0, h: window.screen ? window.screen.height : 0,
    l: navigator.language || '', sl: document.documentElement.lang.slice(0, 2), th: document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light',
    ...(navigator.maxTouchPoints > 1 ? { t: 1 } : {}), ...(navigator.webdriver ? { b: 1 } : {}),
    ...(landing || {}),
    e: queue.slice(0, 25).map(({ at, ...e }) => ({ ...e, a: Math.max(0, now - at) })),
    ...(leaving ? { bye: 1 } : {}),
  })
  queue = queue.slice(25)
  landing = null
  lastSent = now
  if (leaving && navigator.sendBeacon) { navigator.sendBeacon(SEND_TO, new Blob([body], { type: 'application/json' })); return }
  fetch(SEND_TO, { method: 'POST', credentials: 'include', keepalive: true, headers: { 'Content-Type': 'application/json' }, body })
    .then((r) => (r.status === 200 ? r.json() : null))
    .then((j) => { if (j && j.data && j.data.off) stop() })
    .catch(() => { /* offline: this batch is simply not counted */ })
  if (queue.length) later(1000)
}

function later(ms) { if (!timer) timer = setTimeout(() => { try { flush() } catch { stop() } }, ms) }

function stop() { stopped = true; queue = []; clearInterval(ticker); clearTimeout(timer) }

const push = (e) => { queue.push({ ...e, at: Date.now() }); if (queue.length > 100) queue.shift() }

/** The page stayed open through a long pause: that is a new visit, so its page is counted again. */
function reopen() {
  queue = queue.filter((e) => e.k !== 'time' && e.k !== 'view')
  Object.assign(page, { id: hex(6), time: 0, sent: 0, sentDepth: 0 })
  queue.unshift({ k: 'view', i: page.id, p: page.path, at: Date.now() })
  landing = { r: '', u: {} }
}

function start() {
  lastTouch = Date.now()
  lastTick = performance.now()
  const q = new URLSearchParams(window.location.search)
  const u = {}
  UTM.forEach((k) => { const v = q.get(k); if (v) u[k.slice(4)] = v.slice(0, 120) })
  const click = CLICK.find((k) => q.has(k))
  let ref = ''
  try { const r = new URL(document.referrer); ref = r.protocol + '//' + r.host } catch { /* opened directly */ }
  landing = { r: ref, u, ...(click ? { c: click } : {}) }
  const touch = () => { lastTouch = Date.now() }
  ;['pointerdown', 'pointermove', 'keydown', 'touchstart'].forEach((n) => window.addEventListener(n, touch, { passive: true }))
  window.addEventListener('scroll', () => { lastTouch = Date.now(); scrolled = true }, { passive: true })
  document.addEventListener('visibilitychange', () => {
    if (stopped) return
    if (document.visibilityState === 'visible') {
      lastTick = performance.now()
      lastTouch = Date.now()
      if (page) { page.hidden = false; page.sentDepth = -1; later(1500) }   // a tab opened in the background counts from when it is first seen
    } else { try { flush(true) } catch { stop() } }
  })
  window.addEventListener('pagehide', () => { try { flush(true) } catch { stop() } })
  window.addEventListener('si:consent', () => { visitor(); if (page) { page.sentDepth = -1; later(500) } })
  ticker = setInterval(() => { try { tick() } catch { stop() } }, 1000)
}

/** Call on every route change. Changing filters or sorting on the shop page is an action on the same page, not a new one. */
export function pageView(location) {
  if (stopped) return
  try {
    if (!ticker) start()
    const q = new URLSearchParams(location.search)
    let path = cleanPath(location.pathname)
    const shop = path === '/shop' || path.startsWith('/shop/')
    if (shop) {
      const list = new URLSearchParams()
      LISTS.forEach((k) => { const v = q.get(k); if (v) list.set(k, k === 'series' ? v.slice(0, 30) : '1') })
      if (list.toString()) path += '?' + list
    }
    const used = shop ? FILTERS.filter((k) => q.get(k)).map((k) => k + ':' + (k === 'in_stock' ? 'yes' : q.get(k).slice(0, 30))) : []
    const before = filters.split('|')
    filters = used.join('|')
    if (!page || page.path !== path) {
      tick()
      progress()
      page = { id: hex(6), path, time: 0, depth: 0, sent: 0, sentDepth: 0, hidden: document.visibilityState !== 'visible' }
      scrolled = true
      lastTouch = Date.now()
      push({ k: 'view', i: page.id, p: path })
      later(2000)
    }
    used.filter((f) => !before.includes(f)).forEach((f) => { push({ k: 'filter', q: f }); later(2000) })
  } catch { stop() }
}

/** Shopping events on their way to the other analytics tools. Orders are counted by the server, not from here. */
export function visitEvent(event, params = {}) {
  if (stopped || !EVENTS.includes(event)) return
  try {
    if (event === 'search') push({ k: event, q: String(params.search_term || '').slice(0, 80) })
    else if (event === 'view_item' || event === 'add_to_cart') {
      const it = (params.items || [])[0]
      if (it) push({ k: event, id: Number(it.item_id) || 0, n: it.quantity || 1, val: params.value || 0 })
    } else push({ k: event, val: params.value || 0 })
    later(1500)
  } catch { /* counting must never break shopping */ }
}
