import { Component, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link } from 'react-router'
import Icon from './Icon'
import { LogoLoader } from './Logo'
import { money } from '../lib/format'
import { useEscape, useFocusTrap, useInView, useLockScroll } from '../lib/hooks'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/* ------------------------------------------------------------------ buttons */

/**
 * Pill call-to-action. Renders <Link> for `to`, <a> for `href`, else <button>.
 * Variants: brand (solid accent) · light (white, accent text, arrow) · outline · ink · ghost (on dark).
 * It is `inline-flex`; to hide it responsively wrap it in a <span className="hidden …">.
 */
export function PillButton({ to, href, children, variant = 'brand', icon, size = 'md', className = '', loading = false, ...rest }) {
  const variants = {
    brand: 'bg-brand text-white hover:bg-brand-dark shadow-soft',
    ink: 'bg-night text-white hover:bg-night-soft',
    light: 'bg-surface text-brand border border-line hover:border-brand',
    outline: 'bg-surface text-brand border border-brand hover:bg-brand hover:text-white',
    ghost: 'bg-transparent text-white border border-white/70 hover:bg-surface hover:text-ink',
  }
  const sizes = { sm: 'h-9 px-4 text-[0.82rem] gap-1.5', md: 'h-11 px-6 text-sm gap-2', lg: 'h-12 px-8 text-[0.95rem] gap-2' }
  const arrow = icon === undefined ? (variant === 'light' || variant === 'outline' || variant === 'ghost' ? 'arrow-right' : null) : icon
  const cls = `group inline-flex items-center justify-center rounded-full font-bold transition-colors duration-200 disabled:opacity-60 ${variants[variant] || variants.brand} ${sizes[size]} ${className}`
  const inner = (
    <>
      <span>{children}</span>
      {loading ? <Spinner className="h-4 w-4" /> : arrow ? <Icon name={arrow} className="nudge h-4 w-4 shrink-0" strokeWidth={2} /> : null}
    </>
  )
  if (to) return <Link to={to} className={cls} {...rest}>{inner}</Link>
  if (href) return <a href={href} className={cls} {...rest}>{inner}</a>
  return <button type="button" className={cls} disabled={loading || rest.disabled} {...rest}>{inner}</button>
}

/** Pill button for forms and actions. */
export function Button({ children, variant = 'brand', className = '', loading = false, ...rest }) {
  const variants = {
    brand: 'bg-brand text-white hover:bg-brand-dark',
    ink: 'bg-night text-white hover:bg-night-soft',
    outline: 'bg-surface text-brand border border-brand hover:bg-brand hover:text-white',
    soft: 'bg-tile text-ink hover:bg-line',
    danger: 'bg-surface text-danger border border-danger hover:bg-danger hover:text-white',
  }
  return (
    <button type="button" className={`inline-flex h-11 items-center justify-center gap-2 rounded-full px-6 text-sm font-bold transition-colors disabled:opacity-50 ${variants[variant]} ${className}`} disabled={loading || rest.disabled} {...rest}>
      {loading && <Spinner className="h-4 w-4" />}
      {children}
    </button>
  )
}

export function Spinner({ className = 'h-5 w-5' }) {
  return (
    <svg className={`animate-spin ${className}`} viewBox="0 0 24 24" fill="none" aria-label={t('Loading')} role="img">
      <circle cx="12" cy="12" r="9" stroke="currentColor" strokeOpacity=".25" strokeWidth="3" />
      <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
    </svg>
  )
}

export function PageLoader({ label = t('Loading') }) {
  return (
    <LogoLoader label={label} />
  )
}

/* ------------------------------------------------------------------ layout bits */

/** Bold sentence-case section title, left-aligned, with an optional "view all" link. */
export function SectionHeading({ title, eyebrow, text, to, more = t('View all'), align = 'left', as: Tag = 'h2', className = '', children }) {
  const centered = align === 'center'
  return (
    <div className={`mb-4 flex gap-4 ${centered ? 'flex-col items-center text-center' : 'items-end justify-between'} ${className}`}>
      <div className="min-w-0">
        <Tag className="text-[1.3rem] font-bold text-ink md:text-[1.45rem]">{title}</Tag>
        {(eyebrow || text) && <p className="mt-0.5 text-sm text-muted">{eyebrow || text}</p>}
      </div>
      {to && <Link to={to} className="group shrink-0 text-sm font-semibold text-brand hover:underline">{more} <span className="nudge">→</span></Link>}
      {children}
    </div>
  )
}

