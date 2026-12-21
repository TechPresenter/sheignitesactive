export const DZ = window.DZ || {}

/** Every request goes to admin/builder.php itself. Errors come back as { ok:false, error }. */
export async function call(action, data = {}) {
  try {
    const r = await fetch('builder.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ _csrf: DZ.csrf, action, ...data }) })
    return await r.json()
  } catch {
    return { ok: false, error: 'No connection to the server. Check your internet and try again.' }
  }
}

export async function upload(file) {
  if (DZ.uploadMax && file.size > DZ.uploadMax) return { ok: false, error: `“${file.name}” is too large. The limit is ${DZ.uploadMaxText} per picture.` }
  const body = new FormData()
  body.append('_csrf', DZ.csrf)
  body.append('action', 'upload')
  body.append('file', file)
  try { return await (await fetch('builder.php', { method: 'POST', credentials: 'same-origin', body })).json() } catch { return { ok: false, error: 'The picture could not be uploaded. Try again.' } }
}

export const mediaUrl = (path, w = 600) => (!path ? '' : /^https?:/.test(path) ? path : /\.svg$/i.test(path) ? DZ.uploads + path : DZ.base + '/media/' + w + '/' + path)
export const newId = () => Math.random().toString(36).slice(2, 12).padEnd(10, '0')
export const clone = (x) => JSON.parse(JSON.stringify(x))
export const same = (a, b) => JSON.stringify(a) === JSON.stringify(b)
export const typeOf = (key) => DZ.types[key] || { label: key, fields: [] }
export const docOf = (key) => DZ.docs[key]

/** A new section with the built-in values of its type. */
export function makeSection(type, content = {}, look = {}) {
  return { id: newId(), type, hidden: false, content: { ...defaults(typeOf(type).fields), ...content }, look, show: {}, motion: {} }
}
export function defaults(fields) {
  const out = {}
  ;(fields || []).forEach((f) => { if (f.t !== 'note') out[f.k] = f.t === 'items' ? (f.d || []).map((row) => ({ ...defaults(f.f), ...row })) : f.d })
  return out
}

const TEXT_KEYS = ['title', 'text', 'big', 'subject', 'head', 'intro', 'label', 'eyebrow', 'word', 'copy', 'sub', 'form_title', 'button']
/** Short line under a section's name in the list. */
export function summary(s) {
  const c = s.content || {}
  const words = new Set(typeOf(s.type).fields.filter((f) => f.t === 'text' || f.t === 'area').map((f) => f.k))
  for (const k of TEXT_KEYS) if (words.has(k) && typeof c[k] === 'string' && c[k].trim()) return c[k].trim().replace(/\*\*/g, '')
  for (const v of Object.values(c)) {
    if (!Array.isArray(v) || !v.length || typeof v[0] !== 'object') continue
    const names = v.map((row) => row.title || row.label || row.text || row.value || '').filter(Boolean)
    if (names.length) return names.slice(0, 4).join(' · ')
  }
  return typeOf(s.type).desc || ''
}

export function move(list, from, to) {
  const out = list.slice()
  const [x] = out.splice(from, 1)
  out.splice(to, 0, x)
  return out
}

/** Ready-made starting points, shown in the library next to the plain section. */
export const READY = {
  popup: [
    ['Welcome offer', 'Email sign-up that unlocks a code', { title: 'Get 10% off your first order', eyebrow: 'Welcome', code: 'IGNITE10', code_after: true, layout: 'left' }, {}],
    ['Leaving offer', 'Opens when a visitor wants to leave', { title: 'Wait! Take 10% with you', eyebrow: 'Before you go', text: 'Use this code at checkout.', email: false, code: 'IGNITE10', layout: 'none', width: 460, trigger: 'exit', buttons: [{ label: 'Keep shopping', link: '/shop', style: 'solid' }] }, {}],
    ['New drop', 'Full picture with a button', { title: 'The new drop is here', eyebrow: 'New arrivals', text: 'Fresh colours, same squat-proof fit.', email: false, layout: 'behind', buttons: [{ label: 'Shop new arrivals', link: '/shop?new=1', style: 'solid' }] }, {}],
    ['Corner note', 'Small box at the bottom right', { title: 'Free shipping above ₹1,999', text: 'On every prepaid order in India.', eyebrow: '', email: false, layout: 'none', place: 'right', width: 340, delay: 5, dismiss: '', buttons: [{ label: 'Shop now', link: '/shop', style: 'solid' }] }, {}],
  ],
  offer_bar: [
    ['Code bar', 'Text with a coupon code', { text: 'Extra 10% off your first order', code: 'IGNITE10', place: 'top' }, {}],
    ['Sale with a clock', 'Counts down to the end of the sale', { text: 'Sale ends soon', button: 'Shop the sale', link: '/shop?sale=1', place: 'top' }, { bg: 'gradient', bg1: '#ca2329', bg2: '#ff7a45', angle: 90 }],
  ],
}

/** One-click looks for a section. */
export const LOOKS = [
  ['Standard', {}],
  ['Snow', { bg: 'color', bg1: '#ffffff' }],
  ['Sand', { bg: 'color', bg1: '#f6efe6', card: '#ffffff' }],
  ['Blush', { bg: 'gradient', bg1: '#fde9ec', bg2: '#fff3ea', angle: 110, card: '#ffffff' }],
  ['Night', { bg: 'color', bg1: '#141416', card: '#232327' }],
  ['Navy', { bg: 'gradient', bg1: '#182643', bg2: '#2d4370', angle: 135, card: '#22335a' }],
  ['Fire', { bg: 'gradient', bg1: '#ca2329', bg2: '#ff7a45', angle: 120, btn: '#141416', btn_text: '#ffffff' }],
  ['Sage', { bg: 'color', bg1: '#e3ebe2', card: '#ffffff' }],
]

/** Colour and font sets for the whole store. */
export const THEMES = [
  ['Ignite', { accent: '#ca2329', accent2: '#a81f21', outer: '', surface: '', heading: '', text: '', btn: '', btn_text: '', font_h: '', font_b: '' }],
  ['Midnight', { accent: '#182643', accent2: '#0f1a30', outer: '#eef1f6', surface: '', heading: '#182643', text: '', btn: '', btn_text: '', font_h: 'Montserrat', font_b: 'Inter' }],
  ['Rose', { accent: '#c2456b', accent2: '#9f3355', outer: '#fbf1f3', surface: '', heading: '', text: '', btn: '', btn_text: '', font_h: 'Playfair Display', font_b: 'DM Sans' }],
  ['Forest', { accent: '#2f6b4f', accent2: '#22523b', outer: '#f0f4f1', surface: '', heading: '', text: '', btn: '', btn_text: '', font_h: 'Jost', font_b: 'Work Sans' }],
  ['Mono', { accent: '#141416', accent2: '#000000', outer: '#f2f2f2', surface: '', heading: '', text: '', btn: '', btn_text: '', font_h: 'Archivo', font_b: 'Inter' }],
  ['Sport', { accent: '#e2471d', accent2: '#b93611', outer: '', surface: '', heading: '', text: '', btn: '', btn_text: '', font_h: 'Oswald', font_b: 'Barlow Condensed' }],
]
