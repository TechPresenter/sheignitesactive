import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import Icon from '../components/Icon'
import QuickAdd from '../components/QuickAdd'
import { Portal, Spinner } from '../components/ui'
import { api } from '../lib/api'
import { luminance } from '../lib/cardDesign'
import { money } from '../lib/format'
import { useEscape, useFocusTrap, useLockScroll } from '../lib/hooks'
import { useAuth } from '../context/AuthContext'
import { useCart } from '../context/CartContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'

const DESIGN = {
  eyebrow: 'Video Shopping', heading: 'Shop by', heading_accent: 'Reels', subheading: '', show_steps: true,
  steps: [{ icon: 'play', label: 'Watch Reels' }, { icon: 'bag', label: 'Tap & Shop' }, { icon: 'bolt', label: 'Get It Delivered' }],
  bg_from: '#fff1f2', bg_to: '#ffffff', accent: '', heading_color: '#1c1c1e', text_color: '#4a4c55', heading_size: 48, card_radius: 20, cards_desktop: 5, home_limit: 10,
  autoplay: 'hover', muted: true, show_duration: true, show_likes: true, show_comments: true, show_share: true, show_views: false, comments: 'approve',
  show_mrp: true, show_discount: true, button_text: 'Buy Now', button_bg: '', button_color: '#ffffff', button_shape: 'pill',
  product_card_bg: '#ffffff', product_text_color: '#1c1c1e', show_explore: true, explore_text: 'Explore More Reels', explore_link: '/reels',
}
const ICONS = ['play', 'bag', 'bolt', 'heart', 'truck', 'star', 'tag', 'spark']
const isHex = (c) => /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(String(c || '').trim())
const light = (c) => isHex(c) && luminance(String(c).trim()) > 0.6
const compact = (n) => { const v = Number(n) || 0; return v >= 1e6 ? (v / 1e6).toFixed(1).replace(/\.0$/, '') + 'M' : v >= 1000 ? (v / 1000).toFixed(1).replace(/\.0$/, '') + 'K' : String(v) }
const clock = (s) => { const v = Math.max(0, Math.round(Number(s) || 0)); return `${Math.floor(v / 60)}:${String(v % 60).padStart(2, '0')}` }
const seen = { has: (id) => { try { return sessionStorage.getItem('si_reel_' + id) === '1' } catch { return true } }, add: (id) => { try { sessionStorage.setItem('si_reel_' + id, '1') } catch { /* private mode */ } } }
const productsOf = (reel) => { const list = (Array.isArray(reel.products) ? reel.products : []).filter((p) => p && p.slug); return list.length ? list : reel.product && reel.product.slug ? [reel.product] : [] }
export const usableReels = (source) => ((source && Array.isArray(source.items) && source.items) || []).filter((r) => r && r.id && (r.video || r.poster))
/** Fire-and-forget analytics ping; never blocks the UI. */
const track = (reel, type, productId) => { api.post(`/reels/${reel.id}/event`, productId ? { type, product_id: productId } : { type }).catch(() => {}) }

/** Admin design merged over the defaults, as CSS variables for the section (nothing hardcoded). */
export function reelDesign(raw) {
  const r = raw && typeof raw === 'object' ? raw : {}
  const d = { ...DESIGN, ...Object.fromEntries(Object.entries(r).filter(([, v]) => v !== null && v !== undefined && v !== '')) }
  d.steps = (Array.isArray(r.steps) ? r.steps : DESIGN.steps).filter((s) => s && s.label).slice(0, 4)
  d.cards_desktop = Math.min(6, Math.max(3, Number(d.cards_desktop) || 5))
  d.commentsOn = Boolean(d.show_comments) && d.comments !== 'off'
  const size = Math.min(72, Math.max(28, Number(d.heading_size) || 48))
  const vars = {
    '--reel-from': isHex(d.bg_from) ? d.bg_from : DESIGN.bg_from, '--reel-to': isHex(d.bg_to) ? d.bg_to : DESIGN.bg_to,
    '--reel-accent': isHex(d.accent) ? d.accent : 'var(--color-brand)',
    '--reel-heading': isHex(d.heading_color) ? d.heading_color : DESIGN.heading_color, '--reel-text': isHex(d.text_color) ? d.text_color : DESIGN.text_color,
    '--reel-heading-size': `clamp(${Math.round(size * 0.62)}px, 5.2vw, ${size}px)`,
    '--reel-radius': Math.min(36, Math.max(0, Number(d.card_radius) || 0)) + 'px', '--reel-cols': d.cards_desktop,
    '--reel-btn-bg': isHex(d.button_bg) ? d.button_bg : 'var(--color-brand)', '--reel-btn-color': isHex(d.button_color) ? d.button_color : '#fff',
    '--reel-btn-radius': { pill: '999px', rounded: '10px', square: '2px' }[d.button_shape] || '999px',
    '--reel-card-bg': isHex(d.product_card_bg) ? d.product_card_bg : '#ffffff', '--reel-card-text': isHex(d.product_text_color) ? d.product_text_color : '#1c1c1e',
  }
  // a light band with dark text follows the theme in dark mode; custom dark designs are kept as given
  return { ...d, vars, autoDark: light(vars['--reel-from']) && light(vars['--reel-to']) }
}

