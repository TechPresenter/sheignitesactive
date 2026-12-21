import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import Icon from '../components/Icon'
import SizeChart, { MeasureTips } from '../components/SizeChart'
import DetectLocation from '../components/DetectLocation'
import { LogoPulse } from '../components/Logo'
import ProductCard, { WishButton } from '../components/ProductCard'
import VariantPicker, { initialVariant, useVariant } from '../components/VariantPicker'
import { Accordion, Breadcrumbs, Button, Carousel, EmptyState, Field, Img, Modal, Notice, PillButton, Portal, Price, QtyStepper, RatingPill, Reveal, SectionHeading, Spinner, StarInput, Stars, Tabs } from '../components/ui'
import { API, api } from '../lib/api'
import { formatDate, isPincode, money } from '../lib/format'
import { useAsync, useEscape, useFocusTrap, useLockScroll, useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { viewItem } from '../lib/analytics'
import { useCart } from '../context/CartContext'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import PageBlocks from '../builder/PageBlocks'
import { Go, rows, v } from '../builder/lib'
import Ticket from '../builder/Ticket'
import { usePart } from '../builder/store'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/* ------------------------------------------------------------- Gallery */
function Lightbox({ images, index, onClose, name }) {
  const [i, setI] = useState(index)
  const trap = useFocusTrap(true)
  useLockScroll(true)
  useEscape(onClose, true)
  const go = (d) => setI((x) => (x + d + images.length) % images.length)
  return (
    <Portal>
    <div className="fixed inset-0 z-[80] flex items-center justify-center" onKeyDown={(e) => { if (e.key === 'ArrowRight') go(1); if (e.key === 'ArrowLeft') go(-1) }}>
      <div className="absolute inset-0 animate-fade-in bg-black/85" onClick={onClose} aria-hidden="true" />
      <div ref={trap} role="dialog" aria-modal="true" aria-label={t('{0} images', { 0: name })} className="relative flex h-full w-full max-w-5xl animate-pop flex-col items-center justify-center p-4">
        <button type="button" onClick={onClose} aria-label={t('Close')} className="absolute right-4 top-4 z-10 grid h-11 w-11 place-items-center rounded-full bg-surface text-ink shadow-lift"><Icon name="x" /></button>
        <img key={i} src={images[i].url} alt={images[i].alt || name} className="max-h-[86vh] max-w-full animate-fade-in rounded-xl object-contain" />
        {images.length > 1 && (
          <>
            <button type="button" onClick={() => go(-1)} aria-label={t('Previous image')} className="absolute left-3 top-1/2 grid h-11 w-11 -translate-y-1/2 place-items-center rounded-full bg-surface text-ink shadow-lift"><Icon name="chevron-left" /></button>
            <button type="button" onClick={() => go(1)} aria-label={t('Next image')} className="absolute right-3 top-1/2 grid h-11 w-11 -translate-y-1/2 place-items-center rounded-full bg-surface text-ink shadow-lift"><Icon name="chevron-right" /></button>
            <p className="absolute bottom-4 rounded-full bg-black/60 px-3 py-1 text-xs font-semibold text-white">{i + 1} / {images.length}</p>
          </>
        )}
      </div>
    </div>
    </Portal>
  )
}

function Gallery({ images, name, badge }) {
  const [i, setI] = useState(0)
  const [zoom, setZoom] = useState(null)
  const [light, setLight] = useState(false)
  const strip = useRef(null)
  useEffect(() => { setI(0) }, [images])
  const list = images.length ? images : [{ id: 0, url: '', alt: name }]
  const cur = list[Math.min(i, list.length - 1)]

  const onMove = (e) => {
    const r = e.currentTarget.getBoundingClientRect()
    setZoom({ x: ((e.clientX - r.left) / r.width) * 100, y: ((e.clientY - r.top) / r.height) * 100 })
  }
  const onScroll = () => { const el = strip.current; if (el) setI(Math.round(el.scrollLeft / el.clientWidth)) }

  return (
    <div className="lg:sticky lg:top-20 lg:flex lg:gap-3">
      {list.length > 1 && (
        <div className="no-scrollbar hidden max-h-[38rem] shrink-0 flex-col gap-2.5 overflow-y-auto p-0.5 lg:flex" role="tablist" aria-label={t('Product images')}>
          {list.map((img, idx) => (
            <button key={img.id || idx} type="button" role="tab" aria-selected={idx === i} aria-label={t('Image {0}', { 0: idx + 1 })} onClick={() => setI(idx)} onMouseEnter={() => setI(idx)} className={`h-[5.2rem] w-16 overflow-hidden rounded-lg bg-tile transition-all duration-200 ${idx === i ? 'ring-2 ring-brand ring-offset-1' : 'opacity-70 ring-1 ring-line hover:opacity-100'}`}>
              <img src={img.thumb || img.url} alt="" loading="lazy" className="h-full w-full object-cover object-top" />
            </button>
          ))}
        </div>
      )}

      {/* Desktop: zoom on hover, click for the full-screen viewer */}
      <div className="relative hidden flex-1 lg:block">
        <button type="button" onClick={() => setLight(true)} onMouseMove={onMove} onMouseLeave={() => setZoom(null)} aria-label={t('Open image viewer')} className="relative block aspect-[4/5] w-full cursor-zoom-in overflow-hidden rounded-2xl bg-tile">
          {cur.url && <img key={cur.url} src={cur.url} alt={cur.alt || name} className="h-full w-full animate-fade-in object-cover object-top transition-transform duration-200 ease-out" style={zoom ? { transform: 'scale(2)', transformOrigin: `${zoom.x}% ${zoom.y}%` } : undefined} />}
          <span className="pointer-events-none absolute bottom-3 right-3 flex items-center gap-1.5 rounded-full bg-surface/90 px-3 py-1.5 text-[0.7rem] font-semibold text-ink shadow-soft"><Icon name="zoom" className="h-3.5 w-3.5" />{t('Hover to zoom')}</span>
        </button>
        {badge}
      </div>

      {/* Mobile: swipe with dots */}
      <div className="relative -mx-4 lg:hidden">
        <div ref={strip} onScroll={onScroll} className="no-scrollbar flex snap-x snap-mandatory overflow-x-auto">
          {list.map((img, idx) => (
            <button key={img.id || idx} type="button" onClick={() => setLight(true)} aria-label={t('Open image {0}', { 0: idx + 1 })} className="aspect-[4/5] w-full shrink-0 snap-center bg-tile">
              {img.url && <Img src={img.url} alt={img.alt || name} loading={idx === 0 ? 'eager' : 'lazy'} className="h-full w-full object-cover object-top" />}
            </button>
          ))}
        </div>
        {badge}
        {list.length > 1 && <div className="absolute inset-x-0 bottom-3 flex justify-center gap-1.5" aria-hidden="true">{list.map((_, idx) => <span key={idx} className={`h-1.5 rounded-full transition-all duration-300 ${idx === i ? 'w-5 bg-brand' : 'w-1.5 bg-surface/80 ring-1 ring-black/10'}`} />)}</div>}
      </div>

      {light && cur.url && <Lightbox images={list} index={Math.min(i, list.length - 1)} onClose={() => setLight(false)} name={name} />}
    </div>
  )
}

/* ---------------------------------------------------------- Size guide */
function SizeGuide({ open, onClose }) {
  return (
    <Modal open={open} onClose={onClose} title={t('Size guide')} wide>
      <SizeChart />
      <div className="mt-5"><MeasureTips /></div>
      <p className="mt-4 text-sm"><Link to="/size-guide" onClick={onClose} className="group inline-flex items-center gap-1 font-semibold text-brand hover:underline">{t('See the full size guide')} <span className="nudge">→</span></Link></p>
    </Modal>
  )
}

/* --------------------------------------------------------- PIN checker */
function PinCheck() {
  const [pinValue, setPin] = useState(() => { try { return localStorage.getItem('si_pin') || '' } catch { return '' } })
  const [res, setRes] = useState(null)
  const [busy, setBusy] = useState(false)
  const check = async (e, value) => {
    if (e) e.preventDefault()
    const pin = value || pinValue
    if (!isPincode(pin)) { setRes({ serviceable: false, message: t('Enter a valid 6-digit PIN code.') }); return }
    setBusy(true)
    try {
      const r = await api.get('/pincode/' + pin)
      setRes(r)
      try { localStorage.setItem('si_pin', pin) } catch { /* ignore */ }
    } catch (err) { setRes({ serviceable: false, message: err.message }) } finally { setBusy(false) }
  }
  return (
    <div className="rounded-2xl border border-line p-4">
      <div className="mb-2.5 flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
        <p className="flex items-center gap-2 text-sm font-bold text-ink"><Icon name="pin" className="h-4 w-4 text-brand" />{t('Delivery options')}</p>
        <DetectLocation variant="link" onFound={(r) => { if (r.pincode) { setPin(r.pincode); setRes(null); check(null, r.pincode) } }} />
      </div>
      <form onSubmit={check} className="flex h-11 items-center rounded-full border border-line bg-surface pl-4 pr-1 transition-colors focus-within:border-brand">
        <label htmlFor="pin-check" className="sr-only">{t('PIN code')}</label>
        <input id="pin-check" inputMode="numeric" autoComplete="postal-code" maxLength={6} value={pinValue} onChange={(e) => { setPin(e.target.value.replace(/\D/g, '')); setRes(null) }} placeholder={t('Enter PIN code')} className="h-full min-w-0 flex-1 bg-transparent text-sm outline-none" />
        <button type="submit" disabled={busy} className="flex h-9 items-center rounded-full px-4 text-sm font-bold text-brand transition-colors hover:bg-tile">{busy ? <Spinner className="h-4 w-4" /> : t('Check')}</button>
      </form>
      {res && (
        <p className={`mt-2.5 flex animate-fade-in items-start gap-2 text-xs font-medium ${res.serviceable ? 'text-ok' : 'text-danger'}`} role="status">
          <Icon name={res.serviceable ? 'check' : 'alert'} className="mt-0.5 h-3.5 w-3.5 shrink-0" strokeWidth={2.4} />
          <span>{res.message}{res.serviceable && (res.cod ? (' ' + t('Cash on delivery available.')) : (' ' + t('Prepaid orders only for this PIN.')))}</span>
        </p>
      )}
    </div>
  )
}

/* ------------------------------------------------------------- Reviews */
function Reviews({ slug, onSummary }) {
  const { user } = useAuth()
  const { success } = useToast()
  const [page, setPage] = useState(1)
  const [data, setData] = useState(null)
  const [hidden, setHidden] = useState(false)
  const [formOpen, setFormOpen] = useState(false)
  const [form, setForm] = useState({ rating: 0, title: '', body: '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [sent, setSent] = useState('')

  useEffect(() => {
    let alive = true
    api.get(`/products/${slug}/reviews?page=${page}`).then((r) => {
      if (!alive) return
      if (!r || !r.summary) { setHidden(true); return }
      setData((prev) => (page > 1 && prev ? { ...r, reviews: [...prev.reviews, ...(r.reviews || [])] } : r))
      if (onSummary) onSummary(r.summary)
    }).catch(() => alive && setHidden(true))
    return () => { alive = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [slug, page])

  if (hidden || !data) return null
  const { summary } = data
  const reviews = data.reviews || []
  const count = Number(summary.count) || 0

  const submit = async (e) => {
    e.preventDefault()
    const errs = {}
    if (!form.rating) errs.rating = t('Tap a star to rate.')
    if (form.body.trim().length < 10) errs.body = t('Tell us a little more (at least 10 characters).')
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    try {
      const r = await api.post(`/products/${slug}/reviews`, { rating: form.rating, title: form.title.trim(), body: form.body.trim() })
      setSent((r && r.message) || 'Thank you! Your review will appear once approved.')
      setFormOpen(false)
      success(t('Review submitted'))
    } catch (err) {
      if (err.status === 401) setErrors({ form: t('Please sign in to write a review.') })
      else setErrors({ ...(err.errors || {}), form: err.message })
    } finally { setBusy(false) }
  }

  return (
    <section id="reviews" className="scroll-mt-24 bg-soft py-8 md:py-10" aria-label={t('Ratings and reviews')}>
      <div className="container-x">
        <SectionHeading title={t('Ratings & reviews')} />
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-[19rem_1fr]">
          <div className="h-fit rounded-2xl border border-line bg-surface p-5">
            {count > 0 ? (
              <>
                <div className="flex items-end gap-3">
                  <p className="text-5xl font-bold leading-none text-ink">{Number(summary.average).toFixed(1)}</p>
                  <div><Stars value={summary.average} size="h-[1.1rem] w-[1.1rem]" /><p className="mt-0.5 text-xs text-muted">{tx('{0} review{1}', { 0: count, 1: count === 1 ? '' : 's' })}</p></div>
                </div>
                <ul className="mt-5 space-y-2">
                  {[5, 4, 3, 2, 1].map((n) => {
                    const c = Number((summary.breakdown || {})[n] || 0)
                    return (
                      <li key={n} className="flex items-center gap-2.5 text-xs font-medium text-ink-soft">
                        <span className="w-3 text-right">{n}</span><Icon name="star" fill strokeWidth={0} className="h-3 w-3 text-[#f5a623]" />
                        <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-tile"><span className="grow-x block h-full rounded-full bg-ok" style={{ width: count ? `${(c / count) * 100}%` : 0 }} /></span>
                        <span className="w-5 text-right text-muted">{c}</span>
                      </li>
                    )
                  })}
                </ul>
              </>
            ) : (
              <><p className="text-lg font-bold text-ink">{t('No reviews yet')}</p><p className="mt-1 text-sm text-muted">{t('Be the first to share how it fits and feels.')}</p></>
            )}
            {sent ? (
              <Notice type="success" className="mt-5">{sent}</Notice>
            ) : user ? (
              data.can_review !== false ? <Button variant="outline" className="mt-5 w-full" onClick={() => setFormOpen((o) => !o)}>{formOpen ? t('Close') : t('Write a review')}</Button> : <p className="mt-5 text-xs text-muted">{t('You have already reviewed this style. Thank you!')}</p>
            ) : (
              <p className="mt-5 text-sm"><Link to="/account" className="font-semibold text-brand hover:underline">{t('Sign in')}</Link> {t('to write a review.')}</p>
            )}
          </div>

          <div className="min-w-0">
            {formOpen && (
              <form onSubmit={submit} className="mb-4 animate-fade-up space-y-4 rounded-2xl border border-line bg-surface p-5" noValidate>
                <div>
                  <span className="label">{t('Your rating')}</span>
                  <StarInput value={form.rating} onChange={(rating) => setForm((f) => ({ ...f, rating }))} />
                  {errors.rating && <p className="mt-1 text-xs font-medium text-danger">{errors.rating}</p>}
                </div>
                <Field label={t('Headline (optional)')} error={errors.title}><input className="field" maxLength={120} value={form.title} onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))} placeholder={t('Soft and squat-proof')} /></Field>
                <Field label={t('Your review')} error={errors.body}><textarea className="field min-h-28" maxLength={2000} value={form.body} onChange={(e) => setForm((f) => ({ ...f, body: e.target.value }))} placeholder={t('How does it fit and feel? What size did you take?')} /></Field>
                {errors.form && <Notice type="error">{errors.form}</Notice>}
                <Button type="submit" loading={busy}>{t('Submit review')}</Button>
              </form>
            )}
            {reviews.length === 0 ? (
              count === 0 && <div className="rounded-2xl border border-line bg-surface p-6 text-sm text-muted">{t('Once customers review this style you will see their notes on fit, fabric and feel here.')}</div>
            ) : (
              <Reveal stagger as="ul" className="space-y-3">
                {reviews.map((r) => (
                  <li key={r.id} className="rounded-2xl border border-line bg-surface p-5">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                      <RatingPill value={r.rating} />
                      <span className="text-sm font-semibold text-ink">{r.name}</span>
                      {r.verified && <span className="inline-flex items-center gap-1 text-xs font-medium text-ok"><Icon name="shield" className="h-3.5 w-3.5" />{t('Verified buyer')}</span>}
                      <span className="ml-auto text-xs text-muted">{formatDate(r.created_at)}</span>
                    </div>
                    {r.title && <p className="mt-2.5 text-sm font-semibold text-ink">{r.title}</p>}
                    <p className="mt-1 whitespace-pre-line text-sm leading-relaxed text-ink-soft">{r.body}</p>
                    {r.reply && <div className="mt-3 rounded-xl bg-tile p-3.5 text-sm"><p className="text-xs font-bold text-brand">{t('Reply from SHE IGNITES')}</p><p className="mt-1 text-ink-soft">{r.reply}</p></div>}
                  </li>
                ))}
              </Reveal>
            )}
            {data.pages > page && <Button variant="outline" className="mt-4" onClick={() => setPage((p) => p + 1)}>{t('Show more reviews')}</Button>}
          </div>
        </div>
      </div>
    </section>
  )
}

/* ------------------------------------------------- parts added in the designer */
function Offers() {
  const { home, feature } = useStore()
  const part = usePart('offers', 'product_offers')
  const c = (part && part.content) || {}
  const list = ((home.data && home.data.coupons) || []).slice(0, c.limit || 3)
  if (!feature('coupons') || !list.length) return null
  return (
    <div className="mt-5">
      {v(c, 'title') && <p className="mb-2 text-sm font-semibold text-ink">{v(c, 'title')}</p>}
      <ul className="no-scrollbar flex gap-3 overflow-x-auto pb-1">{list.map((x) => <li key={x.code} className="w-64 shrink-0"><Ticket coupon={x} /><p className="mt-1 text-xs text-muted">{t('Use code')} <strong className="text-ink">{x.code}</strong></p></li>)}</ul>
    </div>
  )
}

function ShareRow({ name }) {
  const { success } = useToast()
  const url = window.location.origin + window.location.pathname
  const copy = async () => { try { await navigator.clipboard.writeText(url); success(t('Link copied')) } catch { /* clipboard blocked */ } }
  const btn = 'grid h-9 w-9 place-items-center rounded-full border border-line text-ink transition-colors hover:border-brand hover:text-brand'
  return (
    <div className="mt-5 flex items-center gap-2 text-sm font-semibold text-ink">{t('Share')}
      <Go to={'https://wa.me/?text=' + encodeURIComponent(name + ' ' + url)} className={btn} aria-label="WhatsApp"><Icon name="whatsapp" className="h-4 w-4" /></Go>
      <Go to={'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(url)} className={btn} aria-label="Facebook"><Icon name="facebook" className="h-4 w-4" /></Go>
      <button type="button" onClick={copy} className={btn} aria-label={t('Copy link')}><Icon name="copy" className="h-4 w-4" /></button>
    </div>
  )
}

/** Description, fabric, care and shipping as tabs, one below the other, or folding rows. */
function Details({ tabs, style }) {
  if (style === 'stack') return <div className="space-y-8">{tabs.map((x) => <section key={x.key}><h2 className="mb-3 text-lg font-bold">{x.label}</h2>{x.content}</section>)}</div>
  if (style === 'fold') return <div>{tabs.map((x, i) => <Accordion key={x.key} title={x.label} defaultOpen={i === 0}>{x.content}</Accordion>)}</div>
  return <Tabs tabs={tabs} />
}

// the buy box cannot sell without these, so they show even if a design leaves them out
const NEEDED = ['title', 'price', 'variants', 'buttons']
const SHAPES = { square: '0px', round: '10px', pill: '999px' }

/* ---------------------------------------------------------------- Page */
function ProductSkeleton() {
  return (
    <div className="container-x pb-16 pt-5" role="status" aria-label={t('Loading product')}>
      <div className="skeleton h-3 w-56 rounded-full" />
      <div className="mt-5 grid grid-cols-1 gap-8 lg:grid-cols-[1.05fr_.95fr]">
        <div className="flex gap-3">
          <div className="hidden w-16 shrink-0 flex-col gap-2.5 md:flex">{[0, 1, 2, 3].map((i) => <div key={i} className="skeleton aspect-[4/5] rounded-lg" />)}</div>
          <div className="skeleton grid aspect-[4/5] flex-1 place-items-center rounded-2xl"><LogoPulse className="w-[38%]" /></div>
        </div>
        <div>
          <div className="skeleton h-6 w-4/5 rounded-full" /><div className="skeleton mt-3 h-4 w-1/3 rounded-full" /><div className="skeleton mt-6 h-8 w-1/2 rounded-full" />
          <div className="mt-8 flex gap-2.5">{[0, 1, 2].map((i) => <div key={i} className="skeleton h-10 w-10 rounded-full" />)}</div><div className="mt-5 flex gap-2.5">{[0, 1, 2, 3, 4].map((i) => <div key={i} className="skeleton h-10 w-14 rounded-full" />)}</div><div className="skeleton mt-8 h-12 w-full rounded-full" />
        </div>
      </div>
    </div>
  )
}

/** "N people are viewing this right now": the real number of visitors with this product open, kept fresh while the page is open. */
function LiveViewers({ slug }) {
  const [s, setS] = useState(null)
  useEffect(() => {
    let stop = false
    let timer
    let vid = ''
    try {
      vid = localStorage.getItem('si_vid') || ''
      if (!/^[a-f0-9]{24}$/.test(vid)) {
        vid = [...crypto.getRandomValues(new Uint8Array(12))].map((b) => b.toString(16).padStart(2, '0')).join('')
        localStorage.setItem('si_vid', vid)
      }
    } catch { vid = '' }
    if (!vid) return undefined
    const url = `/products/${slug}/viewing`
    const beat = async () => {
      if (stop || document.hidden) return
      try {
        const r = await api.post(url, { vid })
        if (stop) return
        setS(r)
        if (r && r.enabled === false) stop = true
      } catch { /* the badge is optional: stay quiet */ }
    }
    const loop = () => { timer = setTimeout(async () => { await beat(); if (!stop) loop() }, 25000) }
    const onVisible = () => { if (!document.hidden) beat() }
    const leave = () => {
      try { navigator.sendBeacon && navigator.sendBeacon(API + url, new Blob([JSON.stringify({ vid, leaving: true })], { type: 'application/json' })) } catch { /* nothing to do */ }
    }
    beat()
    loop()
    document.addEventListener('visibilitychange', onVisible)
    window.addEventListener('pagehide', leave)
    return () => { stop = true; clearTimeout(timer); document.removeEventListener('visibilitychange', onVisible); window.removeEventListener('pagehide', leave); leave() }
  }, [slug])
  if (!s || !s.enabled || !(Number(s.count) >= Number(s.min || 1))) return null
  const n = Number(s.count)
  return (
    <p className={`live-viewers ${s.style === 'plain' ? '' : 'is-pill'}`} style={{ '--lv': s.color }} role="status">
      <span className="live-dot" aria-hidden="true" />
      <Icon name="eye" className="h-4 w-4 shrink-0" />
      <span><strong>{n}</strong> {n === 1 ? t('person is viewing this right now') : t('people are viewing this right now')}</span>
    </p>
  )
}
export default function Product() {
  const { slug } = useParams()
  const navigate = useNavigate()
  const { feature, codEnabled } = useStore()
  const { user } = useAuth()
  const cart = useCart()
  const { success } = useToast()
  const { data: p, loading, error } = useAsync((signal) => api.get('/products/' + slug, { signal }), [slug])
  const related = useAsync((signal) => api.get(`/products/${slug}/related`, { signal }).catch(() => []), [slug])
  const [choice, setChoice] = useState({ color: null, size: null })
  const [qty, setQty] = useState(1)
  const [sizeError, setSizeError] = useState('')
  const [guide, setGuide] = useState(false)
  const [summary, setSummary] = useState(null)
  const [added, setAdded] = useState(false)
  const buyBox = useRef(null)
  const [stuck, setStuck] = useState(false)
  const { variant, needsChoice, stock } = useVariant(p, choice)

  useTitle(p ? p.name : t('Product'))
  useEffect(() => { if (p) viewItem(p) }, [p])   // analytics: product viewed
  useEffect(() => { if (p) { setChoice(initialVariant(p, user && user.preferences)); setQty(1); setSizeError(''); setSummary(null) } }, [p])
  useEffect(() => { window.scrollTo({ top: 0, left: 0, behavior: 'instant' }) }, [slug])

  // Sticky mobile bar appears once the main buy buttons scroll away
  useEffect(() => {
    const el = buyBox.current
    if (!el || !('IntersectionObserver' in window)) return undefined
    const io = new IntersectionObserver(([e]) => setStuck(!e.isIntersecting && e.boundingClientRect.top < 0), { threshold: 0 })
    io.observe(el)
    return () => io.disconnect()
  }, [p])
  // …and the bottom tab bar steps aside for it
  useEffect(() => {
    if (stuck) document.body.dataset.stickyBar = '1'
    else delete document.body.dataset.stickyBar
    return () => { delete document.body.dataset.stickyBar }
  }, [stuck])

  if (loading) return <ProductSkeleton />
  if (error || !p) {
    return <div className="container-x"><EmptyState icon="search" title={t('Product not found')} text={error ? error.message : t('This product may have sold out or moved.')}><PillButton to="/shop">{t('Back to shop')}</PillButton></EmptyState></div>
  }

  const hasVariants = (p.variants || []).length > 0
  const price = variant ? variant.price : p.price
  const available = hasVariants ? (variant ? stock > 0 : p.in_stock) : p.in_stock
  const maxQty = Math.max(1, Math.min(10, variant ? stock : p.stock || 10))
  const ship = p.shipping || {}
  const rating = summary ? (Number(summary.count) > 0 ? summary.average : null) : p.rating
  const reviewCount = summary ? summary.count : p.review_count
  const reviewsOn = feature('reviews')
  const cod = ship.cod !== false && codEnabled

  const ensure = () => {
    if (hasVariants && needsChoice) {
      setSizeError(t('Please select a size.'))
      const box = document.getElementById('variant-box')
      if (box) box.scrollIntoView({ behavior: 'smooth', block: 'center' })
      return false
    }
    return true
  }
  const addToBag = () => {
    if (added || !ensure()) return
    cart.add(p, variant, qty)
    setAdded(true)
    success(t('Added to your bag'))
    setTimeout(() => { setAdded(false); cart.openCart() }, 650)
  }
  const buyNow = () => { if (!ensure()) return; cart.add(p, variant, qty); navigate('/checkout') }

  const badge = (
    <div className="pointer-events-none absolute left-3 top-3 flex flex-col items-start gap-1.5">
      {p.discount_pct > 0 && <span data-part="sale_badge" className="sale-tag rounded-full bg-brand px-2.5 py-1 text-xs font-bold text-white">{tx('{0}% off', { 0: p.discount_pct })}</span>}
      {p.new_arrival && <span className="rounded-full bg-night px-2.5 py-1 text-xs font-bold text-white">{t('New')}</span>}
      {p.best_seller && <span className="rounded-full bg-surface px-2.5 py-1 text-xs font-bold text-ink ring-1 ring-line">{t('Bestseller')}</span>}
    </div>
  )

  const tabs = [
    { key: 'description', label: t('Description'), content: <div className="prose-si max-w-3xl" dangerouslySetInnerHTML={{ __html: p.description || `<p>${p.short_desc || ''}</p>` }} /> },
    p.fabric && { key: 'fabric', label: t('Fabric & feel'), content: <div className="prose-si max-w-3xl"><p>{p.fabric}</p>{p.fit_notes && <p>{p.fit_notes}</p>}</div> },
    p.care && { key: 'care', label: t('Care'), content: <div className="prose-si max-w-3xl"><p>{p.care}</p></div> },
    {
      key: 'shipping', label: t('Shipping & returns'), content: (
        <div className="prose-si max-w-3xl">
          <ul>
            <li>{tx('Dispatched within {0} business days.', { 0: ship.processing || '1–2' })}</li>
            <li>{tx('Delivered in {0} business days after dispatch, across India.', { 0: ship.delivery || '3–7' })}</li>
            {Number(ship.free_min) > 0 && <li>{tx('Free standard shipping on prepaid orders above {0}{1}.', { 0: money(ship.free_min), 1: Number(ship.fee) > 0 ? t('; {0} otherwise', { 0: money(ship.fee) }) : '' })}</li>}
            <li>{tx('{0}-day return and exchange window from delivery. Items must be unworn with tags.', { 0: ship.returns || '7' })}</li>
          </ul>
          <p><Link to="/pages/shipping-delivery-policy">{t('Shipping policy')}</Link> · <Link to="/pages/return-exchange-refund-policy">{t('Returns and exchanges')}</Link></p>
        </div>
      ),
    },
  ].filter(Boolean)

  const assurances = [
    ['truck', Number(ship.free_min) > 0 ? t('Free shipping') : 'Pan-India shipping', Number(ship.free_min) > 0 ? t('Prepaid over {0}', { 0: money(ship.free_min) }) : `${ship.delivery || '3–7'} business days`],
    ['refresh', t('{0}-day exchange', { 0: ship.returns || '7' }), t('Easy size swaps')],
    [cod ? 'cash' : 'shield', cod ? t('Cash on delivery') : t('Secure checkout'), cod ? t('Pay at your door') : t('UPI, cards, net banking')],
  ]

  const part = {
    category: () => p.category_slug && <Link to={`/shop/${p.category_slug}`} className="text-xs font-semibold text-brand hover:underline">{p.category}</Link>,
    title: () => <h1 className="mt-1 text-xl font-bold leading-snug text-ink md:text-2xl">{p.name}</h1>,
    meta: () => (
      <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
        {reviewsOn && rating ? <a href="#reviews" className="inline-flex items-center gap-2 hover:text-brand"><RatingPill value={rating} /><span className="underline underline-offset-2">{tx('{0} review{1}', { 0: reviewCount, 1: Number(reviewCount) === 1 ? '' : 's' })}</span></a> : null}
        {(variant && variant.sku) || p.sku ? <span>SKU {variant && variant.sku ? variant.sku : p.sku}</span> : null}
      </div>
    ),
    price: (c) => (
      <div className="mt-4 border-t border-line pt-4">
        <div className={c.price_size ? 'p-price' : ''} style={c.price_size ? { '--ps': c.price_size + 'px' } : undefined}><Price price={price} mrp={p.mrp} size="lg" /></div>
        <p className="mt-0.5 text-xs text-muted">{t('inclusive of all taxes')}</p>
      </div>
    ),
    viewers: () => <LiveViewers key={p.slug} slug={p.slug} />,
    short: () => p.short_desc && <p className="mt-4 text-sm leading-relaxed text-ink-soft">{p.short_desc}</p>,
    offers: () => <Offers />,
    variants: () => (
      <div id="variant-box" className="mt-5">
        {hasVariants && <VariantPicker product={p} value={choice} onChange={(x) => { setChoice(x); setSizeError(''); setQty(1) }} onSizeGuide={() => setGuide(true)} error={sizeError} />}
      </div>
    ),
    stock: () => variant && stock > 0 && stock <= 5 && <p className="mt-3 flex items-center gap-2 text-sm font-semibold text-brand"><Icon name="clock" className="h-4 w-4" />{t('Only')} {stock} {t('left in this size')}</p>,
    qty: () => (
      <div className="mt-5 flex items-center gap-3">
        <span className="text-sm font-semibold text-ink">{t('Quantity')}</span>
        <QtyStepper value={qty} onChange={setQty} max={maxQty} />
      </div>
    ),
    buttons: (c) => {
      const look = { height: c.btn_h && c.btn_h !== 52 ? c.btn_h : undefined, borderRadius: SHAPES[c.shape] }
      const buyOn = available && c.buy_on !== false
      const buy = v(c, 'buy') || t('Buy now')
      return (
        <div>
          <div ref={buyBox} className="mt-5 flex items-stretch gap-2.5">
            <button type="button" onClick={addToBag} disabled={!available} style={look} className={`flex h-13 min-w-0 flex-1 items-center justify-center gap-2 rounded-full px-5 text-[0.95rem] font-bold text-white shadow-soft transition-colors disabled:opacity-50 ${added ? 'bg-ok' : 'bg-brand hover:bg-brand-dark'}`}>
              {added ? <><Icon name="check" className="h-5 w-5" strokeWidth={2.6} />{t('Added to bag')}</> : <><Icon name="bag" className="h-5 w-5" />{available ? v(c, 'add') || t('Add to bag') : t('Sold out')}</>}
            </button>
            {buyOn && <button type="button" onClick={buyNow} style={look} className="group hidden h-13 shrink-0 items-center gap-1.5 rounded-full border border-brand px-6 text-[0.95rem] font-bold text-brand transition-colors hover:bg-brand hover:text-white sm:flex">{buy}<Icon name="arrow-right" className="nudge h-4 w-4" strokeWidth={2} /></button>}
            {feature('wishlist') && <WishButton product={p} className="h-13 w-13 shrink-0 rounded-full border border-line hover:border-brand" iconClass="h-5 w-5" />}
          </div>
          {buyOn && <button type="button" onClick={buyNow} style={look} className="mt-2.5 flex h-12 w-full items-center justify-center gap-1.5 rounded-full border border-brand text-[0.95rem] font-bold text-brand transition-colors hover:bg-brand hover:text-white sm:hidden">{buy}<Icon name="arrow-right" className="h-4 w-4" strokeWidth={2} /></button>}
        </div>
      )
    },
    pincode: () => <div className="mt-5"><PinCheck /></div>,
    assurances: (c) => {
      const own = rows(c, 'assurances').filter((x) => x.title).map((x) => [x.icon || 'check', v(x, 'title'), v(x, 'text')])
      const list = own.length ? own : assurances
      return (
        <ul className="mt-3 grid gap-2.5 text-center" style={{ gridTemplateColumns: `repeat(${Math.min(3, list.length)}, minmax(0, 1fr))` }}>
          {list.map(([icon, title, d]) => (
            <li key={title} className="bx-card rounded-2xl bg-tile px-2 py-3.5">
              <Icon name={icon} className="mx-auto h-5 w-5 text-brand" />
              <p className="mt-1.5 text-xs font-semibold leading-tight text-ink">{title}</p>
              <p className="mt-0.5 text-[0.68rem] leading-tight text-muted">{d}</p>
            </li>
          ))}
        </ul>
      )
    },
    share: () => <ShareRow name={p.name} />,
    text: (c, x) => v(x, 'text') && <p className="mt-4 whitespace-pre-line text-sm leading-relaxed text-ink-soft">{v(x, 'text')}</p>,
  }
  const buyParts = (c) => {
    const seen = new Set()
    const list = rows(c, 'parts').filter((x) => part[x.part] && (x.on !== false || NEEDED.includes(x.part)) && (x.part === 'text' || (!seen.has(x.part) && seen.add(x.part))))
    return [...list, ...NEEDED.filter((k) => !seen.has(k)).map((k) => ({ part: k }))]
  }

  return (
    <>
      <PageBlocks page="product" native={{
        p_main: (c) => (
          <div className="container-x pb-5 pt-4 md:pt-5">
            {c.crumbs !== false && <Breadcrumbs items={[{ label: t('Home'), to: '/' }, { label: t('Shop'), to: '/shop' }, ...(p.category_slug ? [{ label: p.category, to: `/shop/${p.category_slug}` }] : []), { label: p.name }]} />}
            <div className="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-[var(--split)] lg:gap-10" style={{ '--split': c.side === 'right' ? `minmax(0,${100 - (c.split || 52)}fr) minmax(0,${c.split || 52}fr)` : `minmax(0,${c.split || 52}fr) minmax(0,${100 - (c.split || 52)}fr)` }}>
              <div className={`min-w-0 ${c.side === 'right' ? 'lg:order-2' : ''}`}><Gallery images={p.images || []} name={p.name} badge={badge} /></div>
              <div className={`min-w-0 ${c.sticky ? 'lg:sticky lg:top-36 lg:self-start' : ''}`}>{buyParts(c).map((x, i) => <div key={x.part === 'text' ? 'text' + i : x.part} className="contents">{part[x.part](c, x)}</div>)}</div>
            </div>
          </div>
        ),
        p_tabs: (c) => <div className="container-x pb-10 pt-5"><Reveal className="bx-card rounded-2xl border border-line bg-surface p-5 md:p-6"><Details key={p.id} tabs={tabs} style={c.style} /></Reveal></div>,
        p_reviews: () => reviewsOn && <Reviews slug={slug} onSummary={setSummary} />,
        p_related: (c) => related.data && related.data.length > 0 && (
          <section className="container-x py-8 md:py-10" aria-label={v(c, 'title')}>
            <SectionHeading title={v(c, 'title')} to={p.category_slug ? `/shop/${p.category_slug}` : '/shop'} />
            {c.layout === 'grid'
              ? <Reveal stagger className="grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4">{related.data.slice(0, c.limit || 8).map((r) => <ProductCard key={r.id} product={r} className="h-full" />)}</Reveal>
              : <Carousel stagger label={t('Related products')}>{related.data.slice(0, c.limit || 8).map((r) => <div key={r.id} className="w-[46vw] shrink-0 snap-start sm:w-[14.6rem]"><ProductCard product={r} className="h-full" /></div>)}</Carousel>}
          </section>
        ),
      }} />

      {/* Sticky mobile add-to-bag bar */}
      <div className={`fixed inset-x-0 bottom-0 z-40 border-t border-line bg-surface px-4 pt-2.5 shadow-lift transition-transform duration-300 lg:hidden ${stuck ? 'translate-y-0' : 'translate-y-full'}`} style={{ paddingBottom: 'max(0.625rem, env(safe-area-inset-bottom))' }} aria-hidden={!stuck} inert={!stuck}>
        <div className="flex items-center gap-3">
          <div className="min-w-0 flex-1">
            <p className="truncate text-xs text-ink-soft">{p.name}</p>
            <p className="text-sm font-bold text-ink">{money(price)}{choice.size ? <span className="ml-2 text-xs font-medium text-muted">{tx('Size {0}', { 0: choice.size })}</span> : null}</p>
          </div>
          <Button className={`shrink-0 px-7 ${added ? '!bg-ok' : ''}`} onClick={addToBag} disabled={!available}>{added ? t('Added') : available ? t('Add to bag') : t('Sold out')}</Button>
        </div>
      </div>

      <SizeGuide open={guide} onClose={() => setGuide(false)} />
    </>
  )
}
