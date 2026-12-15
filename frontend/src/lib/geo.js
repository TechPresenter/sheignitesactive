// Location helpers: browser geolocation, reverse lookup and PIN auto-fill. Every call can fail
// (permission, network); callers fall back to manual entry.
import { api } from './api'
import { INDIAN_STATES, isPincode } from './format'

/** Current position, or an Error whose `code` is unsupported | denied | timeout | unavailable. */
export function getPosition() {
  return new Promise((resolve, reject) => {
    const fail = (code) => { const e = new Error(code); e.code = code; reject(e) }
    if (typeof navigator === 'undefined' || !navigator.geolocation) { fail('unsupported'); return }
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude }),
      (err) => fail(err && err.code === 1 ? 'denied' : err && err.code === 3 ? 'timeout' : 'unavailable'),
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 },
    )
  })
}

/** The state exactly as it appears in the states list (so a <select> accepts it), or ''. */
export function matchState(name) {
  const n = String(name || '').trim().toLowerCase().replace(/\s+/g, ' ')
  if (!n) return ''
  return INDIAN_STATES.find((s) => s.toLowerCase() === n) || INDIAN_STATES.find((s) => s.toLowerCase().includes(n) || n.includes(s.toLowerCase())) || ''
}

/** Position → { address1, area, city, state, pincode, formatted }. Throws with a `code`. */
export async function locate() {
  const pos = await getPosition()
  let r
  try { r = await api.get(`/geo/reverse?lat=${pos.lat.toFixed(6)}&lng=${pos.lng.toFixed(6)}`) } catch { const e = new Error('lookup'); e.code = 'lookup'; throw e }
  if (!r || (!r.pincode && !r.city)) { const e = new Error('lookup'); e.code = 'lookup'; throw e }
  return { address1: String(r.address1 || ''), area: String(r.area || ''), city: String(r.city || ''), state: matchState(r.state), pincode: isPincode(r.pincode) ? String(r.pincode) : '', formatted: String(r.formatted || '') }
}

/** PIN → { city, state, areas } or null. Never throws. */
export async function pinLookup(pin) {
  if (!isPincode(pin)) return null
  try {
    const r = await api.get('/geo/pincode/' + pin)
    return r ? { city: String(r.city || ''), state: matchState(r.state), areas: Array.isArray(r.areas) ? r.areas.filter(Boolean) : [] } : null
  } catch { return null }
}
