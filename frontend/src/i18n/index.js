// Small i18n layer: flat dictionaries keyed by the English phrase, {name}-style interpolation,
// English fallback. `t()` reads the current language from this module; the app tree is re-keyed
// on a language change (see LanguageProvider), so every string and API call refreshes in place.
import en from './en'

export const LANGS = ['en', 'hi']
const DICTS = { en } // Hindi is fetched on demand: see loadLang()
const HTML_LANG = { en: 'en-IN', hi: 'hi-IN' }
const KEY = 'si_lang'

function readInitial() {
  // the designer's preview chooses its own language without changing the visitor's choice
  const own = typeof window !== 'undefined' && window.parent !== window ? new URLSearchParams(window.location.search) : null
  if (own && own.has('si_edit') && LANGS.includes(own.get('lang'))) return own.get('lang')
  try {
    const saved = localStorage.getItem(KEY)
    if (LANGS.includes(saved)) return saved
  } catch { /* storage blocked */ }
  const m = typeof document !== 'undefined' ? /(?:^|;\s*)si_lang=(en|hi)(?:;|$)/.exec(document.cookie) : null
  return m ? m[1] : 'en'
}

let current = readInitial()
if (typeof document !== 'undefined') document.documentElement.lang = HTML_LANG[current]

export const getLang = () => current

/** Fetch a dictionary before switching to it (English is built in). Never rejects. */
export async function loadLang(lang) {
  if (lang === 'hi' && !DICTS.hi) { try { DICTS.hi = (await import('./hi')).default } catch { /* offline: English shows until it loads */ } }
}

/** Persist and apply a language (localStorage + cookie for the server + <html lang>). */
export function applyLang(lang) {
  current = LANGS.includes(lang) ? lang : 'en'
  try { localStorage.setItem(KEY, current) } catch { /* storage blocked */ }
  const secure = window.location.protocol === 'https:' ? '; Secure' : ''
  document.cookie = `${KEY}=${current}; Max-Age=${60 * 60 * 24 * 365}; Path=${import.meta.env.BASE_URL}; SameSite=Lax${secure}`
  document.documentElement.lang = HTML_LANG[current]
  return current
}

/** Translate a phrase. Missing Hindi falls back to English; `{name}` placeholders are filled from `vars`. */
export function t(key, vars) {
  if (key === null || key === undefined) return ''
  const k = String(key)
  let s = DICTS[current] && DICTS[current][k]
  if (s === undefined) s = en[k] !== undefined ? en[k] : k
  if (vars) s = s.replace(/\{(\w+)\}/g, (m, name) => (vars[name] !== undefined && vars[name] !== null ? String(vars[name]) : ''))
  return s
}
