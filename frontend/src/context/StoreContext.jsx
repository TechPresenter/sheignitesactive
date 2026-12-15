import { createContext, useContext, useEffect, useMemo, useState } from 'react'
import { api } from '../lib/api'
import { clean, flagOn, isOn, whatsappLink } from '../lib/format'
import { applyCard, normaliseCard } from '../lib/cardDesign'
import { t } from '../i18n'

const StoreContext = createContext(null)
export const useStore = () => useContext(StoreContext)

const FALLBACK = { store_name: 'SHE IGNITES ACTIVE & CO', store_tagline: 'Move. Ignite. Become.' }

/** Average rating across the products the home feed returns, weighted by their review counts. */
function storeRating(home) {
  if (!home) return null
  const seen = new Map()
  const add = (list) => (list || []).forEach((p) => { if (p && p.id && Number(p.review_count) > 0 && p.rating) seen.set(p.id, p) })
  add(home.new_arrivals); add(home.featured); add(home.best_sellers)
  ;(home.series || []).forEach((s) => add(s.products))
  let sum = 0
  let count = 0
  seen.forEach((p) => { sum += Number(p.rating) * Number(p.review_count); count += Number(p.review_count) })
  return count > 0 ? { average: sum / count, count } : null
}

export function StoreProvider({ children }) {
  const [settings, setSettings] = useState(FALLBACK)
  const [pages, setPages] = useState([])
  const [categories, setCategories] = useState([])
  const [ready, setReady] = useState(false)
  const [home, setHome] = useState({ data: null, loading: true, error: null })

  useEffect(() => {
    let alive = true
    api.get('/settings').then((s) => alive && setSettings((cur) => ({ ...cur, ...(s || {}) }))).catch(() => {}).finally(() => alive && setReady(true))
    api.get('/pages').then((p) => alive && setPages(Array.isArray(p) ? p : [])).catch(() => {})
    api.get('/categories').then((c) => alive && setCategories(Array.isArray(c) ? c : [])).catch(() => {})
    // The home feed is shared by the home page, the about page and the header's store band.
    api.get('/home').then((d) => alive && setHome({ data: d, loading: false, error: null })).catch((e) => alive && setHome({ data: null, loading: false, error: e }))
    return () => { alive = false }
  }, [])

  // Runtime theme accent from Admin → Customize
  useEffect(() => {
    const root = document.documentElement
    const ok = (c) => /^#[0-9a-f]{3,8}$/i.test(clean(c))
    if (ok(settings.theme_accent)) root.style.setProperty('--color-brand', clean(settings.theme_accent))
    if (ok(settings.theme_accent_dark)) root.style.setProperty('--color-brand-dark', clean(settings.theme_accent_dark))
  }, [settings.theme_accent, settings.theme_accent_dark])

  // One source for contact details, used by the header strip, drawer, footer and contact page.
  // Empty values stay empty strings so nothing renders "null".
  const contact = useMemo(() => {
    const phone = clean(settings.store_phone)
    const waLink = whatsappLink(clean(settings.store_whatsapp))
    return {
      phone,
      tel: phone ? 'tel:' + phone.replace(/[^\d+]/g, '') : '',
      email: clean(settings.store_email),
      address: clean(settings.store_address),
      maps: clean(settings.store_maps_url),
      hours: clean(settings.support_hours),
      // preview values on a non-production install: shown normally, flagged in the tooltip
      demo: settings.demo_contact === true,
      demoTitle: settings.demo_contact === true ? t('Demo detail — set the real one in Admin') : undefined,
      waLink,
      socials: [['instagram', clean(settings.instagram_url), 'Instagram'], ['facebook', clean(settings.facebook_url), 'Facebook'], ['youtube', clean(settings.youtube_url), 'YouTube'], ['whatsapp', waLink, 'WhatsApp'], ['x', clean(settings.x_url), 'X'], ['pinterest', clean(settings.pinterest_url), 'Pinterest'], ['linkedin', clean(settings.linkedin_url), 'LinkedIn'],
        ['threads', clean(settings.threads_url), 'Threads'], ['telegram', clean(settings.telegram_url), 'Telegram'], ['snapchat', clean(settings.snapchat_url), 'Snapchat']].filter(([, url]) => url),
    }
  }, [settings])

  // Product card / grid design from the admin, applied as CSS variables on <html>
  const card = useMemo(() => normaliseCard(settings.card), [settings.card])
  useEffect(() => { applyCard(card) }, [card])

  const value = useMemo(() => ({
    settings,
    contact,
    card,
    pages,
    categories,
    ready,
    home,
    rating: storeRating(home.data),
    /** Feature flag: missing = enabled */
    feature: (key) => flagOn(settings, 'feature_' + key),
    get: (key) => clean(settings[key]),
    codEnabled: flagOn(settings, 'cod_enabled'),
    chatEnabled: isOn(settings.chat_enabled),
    maintenance: isOn(settings.maintenance_mode),
    gateways: [
      settings.cashfree_available ? 'cashfree' : null,
      settings.razorpay_available ? 'razorpay' : null,
    ].filter(Boolean),
  }), [settings, contact, card, pages, categories, ready, home])

  return <StoreContext.Provider value={value}>{children}</StoreContext.Provider>
}
