import { useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router'
import Icon from '../components/Icon'
import Logo from '../components/Logo'
import LangToggle from '../i18n/LangToggle'
import ThemeToggle from '../theme/ThemeToggle'
import { AccountMenu, Announcement, Badge, DEFAULT_TRENDING, MobileDrawer, NavDropdown, SearchPanel, ShopMenuBody, TabBar } from '../nykaa/NkHeader'
import { LinksPanel, useHeader, useMenu } from '../builder/menu'
import { Go, rows, v } from '../builder/lib'
import { BASE } from '../lib/api'
import { useLockScroll, useScrolled } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { useCart } from '../context/CartContext'
import { useWishlist } from '../context/WishlistContext'
import { useAuth } from '../context/AuthContext'
import { t } from '../i18n'

/** Store-page header: dark info strip, logo + search bar + icon links, optional store band, menu tabs. */
export default function StudioHeader() {
  const { settings, categories, feature, contact } = useStore()
  const h = useHeader()
  const menu = useMenu()
  const cart = useCart()
  const wishlist = useWishlist()
  const { user } = useAuth()
  const location = useLocation()
  const [drawer, setDrawer] = useState(false)
  const [search, setSearch] = useState(false)
  const [anchor, setAnchor] = useState({ top: 0, right: 0, caret: 20 })
  const field = useRef(null)
  const icon = useRef(null)
  const tabs = useRef(null)
  const scrolled = useScrolled(8)
  useLockScroll(drawer)
  const path = location.pathname
  const query = location.search

  useEffect(() => { setDrawer(false); setSearch(false) }, [path, query])
  // phones: keep the current tab in view inside the scrolling row
  useEffect(() => {
    const row = tabs.current
    const on = row && row.querySelector('[aria-current="page"]')
    if (on && row.scrollWidth > row.clientWidth) row.scrollLeft = on.parentElement.offsetLeft - 60
  }, [path, query])

  const openSearch = () => {
    const el = field.current && field.current.offsetParent ? field.current : icon.current
    const r = el ? el.getBoundingClientRect() : null
    if (r) setAnchor({ top: Math.round(r.bottom + 10), right: Math.max(12, Math.round(window.innerWidth - r.right)), caret: 28 })
    setSearch(true)
  }
  useEffect(() => {
    const onKey = (e) => {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return
      const el = e.target
      if (el && (el.isContentEditable || /^(input|textarea|select)$/i.test(el.tagName))) return
      if (!window.matchMedia('(min-width: 1024px)').matches) return
      e.preventDefault()
      openSearch()
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  const saved = rows(h.bar, 'trending').map((x) => x.text).filter(Boolean)
  const trending = saved.length ? saved : DEFAULT_TRENDING
  const first = user ? String(user.name || '').split(' ')[0] : ''
  const shows = h.order.filter((k) => k !== 'band' || path === '/')
  // the menu row sticks below the logo row only when that one is above it and sticks itself
  const under = h.bar.sticky !== false && shows.indexOf('bar') < shows.indexOf('tabs')
  const util = 'relative hidden w-[3.6rem] flex-col items-center gap-1 text-ink-soft transition-colors hover:text-brand lg:flex'
  const bandBtn = 'inline-flex h-9 items-center gap-2 rounded border border-white/60 px-3.5 text-[0.82rem] font-medium text-white transition-colors hover:bg-white hover:text-[#111]'
  const round = 'relative grid h-10 w-10 place-items-center text-ink transition-colors hover:text-brand'

  const part = {
    // dark info strip: contact · announcement · language and theme
    strip: () => (
      <div key="strip" {...h.attrs('strip')} className="bg-[#111] text-white">
        <div className="container-x flex h-9 items-center gap-4 text-[0.74rem]">
          <div className="hidden w-64 shrink-0 items-center gap-4 text-white/80 lg:flex">
            {h.strip.contact !== false && contact.email && <a href={`mailto:${contact.email}`} title={contact.demoTitle} className="flex items-center gap-1.5 hover:text-white"><Icon name="mail" className="h-3.5 w-3.5" />{contact.email}</a>}
          </div>
          <div className="flex min-w-0 flex-1 justify-center text-center [&_p]:!font-normal"><Announcement c={h.strip} /></div>
          <div className="hidden w-64 shrink-0 items-center justify-end gap-2 md:flex">
            {h.strip.socials !== false && contact.socials.slice(0, 4).map(([name, url, label]) => <a key={name} href={url} target="_blank" rel="noopener noreferrer" aria-label={label} title={contact.demoTitle || label} className="grid h-6 w-6 place-items-center text-white/75 hover:text-white"><Icon name={name} className="h-3.5 w-3.5" /></a>)}
            {h.strip.lang !== false && <LangToggle />}
            {h.strip.theme !== false && <ThemeToggle variant="icon" />}
          </div>
        </div>
      </div>
    ),

    // logo, search and icon links
    bar: () => (
      <header key="bar" {...h.attrs('bar')} className={`${h.bar.sticky === false ? 'relative' : 'sticky top-0'} z-40 border-b border-line bg-surface transition-shadow duration-300 ${scrolled ? 'shadow-soft' : ''}`}>
        <div className="container-x flex h-[3.75rem] items-center gap-2 lg:h-[4.75rem] lg:gap-8">
          <button type="button" className="-ml-2 grid h-10 w-10 shrink-0 place-items-center text-ink lg:hidden" onClick={() => setDrawer(true)} aria-label={t('Open menu')} aria-expanded={drawer}><Icon name="menu" /></button>
          <Logo />
          {h.bar.search !== false && <button ref={field} type="button" onClick={openSearch} aria-haspopup="dialog" aria-expanded={search} title={t('Search ( / )')} className="mx-auto hidden h-11 w-full max-w-md items-stretch overflow-hidden rounded-md border-2 border-brand bg-surface text-left text-sm text-muted md:flex">
            <span className="flex min-w-0 flex-1 items-center truncate px-3.5">{v(h.bar, 'placeholder') || t('Search products…')}</span>
            <span className="grid w-9 place-items-center text-muted"><Icon name="mic" className="h-[1.1rem] w-[1.1rem]" /></span>
            <span className="flex items-center gap-1.5 bg-brand px-5 font-semibold text-white"><Icon name="search" className="h-4 w-4" strokeWidth={2} />{t('Search')}</span>
          </button>}
          <div className="ml-auto flex shrink-0 items-center lg:ml-0 lg:gap-1">
            <button ref={icon} type="button" className={`${round} ${h.bar.search !== false ? 'md:hidden' : ''}`} onClick={openSearch} aria-label={t('Search')}><Icon name="search" /></button>
            {h.bar.track !== false && <Link to="/track" className={util}><Icon name="truck" className="h-[1.4rem] w-[1.4rem]" strokeWidth={1.4} /><span className="text-[0.66rem] leading-none">{t('Track')}</span></Link>}
            {h.bar.wishlist !== false && feature('wishlist') && <Link to="/wishlist" className={util} aria-label={t('Wishlist ({0})', { 0: wishlist.count })}><Icon name="heart" className="h-[1.4rem] w-[1.4rem]" strokeWidth={1.4} /><span className="text-[0.66rem] leading-none">{t('Wishlist')}</span><Badge count={wishlist.count} /></Link>}
            <button type="button" onClick={cart.openCart} className={util} aria-label={t('Bag ({0} items)', { 0: cart.count })}><Icon name="bag" className="h-[1.4rem] w-[1.4rem]" strokeWidth={1.4} /><span className="text-[0.66rem] leading-none">{t('Bag')}</span><Badge count={cart.count} /></button>
            <button type="button" onClick={cart.openCart} className={`${round} -mr-2 lg:hidden`} aria-label={t('Bag ({0} items)', { 0: cart.count })}><Icon name="bag" /><Badge count={cart.count} /></button>
            {h.bar.account !== false && <AccountMenu user={user} first={first} />}
          </div>
        </div>
      </header>
    ),

    // store band: home page only
    band: () => (
        <div key="band" {...h.attrs('band')} className="mx-auto w-full max-w-[80rem] px-2 py-2 xl:px-0">
          <div className="flex items-center gap-3 rounded-lg px-3 py-2.5 text-white md:gap-5 md:px-5 md:py-4" style={{ background: 'linear-gradient(100deg, #100923 0%, #100923 58%, #2b1a2c 82%, #3d2a26 100%)' }}>
            <span className="grid h-11 w-11 shrink-0 place-items-center overflow-hidden rounded-full bg-[#fdf9f0] md:h-[4.5rem] md:w-[4.5rem]"><img src={BASE + '/uploads/brand/logo.jpg?v=2'} alt="" width="72" height="72" className="h-full w-full object-cover" /></span>
            <div className="min-w-0 flex-1">
              <p className="st-display truncate text-[0.95rem] !leading-tight text-white md:text-2xl">{v(h.band, 'title') || settings.store_name || 'SHE IGNITES ACTIVE & CO'}</p>
              <ul className="mt-2 hidden flex-wrap items-center gap-2 md:flex">
                {rows(h.band, 'chips').map((c, i) => <li key={i} className={`rounded-sm px-2 py-0.5 text-[0.74rem] ${i === 0 ? 'bg-white font-medium text-[#111]' : 'border border-white/35 text-white/90'}`}>{v(c, 'text')}</li>)}
                {v(h.band, 'tagline') && <li className="px-1 text-[0.74rem] text-white/60">{v(h.band, 'tagline')}</li>}
              </ul>
            </div>
            <div className="flex shrink-0 items-center gap-2">
              <span className="hidden sm:inline-flex">
                {contact.waLink && feature('whatsapp_button') ? <a href={contact.waLink} target="_blank" rel="noopener noreferrer" className={bandBtn}><Icon name="whatsapp" className="h-4 w-4" />WhatsApp</a> : <Link to="/contact" className={bandBtn}><Icon name="mail" className="h-4 w-4" />{t('Contact us')}</Link>}
              </span>
              <Link to="/track" className={bandBtn}><Icon name="truck" className="h-4 w-4" />{t('Track order')}</Link>
            </div>
          </div>
        </div>
    ),

    // menu row
    tabs: () => (
      <nav key="tabs" {...h.attrs('tabs')} aria-label={t('Main')} className={`canvas z-30 border-b border-line ${h.tabs.sticky === false ? 'relative' : under ? 'sticky top-[3.75rem] lg:top-[4.75rem]' : 'sticky top-0'}`} style={{ '--tab-h': (h.tabs.height || 50) + 'px', '--tab-size': (h.tabs.size || 14) / 16 + 'rem' }}>
        <ul ref={tabs} className={`no-scrollbar relative flex items-stretch overflow-x-auto px-2 md:px-5 lg:overflow-visible ${h.tabs.upper ? 'uppercase' : ''} ${h.tabs.align === 'center' ? 'lg:justify-center' : h.tabs.align === 'spread' ? 'lg:justify-between' : ''}`}>
          {menu.map((n, i) => {
            const cls = `h-11 items-center gap-1.5 whitespace-nowrap border-b-[3px] px-3 text-(length:--tab-size) transition-colors md:h-(--tab-h) md:px-4 ${n.on ? 'border-brand font-semibold text-ink' : n.accent ? 'border-transparent font-semibold text-brand' : 'border-transparent text-ink-soft hover:text-brand'}`
            const tag = n.tag && <span className="rounded-full bg-brand px-1.5 py-0.5 text-[0.6rem] font-bold leading-none text-white">{n.tag}</span>
            const panel = n.panel === 'categories' ? categories.length > 0 && <ShopMenuBody categories={categories} /> : n.panel === 'links' ? rows(n, 'links').length > 0 && <LinksPanel item={n} /> : null
            return (
              <li key={i} className="relative shrink-0">
                {panel && <span className={`st-tabmenu hidden lg:flex ${cls}`}><NavDropdown label={<>{n.name}{tag}</>} to={n.link} active={false} width={n.panel === 'categories' || n.image ? 'w-[26rem]' : 'w-64'}>{panel}</NavDropdown></span>}
                <Go to={n.link} aria-current={n.on ? 'page' : undefined} className={`flex ${panel ? 'lg:hidden' : ''} ${cls}`}>{n.name}{tag}</Go>
              </li>
            )
          })}
        </ul>
      </nav>
    ),
  }

  return (
    <>
      {h.style}
      {shows.map((k) => part[k] && part[k]())}

      {search && <SearchPanel onClose={() => setSearch(false)} trending={trending} categories={categories} anchor={anchor} />}
      {drawer && <MobileDrawer onClose={() => setDrawer(false)} categories={categories} user={user} contact={contact} path={path} query={query} />}
      <TabBar path={path} query={query} onMenu={() => setDrawer(true)} onSearch={openSearch} />
    </>
  )
}
