/**
 * Shopping events for analytics. Each event goes to the data layer (Google Tag Manager reads it) and,
 * when those scripts are on the page, straight to Google Analytics, the Meta Pixel and Microsoft Clarity.
 * Nothing here loads a script: Admin → SEO → Tracking decides which ones are on, and the cookie choice is respected there.
 */
import { visitEvent } from './traffic'

const CURRENCY = 'INR'
const META = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase', search: 'Search', sign_up: 'CompleteRegistration' }

/** One product or bag line in the shape Google Analytics expects. */
export function item(p, extra = {}) {
  const variant = [p.color, p.size].filter(Boolean).join(' / ')
  return {
    item_id: String(p.product_id || p.id || ''),   // the product, the same in every event; size and colour go in item_variant
    item_name: p.name || '',
    price: Number(p.price) || 0,
    quantity: Number(p.qty || p.quantity || 1),
    ...(p.category ? { item_category: p.category } : {}),
    ...(variant ? { item_variant: variant } : {}),
    item_brand: 'SHE IGNITES',
    ...extra,
  }
}

const sum = (items) => Math.round(items.reduce((s, i) => s + i.price * i.quantity, 0) * 100) / 100

export function track(event, params = {}) {
  visitEvent(event, params)
  try {
    const w = window
    w.dataLayer = w.dataLayer || []
    if (params.items) {
      w.dataLayer.push({ ecommerce: null })   // clear the previous event's products
      w.dataLayer.push({ event, ecommerce: params })
    } else {
      w.dataLayer.push({ event, ...params })
    }
    if (typeof w.gtag === 'function') w.gtag('event', event, params)
    if (typeof w.fbq === 'function' && META[event]) {
      w.fbq('track', META[event], params.items
        ? { value: params.value, currency: params.currency, content_type: 'product', content_ids: params.items.map((i) => i.item_id), num_items: params.items.reduce((n, i) => n + i.quantity, 0) }
        : params.search_term ? { search_string: params.search_term } : {})
    }
    if (typeof w.clarity === 'function') w.clarity('event', event)
  } catch { /* analytics must never break shopping */ }
}

export const viewItem = (product, price) => { const it = item({ ...product, price: price ?? product.price }); track('view_item', { currency: CURRENCY, value: it.price, items: [it] }) }
export const addToCart = (line) => { const it = item(line); track('add_to_cart', { currency: CURRENCY, value: Math.round(it.price * it.quantity * 100) / 100, items: [it] }) }
export const beginCheckout = (lines, coupon) => { const items = lines.map((l) => item(l)); if (items.length) track('begin_checkout', { currency: CURRENCY, value: sum(items), ...(coupon ? { coupon } : {}), items }) }

/** Sent once per order from the browser that placed it. */
export function purchase(order) {
  try {
    const key = 'si_purchase_' + order.order_no
    if (localStorage.getItem(key)) return
    localStorage.setItem(key, '1')
  } catch { /* private mode: send anyway */ }
  const items = (order.items || []).map((i) => item(i))
  track('purchase', {
    transaction_id: order.order_no, currency: CURRENCY, value: Number(order.total) || 0, tax: Number(order.tax) || 0,
    shipping: (Number(order.shipping_fee) || 0) + (Number(order.cod_fee) || 0) + (Number(order.express_fee) || 0) + (Number(order.handling_fee) || 0), ...(order.coupon_code ? { coupon: order.coupon_code } : {}),
    payment_type: order.payment_method === 'cod' ? 'cod' : (order.payment_gateway || 'online'), items,
  })
}
