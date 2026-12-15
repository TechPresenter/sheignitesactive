import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import Icon from '../components/Icon'
import Logo from '../components/Logo'
import CategoryIcon from '../components/CategoryIcon'
import LangToggle from '../i18n/LangToggle'
import ThemeToggle from '../theme/ThemeToggle'
import { Collapse, Img, MicButton, Portal } from '../components/ui'
import { api } from '../lib/api'
import { money } from '../lib/format'
import { useDebounced, useEscape, useFocusTrap, useLockScroll, useScrolled, useVoice } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { useCart } from '../context/CartContext'
import { useWishlist } from '../context/WishlistContext'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

const DEFAULT_TRENDING = ['High waist leggings', 'Sports bra', 'Co-ord set', 'Tennis dress', 'Yoga jumpsuit']
// Desktop nav in priority order. `from` = the width at which an item sits in the row;
// below that it moves into "More" so the row never wraps (measured in English and Hindi).
const isList = (key) => (p, q) => p === '/shop' && q.includes(key + '=1')
const NAV = [
  { to: '/', label: 'Home', match: (p) => p === '/' },
  { to: '/shop', label: 'Shop', menu: 'shop', match: (p, q) => (p.startsWith('/shop') && !/(new|best|sale)=1/.test(q)) || p.startsWith('/product') },
  { to: '/shop?new=1', label: 'New Arrivals', match: isList('new') },
  { to: '/shop?best=1', label: 'Best Sellers', match: isList('best'), from: 'xl' },
  { to: '/shop?sale=1', label: 'Offers', match: isList('sale'), offers: true },
  { to: '/blog', label: 'Blog', match: (p) => p.startsWith('/blog'), from: 'xl' },
  { to: '/about', label: 'About', match: (p) => p === '/about', from: 'wide' },
  { to: '/contact', label: 'Contact Us', match: (p) => p === '/contact', from: 'wide' },
]
const MORE = [
  { to: '/reels', label: 'Reels', match: (p) => p === '/reels' },
  { to: '/faqs', label: 'FAQs', match: (p) => p === '/faqs' },
  { to: '/size-guide', label: 'Size Guide', match: (p) => p === '/size-guide' },
  { to: '/track', label: 'Track Order', match: (p) => p === '/track' },
  { to: '/sitemap', label: 'Sitemap', match: (p) => p === '/sitemap' },
]
const SHOW = { xl: 'hidden xl:flex', wide: 'hidden min-[1440px]:flex' } // in the row
const HIDE = { xl: 'xl:hidden', wide: 'min-[1440px]:hidden' } // in "More"

