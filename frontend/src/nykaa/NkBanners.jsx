import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import Icon from '../components/Icon'
import { t } from '../i18n'

/** Internal links go through the router; external ones open normally. No link → plain block. */
function SlideLink({ to, label, children, className = '', tabIndex }) {
  const href = String(to || '').trim()
  if (!href) return <div className={className}>{children}</div>
  if (/^https?:\/\//i.test(href)) return <a href={href} aria-label={label} tabIndex={tabIndex} className={className}>{children}</a>
  return <Link to={href} aria-label={label} tabIndex={tabIndex} className={className}>{children}</Link>
}

/** One uploaded artwork: desktop image, optional mobile image, optional text overlay. */
function Artwork({ b, eager, onRatio }) {
  const report = (e) => {
    const img = e.currentTarget
    if (onRatio && img.naturalWidth > 0 && img.naturalHeight > 0) onRatio(img.naturalWidth / img.naturalHeight)
  }
  return (
    <>
      <picture>
        {b.image_mobile && <source media="(max-width: 767px)" srcSet={b.image_mobile} />}
        <img src={b.image} alt={b.title || ''} loading={eager ? 'eager' : 'lazy'} fetchPriority={eager ? 'high' : 'auto'} decoding={eager ? 'sync' : 'async'} draggable={false} onLoad={report} className="absolute inset-0 h-full w-full select-none object-cover" />
      </picture>
      {b.show_text && (b.title || b.subtitle || b.eyebrow) && (
        <div className="absolute inset-0 flex items-center bg-gradient-to-r from-black/65 via-black/25 to-transparent">
          <div className="container-x">
            <div className="max-w-[70%] text-white md:max-w-lg">
              {b.eyebrow && <p className="text-[0.7rem] font-bold uppercase tracking-[0.18em] text-white/90 md:text-xs">{b.eyebrow}</p>}
              {b.title && <p className="mt-1 text-2xl font-extrabold leading-tight md:text-5xl">{b.title}</p>}
              {b.subtitle && <p className="mt-1.5 line-clamp-2 text-sm font-medium text-white/90 md:mt-3 md:text-lg">{b.subtitle}</p>}
              {b.link && <span className="mt-3 inline-flex h-9 items-center gap-1 rounded-full bg-surface px-4 text-[0.82rem] font-bold text-brand shadow-soft md:mt-5 md:h-11 md:px-6 md:text-sm">{b.cta_text || t('Shop now')} <span className="nudge">→</span></span>}
            </div>
          </div>
        </div>
      )}
    </>
  )
}

/**
 * Crossfading image slider: autoplay (pauses on hover, focus and touch), swipe, dots and
 * round arrows on hover. The box reserves the artwork's ratio so nothing shifts.
 */
function BannerSlider({ items, ratio, interval = 5000, rounded = false, label }) {
  const [i, setI] = useState(0)
  const [natural, setNatural] = useState(null)
  const paused = useRef(false)
  const touch = useRef(null)
  const n = items.length
  const go = (d) => setI((x) => (x + d + n) % n)

  useEffect(() => { if (i >= n) setI(0) }, [i, n])
  useEffect(() => {
    if (n < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    const t = setInterval(() => { if (!paused.current && !document.hidden) setI((x) => (x + 1) % n) }, interval)
    return () => clearInterval(t)
  }, [n, interval])

  const pause = (v) => () => { paused.current = v }
  const onTouchStart = (e) => { paused.current = true; touch.current = e.touches[0].clientX }
  const onTouchEnd = (e) => {
    paused.current = false
    if (touch.current === null) return
    const dx = e.changedTouches[0].clientX - touch.current
    touch.current = null
    if (Math.abs(dx) > 40) go(dx < 0 ? 1 : -1)
  }
  const arrow = 'absolute top-1/2 z-10 hidden h-10 w-10 -translate-y-1/2 place-items-center rounded-full bg-surface/90 text-ink opacity-0 shadow-soft transition-all duration-200 hover:bg-surface hover:text-brand focus-visible:opacity-100 group-hover/banner:opacity-100 md:grid'

  return (
    <div
      className={`group/banner relative w-full overflow-hidden bg-tile ${rounded ? 'rounded-xl md:rounded-2xl' : ''}`}
      style={{ aspectRatio: String(natural || ratio) }}
      onMouseEnter={pause(true)}
      onMouseLeave={pause(false)}
      onFocus={pause(true)}
      onBlur={pause(false)}
      onTouchStart={onTouchStart}
      onTouchEnd={onTouchEnd}
      onKeyDown={(e) => { if (n > 1 && e.key === 'ArrowRight') go(1); if (n > 1 && e.key === 'ArrowLeft') go(-1) }}
      role="group"
      aria-roledescription="carousel"
      aria-label={label}
    >
      {items.map((b, idx) => (
        <SlideLink key={b.id || idx} to={b.link} label={b.title || undefined} tabIndex={idx === i ? 0 : -1} className={`group absolute inset-0 block transition-opacity duration-700 ease-out ${idx === i ? 'z-[1] opacity-100' : 'pointer-events-none opacity-0'}`}>
          <Artwork b={b} eager={idx === 0} onRatio={idx === i ? setNatural : undefined} />
        </SlideLink>
      ))}
      {n > 1 && (
        <>
          <button type="button" onClick={() => go(-1)} aria-label={t('Previous banner')} className={`${arrow} left-3`}><Icon name="chevron-left" className="h-5 w-5" /></button>
          <button type="button" onClick={() => go(1)} aria-label={t('Next banner')} className={`${arrow} right-3`}><Icon name="chevron-right" className="h-5 w-5" /></button>
          <div className="absolute inset-x-0 bottom-2.5 z-10 flex justify-center gap-1.5 md:bottom-4">
            {items.map((b, idx) => (
              <button key={b.id || idx} type="button" onClick={() => setI(idx)} aria-label={t('Show banner {0}', { 0: idx + 1 })} aria-current={idx === i} className={`relative h-1.5 overflow-hidden rounded-full transition-all duration-300 ${idx === i ? 'w-7 bg-white/45' : 'w-1.5 bg-surface/70 hover:bg-surface'}`}>
                {idx === i && <span key={i} className="absolute inset-0 origin-left rounded-full bg-surface" style={{ animation: `progress ${interval}ms linear both` }} />}
              </button>
            ))}
          </div>
        </>
      )}
    </div>
  )
}

/** Uses the mobile artwork's shape below 768px when a mobile image exists. */
function useRatio(items, desktop, mobile) {
  const [phone, setPhone] = useState(() => window.matchMedia('(max-width: 767px)').matches)
  useEffect(() => {
    const mq = window.matchMedia('(max-width: 767px)')
    const on = () => setPhone(mq.matches)
    mq.addEventListener('change', on)
    return () => mq.removeEventListener('change', on)
  }, [])
  return phone && items.some((b) => b.image_mobile) ? mobile : desktop
}

const usable = (list) => (Array.isArray(list) ? list.filter((b) => b && b.image) : [])

/** `main_banner`: full-width artwork slider directly under the header. */
export function MainBanner({ banners }) {
  const items = usable(banners)
  const ratio = useRatio(items, 2.35, 0.8)
  if (!items.length) return null
  // keyed by breakpoint so the measured ratio resets when the artwork switches
  return <section aria-label={t('Featured')}><BannerSlider key={ratio} items={items} ratio={ratio} interval={5000} label={t('Featured banners')} /></section>
}

/** `offer_strip`: a thin image strip touching the main banner; several rotate with a vertical slide. */
export function OfferStrip({ banners }) {
  const items = usable(banners)
  const [i, setI] = useState(0)
  const [natural, setNatural] = useState(null)
  const ratio = useRatio(items, 12.8, 5)
  const n = items.length
  useEffect(() => {
    if (n < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    const t = setInterval(() => { if (!document.hidden) setI((x) => (x + 1) % n) }, 4000)
    return () => clearInterval(t)
  }, [n])
  useEffect(() => { setNatural(null) }, [ratio])
  if (!n) return null
  const b = items[i % n]
  return (
    <section aria-label={t('Offer')} className="relative w-full overflow-hidden bg-tile" style={{ aspectRatio: String(natural || ratio) }}>
      <SlideLink key={b.id || i} to={b.link} label={b.title || undefined} className={`group absolute inset-0 block ${n > 1 ? 'slide-vert' : ''}`}>
        <Artwork b={b} eager onRatio={setNatural} />
      </SlideLink>
    </section>
  )
}

/** `wide_banner`: a slim rounded banner inside the page container (a slider when there are several). */
export function WideBanner({ banners }) {
  const items = usable(banners)
  const ratio = useRatio(items, 4.82, 2)
  if (!items.length) return null
  return <section className="container-x mt-9" aria-label={t('Promotion')}><BannerSlider key={ratio} items={items} ratio={ratio} interval={5500} rounded label={t('Promotions')} /></section>
}
