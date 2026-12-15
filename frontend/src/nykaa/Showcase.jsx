import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import Icon from '../components/Icon'
import { WishButton } from '../components/ProductCard'
import { WideBanner } from './NkBanners'
import { money } from '../lib/format'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'

const DESIGN = { tag_left: '#New product', tag_right: '#New Arrival', phone_title: 'New Arrival', label_left: 'LOOKBOOK', label_right: 'NEW', show_date: true, autoplay: true, interval: 3500, bg: '#ffffff', frame_color: '#111111', text_color: '#1c1c1e', accent: '', banner_place: 'above' }
const isHex = (c) => /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(String(c || '').trim())
const isPlaceholder = (p) => /\/products\/ph-/.test(String(p.image || ''))

/** iPhone mockup drawn as one image over the screen: titanium band, black bezel, dynamic island, side buttons, glass sheen. */
function IphoneMockup() {
  const mix = (pct, tone) => ({ stopColor: `color-mix(in srgb, var(--sc-frame, #111) ${pct}%, ${tone})` })
  return (
    <svg className="sc-mock" viewBox="0 0 300 560" aria-hidden="true" focusable="false">
      <defs>
        <linearGradient id="sc-ti" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" style={mix(50, '#e3e4e8')} /><stop offset=".22" style={mix(100, '#000')} /><stop offset=".5" style={mix(74, '#9a9da4')} /><stop offset=".78" style={mix(100, '#000')} /><stop offset="1" style={mix(50, '#e3e4e8')} />
        </linearGradient>
        <linearGradient id="sc-sheen" x1="0" y1="0" x2="1" y2="1"><stop offset=".36" stopColor="#fff" stopOpacity="0" /><stop offset=".46" stopColor="#fff" stopOpacity=".09" /><stop offset=".56" stopColor="#fff" stopOpacity="0" /></linearGradient>
        <radialGradient id="sc-lens" cx=".35" cy=".35" r=".7"><stop offset="0" stopColor="#30415f" /><stop offset="1" stopColor="#06080d" /></radialGradient>
        <mask id="sc-cut"><rect width="300" height="560" fill="#fff" /><rect x="17" y="14" width="266" height="532" rx="36" fill="#000" /></mask>
      </defs>
      <g fill="url(#sc-ti)"><rect x="0" y="98" width="5" height="24" rx="2" /><rect x="0" y="142" width="5" height="44" rx="2" /><rect x="0" y="198" width="5" height="44" rx="2" /><rect x="295" y="164" width="5" height="72" rx="2" /></g>
      <g mask="url(#sc-cut)">
        <rect x="3" y="0" width="294" height="560" rx="52" fill="url(#sc-ti)" />
        <rect x="7.5" y="4.5" width="285" height="551" rx="47.5" fill="#050506" />
      </g>
      <rect x="3.5" y=".5" width="293" height="559" rx="51.5" fill="none" stroke="#fff" strokeOpacity=".16" />
      <rect x="17" y="14" width="266" height="532" rx="36" fill="url(#sc-sheen)" />
      <rect x="107" y="25" width="86" height="25" rx="12.5" fill="#000" /><circle cx="177" cy="37.5" r="4.2" fill="url(#sc-lens)" />
    </svg>
  )
}

/** Side tile: the photo fills a 3:4 box; swatches and the heart float over its top corners. */
function Tile({ product: p, design, wish, dir, onMoved }) {
  const colors = Array.isArray(p.colors) ? p.colors.slice(0, 5) : []
  return (
    <div key={p.id || p.slug} className="sc-in" style={{ '--from': dir >= 0 ? '14px' : '-14px' }}>
      <div className="sc-tile group">
        <Link to={`/product/${p.slug}`} draggable={false} onClick={onMoved} aria-label={p.name} className="absolute inset-0 block">
          <img src={p.image} alt={p.name} loading="lazy" decoding="async" draggable={false} className="h-full w-full object-cover object-top transition-transform duration-700 group-hover:scale-105" />
          <span className="sc-info"><span className="line-clamp-1 text-[0.8rem] font-semibold">{p.name}</span><span className="text-[0.8rem] font-bold">{money(p.price)}{Number(p.mrp) > Number(p.price) && <span className="ml-1.5 text-[0.7rem] font-normal line-through opacity-75">{money(p.mrp)}</span>}</span><span className="mt-1.5 inline-flex h-7 items-center rounded-full bg-white px-3 text-[0.7rem] font-bold text-[#1c1c1e]">{t('View')}</span></span>
        </Link>
        {colors.length > 0 && <span className="sc-frost absolute left-2 top-2 z-[2] flex flex-col gap-[3px] rounded-lg p-1.5" aria-label={t('{0} colours', { 0: colors.length })}>{colors.map((c) => <span key={c.name} title={c.name} className="block h-[5px] w-3.5 rounded-full ring-1 ring-black/10" style={{ background: c.hex || '#ccc' }} />)}</span>}
        {wish && <WishButton product={p} className="sc-frost absolute right-2 top-2 z-[2] h-[2.125rem] w-[2.125rem] rounded-[0.6rem]" iconClass="h-4 w-4" />}
      </div>
      <p className="sc-labels" style={{ color: 'var(--sc-text)' }}><span>{design.label_left}</span><span style={{ color: 'var(--sc-accent-text, var(--sc-accent))' }}>{design.label_right}</span></p>
    </div>
  )
}

