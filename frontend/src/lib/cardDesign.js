// Product card / grid / add-to-bag design, driven by `settings.card` from the admin.
// Values become CSS variables and data attributes on <html>; ProductCard and .pgrid read them.
export const CARD_DEFAULTS = {
  columns_desktop: 4, columns_tablet: 3, columns_mobile: 2, gap: 16,
  style: 'classic', ratio: '4/5', radius: 12, hover: 'zoom', align: 'left',
  show: { rating: true, colors: true, category: true, discount_badge: true, wishlist: true, sku: false },
  font: 'Inter', name_size: 14, name_weight: 500, name_lines: 2, name_color: '#1c1c1e',
  price_size: 15, price_color: '#1c1c1e', mrp_color: '#7b7f89', discount_color: '#008945',
  badge_bg: '#ca2329', badge_color: '#ffffff',
  cart: { style: 'hover_bar', label: 'Add to bag', shape: 'pill', fill: 'solid', bg: '#ca2329', color: '#ffffff', size: 'md', full_width: true },
}
const FONTS = ['Inter', 'Poppins', 'Outfit', 'Manrope', 'DM Sans']
const pick = (v, list, d) => (list.includes(v) ? v : d)
const num = (v, min, max, d) => { const n = Number(v); return Number.isFinite(n) ? Math.min(max, Math.max(min, n)) : d }
const hex = (v) => (/^#[0-9a-f]{3,8}$/i.test(String(v || '').trim()) ? String(v).trim().toLowerCase() : '')

/** Relative luminance (0 dark … 1 light) of a #rgb / #rrggbb colour. */
export function luminance(h) {
  let c = h.slice(1)
  if (c.length === 3) c = c.split('').map((x) => x + x).join('')
  const [r, g, b] = [0, 2, 4].map((i) => { const v = parseInt(c.slice(i, i + 2), 16) / 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4 })
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

/** Merge the admin's values over the defaults, dropping anything out of range. */
export function normaliseCard(raw) {
  const r = raw && typeof raw === 'object' ? raw : {}
  const d = CARD_DEFAULTS
  const cart = r.cart && typeof r.cart === 'object' ? r.cart : {}
  const show = r.show && typeof r.show === 'object' ? r.show : {}
  return {
    columns_desktop: pick(Number(r.columns_desktop), [3, 4, 5], d.columns_desktop),
    columns_tablet: pick(Number(r.columns_tablet), [2, 3], d.columns_tablet),
    columns_mobile: pick(Number(r.columns_mobile), [1, 2], d.columns_mobile),
    gap: num(r.gap, 0, 40, d.gap),
    style: pick(r.style, ['classic', 'bordered', 'shadow', 'minimal', 'overlay'], d.style),
    ratio: pick(r.ratio, ['4/5', '3/4', '1/1'], d.ratio),
    radius: num(r.radius, 0, 32, d.radius),
    hover: pick(r.hover, ['zoom', 'swap', 'none'], d.hover),
    align: pick(r.align, ['left', 'center'], d.align),
    show: Object.fromEntries(Object.keys(d.show).map((k) => [k, show[k] === undefined ? d.show[k] : Boolean(show[k]) && show[k] !== '0'])),
    font: pick(r.font, FONTS, d.font),
    name_size: num(r.name_size, 11, 20, d.name_size), name_weight: num(r.name_weight, 300, 800, d.name_weight), name_lines: num(r.name_lines, 1, 3, d.name_lines),
    name_color: hex(r.name_color) || d.name_color, price_size: num(r.price_size, 12, 24, d.price_size), price_color: hex(r.price_color) || d.price_color,
    mrp_color: hex(r.mrp_color) || d.mrp_color, discount_color: hex(r.discount_color) || d.discount_color,
    badge_bg: hex(r.badge_bg) || d.badge_bg, badge_color: hex(r.badge_color) || d.badge_color,
    cart: {
      style: pick(cart.style, ['hover_bar', 'button', 'icon', 'none'], d.cart.style),
      label: String(cart.label || '').trim().slice(0, 30) || d.cart.label,
      shape: pick(cart.shape, ['pill', 'rounded', 'square'], d.cart.shape),
      fill: pick(cart.fill, ['solid', 'outline', 'soft'], d.cart.fill),
      bg: hex(cart.bg) || d.cart.bg, color: hex(cart.color) || d.cart.color,
      size: pick(cart.size, ['sm', 'md', 'lg'], d.cart.size),
      full_width: cart.full_width === undefined ? d.cart.full_width : Boolean(cart.full_width) && cart.full_width !== '0',
    },
  }
}

/** Write the design onto <html> as CSS variables and data attributes. */
export function applyCard(card) {
  const el = document.documentElement
  const d = CARD_DEFAULTS
  const set = (k, v) => { if (v === null || v === undefined || v === '') el.style.removeProperty(k); else el.style.setProperty(k, String(v)) }
  // A colour left at its default follows the theme tokens. A custom one is used as given,
  // except that a dark custom text colour falls back to the theme text colour in dark mode.
  const themed = (key, value, fallback) => {
    const custom = value !== fallback
    set(`--card-${key}-light`, custom ? value : null)
    set(`--card-${key}-dark`, custom && luminance(value) > 0.3 ? value : null)
  }
  set('--card-cols-d', card.columns_desktop); set('--card-cols-t', card.columns_tablet); set('--card-cols-m', card.columns_mobile)
  set('--card-gap', card.gap + 'px'); set('--card-radius', card.radius + 'px'); set('--card-ratio', card.ratio.replace('/', ' / '))
  set('--card-name-size', card.name_size / 16 + 'rem'); set('--card-name-weight', card.name_weight); set('--card-name-lines', card.name_lines)
  set('--card-price-size', card.price_size / 16 + 'rem')
  themed('name', card.name_color, d.name_color); themed('price', card.price_color, d.price_color)
  themed('mrp', card.mrp_color, d.mrp_color); themed('off', card.discount_color, d.discount_color)
  // badge and button colours default to the store accent (which the admin can also change)
  set('--card-badge-bg', card.badge_bg !== d.badge_bg ? card.badge_bg : null); set('--card-badge-color', card.badge_color)
  set('--card-cart-bg', card.cart.bg !== d.cart.bg ? card.cart.bg : null); set('--card-cart-color', card.cart.color)
  set('--card-cart-h', { sm: '2rem', md: '2.375rem', lg: '2.75rem' }[card.cart.size])
  set('--card-cart-radius', { pill: '999px', rounded: '10px', square: '2px' }[card.cart.shape])
  set('--card-font', card.font !== 'Inter' ? `"${card.font}", var(--font-sans)` : null)
  el.dataset.cardStyle = card.style; el.dataset.cardHover = card.hover; el.dataset.cardAlign = card.align
  el.dataset.cartStyle = card.cart.style; el.dataset.cartShape = card.cart.shape; el.dataset.cartFill = card.cart.fill; el.dataset.cartSize = card.cart.size
  // other fonts are loaded on demand, for product cards only
  if (card.font !== 'Inter' && !document.getElementById('card-font')) {
    const link = document.createElement('link')
    link.id = 'card-font'; link.rel = 'stylesheet'
    link.href = `https://fonts.googleapis.com/css2?family=${encodeURIComponent(card.font).replace(/%20/g, '+')}:wght@400;500;600;700&display=swap`
    document.head.appendChild(link)
  }
}