/** Scroll-reveal wrapper. `stagger` animates the direct children one after another. */
export function Reveal({ children, delay = 0, className = '', as: Tag = 'div', style, stagger = false, ...rest }) {
  const ref = useInView()
  return <Tag ref={ref} className={`${stagger ? 'stagger' : 'reveal'} ${className}`} style={stagger ? style : { ...style, '--reveal-delay': delay + 'ms' }} {...rest}>{children}</Tag>
}

/** <img> that fades in when decoded. Put it inside a box with a reserved aspect ratio. */
export function Img({ className = '', alt = '', onLoad, ...rest }) {
  const [loaded, setLoaded] = useState(false)
  const ref = useRef(null)
  useEffect(() => { if (ref.current && ref.current.complete && ref.current.naturalWidth > 0) setLoaded(true) }, [rest.src])
  return <img ref={ref} alt={alt} className={`img-fade ${loaded ? 'loaded' : ''} ${className}`} onLoad={(e) => { setLoaded(true); if (onLoad) onLoad(e) }} onError={() => setLoaded(true)} {...rest} />
}

export function Breadcrumbs({ items, className = '' }) {
  return (
    <nav aria-label={t('Breadcrumb')} className={`flex flex-wrap items-center gap-1 text-xs text-muted ${className}`}>
      {items.map((it, i) => (
        <span key={i} className="flex min-w-0 items-center gap-1">
          {i > 0 && <Icon name="chevron-right" className="h-3 w-3 shrink-0" />}
          {it.to ? <Link to={it.to} className="hover:text-brand">{it.label}</Link> : <span className="max-w-[60vw] truncate font-medium text-ink" aria-current="page">{it.label}</span>}
        </span>
      ))}
    </nav>
  )
}

/** Inner-page header: breadcrumb, bold title, optional sub line. */
export function PageHeader({ eyebrow, title, text, crumbs, children }) {
  return (
    <header className="container-x pb-1 pt-4 md:pt-5">
      {crumbs && <Breadcrumbs items={crumbs} />}
      <h1 className="mt-3 text-2xl font-bold text-ink md:text-[1.75rem]">{title}</h1>
      {(eyebrow || text) && <p className="mt-1 max-w-2xl text-sm text-muted">{text || eyebrow}</p>}
      {children}
    </header>
  )
}

export function EmptyState({ icon = 'bag', title, text, children }) {
  return (
    <div className="mx-auto flex max-w-md flex-col items-center py-14 text-center">
      <span className="grid h-20 w-20 place-items-center rounded-full bg-tile text-brand"><Icon name={icon} className="h-8 w-8" strokeWidth={1.4} /></span>
      <h2 className="mt-5 text-xl font-bold md:text-2xl">{title}</h2>
      {text && <p className="mt-2 text-sm text-muted">{text}</p>}
      {children && <div className="mt-6 flex flex-wrap justify-center gap-3">{children}</div>}
    </div>
  )
}

/** White rounded card used across inner pages. */
export function Card({ children, className = '', as: Tag = 'section', ...rest }) {
  return <Tag className={`rounded-2xl border border-line bg-surface ${className}`} {...rest}>{children}</Tag>
}

/* ------------------------------------------------------------------ data display */

export function Stars({ value = 0, size = 'h-4 w-4', className = '' }) {
  const v = Math.max(0, Math.min(5, Number(value) || 0))
  return (
    <span className={`relative inline-flex ${className}`} role="img" aria-label={t('{0} out of 5 stars', { 0: v.toFixed(1) })}>
      <span className="flex text-line">{[0, 1, 2, 3, 4].map((i) => <Icon key={i} name="star" fill className={size} strokeWidth={0} />)}</span>
      <span className="absolute inset-0 flex overflow-hidden text-[#f5a623]" style={{ width: `${(v / 5) * 100}%` }}>
        {[0, 1, 2, 3, 4].map((i) => <Icon key={i} name="star" fill className={`${size} shrink-0`} strokeWidth={0} />)}
      </span>
    </span>
  )
}

