// Turns the designer's Look settings into CSS. Everything sits in the first cascade layer with !important,
// which beats utilities, inline styles and even "!important" utilities without touching the components.
import { luminance } from '../lib/cardDesign'
import { media } from './lib'

const hex = (c) => (/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(String(c || '')) ? c : '')
const n = (x) => (typeof x === 'number' && Number.isFinite(x) ? x : null)
const font = (f) => (/^[A-Za-z0-9 ]{2,40}$/.test(String(f || '')) ? `"${f}", "Noto Sans Devanagari", sans-serif` : '')
const HEADS = ':is(h1, h2, h3, .st-display, .st-accent, .bx-h)'
const FILLED = ':is(a, button):is(.bg-brand, .bx-btn, .bg-sale-btn)'
const ANY_BTN = ':is(a, button):is(.inline-flex, .bx-btn, [class*=" px-"].rounded-full)'
const dark = (c) => luminance(c.slice(0, c.length === 9 ? 7 : undefined)) < 0.4

/** Colour the text will stand on, when the designer knows it. */
function ground(l) {
  if (l.bg === 'color' || l.bg === 'gradient') return hex(l.bg1) || hex(l.bg2)
  if (l.bg === 'image') return (n(l.shade_o) ?? 45) >= 25 ? hex(l.shade) || '#111111' : '#333333'
  return hex(l.surface)
}

function background(l) {
  if (l.bg === 'color' && hex(l.bg1)) return l.bg1
  if (l.bg === 'gradient' && (hex(l.bg1) || hex(l.bg2))) return `linear-gradient(${n(l.angle) ?? 135}deg, ${hex(l.bg1) || hex(l.bg2)}, ${hex(l.bg2) || hex(l.bg1)})`
  if (l.bg === 'image' && l.bg_image) {
    const o = n(l.shade_o) ?? 45
    const veil = `color-mix(in srgb, ${hex(l.shade) || '#000000'} ${o}%, transparent)`
    return `linear-gradient(${veil}, ${veil}), url("${encodeURI(media(l.bg_image, 2000))}") center / cover no-repeat`
  }
  return ''
}

/**
 * Colours, fonts and spacing for everything under `sel`.
 * `sel` must be specific enough to win over the wider scopes: site < page < section.
 */