/** Top strip text: when the announcement has " · " separated parts they rotate with a vertical slide. */
function Announcement({ text }) {
  const parts = String(text || '').split(/\s+·\s+/).map((s) => s.trim()).filter(Boolean)
  const [i, setI] = useState(0)
  useEffect(() => {
    if (parts.length < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    const t = setInterval(() => setI((x) => (x + 1) % parts.length), 4000)
    return () => clearInterval(t)
  }, [parts.length])
  if (parts.length < 2) return <p className="min-w-0 truncate font-bold tracking-wide">{parts[0] || text}</p>
  return (
    <p className="relative h-5 w-full min-w-0 overflow-hidden font-bold tracking-wide">
      <span key={i} className="slide-vert block truncate" aria-hidden="true">{parts[i % parts.length]}</span>
      <span className="sr-only">{parts.join('. ')}</span>
    </p>
  )
}

const RECENT_KEY = 'si_recent_searches'
const readRecent = () => { try { const v = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]'); return Array.isArray(v) ? v.filter((x) => typeof x === 'string').slice(0, 5) : [] } catch { return [] } }
const saveRecent = (term) => { try { localStorage.setItem(RECENT_KEY, JSON.stringify([term, ...readRecent().filter((x) => x.toLowerCase() !== term.toLowerCase())].slice(0, 5))) } catch { /* storage blocked */ } }

/** Product name with the matched text in semi-bold. */
function Matched({ text, term }) {
  const i = term ? String(text).toLowerCase().indexOf(term.toLowerCase()) : -1
  if (i < 0) return text
  return <>{text.slice(0, i)}<strong className="font-semibold text-ink">{text.slice(i, i + term.length)}</strong>{text.slice(i + term.length)}</>
}

/**
 * Search: a compact popover under the search icon on desktop, a full-screen sheet on phones.
 * Input with voice search, recent and trending chips, then a keyboard-navigable results list.
 */
function SearchPanel({ onClose, trending, categories, anchor }) {
  const navigate = useNavigate()
  const { error: toastError } = useToast()
  const [q, setQ] = useState('')
  const [results, setResults] = useState(null)
  const [busy, setBusy] = useState(false)
  const [cursor, setCursor] = useState(-1)
  const [recent, setRecent] = useState(readRecent)
  const term = useDebounced(q.trim(), 220)
  const trap = useFocusTrap(true)
  const input = useRef(null)
  const [phone] = useState(() => window.matchMedia('(max-width: 767px)').matches)
  useLockScroll(phone)

  const go = (to) => { onClose(); navigate(to) }
  const search = (text) => { const v = String(text || '').trim(); if (!v) return; saveRecent(v); go('/shop?q=' + encodeURIComponent(v)) }
  const voice = useVoice({
    onInterim: (t) => setQ(t),
    onFinal: (t) => { setQ(t); search(t) },
    onDenied: () => toastError(t('Allow microphone access to search by voice')),
  })
  useEscape(() => { voice.stop(); onClose() }, true)

  useEffect(() => {
    setCursor(-1)
    if (term.length < 2) { setResults(null); setBusy(false); return undefined }
    let alive = true
    setBusy(true)
    api.get('/search/suggest?q=' + encodeURIComponent(term)).then((d) => alive && setResults(d || {})).catch(() => alive && setResults({ products: [], categories: [] })).finally(() => alive && setBusy(false))
    return () => { alive = false }
  }, [term])

  const cats = (results && results.categories) || []
  const products = (results && results.products) || []
  // one flat list for the arrow keys: categories, products, then "see all"
  const rows = results ? [...cats.map((c) => ({ to: '/shop/' + c.slug })), ...products.map((p) => ({ to: '/product/' + p.slug })), ...(term ? [{ all: true }] : [])] : []
  const pick = (row) => { if (row.all) search(term); else { if (term) saveRecent(term); go(row.to) } }
  const onKeyDown = (e) => {
    if (!rows.length) return
    if (e.key === 'ArrowDown') { e.preventDefault(); setCursor((c) => (c + 1) % rows.length) }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setCursor((c) => (c <= 0 ? rows.length - 1 : c - 1)) }
    else if (e.key === 'Enter' && cursor >= 0) { e.preventDefault(); pick(rows[cursor]) }
  }
  const rowCls = (i) => `flex w-full items-center gap-3 px-4 py-2 text-left transition-colors ${cursor === i ? 'bg-tile' : 'hover:bg-tile'}`
  const label = 'px-4 pb-1.5 pt-3 text-[0.68rem] font-bold uppercase tracking-wider text-muted'
  const chip = 'inline-flex max-w-full items-center gap-1.5 rounded-full border border-line bg-surface px-2.5 py-1 text-[0.8rem] font-medium text-ink-soft transition-colors hover:border-brand hover:text-brand'
  const suggested = categories.slice(0, 2)

  return (
    <Portal>
      <div className="fixed inset-0 z-[70]">
        <div className="absolute inset-0 animate-fade-in bg-black/25 backdrop-blur-[1px]" onClick={onClose} aria-hidden="true" />
        <div
          ref={trap}
          role="dialog"
          aria-modal="true"
          aria-label={t('Search')}
          className="search-pop absolute inset-0 flex flex-col bg-raised md:inset-auto md:max-h-[70vh] md:w-[28.75rem] md:rounded-[1.125rem] md:border md:border-line"
          style={phone ? undefined : { top: anchor.top + 'px', right: anchor.right + 'px', '--caret-right': anchor.caret + 'px' }}
          onBlur={(e) => { if (voice.listening && !e.currentTarget.contains(e.relatedTarget)) voice.stop() }}
        >
          <span className="search-caret hidden md:block" aria-hidden="true" />
          <form onSubmit={(e) => { e.preventDefault(); if (cursor >= 0 && rows[cursor]) pick(rows[cursor]); else search(q) }} role="search" className={`relative m-2 flex h-[2.875rem] shrink-0 items-center gap-2.5 rounded-xl pl-3.5 pr-1.5 transition-shadow ${voice.listening ? 'mic-ring' : ''}`}>
            <Icon name="search" className="h-[1.15rem] w-[1.15rem] shrink-0 text-muted" />
            <input ref={input} data-autofocus value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={onKeyDown} type="text" inputMode="search" enterKeyHint="search" autoComplete="off" spellCheck="false" placeholder={voice.listening ? t('Listening…') : t('Search products…')} aria-label={t('Search products')} role="combobox" aria-expanded={rows.length > 0} aria-controls="search-results" aria-autocomplete="list" className="h-full w-full min-w-0 bg-transparent text-[0.95rem] text-ink outline-none placeholder:text-muted" />
            <MicButton voice={voice} />
            {q ? <button type="button" onClick={() => { setQ(''); if (input.current) input.current.focus() }} aria-label={t('Clear search')} className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-muted transition-colors hover:bg-tile hover:text-ink"><Icon name="x" className="h-4 w-4" /></button>
              : <kbd className="hidden shrink-0 rounded-md border border-line bg-tile px-1.5 py-0.5 text-[0.65rem] font-semibold text-muted md:block">Esc</kbd>}
            <button type="button" onClick={onClose} aria-label={t('Close search')} className="grid h-8 w-8 shrink-0 place-items-center rounded-full text-ink md:hidden"><Icon name="x" className="h-5 w-5" /></button>
          </form>
          <div className="mx-2 h-px shrink-0 bg-line" />

          <div id="search-results" className="min-h-0 flex-1 overflow-y-auto pb-2" role="listbox" aria-label={t('Suggestions')}>
            {busy && !results ? (
              <div className="space-y-1 p-2" aria-hidden="true">
                {[0, 1, 2].map((i) => <div key={i} className="flex items-center gap-3 px-2 py-1.5"><div className="skeleton h-11 w-11 shrink-0 rounded-lg" /><div className="flex-1"><div className="skeleton h-3.5 w-3/4 rounded-full" /><div className="skeleton mt-2 h-3 w-1/3 rounded-full" /></div></div>)}
              </div>
            ) : results === null ? (
              <div className="animate-fade-in pb-2">
                {recent.length > 0 && (
                  <>
                    <p className={`${label} flex items-center justify-between`}>{t('Recent searches')}<button type="button" onClick={() => { try { localStorage.removeItem(RECENT_KEY) } catch { /* ignore */ } setRecent([]) }} className="text-[0.7rem] font-semibold normal-case tracking-normal text-brand hover:underline">{t('Clear')}</button></p>
                    <div className="flex flex-wrap gap-1.5 px-4">{recent.map((r) => <button key={r} type="button" onClick={() => search(r)} className={chip}><Icon name="clock" className="h-3.5 w-3.5 shrink-0 text-muted" /><span className="truncate">{r}</span></button>)}</div>
                  </>
                )}
                <p className={label}>{t('Trending')}</p>
                <div className="flex max-h-[4.4rem] flex-wrap gap-1.5 overflow-hidden px-4">{trending.map((x) => <button key={x} type="button" onClick={() => search(x)} className={chip}><Icon name="arrow-up-right" className="h-3 w-3 shrink-0 text-brand" /><span className="truncate">{t(x)}</span></button>)}</div>
              </div>
            ) : rows.length <= 1 && !cats.length && !products.length ? (
              <div className="animate-fade-in px-4 py-4">
                <p className="text-sm text-ink-soft">{tx('Nothing matched “{0}”. Try a shorter word or browse a category.', { 0: term })}</p>
                {suggested.length > 0 && <div className="mt-3 flex flex-wrap gap-1.5">{suggested.map((c) => <button key={c.slug} type="button" onClick={() => go('/shop/' + c.slug)} className={chip}><CategoryIcon category={c} className="h-5 w-5" />{c.name}</button>)}</div>}
              </div>
            ) : (
              <div className="animate-fade-in pt-1.5">
                {cats.map((c, i) => (
                  <button key={c.slug} type="button" role="option" aria-selected={cursor === i} onMouseEnter={() => setCursor(i)} onClick={() => pick(rows[i])} className={rowCls(i)}>
                    <span className="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-tile"><CategoryIcon category={c} className="h-8 w-8" /></span>
                    <span className="min-w-0 flex-1 truncate text-sm text-ink-soft">{t('in')} <strong className="font-semibold text-ink">{c.name}</strong></span>
                    <Icon name="chevron-right" className="h-4 w-4 shrink-0 text-muted" />
                  </button>
                ))}
                {products.map((p, j) => { const i = cats.length + j; return (
                  <button key={p.id} type="button" role="option" aria-selected={cursor === i} onMouseEnter={() => setCursor(i)} onClick={() => pick(rows[i])} className={rowCls(i)}>
                    <span className="relative h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-tile">{p.image && <Img src={p.image} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover object-top" />}</span>
                    <span className="min-w-0 flex-1 truncate text-sm text-ink-soft"><Matched text={p.name} term={term} /></span>
                    <span className="shrink-0 text-right leading-tight"><span className="block text-sm font-bold text-ink">{money(p.price)}</span>{Number(p.discount_pct) > 0 && <span className="block text-[0.7rem] font-semibold text-ok">{tx('{0}% off', { 0: p.discount_pct })}</span>}</span>
                  </button>
                ) })}
                <button type="button" role="option" aria-selected={cursor === rows.length - 1} onMouseEnter={() => setCursor(rows.length - 1)} onClick={() => search(term)} className={`group mt-1.5 flex w-full items-center justify-between border-t border-line px-4 py-3 text-left text-sm font-semibold text-brand transition-colors ${cursor === rows.length - 1 ? 'bg-tile' : 'hover:bg-tile'}`}>
                  <span className="min-w-0 truncate">{tx('See all results for “{0}”', { 0: term })}</span><Icon name="arrow-right" className="nudge h-4 w-4 shrink-0" strokeWidth={2} />
                </button>
              </div>
            )}
          </div>
        </div>
      </div>
    </Portal>
  )
}

/** Nav item with a dropdown card (hover, focus and keyboard; Escape closes). Shared by "Shop" and "More". */
function NavDropdown({ label, to, active, width = 'w-56', align = 'left', children }) {
  const [open, setOpen] = useState(false)
  const wrap = useRef(null)
  const location = useLocation()
  const timer = useRef(0)
  useEscape(() => setOpen(false), open)
  useEffect(() => { setOpen(false) }, [location.pathname, location.search])
  const show = () => { clearTimeout(timer.current); setOpen(true) }
  const hide = () => { clearTimeout(timer.current); timer.current = setTimeout(() => setOpen(false), 120) }
  const onBlur = (e) => { if (wrap.current && !wrap.current.contains(e.relatedTarget)) setOpen(false) }
  const cls = `nav-link flex items-center gap-1 py-1 transition-colors hover:text-brand ${active ? 'is-active text-brand' : ''}`
  const caret = <Icon name="chevron-down" className={`h-3.5 w-3.5 transition-transform duration-200 ${open ? 'rotate-180' : ''}`} strokeWidth={2.2} />
  return (
    <div ref={wrap} className="relative flex" onMouseEnter={show} onMouseLeave={hide} onFocus={show} onBlur={onBlur}>
      {to
        ? <Link to={to} aria-haspopup="true" aria-expanded={open} aria-current={active ? 'page' : undefined} className={cls}>{label}{caret}</Link>
        : <button type="button" aria-haspopup="true" aria-expanded={open} onClick={() => setOpen((o) => !o)} className={cls}>{label}{caret}</button>}
      {open && (
        <div className={`absolute top-full z-50 pt-3 ${width} ${align === 'right' ? 'right-0' : 'left-0'}`}>
          <div className="panel-down overflow-hidden rounded-2xl bg-raised shadow-lift ring-1 ring-line">{children}</div>
        </div>
      )}
    </div>
  )
}

/** Header account button with a mini profile card: who is signed in, quick shortcuts and sign out. */
function AccountMenu({ user, first }) {
  const [open, setOpen] = useState(false)
  const wrap = useRef(null)
  const timer = useRef(0)
  const location = useLocation()
  const navigate = useNavigate()
  const { logout } = useAuth()
  const { toast } = useToast()
  const { count: wishCount } = useWishlist()
  useEscape(() => setOpen(false), open)
  useEffect(() => { setOpen(false) }, [location.pathname, location.search])
  useEffect(() => () => clearTimeout(timer.current), [])
  const show = () => { clearTimeout(timer.current); setOpen(true) }
  const hide = () => { clearTimeout(timer.current); timer.current = setTimeout(() => setOpen(false), 160) }
  const onBlur = (e) => { if (wrap.current && !wrap.current.contains(e.relatedTarget)) setOpen(false) }
  const signOut = async () => {
    setOpen(false)
    await logout()
    toast(t('You are signed out.'))
    navigate('/')
  }
  const initials = user ? String(user.name || '').trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase() : ''
  const tiles = [
    ['/account/orders', 'package', t('Orders')],
    ['/wishlist', 'heart', t('Wishlist'), wishCount],
    ['/account/addresses', 'pin', t('Addresses')],
  ]
  const rows = user
    ? [['/account/profile', 'user', t('Profile and password')], ['/account/preferences', 'spark', t('Preferences')], ['/track', 'truck', t('Track an order')]]
    : [['/track', 'truck', t('Track an order')], ['/wishlist', 'heart', t('Wishlist'), wishCount]]
  return (
    <div ref={wrap} className="relative hidden sm:flex" onMouseEnter={show} onMouseLeave={hide} onFocus={show} onBlur={onBlur}>
      <Link to="/account" aria-haspopup="true" aria-expanded={open} aria-label={user ? t('My account') : t('Sign in')}
        className={`flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-full px-2.5 text-sm font-bold text-ink transition-colors hover:bg-tile hover:text-brand xl:pr-3 ${open ? 'bg-tile text-brand' : ''}`}>
        {user && user.avatar ? <img src={user.avatar} alt="" className="h-7 w-7 rounded-full object-cover ring-1 ring-line" /> : <span className="relative"><Icon name="user" />{user && <span className="absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-ok ring-2 ring-surface" aria-hidden="true" />}</span>}
        <span className="hidden max-w-[7rem] truncate xl:inline">{user ? t('Hi, {0}', { 0: first }) : t('Sign in')}</span>
        <Icon name="chevron-down" className={`hidden h-3.5 w-3.5 transition-transform duration-200 xl:block ${open ? 'rotate-180' : ''}`} strokeWidth={2.2} />
      </Link>
      {open && (
        <div className="absolute right-0 top-full z-50 w-[21rem] pt-3.5">
          <div className="acct-menu panel-down">
            <span className="acct-caret" aria-hidden="true" />
            <div className="acct-head">
              <span className="acct-orb acct-orb-a" aria-hidden="true" /><span className="acct-orb acct-orb-b" aria-hidden="true" />
              {user ? (
                <div className="relative flex items-center gap-3.5">
                  {user.avatar
                    ? <img src={user.avatar} alt="" className="h-[3.25rem] w-[3.25rem] shrink-0 rounded-full object-cover ring-2 ring-white/90" />
                    : <span className="grid h-[3.25rem] w-[3.25rem] shrink-0 place-items-center rounded-full bg-white/20 text-lg font-extrabold text-white ring-2 ring-white/80 backdrop-blur">{initials || <Icon name="user" />}</span>}
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-[1.02rem] font-extrabold leading-tight text-white">{user.name}</p>
                    <p className="mt-0.5 truncate text-[0.78rem] text-white/85">{user.email}</p>
                    <Link to="/account/profile" className="mt-2 inline-flex h-7 items-center gap-1.5 rounded-full bg-white/20 px-3 text-[0.72rem] font-bold text-white backdrop-blur transition-colors hover:bg-white hover:text-brand"><Icon name="edit" className="h-3 w-3" />{t('Edit profile')}</Link>
                  </div>
                </div>
              ) : (
                <div className="relative">
                  <p className="text-[1.05rem] font-extrabold leading-tight text-white">{t('Welcome to SHE IGNITES')}</p>
                  <p className="mt-1 text-[0.8rem] leading-snug text-white/90">{t('Sign in to track orders, save addresses and check out faster.')}</p>
                  <div className="mt-3 flex gap-2">
                    <Link to="/account" className="flex h-9 flex-1 items-center justify-center rounded-full bg-white text-[0.82rem] font-bold text-brand shadow-soft transition-transform hover:scale-[1.03]">{t('Sign in')}</Link>
                    <Link to="/account/register" className="flex h-9 flex-1 items-center justify-center rounded-full border border-white/70 text-[0.82rem] font-bold text-white transition-colors hover:bg-white/15">{t('Create account')}</Link>
                  </div>
                </div>
              )}
            </div>

            {user && (
              <div className="grid grid-cols-3 gap-2 px-3 pt-3">
                {tiles.map(([to, icon, label, badge]) => (
                  <Link key={to} to={to} className="acct-tile group">
                    <span className="acct-tile-icon"><Icon name={icon} className="h-[1.15rem] w-[1.15rem]" />{badge > 0 && <span className="absolute -right-1.5 -top-1.5 grid h-[1.1rem] min-w-[1.1rem] place-items-center rounded-full bg-brand px-1 text-[0.62rem] font-bold text-white ring-2 ring-raised">{badge}</span>}</span>
                    <span className="mt-1.5 block text-[0.76rem] font-bold text-ink">{label}</span>
                  </Link>
                ))}
              </div>
            )}

            <nav aria-label={t('My account')} className="p-2">
              {rows.map(([to, icon, label, badge]) => (
                <Link key={to} to={to} className="acct-row group">
                  <Icon name={icon} className="h-[1.05rem] w-[1.05rem] shrink-0 text-muted transition-colors group-hover:text-brand" />
                  <span className="min-w-0 flex-1 truncate">{label}</span>
                  {badge > 0 && <span className="rounded-full bg-brand px-1.5 text-[0.66rem] font-bold leading-[1.15rem] text-white">{badge}</span>}
                  <Icon name="arrow-right" className="h-3.5 w-3.5 shrink-0 -translate-x-1 text-brand opacity-0 transition-all duration-200 group-hover:translate-x-0 group-hover:opacity-100" />
                </Link>
              ))}
            </nav>

            <div className="flex items-center justify-between gap-2 rounded-b-[22px] border-t border-line bg-zebra px-3 py-2">
              {user
                ? <button type="button" onClick={signOut} className="inline-flex h-8 items-center gap-2 rounded-full px-3 text-[0.8rem] font-bold text-danger transition-colors hover:bg-danger-tint"><Icon name="logout" className="h-4 w-4" />{t('Sign out')}</button>
                : <span className="px-1 text-[0.74rem] text-muted">{t('New here? It takes a minute.')}</span>}
              <Link to="/contact" className="inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-[0.78rem] font-semibold text-ink-soft transition-colors hover:bg-tile hover:text-brand"><Icon name="chat" className="h-3.5 w-3.5" />{t('Need help?')}</Link>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

const menuRow = 'group flex items-center justify-between gap-3 px-5 py-2.5 text-sm font-semibold transition-colors hover:bg-tile'

/** "Shop" dropdown: the categories in two columns and one "view all" row. */
function ShopMenuBody({ categories }) {
  return (
    <>
      {categories.length > 0 && (
        <ul className="grid grid-cols-2 gap-x-1 p-2.5">
          {categories.map((c) => (
            <li key={c.slug}>
              <Link to={'/shop/' + c.slug} className="flex items-center gap-2.5 rounded-xl px-2.5 py-1.5 text-sm font-medium text-ink transition-colors hover:bg-tile hover:text-brand">
                <CategoryIcon category={c} className="h-8 w-8" />
                <span className="truncate">{c.name}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
      <Link to="/shop" className={`${menuRow} border-t border-line bg-zebra py-3 text-brand`}>{t('View all products')}<Icon name="arrow-right" className="nudge h-4 w-4" strokeWidth={2} /></Link>
    </>
  )
}

/** "More" dropdown: lower-priority pages, plus whatever does not fit in the row at this width. */
function MoreMenuBody({ path, query }) {
  const { user } = useAuth()
  const moved = NAV.filter((n) => n.from)
  const row = (n, extra = '') => <li key={n.to} className={extra}><Link to={n.to} aria-current={n.match(path, query) ? 'page' : undefined} className={`${menuRow} ${n.match(path, query) ? 'text-brand' : 'text-ink'}`}>{t(n.label)}<Icon name="arrow-right" className="nudge h-4 w-4 text-muted" /></Link></li>
  return <ul className="py-2">{moved.map((n) => row(n, user && n.from === 'wide' ? '' : HIDE[n.from]))}{MORE.map((n) => row(n))}</ul>
}

function Badge({ count }) {
  if (!count) return null
  // re-keying replays the pop animation whenever the number changes
  return <span key={count} className="animate-pop absolute right-0.5 top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-brand px-1 text-[0.6rem] font-bold text-white">{count}</span>
}

function MobileDrawer({ onClose, categories, user, contact, path, query }) {
  const trap = useFocusTrap(true)
  const [shopOpen, setShopOpen] = useState(path.startsWith('/shop'))
  useEscape(onClose, true)
  const item = (on, accent) => `flex items-center justify-between border-b border-line px-4 py-3.5 text-[0.95rem] font-semibold ${on || accent ? 'text-brand' : 'text-ink'}`
  const [home, shop, ...rest] = NAV
  return (
    <div className="fixed inset-0 z-[60] lg:hidden">
      <div className="absolute inset-0 animate-fade-in bg-black/50" onClick={onClose} aria-hidden="true" />
      <div ref={trap} role="dialog" aria-modal="true" aria-label={t('Menu')} className="absolute inset-y-0 left-0 flex w-[86%] max-w-sm animate-slide-in-left flex-col overflow-y-auto bg-surface">
        <div className="flex items-center justify-between bg-gradient-to-r from-brand to-warm px-4 py-4 text-white">
          <Logo size="drawer" light onClick={onClose} />
          <button type="button" onClick={onClose} aria-label={t('Close menu')} className="grid h-9 w-9 shrink-0 place-items-center rounded-full hover:bg-white/15"><Icon name="x" /></button>
        </div>
        <div className="flex items-center justify-between border-b border-line bg-soft px-4 py-2.5"><LangToggle tone="light" /><ThemeToggle variant="icon" className="!h-9 !w-9 bg-surface text-ink ring-1 ring-line" /></div>
        <Link to="/account" onClick={onClose} className="flex items-center gap-3 border-b border-line px-4 py-3.5 text-[0.95rem] font-bold text-ink"><span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-tile text-brand"><Icon name="user" /></span><span className="min-w-0 flex-1 truncate">{user ? user.name : t('Sign in / Sign up')}</span><Icon name="chevron-right" className="h-4 w-4 text-muted" /></Link>

        <nav aria-label={t('Main')}>
          <Link to={home.to} onClick={onClose} aria-current={home.match(path, query) ? 'page' : undefined} className={item(home.match(path, query))}>{t(home.label)}</Link>
          <div className="border-b border-line">
            <button type="button" onClick={() => setShopOpen((o) => !o)} aria-expanded={shopOpen} className={`flex w-full items-center justify-between px-4 py-3.5 text-[0.95rem] font-semibold ${shop.match(path, query) ? 'text-brand' : 'text-ink'}`}>{t(shop.label)}<Icon name="chevron-down" className={`h-4 w-4 text-muted transition-transform duration-300 ${shopOpen ? 'rotate-180' : ''}`} /></button>
            <Collapse open={shopOpen}>
              <ul className="bg-soft pb-2">
                <li><Link to="/shop" onClick={onClose} className="flex items-center gap-3 px-5 py-2.5 text-sm font-semibold text-brand"><Icon name="grid" className="h-[1.1rem] w-[1.1rem]" />{t('View all products')}</Link></li>
                {categories.map((c) => (
                  <li key={c.slug}><Link to={'/shop/' + c.slug} onClick={onClose} className="flex items-center gap-3 px-5 py-2.5 text-sm font-medium text-ink"><CategoryIcon category={c} className="h-7 w-7" />{c.name}</Link></li>
                ))}
              </ul>
            </Collapse>
          </div>
          {[...rest, ...MORE.filter((n) => n.to !== '/sitemap')].map((n) => (
            <Link key={n.to} to={n.to} onClick={onClose} aria-current={n.match(path, query) ? 'page' : undefined} className={item(n.match(path, query), n.offers)}>
              <span className="flex items-center gap-2">{n.offers && <Icon name="tag" className="h-4 w-4" />}{t(n.label)}</span>
            </Link>
          ))}
        </nav>

        {(contact.phone || contact.email || contact.waLink || contact.socials.length > 0) && (
          <div className="mt-auto bg-soft px-4 pb-6 pt-4">
            <p className="text-xs font-bold uppercase tracking-wider text-muted">{t('Contact us')}</p>
            <ul className="mt-2.5 space-y-2.5 text-sm font-medium text-ink">
              {contact.phone && <li><a href={contact.tel} title={contact.demoTitle} className="flex items-center gap-3"><Icon name="phone" className="h-4 w-4 shrink-0 text-brand" /><span>{contact.phone}{contact.hours && <span className="block text-xs font-normal text-muted">{contact.hours}</span>}</span></a></li>}
              {contact.email && <li><a href={`mailto:${contact.email}`} title={contact.demoTitle} className="flex items-center gap-3"><Icon name="mail" className="h-4 w-4 shrink-0 text-brand" /><span className="min-w-0 break-all">{contact.email}</span></a></li>}
              {contact.waLink && <li><a href={contact.waLink} title={contact.demoTitle} target="_blank" rel="noopener noreferrer" className="flex items-center gap-3"><Icon name="whatsapp" className="h-4 w-4 shrink-0 text-brand" />{t('Chat on WhatsApp')}</a></li>}
            </ul>
            {contact.socials.length > 0 && (
              <ul className="mt-4 flex gap-2">
                {contact.socials.map(([name, url, label]) => <li key={name}><a href={url} title={contact.demoTitle} target="_blank" rel="noopener noreferrer" aria-label={label} className="grid h-10 w-10 place-items-center rounded-full bg-surface text-ink ring-1 ring-line"><Icon name={name} className="h-[1.1rem] w-[1.1rem]" /></a></li>)}
              </ul>
            )}
          </div>
        )}
      </div>
    </div>
  )
}

export default function NkHeader() {
  const { categories, home, get, feature, contact } = useStore()
  const cart = useCart()
  const wishlist = useWishlist()
  const { user } = useAuth()
  const location = useLocation()
  const [drawer, setDrawer] = useState(false)
  const [search, setSearch] = useState(false)
  const [anchor, setAnchor] = useState({ top: 0, right: 0, caret: 20 })
  const searchBtn = useRef(null)
  const [bump, setBump] = useState(false)
  const scrolled = useScrolled(8)
  const lastCount = useRef(cart.count)
  const headerRef = useRef(null)
  useLockScroll(drawer)

  // Close transient UI on navigation
  useEffect(() => { setDrawer(false); setSearch(false) }, [location.pathname, location.search])

  // The bag icon bumps when something is added
  useEffect(() => {
    if (cart.count > lastCount.current) { setBump(true); const t = setTimeout(() => setBump(false), 450); lastCount.current = cart.count; return () => clearTimeout(t) }
    lastCount.current = cart.count
    return undefined
  }, [cart.count])

  const openSearch = () => {
    // the popover hangs from the search icon: right edges aligned, caret under the icon
    const r = searchBtn.current ? searchBtn.current.getBoundingClientRect() : null
    if (r) { const right = Math.max(12, Math.round(window.innerWidth - r.right - 10)); setAnchor({ top: Math.round(r.bottom + 12), right, caret: Math.max(14, Math.round(window.innerWidth - right - (r.left + r.width / 2) - 7)) }) }
    setSearch(true)
  }

  // "/" opens search on desktop (unless the shopper is typing somewhere)
  useEffect(() => {
    const onKey = (e) => {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return
      const t = e.target
      if (t && (t.isContentEditable || /^(input|textarea|select)$/i.test(t.tagName))) return
      if (!window.matchMedia('(min-width: 1024px)').matches) return
      e.preventDefault()
      openSearch()
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  const saved = home.data && home.data.content && home.data.content.trending_searches
  const trending = Array.isArray(saved) && saved.length ? saved : DEFAULT_TRENDING
  const announcement = get('announcement_text')
  const path = location.pathname
  const query = location.search
  const isHome = path === '/'
  const isCheckout = path.startsWith('/checkout')
  const is = (key) => path === '/shop' && location.search.includes(key + '=1')
  const first = user ? String(user.name || '').split(' ')[0] : ''
  const iconBtn = 'relative grid h-10 w-10 place-items-center rounded-full text-ink transition-colors hover:bg-tile hover:text-brand'
  const tab = (on) => `relative flex flex-col items-center gap-0.5 py-2 transition-colors ${on ? 'text-brand' : ''}`

  return (
    <>
      {/* Gradient top strip: contact · announcement · social and help links */}
      <div className="bg-gradient-to-r from-brand via-brand to-warm text-white">
        <div className="container-x flex h-[2.4rem] items-center gap-4 text-[0.78rem]">
          {(contact.phone || contact.email) && (
            <div className="hidden shrink-0 items-center gap-3 md:flex">
              {contact.phone && (
                <a href={contact.tel} title={contact.demoTitle} aria-label={t('Call {0}', { 0: contact.phone })} className="flex items-center gap-1.5 font-medium hover:underline">
                  <Icon name="phone" className="h-[0.95rem] w-[0.95rem]" /><span className="hidden lg:inline">{contact.phone}</span>
                  {contact.hours && <span className="hidden font-normal text-white/80 xl:inline">({contact.hours})</span>}
                </a>
              )}
              {contact.phone && contact.email && <span className="h-3.5 w-px bg-white/40" aria-hidden="true" />}
              {contact.email && <a href={`mailto:${contact.email}`} title={contact.demoTitle} aria-label={t('Email {0}', { 0: contact.email })} className="flex items-center gap-1.5 font-medium hover:underline"><Icon name="mail" className="h-[0.95rem] w-[0.95rem]" /><span className="hidden lg:inline">{contact.email}</span></a>}
            </div>
          )}
          <div className={`flex min-w-0 flex-1 justify-center text-center ${contact.phone || contact.email ? '' : 'md:justify-start md:text-left'}`}>
            <Announcement text={announcement || t('New season drops are live. Free shipping on prepaid orders.')} />
          </div>
          <div className="hidden shrink-0 items-center gap-3 md:flex">
            {contact.socials.length > 0 && (
              <ul className="flex items-center gap-0.5">
                {contact.socials.slice(0, 4).map(([name, url, label]) => (
                  <li key={name}><a href={url} target="_blank" rel="noopener noreferrer" aria-label={label} title={contact.demoTitle || label} className="grid h-[1.65rem] w-[1.65rem] place-items-center rounded-full opacity-80 transition-opacity hover:bg-white/15 hover:opacity-100"><Icon name={name} className="h-[1.1rem] w-[1.1rem]" /></a></li>
                ))}
              </ul>
            )}
            {contact.socials.length > 0 && <span className="h-3.5 w-px bg-white/40" aria-hidden="true" />}
            <LangToggle />
            <ThemeToggle variant="icon" />
            <nav aria-label={t('Utility')} className="hidden items-center gap-4 font-medium lg:flex">
              <Link to="/track" className="flex items-center gap-1.5 hover:underline"><Icon name="truck" className="h-4 w-4" />{t('Track order')}</Link>
              <Link to="/contact" className="flex items-center gap-1.5 hover:underline"><Icon name="chat" className="h-4 w-4" />{t('Help')}</Link>
            </nav>
          </div>
        </div>
      </div>

      {/* One sticky main row */}
      <header ref={headerRef} className={`sticky top-0 z-40 border-b border-line bg-surface transition-shadow duration-300 ${scrolled ? 'shadow-soft' : ''}`}>
        <div className="container-x flex h-[3.75rem] items-center gap-2 lg:h-[4.5rem] lg:gap-6">
          <button type="button" className="-ml-2 grid h-10 w-10 shrink-0 place-items-center lg:hidden" onClick={() => setDrawer(true)} aria-label={t('Open menu')} aria-expanded={drawer}><Icon name="menu" /></button>
          <Logo />
          <nav aria-label={t('Main')} className="hidden min-w-0 items-center gap-x-[clamp(0.875rem,1.35vw,1.2rem)] whitespace-nowrap text-sm font-semibold text-ink lg:flex">
            {NAV.map((n) => {
              const on = n.match(path, query)
              if (n.menu === 'shop') return <NavDropdown key={n.to} label={t(n.label)} to={n.to} active={on} width="w-[26rem]"><ShopMenuBody categories={categories} /></NavDropdown>
              return (
                <Link key={n.to} to={n.to} aria-current={on ? 'page' : undefined} className={`nav-link items-center gap-1.5 py-1 transition-colors hover:text-brand ${n.from ? (user && n.from === 'wide' ? 'hidden' : SHOW[n.from]) : 'flex'} ${on ? 'is-active text-brand' : n.offers ? 'text-brand' : ''}`}>
                  {n.offers && <Icon name="tag" className="h-4 w-4" />}
                  {t(n.label)}
                  {n.offers && <span className="relative -ml-0.5 -mt-3 flex h-1.5 w-1.5" aria-hidden="true"><span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-brand opacity-60 motion-reduce:hidden" /><span className="relative inline-flex h-1.5 w-1.5 rounded-full bg-brand" /></span>}
                </Link>
              )
            })}
            <NavDropdown label={t('More')} active={MORE.some((n) => n.match(path, query))} align="right"><MoreMenuBody path={path} query={query} /></NavDropdown>
          </nav>
          <div className="ml-auto flex shrink-0 items-center gap-0.5 lg:gap-1.5">
            <button ref={searchBtn} type="button" className={iconBtn} onClick={openSearch} aria-label={t('Search')} aria-haspopup="dialog" aria-expanded={search} title={t('Search ( / )')}><Icon name="search" /></button>
            <AccountMenu user={user} first={first} />
            {feature('wishlist') && (
              <Link to="/wishlist" className={`${iconBtn} hidden sm:grid`} aria-label={t('Wishlist ({0})', { 0: wishlist.count })}>
                <Icon name="heart" />
                <Badge count={wishlist.count} />
              </Link>
            )}
            <button type="button" onClick={cart.openCart} className={`${iconBtn} -mr-2 lg:mr-0`} aria-label={t('Bag ({0} items)', { 0: cart.count })}>
              <Icon name="bag" className={`h-5 w-5 ${bump ? 'bump' : ''}`} />
              <Badge count={cart.count} />
            </button>
          </div>
        </div>
      </header>

      {search && <SearchPanel onClose={() => setSearch(false)} trending={trending} categories={categories} anchor={anchor} />}
      {drawer && <MobileDrawer onClose={() => setDrawer(false)} categories={categories} user={user} contact={contact} path={path} query={query} />}

      {/* Mobile bottom tab bar */}
      {!isCheckout && (
        <nav aria-label={t('Quick navigation')} className="tabbar fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] text-[0.65rem] font-medium text-ink-soft lg:hidden">
          <Link to="/" className={tab(isHome)} aria-current={isHome ? 'page' : undefined}><Icon name="home" className="h-5 w-5" />{t('Home')}</Link>
          <button type="button" onClick={() => setDrawer(true)} className={tab(path.startsWith('/shop') && !is('sale'))}><Icon name="grid" className="h-5 w-5" />{t('Categories')}</button>
          <Link to="/shop?sale=1" className={tab(is('sale'))}><Icon name="tag" className="h-5 w-5" />{t('Offers')}</Link>
          <Link to="/wishlist" className={tab(path === '/wishlist')}><span className="relative"><Icon name="heart" className="h-5 w-5" />{wishlist.count > 0 && <span className="absolute -right-2 -top-1 grid h-3.5 min-w-3.5 place-items-center rounded-full bg-brand px-0.5 text-[0.55rem] font-bold text-white">{wishlist.count}</span>}</span>{t('Wishlist')}</Link>
          <Link to="/account" className={tab(path.startsWith('/account'))}><Icon name="user" className="h-5 w-5" />{t('Account')}</Link>
        </nav>
      )}
    </>
  )
}