/** Compact green rating pill: "4.6 ★". */
export function RatingPill({ value, count, className = '' }) {
  if (!value) return null
  return (
    <span className={`inline-flex items-center gap-1.5 text-xs text-muted ${className}`}>
      <span className="inline-flex items-center gap-0.5 rounded bg-ok px-1.5 py-0.5 font-bold text-white">{Number(value).toFixed(1)}<Icon name="star" fill strokeWidth={0} className="h-3 w-3" /></span>
      {count !== undefined && count !== null && <span>({count})</span>}
    </span>
  )
}

export function StarInput({ value, onChange }) {
  const [hover, setHover] = useState(0)
  return (
    <div className="flex gap-1" role="radiogroup" aria-label={t('Your rating')}>
      {[1, 2, 3, 4, 5].map((n) => (
        <button key={n} type="button" role="radio" aria-checked={value === n} aria-label={t('{0} star{1}', { 0: n, 1: n > 1 ? 's' : '' })} onMouseEnter={() => setHover(n)} onMouseLeave={() => setHover(0)} onClick={() => onChange(n)} className={`transition-transform hover:scale-110 ${(hover || value) >= n ? 'text-[#f5a623]' : 'text-line'}`}>
          <Icon name="star" fill strokeWidth={0} className="h-8 w-8" />
        </button>
      ))}
    </div>
  )
}

/** Bold price, struck MRP and a green "% off". */
export function Price({ price, mrp, className = '', size = 'md' }) {
  const off = Number(mrp) > Number(price) ? Math.round(100 - (Number(price) / Number(mrp)) * 100) : 0
  const sz = size === 'lg' ? 'text-[1.7rem]' : size === 'sm' ? 'text-sm' : 'text-[0.95rem]'
  const sub = size === 'lg' ? 'text-base' : 'text-xs'
  return (
    <span className={`inline-flex flex-wrap items-baseline gap-x-1.5 ${className}`}>
      {off > 0 && size !== 'lg' && <span className={`price-mrp text-muted line-through ${sub}`}>{money(mrp)}</span>}
      <span className={`price-now font-bold text-ink ${sz}`}>{money(price)}</span>
      {off > 0 && size === 'lg' && <span className={`price-mrp text-muted line-through ${sub}`}>{money(mrp)}</span>}
      {off > 0 && <span className={`price-off font-semibold text-ok ${sub}`}>{tx('{0}% off', { 0: off })}</span>}
    </span>
  )
}

export function QtyStepper({ value, onChange, min = 1, max = 10, size = 'md', label = t('Quantity') }) {
  const h = size === 'sm' ? 'h-8' : 'h-11'
  const w = size === 'sm' ? 'w-8' : 'w-10'
  return (
    <div className={`inline-flex items-center rounded-full border border-line bg-surface ${h}`} role="group" aria-label={label}>
      <button type="button" className={`grid ${w} h-full place-items-center rounded-full text-ink hover:text-brand disabled:opacity-30`} onClick={() => onChange(Math.max(min, value - 1))} disabled={value <= min} aria-label={t('Decrease quantity')}><Icon name="minus" className="h-4 w-4" /></button>
      <span className="min-w-6 text-center text-sm font-semibold tabular-nums" aria-live="polite">{value}</span>
      <button type="button" className={`grid ${w} h-full place-items-center rounded-full text-ink hover:text-brand disabled:opacity-30`} onClick={() => onChange(Math.min(max, value + 1))} disabled={value >= max} aria-label={t('Increase quantity')}><Icon name="plus" className="h-4 w-4" /></button>
    </div>
  )
}

/* ------------------------------------------------------------------ overlays */

/** Overlays render at the end of <body> so no transformed or clipped ancestor can trap them. */
export function Portal({ children }) {
  return createPortal(children, document.body)
}

