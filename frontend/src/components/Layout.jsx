import { Suspense, useEffect, useRef, useState } from 'react'
import { Link, Outlet, useLocation } from 'react-router'
import NkHeader from '../nykaa/NkHeader'
import StudioHeader from '../studio/StudioHeader'
import { isStudio } from '../lib/storeStyle'
import EditLayer from '../builder/EditLayer'
import { OfferBars, Popups, SiteStyle } from '../builder/Extras'
import { EDIT } from '../builder/store'
import Logo from './Logo'
import NkFooter from '../nykaa/NkFooter'
import CartDrawer from './CartDrawer'
import Floating from './Floating'
import { ErrorBoundary, PageLoader } from './ui'
import { useStore } from '../context/StoreContext'
import { useCart } from '../context/CartContext'
import { t } from '../i18n'
import { pageView } from '../lib/traffic'

function Maintenance() {
  const { get, settings } = useStore()
  return (
    <main className="grid min-h-screen place-items-center bg-soft px-6 text-center">
      <div className="w-full max-w-md animate-fade-up rounded-3xl border border-line bg-surface p-8 shadow-soft md:p-10">
        <Logo size="hero" stacked link={false} className="mx-auto w-fit" />
        <h1 className="mt-6 text-2xl font-bold">{t('We will be right back')}</h1>
        <p className="mt-2 text-sm leading-relaxed text-muted">{get('maintenance_message') || t('{0} is getting a quick tune-up. Please check back shortly.', { 0: settings.store_name || 'SHE IGNITES' })}</p>
        {get('store_email') && <p className="mt-5 text-sm">{t('Need help?')} <a className="font-semibold text-brand hover:underline" href={`mailto:${get('store_email')}`}>{get('store_email')}</a></p>}
      </div>
    </main>
  )
}

/* Cookie notice: remembers the choice in `si_consent` (all | essential) for 180 days. */
const hasConsent = () => /(?:^|;\s*)si_consent=(all|essential)(?:;|$)/.test(document.cookie)

function CookieBar() {
  const [show, setShow] = useState(false)
  useEffect(() => { if (!hasConsent()) { const t = setTimeout(() => setShow(true), 1200); return () => clearTimeout(t) } return undefined }, [])
  if (!show) return null
  const choose = (value) => {
    const secure = window.location.protocol === 'https:' ? '; Secure' : ''
    document.cookie = `si_consent=${value}; Max-Age=${60 * 60 * 24 * 180}; Path=${import.meta.env.BASE_URL}; SameSite=Lax${secure}`
    setShow(false)
    window.dispatchEvent(new CustomEvent('si:consent', { detail: value }))
  }
  return (
    <div role="region" aria-label={t('Cookie notice')} className="fixed inset-x-3 bottom-[4.5rem] z-[58] mx-auto flex max-w-3xl animate-fade-up flex-col gap-3 rounded-2xl border border-line bg-surface p-4 shadow-lift sm:flex-row sm:items-center lg:bottom-4">
      <p className="flex-1 text-xs leading-relaxed text-ink-soft">{t('We use essential cookies to run the store and, with your OK, analytics cookies to improve it. See our')} <Link to="/pages/privacy-policy" className="font-semibold text-brand underline">{t('Privacy Policy')}</Link>.</p>
      <div className="flex shrink-0 gap-2">
        <button type="button" onClick={() => choose('essential')} className="h-9 flex-1 rounded-full border border-line px-4 text-xs font-bold text-ink transition-colors hover:border-ink sm:flex-none">{t('Essential only')}</button>
        <button type="button" onClick={() => choose('all')} className="h-9 flex-1 rounded-full bg-brand px-4 text-xs font-bold text-white transition-colors hover:bg-brand-dark sm:flex-none">{t('Accept all')}</button>
      </div>
    </div>
  )
}

/** Tells screen-reader users when the bag changes. */
function CartAnnouncer() {
  const { count } = useCart()
  const first = useRef(true)
  const [msg, setMsg] = useState('')
  useEffect(() => {
    if (first.current) { first.current = false; return }
    setMsg(count === 0 ? 'Your bag is empty.' : `Your bag now has ${count} item${count === 1 ? '' : 's'}.`)
  }, [count])
  return <p className="sr-only" role="status" aria-live="polite">{msg}</p>
}

export default function Layout() {
  const location = useLocation()
  const { maintenance, ready } = useStore()

  // New page → back to top (the query string changing on the shop page keeps the position)
  useEffect(() => { window.scrollTo({ top: 0, left: 0, behavior: 'instant' }) }, [location.pathname])
  useEffect(() => { pageView({ pathname: location.pathname, search: location.search }) }, [location.pathname, location.search])   // Admin → Website traffic

  if (ready && maintenance) return <Maintenance />

  // Pages of the same family (shop → shop, product → product) stay mounted; a new family fades in.
  const family = location.pathname.split('/')[1] || 'home'

  return (
    <div className="flex min-h-screen flex-col">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-full focus:bg-night focus:px-5 focus:py-3 focus:text-sm focus:font-semibold focus:text-white">{t('Skip to content')}</a>
      <SiteStyle />
      <OfferBars place="top" />
      {isStudio ? <StudioHeader /> : <NkHeader />}
      <main id="main" className={`flex-1 ${isStudio ? 'canvas' : ''}`}>
        <ErrorBoundary resetKey={location.pathname}>
          <Suspense fallback={<div className="py-24"><PageLoader /></div>}>
            <div key={family} className="route-enter"><Outlet /></div>
          </Suspense>
        </ErrorBoundary>
      </main>
      <NkFooter />
      <CartDrawer />
      <OfferBars place="bottom" />
      <Popups />
      {EDIT ? <EditLayer /> : <><Floating /><CookieBar /></>}
      <CartAnnouncer />
    </div>
  )
}
