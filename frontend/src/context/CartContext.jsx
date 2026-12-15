import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { api } from '../lib/api'
import { isEmail, isPhone, digits } from '../lib/format'
import { t } from '../i18n'
import { addToCart } from '../lib/analytics'

const KEY = 'si_cart_v1'
const CartContext = createContext(null)
export const useCart = () => useContext(CartContext)

const lineKey = (l) => `${l.product_id}:${l.variant_id || 0}`

function load() {
  try {
    const v = JSON.parse(localStorage.getItem(KEY) || '{}')
    return { lines: Array.isArray(v.lines) ? v.lines : [], coupon: v.coupon || '', token: v.token || '' }
  } catch {
    return { lines: [], coupon: '', token: '' }
  }
}

export function CartProvider({ children }) {
  const initial = useRef(load()).current
  const [lines, setLines] = useState(initial.lines)
  const [coupon, setCoupon] = useState(initial.coupon)
  const [quote, setQuote] = useState(null)
  const [quoting, setQuoting] = useState(false)
  const [open, setOpen] = useState(false)
  const [notices, setNotices] = useState([])
  const tokenRef = useRef(initial.token)
  const contactRef = useRef({})
  const quoteSeq = useRef(0)

  // Persist
  useEffect(() => {
    try { localStorage.setItem(KEY, JSON.stringify({ lines, coupon, token: tokenRef.current })) } catch { /* ignore */ }
  }, [lines, coupon])

  const payloadItems = useCallback((ls) => ls.map((l) => ({ product_id: l.product_id, variant_id: l.variant_id || null, qty: l.qty })), [])

  // Live server quote (authoritative prices, stock and totals)
  const requote = useCallback(async (ls, code, extra = {}) => {
    const id = ++quoteSeq.current
    if (!ls.length) { setQuote(null); setNotices([]); return null }
    setQuoting(true)
    try {
      const q = await api.post('/cart/quote', { items: payloadItems(ls), coupon: code || null, payment_method: extra.payment_method || 'online', pincode: extra.pincode || null })
      if (id !== quoteSeq.current) return q
      setQuote(q)
      setNotices(q.errors || [])
      // Reconcile snapshots with the server (removed / adjusted lines, fresh prices)
      const byKey = new Map((q.items || []).map((it) => [lineKey(it), it]))
      let changed = false
      const next = []
      ls.forEach((l) => {
        const it = byKey.get(lineKey(l))
        if (!it) { changed = true; return }
        if (it.qty !== l.qty || it.price !== l.price || it.name !== l.name) changed = true
        next.push({ ...l, qty: it.qty, price: it.price, mrp: it.mrp, name: it.name, slug: it.slug, image: it.image || l.image, size: it.size, color: it.color })
      })
      if (changed) setLines(next)
      if (code && !q.coupon) setCoupon('')
      return q
    } catch {
      return null
    } finally {
      if (id === quoteSeq.current) setQuoting(false)
    }
  }, [payloadItems])

  const sig = useMemo(() => lines.map((l) => `${lineKey(l)}x${l.qty}`).join('|') + '#' + coupon, [lines, coupon])
  useEffect(() => {
    const t = setTimeout(() => requote(lines, coupon), 180)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [sig])

  // Abandoned-cart sync (fire and forget)
  const sync = useCallback((contact) => {
    if (contact) contactRef.current = { ...contactRef.current, ...contact }
    const c = contactRef.current
    const body = { items: payloadItems(lines) }
    if (isEmail(c.email)) body.email = c.email.trim()
    if (isPhone(c.phone)) body.phone = digits(c.phone).slice(-10)
    if (c.name && c.name.trim().length > 1) body.name = c.name.trim()
    if (tokenRef.current) body.token = tokenRef.current
    api.post('/cart/sync', body).then((r) => {
      if (r && r.token) {
        tokenRef.current = r.token
        try { localStorage.setItem(KEY, JSON.stringify({ lines, coupon, token: r.token })) } catch { /* ignore */ }
      }
    }).catch(() => {})
  }, [lines, coupon, payloadItems])

  const firstSync = useRef(true)
  useEffect(() => {
    if (firstSync.current) { firstSync.current = false; return }
    const t = setTimeout(() => sync(), 2000)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [sig])

  const add = useCallback((product, variant, qty = 1) => {
    const line = {
      product_id: product.id,
      variant_id: variant ? variant.id : null,
      qty,
      name: product.name,
      slug: product.slug,
      image: product.image || (product.images && product.images[0] && product.images[0].url) || null,
      price: variant ? variant.price : product.price,
      mrp: product.mrp,
      size: variant ? variant.size : null,
      color: variant ? variant.color : null,
    }
    addToCart({ ...line, category: product.category, sku: variant && variant.sku ? variant.sku : product.sku })
    setLines((ls) => {
      const k = lineKey(line)
      const found = ls.find((l) => lineKey(l) === k)
      if (found) return ls.map((l) => (lineKey(l) === k ? { ...l, qty: Math.min(10, l.qty + qty) } : l))
      return [...ls, line]
    })
  }, [])

  const setQty = useCallback((line, qty) => {
    const k = lineKey(line)
    setLines((ls) => (qty <= 0 ? ls.filter((l) => lineKey(l) !== k) : ls.map((l) => (lineKey(l) === k ? { ...l, qty: Math.min(10, qty) } : l))))
  }, [])
  const remove = useCallback((line) => setQty(line, 0), [setQty])
  const clear = useCallback(() => { setLines([]); setCoupon(''); setQuote(null); tokenRef.current = '' }, [])

  /** Validate a coupon against the server before keeping it. Resolves { ok, message }. */
  const applyCoupon = useCallback(async (code) => {
    const c = String(code || '').trim().toUpperCase()
    if (!c) return { ok: false, message: t('Enter a coupon code.') }
    if (!lines.length) return { ok: false, message: t('Add something to your bag first.') }
    try {
      const q = await api.post('/cart/quote', { items: payloadItems(lines), coupon: c, payment_method: 'online' })
      if (q.coupon) { setCoupon(q.coupon.code); return { ok: true, message: `${q.coupon.code} applied — ${q.coupon.label}.` } }
      return { ok: false, message: (q.errors && q.errors.find((e) => /coupon|use /i.test(e))) || (q.errors && q.errors[0]) || t('That code is not valid.') }
    } catch (e) {
      return { ok: false, message: e.message }
    }
  }, [lines, payloadItems])
  const removeCoupon = useCallback(() => setCoupon(''), [])

  /** Replace the cart from an abandoned-cart recovery link. */
  const restore = useCallback(async (token) => {
    const r = await api.get('/cart/restore?token=' + encodeURIComponent(token))
    const items = (r && r.items) || []
    if (!items.length) return false
    const q = await api.post('/cart/quote', { items, coupon: (r && r.coupon) || null, payment_method: 'online' })
    const next = (q.items || []).map((it) => ({ product_id: it.product_id, variant_id: it.variant_id, qty: it.qty, name: it.name, slug: it.slug, image: it.image, price: it.price, mrp: it.mrp, size: it.size, color: it.color }))
    if (!next.length) return false
    tokenRef.current = token
    setLines(next)
    setCoupon(q.coupon ? q.coupon.code : '')
    return true
  }, [])

  const count = useMemo(() => lines.reduce((n, l) => n + l.qty, 0), [lines])
  const localSubtotal = useMemo(() => lines.reduce((n, l) => n + l.qty * (Number(l.price) || 0), 0), [lines])

  const value = useMemo(() => ({
    lines, coupon, quote, quoting, notices, count, localSubtotal,
    open, openCart: () => setOpen(true), closeCart: () => setOpen(false),
    add, setQty, remove, clear, applyCoupon, removeCoupon, requote, sync, restore,
    items: payloadItems(lines),
    getToken: () => tokenRef.current,
  }), [lines, coupon, quote, quoting, notices, count, localSubtotal, open, add, setQty, remove, clear, applyCoupon, removeCoupon, requote, sync, restore, payloadItems])

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>
}