/** Centred modal (scales in); a bottom sheet on phones. Traps focus and restores it on close. */
export function Modal({ open, onClose, title, children, wide = false, footer }) {
  useLockScroll(open)
  useEscape(onClose, open)
  const trap = useFocusTrap(open)
  if (!open) return null
  return (
    <Portal>
    <div className="fixed inset-0 z-[70] flex items-end justify-center sm:items-center sm:p-6">
      <div className="absolute inset-0 bg-black/50 animate-fade-in" onClick={onClose} aria-hidden="true" />
      <div ref={trap} role="dialog" aria-modal="true" aria-label={title} className={`relative flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-3xl bg-surface shadow-lift animate-slide-up sm:animate-pop sm:rounded-2xl ${wide ? 'sm:max-w-3xl' : 'sm:max-w-lg'}`}>
        <div className="flex items-center justify-between gap-4 border-b border-line px-5 py-3.5">
          <h2 className="text-lg font-bold">{title}</h2>
          <button onClick={onClose} aria-label={t('Close')} className="grid h-9 w-9 place-items-center rounded-full bg-tile text-ink transition-colors hover:bg-line"><Icon name="x" className="h-4 w-4" /></button>
        </div>
        <div className="overflow-y-auto p-5">{children}</div>
        {footer && <div className="border-t border-line bg-surface p-4">{footer}</div>}
      </div>
    </div>
    </Portal>
  )
}

/** Right-hand slide-over panel (cart). */
export function Drawer({ open, onClose, title, children, footer, side = 'right', label, narrow = false }) {
  useLockScroll(open)
  useEscape(onClose, open)
  const trap = useFocusTrap(open)
  if (!open) return null
  return (
    <Portal>
    <div className="fixed inset-0 z-[65]">
      <div className="absolute inset-0 bg-black/50 animate-fade-in" onClick={onClose} aria-hidden="true" />
      <aside ref={trap} role="dialog" aria-modal="true" aria-label={label || (typeof title === 'string' ? title : t('Panel'))} className={`absolute inset-y-0 flex flex-col bg-surface shadow-lift ${narrow ? 'w-[70vw] min-w-[15rem] sm:w-full sm:max-w-md' : 'w-full max-w-md'} ${side === 'right' ? 'right-0 animate-slide-in' : 'left-0 animate-slide-in-left'}`}>
        <div className={`flex items-center justify-between gap-3 border-b border-line px-5 py-3.5 ${narrow ? 'max-sm:gap-2 max-sm:px-3 max-sm:py-3' : ''}`}>
          <h2 className={`text-lg font-bold ${narrow ? 'max-sm:text-base max-sm:leading-tight' : ''}`}>{title}</h2>
          <button onClick={onClose} aria-label={t('Close')} className="grid h-9 w-9 place-items-center rounded-full bg-tile text-ink transition-colors hover:bg-line"><Icon name="x" className="h-4 w-4" /></button>
        </div>
        <div className="flex min-h-0 flex-1 flex-col">{children}</div>
        {footer}
      </aside>
    </div>
    </Portal>
  )
}

/* ------------------------------------------------------------------ forms */

export function Field({ label, error, hint, children, className = '' }) {
  return (
    <label className={`block ${className}`}>
      {label && <span className="label">{label}</span>}
      {children}
      {error ? <span className="mt-1 block text-xs font-medium text-danger" role="alert">{error}</span> : hint ? <span className="mt-1 block text-xs text-muted">{hint}</span> : null}
    </label>
  )
}

export function Checkbox({ checked, onChange, children, className = '' }) {
  return (
    <label className={`flex cursor-pointer items-start gap-2.5 text-sm text-ink-soft ${className}`}>
      <input type="checkbox" checked={checked} onChange={onChange} className="mt-0.5 h-4 w-4 shrink-0 accent-[var(--color-brand)]" />
      <span>{children}</span>
    </label>
  )
}

export function Notice({ type = 'info', children, className = '' }) {
  const tone = { info: 'bg-tile text-ink-soft', error: 'bg-danger-tint text-danger', success: 'bg-ok-tint text-ok', warn: 'bg-warn-tint text-warn' }[type]
  const icon = { info: 'spark', error: 'alert', success: 'check', warn: 'alert' }[type]
  return (
    <div className={`flex items-start gap-2.5 rounded-xl px-4 py-3 text-sm font-medium ${tone} ${className}`} role={type === 'error' ? 'alert' : 'status'}>
      <Icon name={icon} className="mt-0.5 h-4 w-4 shrink-0" />
      <div className="min-w-0">{children}</div>
    </div>
  )
}