/** Likes (optimistic), share and the view ping for one reel. */
function useReel(reel) {
  const { success } = useToast()
  const [liked, setLiked] = useState(Boolean(reel.liked))
  const [likes, setLikes] = useState(Number(reel.likes) || 0)
  const [comments, setComments] = useState(Number(reel.comments) || 0)
  const [pop, setPop] = useState(0)
  const like = (force) => {
    const next = force === true ? true : !liked
    if (next === liked) { if (next) setPop((p) => p + 1); return }
    setLiked(next); setLikes((n) => Math.max(0, n + (next ? 1 : -1))); if (next) setPop((p) => p + 1)
    api.post(`/reels/${reel.id}/like`).then((r) => { if (r && typeof r.likes === 'number') { setLikes(r.likes); setLiked(Boolean(r.liked)) } }).catch(() => {})
  }
  const share = async () => {
    const url = `${window.location.origin}${import.meta.env.BASE_URL.replace(/\/$/, '')}/reels?reel=${reel.id}`
    let done = false
    try { if (navigator.share) { await navigator.share({ title: reel.title || 'SHE IGNITES', url }); done = true } } catch { return }
    if (!done) { try { await navigator.clipboard.writeText(url) } catch { /* clipboard blocked */ } success(t('Link copied')) }
    track(reel, 'share')
  }
  const view = () => { if (!seen.has(reel.id)) { seen.add(reel.id); track(reel, 'view') } }
  return { liked, likes, comments, setComments, pop, like, share, view }
}

/**
 * Buying from a reel. `buy` = add to the bag and go straight to checkout; `addOnly` = just add.
 * A product with one variant is added directly; otherwise the quick size picker opens first.
 * Every successful add reports `add_to_cart` for the reel (purchase analytics depend on it).
 */
function useBuy(reel) {
  const cart = useCart()
  const navigate = useNavigate()
  const { error, success } = useToast()
  const [busy, setBusy] = useState('')
  const [quick, setQuick] = useState(null)
  const run = async (product, checkout) => {
    if (!product || busy) return
    track(reel, 'click', product.id)
    setBusy(product.slug + (checkout ? ':buy' : ':add'))
    try {
      const p = await api.get('/products/' + product.slug)
      const variants = Array.isArray(p.variants) ? p.variants : []
      if (variants.length <= 1 && p.in_stock !== false) {
        cart.add(p, variants[0] || null, 1)
        track(reel, 'add_to_cart', p.id)
        if (checkout) navigate('/checkout'); else { success(t('Added to your bag')); cart.openCart() }
      } else setQuick({ slug: product.slug, checkout })
    } catch (e) { error(e.message) } finally { setBusy('') }
  }
  const picker = quick ? <QuickAdd slug={quick.slug} after={quick.checkout ? 'checkout' : 'cart'} onAdded={(p) => track(reel, 'add_to_cart', p.id)} onClose={() => setQuick(null)} /> : null
  return { buy: (p) => run(p, true), addOnly: (p) => run(p, false), opened: (p) => track(reel, 'click', p.id), busy, picker }
}

