import { getLang } from '../i18n'

const inr0 = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 })
const inr2 = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

/** ₹ with Indian digit grouping: 129900 -> ₹1,29,900 */
export function money(n) {
  const v = Number(n) || 0
  const s = Math.abs(v % 1) > 0.004 ? inr2.format(Math.abs(v)) : inr0.format(Math.abs(v))
  return (v < 0 ? '-' : '') + '₹' + s
}

export function formatDate(s, withTime = false) {
  if (!s) return ''
  const d = new Date(String(s).replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return String(s)
  const opts = { day: 'numeric', month: 'short', year: 'numeric' }
  if (withTime) Object.assign(opts, { hour: 'numeric', minute: '2-digit' })
  // Hindi month names, but digits stay Latin
  return d.toLocaleString(getLang() === 'hi' ? 'hi-IN-u-nu-latn' : 'en-IN', opts)
}

export const isEmail = (s) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(s || '').trim())
export const isPhone = (s) => /^[6-9]\d{9}$/.test(String(s || '').replace(/\D/g, '').slice(-10)) && String(s || '').replace(/\D/g, '').length >= 10
export const isPincode = (s) => /^[1-9]\d{5}$/.test(String(s || '').trim())
export const digits = (s) => String(s || '').replace(/\D/g, '')

/** True unless the setting is explicitly switched off ('0' / false). Missing = enabled. */
export function flagOn(settings, key) {
  const v = settings ? settings[key] : undefined
  if (v === undefined || v === null || v === '') return true
  return !(v === '0' || v === 0 || v === false || v === 'false' || v === 'off')
}
/** True only when explicitly switched on. */
export function isOn(v) {
  return v === '1' || v === 1 || v === true || v === 'true' || v === 'on'
}
export const clean = (v) => (v === null || v === undefined || v === 'null' ? '' : String(v).trim())

/** Split a headline so the tail can take the gradient: "Move. Ignite. Become." -> ["Move. Ignite.", "Become."] */
export function splitTitle(title, tailWords = 1) {
  const words = clean(title).split(/\s+/).filter(Boolean)
  if (words.length <= 1) return ['', words.join(' ')]
  const n = Math.min(tailWords, words.length - 1)
  return [words.slice(0, -n).join(' '), words.slice(-n).join(' ')]
}

export function whatsappLink(number, text = '') {
  let d = digits(number)
  if (!d) return ''
  if (d.length === 10) d = '91' + d
  return 'https://wa.me/' + d + (text ? '?text=' + encodeURIComponent(text) : '')
}

export const INDIAN_STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal']

export const STATUS_LABEL = { placed: 'Order placed', confirmed: 'Confirmed', packed: 'Packed', shipped: 'Shipped', delivered: 'Delivered', cancelled: 'Cancelled', returned: 'Returned' }
export const PAYMENT_LABEL = { pending: 'Payment pending', paid: 'Paid', failed: 'Payment failed', refunded: 'Refunded', cod: 'Cash on delivery' }