/** Microphone toggle for voice input; pulses in the accent colour while listening. */
export function MicButton({ voice, className = '', label = t('Search by voice') }) {
  if (!voice || !voice.supported) return null
  return (
    <button type="button" onClick={voice.toggle} aria-label={label} aria-pressed={voice.listening} title={voice.listening ? t('Stop listening') : label} className={`grid h-8 w-8 shrink-0 place-items-center rounded-full transition-colors ${voice.listening ? 'mic-live' : 'text-ink-soft hover:bg-surface hover:text-brand'} ${className}`}>
      <Icon name="mic" className="h-[1.05rem] w-[1.05rem]" strokeWidth={1.8} />
    </button>
  )
}

/* ------------------------------------------------------------------ disclosure */

/** Height-animated panel (accordion body, expandable sections). */
export function Collapse({ open, children, className = '' }) {
  return (
    <div className={`grid transition-[grid-template-rows,opacity] duration-300 ease-out ${open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'}`} aria-hidden={!open} inert={!open}>
      <div className={`min-h-0 overflow-hidden ${className}`}>{children}</div>
    </div>
  )
}

export function Accordion({ title, children, defaultOpen = false, icon, right }) {
  const [open, setOpen] = useState(defaultOpen)
  return (
    <div className="border-b border-line last:border-0">
      <button type="button" className="flex w-full items-center justify-between gap-3 py-3.5 text-left" onClick={() => setOpen((o) => !o)} aria-expanded={open}>
        <span className="flex items-center gap-2.5 text-sm font-semibold text-ink">{icon && <Icon name={icon} className="h-[1.1rem] w-[1.1rem] text-brand" />}{title}</span>
        <span className="flex items-center gap-2 text-xs text-muted">{right}<Icon name="chevron-down" className={`h-4 w-4 text-ink transition-transform duration-300 ${open ? 'rotate-180' : ''}`} /></span>
      </button>
      <Collapse open={open}><div className="pb-4">{children}</div></Collapse>
    </div>
  )
}

/** Tabs with a sliding accent underline. `tabs` = [{ key, label, content }]. */
export function Tabs({ tabs, initial }) {
  const [active, setActive] = useState(initial || (tabs[0] && tabs[0].key))
  const listRef = useRef(null)
  const [bar, setBar] = useState({ left: 0, width: 0 })
  const current = tabs.find((t) => t.key === active) || tabs[0]

  useLayoutEffect(() => {
    const place = () => {
      const el = listRef.current && listRef.current.querySelector('[aria-selected="true"]')
      if (el) setBar({ left: el.offsetLeft, width: el.offsetWidth })
    }
    place()
    window.addEventListener('resize', place)
    return () => window.removeEventListener('resize', place)
  }, [active, tabs.length])

  const onKey = (e) => {
    const i = tabs.findIndex((t) => t.key === active)
    if (e.key === 'ArrowRight') setActive(tabs[(i + 1) % tabs.length].key)
    if (e.key === 'ArrowLeft') setActive(tabs[(i - 1 + tabs.length) % tabs.length].key)
  }
  if (!current) return null
  return (
    <div>
      <div ref={listRef} role="tablist" onKeyDown={onKey} className="no-scrollbar relative flex gap-6 overflow-x-auto border-b border-line">
        {tabs.map((tab) => (
          <button key={tab.key} type="button" role="tab" id={'tab-' + tab.key} aria-selected={tab.key === current.key} aria-controls={'panel-' + tab.key} tabIndex={tab.key === current.key ? 0 : -1} onClick={() => setActive(tab.key)} className={`shrink-0 whitespace-nowrap pb-3 pt-1 text-sm font-semibold transition-colors ${tab.key === current.key ? 'text-brand' : 'text-ink-soft hover:text-ink'}`}>{tab.label}</button>
        ))}
        <span className="absolute bottom-0 h-0.5 rounded-full bg-brand transition-all duration-300 ease-out" style={{ left: bar.left, width: bar.width }} aria-hidden="true" />
      </div>
      <div key={current.key} role="tabpanel" id={'panel-' + current.key} aria-labelledby={'tab-' + current.key} className="animate-fade-up pt-5" style={{ animationDuration: '.3s' }}>{current.content}</div>
    </div>
  )
}

/* ------------------------------------------------------------------ carousel */

/**
 * Horizontal snap carousel: mouse drag, round arrow buttons that hide at the ends,
 * optional autoplay (pauses on hover, touch and focus) and progress dots.
 */