/** The video (or a slow Ken-Burns poster when there is no video), driven by `playing`. */
function ReelMedia({ reel, playing, muted, load = true, onProgress, onPlayed }) {
  const video = useRef(null)
  useEffect(() => {
    const v = video.current
    let timer = 0
    if (playing) timer = setTimeout(onPlayed, 2000) // a view counts after 2s of playback
    if (v) { if (playing) { const p = v.play(); if (p && p.catch) p.catch(() => {}) } else v.pause() }
    return () => clearTimeout(timer)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [playing, load])
  if (!reel.video) return reel.poster ? <img src={reel.poster} alt="" loading="lazy" decoding="async" className={`reel-poster absolute inset-0 h-full w-full object-cover ${playing ? 'is-playing' : ''}`} /> : <span className="absolute inset-0 bg-gradient-to-br from-brand to-warm" />
  return <video ref={video} src={load ? reel.video : undefined} poster={reel.poster || undefined} playsInline loop muted={muted} preload={load ? 'metadata' : 'none'} onTimeUpdate={onProgress ? (e) => onProgress(e.currentTarget.duration ? e.currentTarget.currentTime / e.currentTarget.duration : 0) : undefined} className="absolute inset-0 h-full w-full object-cover" />
}

/**
 * Product mini-card, two rows so nothing can overlap at any width: thumbnail + name and one price
 * line (MRP, then % off, drop out when space is tight), then Buy Now with a bag-only button.
 * "+N products" sits on the card's top edge, over the photo, and opens the viewer's product list.
 */
function ProductChip({ product: p, design, shop, more = 0, onMore, wide = false }) {
  const off = Number(p.mrp) > Number(p.price) ? Math.round(100 - (Number(p.price) / Number(p.mrp)) * 100) : 0
  return (
    <div className={`reel-product ${wide ? 'is-wide' : ''}`}>
      {more > 0 && <button type="button" onClick={onMore} className="reel-more">{t('+{0} products', { 0: more })}</button>}
      <Link to={`/product/${p.slug}`} onClick={() => shop.opened(p)} className="flex min-w-0 items-center gap-2.5">
        <span className="relative h-[3.125rem] w-10 shrink-0 overflow-hidden rounded-lg bg-black/5">{p.image && <img src={p.image} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover object-top" />}</span>
        <span className="min-w-0 flex-1">
          <span className="block truncate text-[0.78rem] font-semibold leading-tight">{p.name}</span>
          <span className="reel-pline"><b>{money(p.price)}</b>{design.show_mrp && off > 0 && <s className="reel-mrp">{money(p.mrp)}</s>}{design.show_discount && off > 0 && <span className="reel-off">{t('{0}% off', { 0: off })}</span>}</span>
        </span>
      </Link>
      <div className="mt-1.5 flex gap-1.5">
        <button type="button" onClick={() => shop.buy(p)} disabled={Boolean(shop.busy)} className="reel-buy">{shop.busy === p.slug + ':buy' ? <Spinner className="h-4 w-4" /> : <span className="truncate">{t(design.button_text)}</span>}</button>
        <button type="button" onClick={() => shop.addOnly(p)} disabled={Boolean(shop.busy)} aria-label={t('Add {0} to bag', { 0: p.name })} title={t('Add to bag')} className="reel-add">{shop.busy === p.slug + ':add' ? <Spinner className="h-4 w-4" /> : <Icon name="bag" className="h-4 w-4" />}</button>
      </div>
    </div>
  )
}

/** Like, comment, share and views. A count of zero shows the icon only. */
function Actions({ design, actions, reel, big = false, onComments }) {
  const btn = `grid place-items-center rounded-full bg-black/35 text-white backdrop-blur transition-transform hover:scale-110 ${big ? 'h-11 w-11' : 'h-9 w-9'}`
  const count = (n) => (Number(n) > 0 ? <span>{compact(n)}</span> : null)
  const col = 'flex flex-col items-center gap-0.5'
  return (
    <div className={`reel-actions flex flex-col items-center text-[0.68rem] font-semibold text-white ${big ? 'gap-2.5' : 'gap-2'}`}>
      {design.show_likes && <span className={col}><button type="button" onClick={(e) => { e.stopPropagation(); actions.like() }} aria-pressed={actions.liked} aria-label={t('Like')} className={btn}><Icon key={actions.pop} name="heart" fill={actions.liked} className={`h-[1.1rem] w-[1.1rem] ${actions.liked ? 'text-[#ff5a6b]' : ''} ${actions.pop ? 'heart-burst' : ''}`} /></button>{count(actions.likes)}</span>}
      {design.commentsOn && <span className={col}><button type="button" onClick={(e) => { e.stopPropagation(); onComments() }} aria-label={t('Comments')} className={btn}><Icon name="chat" className="h-[1.05rem] w-[1.05rem]" /></button>{count(actions.comments)}</span>}
      {design.show_share && <button type="button" onClick={(e) => { e.stopPropagation(); actions.share() }} aria-label={t('Share')} className={btn}><Icon name="share" className="h-[1.05rem] w-[1.05rem]" /></button>}
      {design.show_views && Number(reel.views) > 0 && <span className={`is-views ${col}`}><span className={btn}><Icon name="eye" className="h-[1.05rem] w-[1.05rem]" /></span>{compact(reel.views)}</span>}
    </div>
  )
}

/** One portrait reel card. `playing` is decided by the parent so only one reel plays at a time. */
export function ReelCard({ reel, design, playing, onPlay, onStop, onOpen, className = '' }) {
  const actions = useReel(reel)
  const shop = useBuy(reel)
  const products = productsOf(reel)
  const [muted, setMuted] = useState(design.muted !== false)
  const [near, setNear] = useState(false)
  const root = useRef(null)
  // attach the video source only when the card is close to the viewport
  useEffect(() => {
    const io = new IntersectionObserver((e) => { if (e[0].isIntersecting) { setNear(true); io.disconnect() } }, { rootMargin: '300px' })
    if (root.current) io.observe(root.current)
    return () => io.disconnect()
  }, [])
  const hover = design.autoplay === 'hover'
  return (
    <article ref={root} data-reel={reel.id} className={`reel-card group ${className}`} onPointerEnter={hover ? (e) => { if (e.pointerType === 'mouse') onPlay() } : undefined} onPointerLeave={hover ? (e) => { if (e.pointerType === 'mouse') onStop() } : undefined}>
      <button type="button" onClick={() => onOpen(false)} aria-label={reel.title ? t('Open reel: {0}', { 0: reel.title }) : t('Open reel')} className="absolute inset-0 z-[1] cursor-pointer" />
      <ReelMedia reel={reel} playing={playing} muted={muted} load={near} onPlayed={actions.view} />
      <span className="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/45 via-transparent to-black/75" aria-hidden="true" />
      <div className="absolute inset-x-2.5 top-2.5 z-[2] flex items-center justify-between">
        {design.show_duration && reel.duration ? <span className="flex items-center gap-1 rounded-full bg-black/40 px-2 py-1 text-[0.68rem] font-bold text-white backdrop-blur"><Icon name="reel" className="h-3.5 w-3.5" />{clock(reel.duration)}</span> : <span />}
        {reel.video && <button type="button" onClick={() => setMuted((m) => !m)} aria-label={muted ? t('Unmute') : t('Mute')} aria-pressed={!muted} className="grid h-8 w-8 place-items-center rounded-full bg-black/40 text-white backdrop-blur transition-transform hover:scale-110"><Icon name={muted ? 'mute' : 'volume'} className="h-4 w-4" /></button>}
      </div>
      <button type="button" onClick={() => (playing ? onStop() : onPlay())} aria-label={playing ? t('Pause') : t('Play')} className={`absolute left-1/2 top-[40%] z-[2] grid h-14 w-14 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-[#1c1c1e] shadow-lift transition-all duration-300 hover:scale-110 ${playing ? 'pointer-events-none scale-75 opacity-0' : ''}`}><Icon name="play" fill className="ml-0.5 h-5 w-5" /></button>
      <div className={`absolute right-2.5 z-[2] ${products.length > 1 ? 'bottom-[8.9rem]' : products.length ? 'bottom-[7.6rem]' : 'bottom-3'}`}><Actions design={design} actions={actions} reel={reel} onComments={() => onOpen(true)} /></div>
      <div className="absolute inset-x-2 bottom-2 z-[2]">
        {products.length ? <ProductChip product={products[0]} design={design} shop={shop} more={products.length - 1} onMore={() => onOpen(false)} /> : reel.title && <p className="line-clamp-2 px-1 pb-1 pr-12 text-sm font-semibold text-white drop-shadow">{reel.title}</p>}
      </div>
      {shop.picker}
    </article>
  )
}

/** Eyebrow pill, heading with the accent word and swoosh, subheading, and the steps. */
export function ReelsHeader({ design, as: Tag = 'h2' }) {
  const tint = { background: 'color-mix(in srgb, var(--reel-accent) 12%, transparent)', color: 'var(--reel-accent-text, var(--reel-accent))' }
  return (
    <div className="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
      <div className="min-w-0">
        {design.eyebrow && <p className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold" style={tint}><Icon name="reel" className="h-4 w-4" />{t(design.eyebrow)}</p>}
        <Tag className="mt-3 font-extrabold leading-[1.05] tracking-tight" style={{ color: 'var(--reel-heading)', fontSize: 'var(--reel-heading-size)' }}>
          {t(design.heading)}{' '}
          {design.heading_accent && (
            <span className="relative inline-block whitespace-nowrap" style={{ color: 'var(--reel-accent-text, var(--reel-accent))' }}>
              {t(design.heading_accent)}
              <svg viewBox="0 0 120 12" preserveAspectRatio="none" className="absolute -bottom-2 left-0 h-2.5 w-full" aria-hidden="true"><path d="M2 8.500C22 2.500 44 2 62 5.500s38 3.500 56-1.500" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" /></svg>
            </span>
          )}
        </Tag>
        {design.subheading && <p className="mt-4 max-w-xl text-sm md:text-base" style={{ color: 'var(--reel-text)' }}>{design.subheading}</p>}
      </div>
      {design.show_steps && design.steps.length > 0 && (
        <ol className="hidden shrink-0 items-start divide-x divide-[color-mix(in_srgb,var(--reel-text)_20%,transparent)] lg:flex">
          {design.steps.map((s, i) => (
            <li key={s.label + i} className="flex w-[7.25rem] flex-col items-center px-3 text-center">
              <span className="grid h-12 w-12 place-items-center rounded-full" style={tint}><Icon name={ICONS.includes(s.icon) ? s.icon : 'spark'} className="h-5 w-5" /></span>
              <span className="mt-2 text-[0.8rem] font-semibold leading-tight" style={{ color: 'var(--reel-heading)' }}>{t(s.label)}</span>
            </li>
          ))}
        </ol>
      )}
    </div>
  )
}

const ago = (s) => {
  const d = new Date(String(s || '').replace(' ', 'T')).getTime()
  if (!d) return ''
  const m = Math.max(0, Math.round((Date.now() - d) / 60000))
  return m < 1 ? t('just now') : m < 60 ? `${m}m` : m < 1440 ? `${Math.round(m / 60)}h` : `${Math.round(m / 1440)}d`
}

/** Comment list and form for one reel. Guests give a name (remembered on this device). */
function ReelComments({ reel, onCount }) {
  const { user } = useAuth()
  const [state, setState] = useState({ loading: true, items: [], enabled: true, moderated: false })
  const [name, setName] = useState(() => { try { return localStorage.getItem('si_comment_name') || '' } catch { return '' } })
  const [body, setBody] = useState('')
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState('')
  useEffect(() => {
    let alive = true
    setState((s) => ({ ...s, loading: true }))
    api.get(`/reels/${reel.id}/comments`).then((r) => { if (alive) { const items = Array.isArray(r && r.items) ? r.items : []; setState({ loading: false, items, enabled: !r || r.enabled !== false, moderated: Boolean(r && r.moderated) }); if (r && typeof r.total === 'number') onCount(r.total) } }).catch(() => alive && setState({ loading: false, items: [], enabled: false, moderated: false }))
    return () => { alive = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [reel.id])
  const submit = async (e) => {
    e.preventDefault()
    const text = body.trim()
    const errs = {}
    if (!user && !name.trim()) errs.name = t('Enter your name.')
    if (text.length < 2) errs.body = t('Write a comment first.')
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true); setNote('')
    try {
      const r = await api.post(`/reels/${reel.id}/comments`, user ? { body: text } : { name: name.trim(), body: text })
      if (!user) { try { localStorage.setItem('si_comment_name', name.trim()) } catch { /* storage blocked */ } }
      const c = (r && r.comment) || { id: 'tmp' + Date.now(), name: user ? user.name : name.trim(), body: text, pending: state.moderated, mine: true, created_at: new Date().toISOString() }
      setState((s) => ({ ...s, items: [{ ...c, mine: true }, ...s.items] }))
      if (!c.pending) onCount((n) => n + 1)
      setBody(''); setNote((r && r.message) || '')
    } catch (err) { setErrors(err.errors && typeof err.errors === 'object' ? err.errors : { body: err.message }) } finally { setBusy(false) }
  }
  if (!state.loading && !state.enabled) return <p className="py-6 text-center text-sm text-muted">{t('Comments are turned off for this reel.')}</p>
  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <ul className="min-h-0 flex-1 space-y-3.5 overflow-y-auto pr-1" aria-live="polite">
        {state.loading ? [0, 1, 2].map((i) => <li key={i} className="flex gap-2.5"><span className="skeleton h-8 w-8 shrink-0 rounded-full" /><span className="flex-1"><span className="skeleton block h-3 w-24 rounded-full" /><span className="skeleton mt-2 block h-3 w-4/5 rounded-full" /></span></li>)
          : state.items.length === 0 ? <li className="py-8 text-center text-sm text-muted"><Icon name="chat" className="mx-auto mb-2 h-7 w-7 text-brand" />{t('Be the first to comment')}</li>
            : state.items.map((c) => (
              <li key={c.id} className={`flex gap-2.5 ${c.pending ? 'opacity-60' : ''}`}>
                {c.mine && user && user.avatar ? <img src={user.avatar} alt="" className="h-8 w-8 shrink-0 rounded-full object-cover" /> : <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-tint text-xs font-bold text-brand" aria-hidden="true">{String(c.name || '?').charAt(0).toUpperCase()}</span>}
                <span className="min-w-0 text-sm leading-snug text-ink-soft"><span className="font-semibold text-ink">{c.name}</span> <span className="text-xs text-muted">{ago(c.created_at)}</span>{c.pending && <span className="ml-1.5 rounded-full bg-warn-tint px-1.5 py-0.5 text-[0.62rem] font-semibold text-warn">{t('Awaiting approval')}</span>}<span className="mt-0.5 block whitespace-pre-line break-words">{c.body}</span></span>
              </li>
            ))}
      </ul>
      <form onSubmit={submit} noValidate className="mt-3 shrink-0 border-t border-line pt-3">
        {!user && <><label htmlFor={'rc-name-' + reel.id} className="sr-only">{t('Your name')}</label><input id={'rc-name-' + reel.id} value={name} onChange={(e) => { setName(e.target.value); setErrors((x) => ({ ...x, name: undefined })) }} maxLength={60} autoComplete="name" placeholder={t('Your name')} aria-invalid={Boolean(errors.name)} className={`field mb-2 !h-10 ${errors.name ? 'err' : ''}`} />{errors.name && <p className="-mt-1 mb-2 text-xs font-medium text-danger">{errors.name}</p>}</>}
        <div className="flex items-end gap-2">
          <label htmlFor={'rc-body-' + reel.id} className="sr-only">{t('Add a comment')}</label>
          <textarea id={'rc-body-' + reel.id} rows={1} value={body} onChange={(e) => { setBody(e.target.value.slice(0, 300)); setErrors((x) => ({ ...x, body: undefined })) }} maxLength={300} placeholder={t('Add a comment…')} aria-invalid={Boolean(errors.body)} className={`field !min-h-10 flex-1 resize-none !py-2 ${errors.body ? 'err' : ''}`} />
          <button type="submit" disabled={busy || !body.trim()} aria-label={t('Post comment')} className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand text-white transition-colors hover:bg-brand-dark disabled:opacity-40">{busy ? <Spinner className="h-4 w-4" /> : <Icon name="send" className="h-4 w-4" />}</button>
        </div>
        <p className="mt-1 flex justify-between gap-3 text-[0.7rem] text-muted"><span className={errors.body ? 'font-medium text-danger' : note ? 'font-medium text-ok' : ''} role="status">{errors.body || note}</span><span className="shrink-0">{body.length}/300</span></p>
      </form>
    </div>
  )
}

/** One reel in the immersive viewer. */
function ViewerSlide({ reel, design, playing, load, onComments, register }) {
  const actions = useReel(reel)
  const shop = useBuy(reel)
  const products = productsOf(reel)
  const [paused, setPaused] = useState(false)
  const [muted, setMuted] = useState(design.muted !== false)
  const bar = useRef(null)
  const lastTap = useRef(0)
  const [burst, setBurst] = useState(0)
  useEffect(() => { if (!playing) setPaused(false) }, [playing])
  // the active slide hands its product list and buy helpers to the viewer's side panel
  useEffect(() => { if (playing) register({ reel, setCount: actions.setComments, shop, products }) }, [playing, shop.busy]) // eslint-disable-line react-hooks/exhaustive-deps
  // tap toggles pause; a quick second tap likes the reel with a heart burst
  const tap = () => {
    const now = Date.now()
    if (now - lastTap.current < 280) { actions.like(true); setBurst((b) => b + 1); setPaused(false) } else setPaused((p) => !p)
    lastTap.current = now
  }
  return (
    <section className="relative h-full w-full snap-start snap-always overflow-hidden bg-black" aria-label={reel.title || undefined}>
      <ReelMedia reel={reel} playing={playing && !paused} muted={muted} load={load} onPlayed={actions.view} onProgress={(p) => { if (bar.current) bar.current.style.transform = `scaleX(${p})` }} />
      <button type="button" onClick={tap} aria-label={paused ? t('Play') : t('Pause')} className="absolute inset-0 z-[1]" />
      <span className="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/40 via-transparent to-black/80" aria-hidden="true" />
      <div className="absolute inset-x-0 top-0 z-[2] h-[3px] bg-white/25"><div ref={bar} className={`h-full origin-left bg-white ${!reel.video && playing && !paused ? 'reel-fill' : ''}`} style={{ transform: 'scaleX(0)' }} /></div>
      {paused && <span className="pointer-events-none absolute left-1/2 top-1/2 z-[2] grid h-16 w-16 -translate-x-1/2 -translate-y-1/2 animate-pop place-items-center rounded-full bg-black/45 text-white"><Icon name="play" fill className="ml-1 h-6 w-6" /></span>}
      {burst > 0 && <Icon key={burst} name="heart" fill className="reel-burst pointer-events-none absolute left-1/2 top-1/2 z-[3] h-24 w-24 text-[#ff5a6b]" />}
      {reel.video && <button type="button" onClick={() => setMuted((m) => !m)} aria-label={muted ? t('Unmute') : t('Mute')} aria-pressed={!muted} className="absolute left-3 top-4 z-[2] grid h-10 w-10 place-items-center rounded-full bg-black/40 text-white backdrop-blur"><Icon name={muted ? 'mute' : 'volume'} className="h-[1.1rem] w-[1.1rem]" /></button>}
      <div className={`absolute right-3 z-[2] ${products.length ? 'bottom-36 lg:bottom-6' : 'bottom-6'}`}><Actions design={design} actions={actions} reel={reel} big onComments={onComments} /></div>
      <div className="absolute inset-x-0 bottom-0 z-[2] pb-[max(0.75rem,env(safe-area-inset-bottom))]">
        {(reel.title || reel.caption) && <div className="mb-2.5 px-3 pr-16 text-white drop-shadow lg:hidden">{reel.title && <p className="line-clamp-1 text-sm font-bold">{reel.title}</p>}{reel.caption && <p className="line-clamp-2 text-[0.8rem] text-white/90">{reel.caption}</p>}</div>}
        {/* product strip: phones and tablets (desktop lists the products in the side panel) */}
        {products.length > 0 && <div className="no-scrollbar flex snap-x snap-mandatory gap-2 overflow-x-auto px-3 lg:hidden">{products.map((p) => <div key={p.id || p.slug} className={`shrink-0 snap-start ${products.length > 1 ? 'w-[88%]' : 'w-full'}`}><ProductChip product={p} design={design} shop={shop} wide /></div>)}</div>}
      </div>
      {shop.picker}
    </section>
  )
}

/**
 * Immersive viewer: a vertical snap feed, one reel per screen. Full screen on phones (swipe up / down);
 * on desktop a centred 9:16 player with the arrow keys, the wheel and arrow buttons, and a side panel
 * with the linked products and comments.
 */
export function ReelViewer({ items, design, start, onClose, comments = false, onChange }) {
  const trap = useFocusTrap(true)
  const feed = useRef(null)
  const [active, setActive] = useState(start)
  const [sheet, setSheet] = useState(comments)
  const [ctx, setCtx] = useState(null) // the active slide's reel, product list and buy helpers
  useLockScroll(true)
  useEscape(() => (sheet && window.matchMedia('(max-width: 1023px)').matches ? setSheet(false) : onClose()), true)
  const go = (d) => { const el = feed.current; if (el) el.scrollBy({ top: d * el.clientHeight, behavior: 'smooth' }) }
  useEffect(() => { const el = feed.current; if (el) el.scrollTop = start * el.clientHeight }, [start])
  useEffect(() => {
    const onKey = (e) => { if (/^(input|textarea)$/i.test(e.target.tagName)) return; if (e.key === 'ArrowDown') { e.preventDefault(); go(1) } else if (e.key === 'ArrowUp') { e.preventDefault(); go(-1) } }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])
  useEffect(() => { if (onChange && items[active]) onChange(items[active]) }, [active]) // eslint-disable-line react-hooks/exhaustive-deps
  const onScroll = (e) => { const el = e.currentTarget; const i = Math.round(el.scrollTop / Math.max(1, el.clientHeight)); if (i !== active && i >= 0 && i < items.length) setActive(i) }
  const nav = 'grid h-11 w-11 place-items-center rounded-full bg-white/15 text-white backdrop-blur transition-colors hover:bg-white/30 disabled:opacity-30'
  const reel = items[active]
  const commentsPanel = ctx && design.commentsOn && ctx.reel.id === reel.id ? <ReelComments key={reel.id} reel={reel} onCount={ctx.setCount} /> : null
  return (
    <Portal>
      <div ref={trap} role="dialog" aria-modal="true" aria-label={t('Reels')} className="fixed inset-0 z-[80] flex animate-fade-in items-center justify-center bg-black/90 lg:gap-4" style={design.vars}>
        <button type="button" onClick={onClose} aria-label={t('Close')} data-autofocus className="absolute right-3 top-3 z-20 grid h-10 w-10 place-items-center rounded-full bg-white/15 text-white backdrop-blur hover:bg-white/30"><Icon name="x" /></button>
        <div className="hidden flex-col gap-3 lg:flex">
          <button type="button" onClick={() => go(-1)} disabled={active <= 0} aria-label={t('Previous reel')} className={nav}><Icon name="chevron-down" className="h-5 w-5 rotate-180" /></button>
          <button type="button" onClick={() => go(1)} disabled={active >= items.length - 1} aria-label={t('Next reel')} className={nav}><Icon name="chevron-down" className="h-5 w-5" /></button>
        </div>
        <div ref={feed} onScroll={onScroll} className="no-scrollbar h-[100dvh] w-full snap-y snap-mandatory overflow-y-auto overscroll-contain lg:aspect-[9/16] lg:h-[min(90vh,48rem)] lg:w-auto lg:rounded-[var(--reel-radius)]">
          {items.map((r, i) => <ViewerSlide key={r.id} reel={r} design={design} playing={i === active} load={i === active || i === active + 1} onComments={() => setSheet(true)} register={setCtx} />)}
        </div>
        {/* desktop side panel: products and comments for the active reel */}
        <aside className="hidden h-[min(90vh,48rem)] w-[22rem] flex-col overflow-hidden rounded-2xl bg-surface p-4 text-ink-soft lg:flex" aria-label={t('Reel details')}>
          {(reel.title || reel.caption) && <div className="mb-3 shrink-0 pr-8">{reel.title && <p className="text-base font-bold text-ink">{reel.title}</p>}{reel.caption && <p className="mt-0.5 line-clamp-3 text-sm">{reel.caption}</p>}</div>}
          {ctx && ctx.reel.id === reel.id && ctx.products.length > 0 && (
            <div className="mb-3 max-h-[42%] shrink-0 overflow-y-auto">
              <p className="mb-2 text-xs font-bold uppercase tracking-wider text-muted">{t('Shop this reel')}</p>
              <ul className="space-y-2">{ctx.products.map((p) => <li key={p.id || p.slug}><ProductChip product={p} design={design} shop={ctx.shop} wide /></li>)}</ul>
            </div>
          )}
          {design.commentsOn && <><p className="mb-2 shrink-0 border-t border-line pt-3 text-xs font-bold uppercase tracking-wider text-muted">{t('Comments')}</p>{commentsPanel}</>}
        </aside>
        {/* comments bottom sheet on phones and tablets */}
        {sheet && design.commentsOn && (
          <div className="absolute inset-0 z-30 flex flex-col justify-end lg:hidden">
            <div className="absolute inset-0 bg-black/40" onClick={() => setSheet(false)} aria-hidden="true" />
            <div className="relative flex max-h-[72dvh] min-h-[46dvh] animate-slide-up flex-col rounded-t-3xl bg-surface p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
              <div className="mb-3 flex shrink-0 items-center justify-between"><p className="text-base font-bold text-ink">{t('Comments')}</p><button type="button" onClick={() => setSheet(false)} aria-label={t('Close comments')} className="grid h-9 w-9 place-items-center rounded-full bg-tile text-ink"><Icon name="x" className="h-4 w-4" /></button></div>
              {commentsPanel}
            </div>
          </div>
        )}
      </div>
    </Portal>
  )
}

/** Which reel plays: hover / click set it directly; "inview" follows the card nearest the centre. */
export function useReelPlayback(design, container) {
  const [playing, setPlaying] = useState(null)
  useEffect(() => {
    if (design.autoplay !== 'inview' || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    const el = container.current
    if (!el) return undefined
    let visible = false
    const pick = () => {
      if (!visible || document.hidden) { setPlaying(null); return }
      const mid = window.innerWidth / 2
      let best = null; let dist = Infinity
      el.querySelectorAll('[data-reel]').forEach((c) => { const r = c.getBoundingClientRect(); const d = Math.abs(r.left + r.width / 2 - mid); if (r.bottom > 0 && r.top < window.innerHeight && d < dist) { dist = d; best = c.dataset.reel } })
      setPlaying(best)
    }
    const io = new IntersectionObserver((e) => { visible = e[0].intersectionRatio >= 0.6; pick() }, { threshold: [0, 0.6, 1] })
    io.observe(el)
    const scroller = el.querySelector('[data-reel-track]')
    let raf = 0
    const onScroll = () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(pick) }
    if (scroller) scroller.addEventListener('scroll', onScroll, { passive: true })
    document.addEventListener('visibilitychange', pick)
    return () => { io.disconnect(); if (scroller) scroller.removeEventListener('scroll', onScroll); document.removeEventListener('visibilitychange', pick); cancelAnimationFrame(raf) }
  }, [design.autoplay, container])
  return [playing, setPlaying]
}

/** Home section: gradient band, header, snap carousel of reel cards, dots and the explore button. */
export default function ReelsSection({ reels }) {
  const design = reelDesign(reels && reels.design)
  const items = usableReels(reels).slice(0, Math.max(1, Number(design.home_limit) || 10))
  const root = useRef(null)
  const strip = useRef(null)
  const [playing, setPlaying] = useReelPlayback(design, root)
  const [open, setOpen] = useState(null) // { index, comments }
  const [page, setPage] = useState(0)
  const [pages, setPages] = useState(1)
  useEffect(() => {
    const el = strip.current
    if (!el) return undefined
    const measure = () => { setPages(Math.max(1, Math.round(el.scrollWidth / Math.max(1, el.clientWidth)))); setPage(Math.round(el.scrollLeft / Math.max(1, el.clientWidth))) }
    measure()
    el.addEventListener('scroll', measure, { passive: true })
    const ro = new ResizeObserver(measure)
    ro.observe(el)
    return () => { el.removeEventListener('scroll', measure); ro.disconnect() }
  }, [items.length])
  if (!items.length) return null
  const scroll = (d) => { const el = strip.current; if (el) el.scrollBy({ left: d * el.clientWidth * 0.85, behavior: 'smooth' }) }
  const arrow = 'absolute top-[45%] z-10 hidden h-11 w-11 -translate-y-1/2 place-items-center rounded-full bg-surface text-ink shadow-lift ring-1 ring-line transition-all hover:text-brand disabled:opacity-0 md:grid'
  const external = /^https?:\/\//i.test(design.explore_link)
  const exploreBody = <><Icon name="bag" className="h-[1.1rem] w-[1.1rem]" />{t(design.explore_text)}<Icon name="chevron-right" className="nudge h-4 w-4" strokeWidth={2.2} /></>
  const exploreCls = 'reel-explore group inline-flex h-12 items-center gap-2.5 rounded-full border-2 px-7 text-sm font-bold transition-colors'
  return (
    <section ref={root} className={`reels-band mt-10 py-9 md:py-12 ${design.autoDark ? 'auto-dark' : ''}`} style={design.vars} aria-label={`${design.heading} ${design.heading_accent}`}>
      <div className="container-x">
        <ReelsHeader design={design} />
        <div className="relative mt-7">
          <button type="button" onClick={() => scroll(-1)} disabled={page <= 0} aria-label={t('Previous reels')} className={`${arrow} -left-4`}><Icon name="chevron-left" className="h-5 w-5" /></button>
          <div ref={strip} data-reel-track className="reel-track no-scrollbar">
            {items.map((r, i) => <ReelCard key={r.id} reel={r} design={design} playing={playing === String(r.id) && !open} onPlay={() => setPlaying(String(r.id))} onStop={() => setPlaying((p) => (p === String(r.id) ? null : p))} onOpen={(comments) => { setPlaying(null); setOpen({ index: i, comments }) }} />)}
          </div>
          <button type="button" onClick={() => scroll(1)} disabled={page >= pages - 1} aria-label={t('Next reels')} className={`${arrow} -right-4`}><Icon name="chevron-right" className="h-5 w-5" /></button>
        </div>
        {pages > 1 && <div className="mt-5 flex justify-center gap-1.5" aria-hidden="true">{Array.from({ length: pages }).map((_, i) => <span key={i} className={`h-1.5 rounded-full transition-all duration-300 ${i === page ? 'w-6' : 'w-1.5 opacity-30'}`} style={{ background: 'var(--reel-accent)' }} />)}</div>}
        {design.show_explore && (
          <div className="mt-7 text-center">
            {external ? <a href={design.explore_link} className={exploreCls}>{exploreBody}</a> : <Link to={design.explore_link || '/reels'} className={exploreCls}>{exploreBody}</Link>}
          </div>
        )}
      </div>
      {open && <ReelViewer items={items} design={design} start={open.index} comments={open.comments} onClose={() => setOpen(null)} />}
    </section>
  )
}