function rules(sel, l, phone) {
  const out = []
  const put = (s, decl) => { const d = decl.filter(Boolean).map((x) => x + ' !important').join(';'); if (d) out.push(`${s}{${d}}`) }
  const bg = background(l)
  const under = ground(l)
  // a chosen background without a text colour still has to stay readable
  const text = hex(l.text) || (under ? (dark(under) ? '#ffffff' : '#1c1c1e') : '')
  const heading = hex(l.heading) || (under || hex(l.text) ? text : '')
  // a text colour on the standard background gives way in dark mode when it would vanish there
  const only = !under && text && luminance(text) < 0.3 ? ':where(html:not([data-theme="dark"])) ' : ''
  const onlyH = !under && heading && luminance(heading) < 0.3 ? ':where(html:not([data-theme="dark"])) ' : ''
  if (bg) { put(sel, ['background:' + bg, `--bx-base:${l.bg === 'color' ? bg : 'transparent'}`]); put(`${sel} > *, ${sel} .bx-bg`, ['background:transparent']) }
  if (text) {
    put(only + sel, [`color:${text}`, `--color-ink:${text}`, `--color-ink-soft:color-mix(in srgb, ${text} 84%, transparent)`, `--color-muted:color-mix(in srgb, ${text} 64%, transparent)`, under && `--color-line:color-mix(in srgb, ${text} 18%, transparent)`])
    put(`${only}${sel} :is(p, li, dt, dd, address, [class*="text-white"]):not(h1, h2, h3, .st-display, .st-accent, .bx-h, .on-light *, .bx-keep, .bx-keep *, .bg-brand, .bg-brand *, ${FILLED}, ${FILLED} *)`, [`color:${text}`])
    if (under && !dark(under)) put(`${sel} [class*="border-white"]:not(.bx-keep, .bx-keep *)`, [`border-color:color-mix(in srgb, ${text} 35%, transparent)`])
  }
  const card = hex(l.card)
  if (card) {
    const on = dark(card) ? '#ffffff' : '#1c1c1e'
    put(sel, [`--color-surface:${card}`, `--color-tile:${card}`, `--color-soft:${card}`])
    put(`${sel} :is(.bg-surface, .bg-tile, .bx-card):not(${hex(l.text) ? '*' : '.x'})`, [`background-color:${card}`, `--color-ink:${on}`, `--color-ink-soft:color-mix(in srgb, ${on} 84%, transparent)`, `--color-muted:color-mix(in srgb, ${on} 64%, transparent)`, `color:${on}`])
    if (!hex(l.text)) put(`${sel} :is(.bg-surface, .bg-tile, .bx-card) :is(p, li, h2, h3)`, ['color:var(--color-ink)'])
    put(`${sel} .bx-card`, [`background:${card}`])
    put(`${sel} .bx-card.bx-keep, ${sel} .bx-card.bx-keep :is(p, h3, a)`, [`color:${on}`])
  } else if (under) put(sel, ['--color-surface', '--color-tile', '--color-soft'].map((k) => `${k}:color-mix(in srgb, ${text} 9%, ${under})`))
  if (heading) put(`${onlyH}${sel} ${HEADS}:not(.on-light *, .bx-keep, .bx-keep *)`, [`color:${heading}`])
  const accent = hex(l.accent)
  if (accent) put(sel, [`--color-brand:${accent}`, `--color-brand-dark:${hex(l.accent2) || `color-mix(in srgb, ${accent} 82%, #000)`}`, `--brand-text:${accent}`, `--color-brand-tint:color-mix(in srgb, ${accent} 12%, transparent)`])
  if (hex(l.btn)) put(`${sel} ${FILLED}`, [`background-color:${l.btn}`, `border-color:${l.btn}`])
  if (hex(l.btn_text)) put(`${sel} ${FILLED}, ${sel} ${FILLED} *`, [`color:${l.btn_text}`])
  if (n(l.btn_r) !== null) put(`${sel} ${ANY_BTN}`, [`border-radius:${l.btn_r}px`])
  const fb = font(l.font_b)
  const fh = font(l.font_h)
  if (fb) put(sel, [`--font-sans:${fb}`, `font-family:${fb}`])
  if (fh) { put(sel, [`--font-display:${fh}`]); put(`${sel} ${HEADS}`, [`font-family:${fh}`]) }
  put(`${sel} ${HEADS}`, [l.h_weight && `font-weight:${l.h_weight}`, l.h_case && `text-transform:${l.h_case}`, l.h_style && `font-style:${l.h_style}`, n(l.h_space) !== null && `letter-spacing:${l.h_space / 100}em`])
  if (n(l.h_size) !== null) put(`${sel} :is(h1, h2, .bx-h)`, [`font-size:${l.h_size}px`])
  if (n(l.t_size) !== null) put(`${sel} p:not(.st-display, .st-accent, p *)`, [`zoom:${l.t_size / 100}`])
  if (l.align) {
    put(`${sel}, ${sel} :is(p, h1, h2, h3, li, .text-center, .text-left, .text-right)`, [`text-align:${l.align}`])
    put(`${sel} .bx-row`, [`justify-content:${{ left: 'flex-start', center: 'center', right: 'flex-end' }[l.align]}`])
  }
  const small = []
  const putM = (s, d) => small.push(`${s}{${d} !important}`)
  if (phone) {
    const hm = n(l.h_size_m) ?? (n(l.h_size) !== null && l.h_size > 34 ? Math.max(28, Math.round(l.h_size * 0.64)) : null)
    if (hm !== null) putM(`${sel} :is(h1, h2, .bx-h)`, `font-size:${hm}px`)
  }
  return { out, small, putM, put }
}

const wrap = (out, small, extra = '') => (out.length || small.length || extra ? `@layer bx{${out.join('')}${small.length ? `@media (max-width:767px){${small.join('')}}` : ''}${extra}}` : '')
const WIDTH = { wide: '80rem', medium: '64rem', narrow: '48rem' }
const SHADOW = { soft: '0 10px 30px -14px rgb(0 0 0 / .28)', strong: '0 26px 60px -20px rgb(0 0 0 / .45)' }

export function sectionCss(id, look, show) {
  const l = look || {}
  const sel = `[data-b="${id}"][data-b]`
  const { out, small, putM, put } = rules(sel, l, true)
  if (n(l.pt) !== null) put(`${sel} > :first-child`, [`padding-top:${l.pt}px`])
  if (n(l.pb) !== null) put(`${sel} > :last-child`, [`padding-bottom:${l.pb}px`])
  const pm = (v, side) => { const x = n(l[v + '_m']) ?? (n(l[v]) !== null && l[v] > 48 ? Math.round(l[v] * 0.6) : null); if (x !== null) putM(`${sel} > :${side}-child`, `padding-${side === 'first' ? 'top' : 'bottom'}:${x}px`) }
  pm('pt', 'first'); pm('pb', 'last')
  put(sel, [n(l.mt) !== null && `margin-top:${l.mt}px`, n(l.mb) !== null && `margin-bottom:${l.mb}px`, WIDTH[l.width] && `max-width:${WIDTH[l.width]}`, WIDTH[l.width] && 'margin-inline:auto', n(l.radius) && `border-radius:${l.radius}px`, n(l.radius) && 'overflow:clip', n(l.border) && `border:${l.border}px solid ${hex(l.border_c) || 'var(--color-line)'}`, SHADOW[l.shadow] && `box-shadow:${SHADOW[l.shadow]}`])
  const s = show || {}
  const hide = [s.phone === false && '(max-width:767px)', s.tablet === false && '(min-width:768px) and (max-width:1023px)', s.desktop === false && '(min-width:1024px)'].filter(Boolean)
  return wrap(out, small, hide.map((m) => `@media ${m}{${sel}{display:none !important}}`).join(''))
}

export function pageCss(settings, sel = 'main[id]') {
  const l = settings || {}
  const { out, small } = rules(sel, { ...l, bg: l.bg ? 'color' : '', bg1: l.bg }, false)
  return wrap(out, small)
}

/** Discount badge on product pictures, everywhere. */
export function badgeCss(c) {
  if (!c) return ''
  const d = [hex(c.bg) && `background:${c.bg}`, hex(c.text) && `color:${c.text}`, n(c.size) && `font-size:${c.size}px`,
    ...({ square: ['border-radius:0'], pill: ['border-radius:999px'], ribbon: ['border-radius:0', 'padding:.2rem .95rem .2rem .55rem', 'clip-path:polygon(0 0,100% 0,calc(100% - .5rem) 50%,100% 100%,0 100%)'], circle: ['border-radius:999px', 'min-width:3.1rem', 'aspect-ratio:1', 'display:grid', 'place-items:center', 'padding:.2rem', 'line-height:1.1', 'text-align:center', 'white-space:normal', 'width:min-content'] }[c.shape] || [])].filter(Boolean)
  return d.length ? `@layer bx{.sale-tag{${d.map((x) => x + ' !important').join(';')}}}` : ''
}

export function siteCss(settings) {
  const l = settings || {}
  const own = {}
  ;['heading', 'text', 'btn', 'btn_text', 'font_h', 'font_b', 'btn_r', 'h_case'].forEach((k) => { own[k] = l[k] })
  const { out, small, put } = rules('body', own, false)
  const light = 'html:not([data-theme="dark"])'
  const accent = hex(l.accent)
  put('html', [accent && `--color-brand:${accent}`, hex(l.accent2) && `--color-brand-dark:${l.accent2}`, n(l.base) && l.base !== 100 && `font-size:${l.base}%`])
  put(light, [hex(l.outer) && `--color-page:${l.outer}`, hex(l.surface) && `--color-surface:${l.surface}`])
  if (n(l.radius) !== null) put('html', ['md', 'lg', 'xl', '2xl', '3xl'].map((k) => `--radius-${k}:${l.radius}px`))
  if (n(l.width) && l.width !== 1280) put('.canvas, .container-x', [`max-width:${l.width}px`])
  return wrap(out, small)
}