export function Carousel({ children, className = '', inset = false, autoplay = 0, dots = false, label, stagger = false }) {
  const ref = useRef(null)
  const drag = useRef({ down: false, x: 0, left: 0, moved: false })
  const paused = useRef(false)
  const [edge, setEdge] = useState({ start: true, end: false })
  const [page, setPage] = useState({ i: 0, n: 1 })

  const measure = () => {
    const el = ref.current
    if (!el) return
    const max = el.scrollWidth - el.clientWidth
    setEdge({ start: el.scrollLeft <= 4, end: el.scrollLeft >= max - 4 })
    const n = Math.max(1, Math.round(el.scrollWidth / Math.max(1, el.clientWidth) + 0.35))
    setPage({ i: max > 0 ? Math.round((el.scrollLeft / max) * (n - 1)) : 0, n })
  }

  useEffect(() => {
    const el = ref.current
    if (!el) return undefined
    let raf = 0
    const on = () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(measure) }
    el.addEventListener('scroll', on, { passive: true })
    const ro = 'ResizeObserver' in window ? new ResizeObserver(on) : null
    if (ro) { ro.observe(el); Array.from(el.children).slice(0, 1).forEach((c) => ro.observe(c)) }
    window.addEventListener('resize', on)
    measure()
    // staggered entrance for the cards the first time the shelf scrolls into view
    let io = null
    if (stagger) {
      if (!('IntersectionObserver' in window)) el.classList.add('in')
      else { io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { el.classList.add('in'); io.disconnect() } }), { threshold: 0.05 }); io.observe(el) }
    }
    return () => { el.removeEventListener('scroll', on); window.removeEventListener('resize', on); cancelAnimationFrame(raf); if (ro) ro.disconnect(); if (io) io.disconnect() }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [stagger])

  const by = (d) => { const el = ref.current; if (el) el.scrollBy({ left: d * el.clientWidth * 0.82, behavior: 'smooth' }) }
  const to = (i) => { const el = ref.current; if (el) el.scrollTo({ left: (i / Math.max(1, page.n - 1)) * (el.scrollWidth - el.clientWidth), behavior: 'smooth' }) }

  // Autoplay: advance one step, loop back at the end
  useEffect(() => {
    if (!autoplay || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    const t = setInterval(() => {
      const el = ref.current
      if (!el || paused.current || document.hidden) return
      const max = el.scrollWidth - el.clientWidth
      if (max <= 4) return
      const first = el.firstElementChild
      const stepW = first ? first.getBoundingClientRect().width + 14 : el.clientWidth * 0.8
      if (el.scrollLeft >= max - 4) el.scrollTo({ left: 0, behavior: 'smooth' })
      else el.scrollBy({ left: stepW, behavior: 'smooth' })
    }, autoplay)
    return () => clearInterval(t)
  }, [autoplay])

  const pause = (v) => () => { paused.current = v }
  const onDown = (e) => { if (e.pointerType !== 'mouse' || e.button !== 0) return; drag.current = { down: true, x: e.clientX, left: ref.current.scrollLeft, moved: false } }
  const onMove = (e) => {
    const d = drag.current
    if (!d.down) return
    const dx = e.clientX - d.x
    if (Math.abs(dx) > 5 && !d.moved) { d.moved = true; ref.current.style.scrollSnapType = 'none'; ref.current.style.scrollBehavior = 'auto' }
    if (d.moved) ref.current.scrollLeft = d.left - dx
  }
  const onUp = () => {
    const d = drag.current
    if (!d.down) return
    d.down = false
    ref.current.style.scrollSnapType = ''
    ref.current.style.scrollBehavior = ''
    setTimeout(() => { d.moved = false }, 0)
  }

  const arrow = 'absolute top-1/2 z-10 hidden h-10 w-10 -translate-y-1/2 place-items-center rounded-full bg-surface text-ink shadow-soft ring-1 ring-line transition-all duration-200 hover:scale-105 hover:text-brand md:grid'
  return (
    <div className={`relative ${inset ? 'md:px-12' : ''}`} onMouseEnter={pause(true)} onMouseLeave={pause(false)} onTouchStart={pause(true)} onTouchEnd={pause(false)} onFocus={pause(true)} onBlur={pause(false)} role="group" aria-roledescription="carousel" aria-label={label}>
      <div
        ref={ref}
        onPointerDown={onDown}
        onPointerMove={onMove}
        onPointerUp={onUp}
        onPointerLeave={onUp}
        onClickCapture={(e) => { if (drag.current.moved) { e.preventDefault(); e.stopPropagation() } }}
        onDragStart={(e) => e.preventDefault()}
        className={`no-scrollbar flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-smooth md:gap-4 ${stagger ? 'stagger' : ''} ${className}`}
      >
        {children}
      </div>
      <button type="button" onClick={() => by(-1)} aria-label={t('Previous')} tabIndex={edge.start ? -1 : 0} className={`${arrow} ${inset ? 'left-0' : '-left-3'} ${edge.start ? 'pointer-events-none opacity-0' : 'opacity-100'}`}><Icon name="chevron-left" className="h-4 w-4" /></button>
      <button type="button" onClick={() => by(1)} aria-label={t('Next')} tabIndex={edge.end ? -1 : 0} className={`${arrow} ${inset ? 'right-0' : '-right-3'} ${edge.end ? 'pointer-events-none opacity-0' : 'opacity-100'}`}><Icon name="chevron-right" className="h-4 w-4" /></button>
      {dots && page.n > 1 && (
        <div className="mt-3 flex items-center justify-center gap-1.5">
          {Array.from({ length: page.n }).map((_, i) => (
            <button key={i} type="button" onClick={() => to(i)} aria-label={t('Go to slide group {0}', { 0: i + 1 })} aria-current={i === page.i} className={`relative h-1.5 overflow-hidden rounded-full transition-all duration-300 ${i === page.i ? 'w-7 bg-brand/25' : 'w-1.5 bg-line hover:bg-muted'}`}>
              {i === page.i && <span key={page.i} className="absolute inset-0 origin-left rounded-full bg-brand" style={autoplay ? { animation: `progress ${autoplay}ms linear both` } : undefined} />}
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

/* ------------------------------------------------------------------ app chrome */

/** Friendly fallback when a page throws while rendering. */
export class ErrorBoundary extends Component {
  constructor(props) {
    super(props)
    this.state = { error: null }
  }

  static getDerivedStateFromError(error) {
    return { error }
  }

  componentDidCatch(error, info) {
    // always logged, so a report from a shopper can be diagnosed from the console
    console.error('[SHE IGNITES] page error:', error, info && info.componentStack)
    // a missing route chunk after a deploy: one automatic reload (guarded against loops)
    if (/dynamically imported module|Importing a module script failed/i.test(String(error && error.message))) {
      try {
        const last = Number(sessionStorage.getItem('si_chunk_reload') || 0)
        if (Date.now() - last > 60000) { sessionStorage.setItem('si_chunk_reload', String(Date.now())); window.location.reload() }
      } catch { /* storage blocked: the Reload button below still works */ }
    }
  }

  componentDidUpdate(prev) {
    // A navigation clears the error so the shopper is never stuck
    if (this.state.error && prev.resetKey !== this.props.resetKey) this.setState({ error: null })
  }

  render() {
    if (!this.state.error) return this.props.children
    // `fallback` lets small widgets fail quietly instead of replacing the page
    if (this.props.fallback !== undefined) return this.props.fallback
    return (
      <div className="container-x py-20 text-center" role="alert">
        <span className="mx-auto grid h-20 w-20 place-items-center rounded-full bg-tile text-brand"><Icon name="alert" className="h-8 w-8" /></span>
        <h1 className="mt-5 text-2xl font-bold">{t('Something went wrong on this page')}</h1>
        <p className="mx-auto mt-2 max-w-md text-sm text-muted">{t('It is not you, it is us. Please try again, or head back to the store.')}</p>
        <div className="mt-6 flex flex-wrap justify-center gap-3">
          <Button onClick={() => { try { sessionStorage.removeItem('si_chunk_reload') } catch { /* ignore */ } window.location.reload() }}>{t('Reload page')}</Button>
          <a href={import.meta.env.BASE_URL} className="inline-flex h-11 items-center rounded-full border border-brand px-6 text-sm font-bold text-brand hover:bg-brand hover:text-white">{t('Go to home')}</a>
        </div>
      </div>
    )
  }
}