/**
 * "Phone showcase": the centre product fills the screen of an iPhone mockup, with product tiles on
 * both sides. Arrows, dots, swipe, arrow keys and autoplay move through the products in a loop.
 */
export default function Showcase({ showcase }) {
  const { feature } = useStore()
  const raw = (showcase && showcase.design) || {}
  const d = { ...DESIGN, ...Object.fromEntries(Object.entries(raw).filter(([, v]) => v !== null && v !== undefined && v !== '')) }
  let items = ((showcase && Array.isArray(showcase.items) && showcase.items) || []).filter((p) => p && p.slug && p.image)
  // placeholder artwork looks poor at this size: with enough real photos, leave it out
  const real = items.filter((p) => !isPlaceholder(p))
  if (real.length >= 4) items = real
  items = items.slice(0, 12)
  const n = items.length
  const [active, setActive] = useState(0)
  const [dir, setDir] = useState(1)
  const root = useRef(null)
  const hold = useRef(false)
  const visible = useRef(true)
  const drag = useRef(null)
  const moved = useRef(false)
  const go = (step) => { setDir(step); setActive((a) => (a + step + n) % n) }

  // autoplay: pauses on hover, focus and touch, while off-screen, and for reduced motion
  useEffect(() => {
    if (!d.autoplay || n < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    const io = new IntersectionObserver((e) => { visible.current = e[0].isIntersecting }, { threshold: 0.3 })
    if (root.current) io.observe(root.current)
    const timer = setInterval(() => { if (!hold.current && visible.current && !document.hidden) { setDir(1); setActive((a) => (a + 1) % n) } }, Math.max(1500, Number(d.interval) || 3500))
    return () => { clearInterval(timer); io.disconnect() }
  }, [d.autoplay, d.interval, n])
  if (!n) return null

  const custom = isHex(d.bg) && !/^#f{3}(f{3})?$/i.test(d.bg.trim())
  const vars = {
    '--sc-bg': custom ? d.bg : 'var(--color-surface)',
    '--sc-text': isHex(d.text_color) && (custom || d.text_color.toLowerCase() !== '#1c1c1e') ? d.text_color : 'var(--color-ink)',
    '--sc-frame': isHex(d.frame_color) ? d.frame_color : '#111111', '--sc-accent': isHex(d.accent) ? d.accent : 'var(--color-brand)',
  }
  const at = (k) => items[(((active + k) % n) + n) % n]
  // with few products the same one would repeat beside itself: show only as many side tiles as fit
  const sides = n >= 5 ? 2 : n >= 3 ? 1 : 0
  const cur = items[active]
  const onDown = (e) => { hold.current = true; drag.current = e.clientX; moved.current = false }
  const onUp = (e) => {
    if (drag.current === null) return
    const dx = e.clientX - drag.current
    drag.current = null
    if (e.pointerType !== 'mouse') hold.current = false
    if (Math.abs(dx) > 36) { moved.current = true; go(dx < 0 ? 1 : -1) }
  }
  const guard = (e) => { if (moved.current) { e.preventDefault(); moved.current = false } }
  const banner = showcase && showcase.banner && showcase.banner.image && d.banner_place !== 'none' ? <div className="sc-banner"><WideBanner banners={[showcase.banner]} /></div> : null
  const arrow = 'sc-arrow z-10 hidden h-11 w-11 shrink-0 place-items-center rounded-full bg-surface text-ink shadow-soft ring-1 ring-line transition-colors hover:text-brand md:grid'
  const wish = feature('wishlist')

  return (
    <div className="mt-9" style={vars}>
      {d.banner_place === 'above' && banner}
      <section ref={root} className={`container-x ${banner && d.banner_place === 'above' ? 'mt-3' : ''}`} aria-roledescription="carousel" aria-label={d.phone_title}>
        <div className="sc-band" onMouseEnter={() => { hold.current = true }} onMouseLeave={() => { hold.current = false; drag.current = null }} onFocus={() => { hold.current = true }} onBlur={() => { hold.current = false }} onKeyDown={(e) => { if (e.key === 'ArrowRight') go(1); if (e.key === 'ArrowLeft') go(-1) }}>
          <div className="flex items-start justify-between px-5 text-[0.82rem] font-light tracking-tight md:px-8 md:text-lg" style={{ color: 'var(--sc-text)' }}><span>{d.tag_left}</span><span>{d.tag_right}</span></div>

          <div className="sc-row" onPointerDown={onDown} onPointerUp={onUp} onPointerCancel={() => { drag.current = null; hold.current = false }}>
            <button type="button" onClick={() => go(-1)} aria-label={t('Previous')} className={arrow}><Icon name="chevron-left" className="h-5 w-5" /></button>
            <div className="sc-track">
              {sides > 1 && <div className="sc-slot is-outer"><Tile key={at(-2).slug} product={at(-2)} design={d} wish={wish} dir={dir} onMoved={guard} /></div>}
              {sides > 0 && <div className="sc-slot is-inner"><Tile key={at(-1).slug} product={at(-1)} design={d} wish={wish} dir={dir} onMoved={guard} /></div>}

              <div className="sc-iphone">
                <div className="sc-screen">
                  <Link key={cur.slug} to={`/product/${cur.slug}`} draggable={false} onClick={guard} aria-label={cur.name} className="sc-shot absolute inset-0 block"><img src={cur.image} alt={cur.name} draggable={false} decoding="async" className="h-full w-full object-cover object-top" /></Link>
                  <div className="pointer-events-none absolute inset-x-0 top-0 h-[30%] bg-gradient-to-b from-black/45 to-transparent" />
                  <div className="pointer-events-none absolute inset-x-0 bottom-0 h-[44%] bg-gradient-to-t from-black/80 via-black/40 to-transparent" />
                  <p key={'t' + active} className="pointer-events-none absolute inset-x-0 top-[11.5%] flex animate-fade-in items-center justify-center gap-1.5 text-[0.8rem] font-bold text-white drop-shadow"><Icon name={cur.new_arrival ? 'spark' : 'bag'} className="h-3.5 w-3.5" />{d.phone_title}</p>
                  <div key={'b' + active} className="pointer-events-none absolute inset-x-0 bottom-0 animate-fade-up px-4 pb-6 text-white" style={{ animationDuration: '.4s' }}>
                    <div className="flex items-end justify-between gap-2">
                      <div className="min-w-0"><p className="truncate text-[0.9rem] font-semibold">{cur.name}</p><p className="text-[0.9rem] font-bold">{money(cur.price)}{Number(cur.mrp) > Number(cur.price) && <span className="ml-1.5 text-xs font-normal line-through opacity-75">{money(cur.mrp)}</span>}</p></div>
                      <Link to={`/product/${cur.slug}`} onClick={guard} className="pointer-events-auto inline-flex h-8 shrink-0 items-center rounded-full bg-white px-3 text-[0.72rem] font-bold text-[#1c1c1e] shadow-soft transition-transform hover:scale-105">{t('Shop now')}</Link>
                    </div>
                  </div>
                </div>
                <IphoneMockup />
              </div>

              {sides > 0 && <div className="sc-slot is-inner"><Tile key={at(1).slug} product={at(1)} design={d} wish={wish} dir={dir} onMoved={guard} /></div>}
              {sides > 1 && <div className="sc-slot is-outer"><Tile key={at(2).slug} product={at(2)} design={d} wish={wish} dir={dir} onMoved={guard} /></div>}
            </div>
            <button type="button" onClick={() => go(1)} aria-label={t('Next')} className={arrow}><Icon name="chevron-right" className="h-5 w-5" /></button>
          </div>

          <div className="mt-[22px] flex justify-center gap-1.5">
            {items.map((p, i) => <button key={p.id || p.slug} type="button" onClick={() => { setDir(i >= active ? 1 : -1); setActive(i) }} aria-label={`${i + 1} / ${n}`} aria-current={i === active} className={`h-1.5 rounded-full transition-all duration-300 ${i === active ? 'w-6' : 'w-1.5 opacity-30'}`} style={{ background: i === active ? 'var(--sc-accent)' : 'var(--sc-text)' }} />)}
          </div>
        </div>
      </section>
      {d.banner_place === 'below' && banner && <div className="mt-3">{banner}</div>}
    </div>
  )
}
