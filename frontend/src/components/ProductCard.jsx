import { useState } from 'react'
import { Link } from 'react-router'
import Icon from './Icon'
import { LogoPulse } from './Logo'
import { Img, Price, RatingPill, Reveal } from './ui'
import { useWishlist } from '../context/WishlistContext'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import QuickAdd from './QuickAdd'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/** Heart toggle with a small burst when a product is saved. */
export function WishButton({ product, className = '', iconClass = 'h-[1.15rem] w-[1.15rem]' }) {
  const wishlist = useWishlist()
  const { toast } = useToast()
  const [burst, setBurst] = useState(false)
  const wished = wishlist.has(product.id)
  const toggle = (e) => {
    e.preventDefault()
    const added = wishlist.toggle(product)
    if (added) { setBurst(true); setTimeout(() => setBurst(false), 450) }
    toast(added ? t('Saved to your wishlist') : t('Removed from wishlist'))
  }
  return (
    <button type="button" onClick={toggle} aria-pressed={wished} aria-label={wished ? t('Remove {0} from wishlist', { 0: product.name }) : t('Save {0} to wishlist', { 0: product.name })} className={`grid place-items-center transition-colors ${wished ? 'text-brand' : 'text-ink hover:text-brand'} ${className}`}>
      <Icon name="heart" fill={wished} className={`${iconClass} ${burst ? 'heart-burst' : ''}`} />
    </button>
  )
}

/**
 * Shared product card: image with second-image crossfade, badges, two-line name, price row,
 * rating and colour dots. A bottom bar with the heart and "Add to bag" slides up on hover
 * (and is always visible on touch screens).
 */
/**
 * The one product card used by every grid and shelf. Its look (style, hover, fonts, colours, badge,
 * add-to-bag button) comes from the admin's card design, applied as CSS variables and data attributes.
 */
export default function ProductCard({ product: p, eager = false, className = '' }) {
  const { feature, card } = useStore()
  const [quick, setQuick] = useState(false)
  const colors = Array.isArray(p.colors) ? p.colors : []
  const { show, cart } = card
  const wish = show.wishlist && feature('wishlist')
  const swap = card.hover === 'swap' && Boolean(p.image2)
  const label = p.in_stock ? t(cart.label) : t('Sold out')
  const openQuick = (e) => { if (e) e.preventDefault(); setQuick(true) }
  const meta = (show.rating && p.rating) || (show.category && p.category) || (show.colors && colors.length > 1)

  return (
    <article className={`pcard group lift ${swap ? 'has-swap' : ''} ${className}`}>
      <div className="pcard-media">
        <Link to={`/product/${p.slug}`} aria-label={p.name} className="pcard-img">
          {p.image ? (
            <>
              <Img src={p.image} alt={p.name} loading={eager ? 'eager' : 'lazy'} decoding="async" className="pcard-main" />
              {swap && <img src={p.image2} alt="" loading="lazy" decoding="async" className="pcard-alt" />}
            </>
          ) : (
            <span className="grid h-full w-full place-items-center text-muted"><Icon name="bag" className="h-10 w-10" strokeWidth={1} /></span>
          )}
          <span className="pointer-events-none absolute left-2 top-2 flex flex-col items-start gap-1">
            {show.discount_badge && p.discount_pct > 0 && <span data-part="sale_badge" className="pcard-badge sale-tag">{tx('{0}% off', { 0: p.discount_pct })}</span>}
            {p.new_arrival && <span className="rounded-full bg-night px-2 py-0.5 text-[0.66rem] font-bold text-white">{t('New')}</span>}
            {p.best_seller && !p.new_arrival && <span className="rounded-full bg-surface px-2 py-0.5 text-[0.66rem] font-bold text-ink ring-1 ring-line">{t('Bestseller')}</span>}
          </span>
          {!p.in_stock && <span className="absolute inset-x-0 bottom-0 z-[2] bg-surface/90 py-1.5 text-center text-[0.7rem] font-bold uppercase tracking-wider text-muted">{t('Sold out')}</span>}
        </Link>
        {wish && cart.style !== 'hover_bar' && <WishButton product={p} className="pcard-wish" iconClass="h-4 w-4" />}
        {cart.style === 'icon' && p.in_stock && (
          <button type="button" onClick={openQuick} aria-label={t('Add {0} to bag', { 0: p.name })} title={t(cart.label)} className="pcard-cart-icon"><Icon name="bag" className="h-[1.1rem] w-[1.1rem]" /></button>
        )}
      </div>

      <div className="pcard-body">
        <h3 className="pcard-name"><Link to={`/product/${p.slug}`}>{p.name}</Link></h3>
        {show.sku && p.sku && <p className="mt-0.5 text-[0.68rem] uppercase tracking-wide text-muted">SKU {p.sku}</p>}
        <Price price={p.price} mrp={p.mrp} className="pcard-price mt-1.5" />
        {meta && (
          <div className="pcard-meta">
            {show.rating && p.rating ? <RatingPill value={p.rating} count={p.review_count || 0} /> : show.category && p.category ? <span className="truncate text-xs text-muted">{p.category}</span> : <span />}
            {show.colors && colors.length > 1 && (
              <span className="flex shrink-0 items-center gap-1" aria-label={t('{0} colours', { 0: colors.length })}>
                {colors.slice(0, 4).map((c) => <span key={c.name} title={c.name} className="h-3 w-3 rounded-full ring-1 ring-black/15" style={{ background: c.hex || '#ccc' }} />)}
                {colors.length > 4 && <span className="text-[0.66rem] text-muted">+{colors.length - 4}</span>}
              </span>
            )}
          </div>
        )}
        {cart.style === 'button' && (
          <button type="button" onClick={openQuick} disabled={!p.in_stock} aria-label={p.in_stock ? t('Add {0} to bag', { 0: p.name }) : t('{0} is sold out', { 0: p.name })} className={`pcard-cart ${cart.full_width ? 'w-full' : ''}`}>
            {p.in_stock && <Icon name="bag" className="h-4 w-4 shrink-0" />}<span className="truncate">{label}</span>
          </button>
        )}
      </div>

      {cart.style === 'hover_bar' && (
        <div className="card-actions">
          {wish && <WishButton product={p} className="h-11 w-12 shrink-0 border-r border-line" />}
          <button type="button" onClick={openQuick} disabled={!p.in_stock} aria-label={p.in_stock ? t('Add {0} to bag', { 0: p.name }) : t('{0} is sold out', { 0: p.name })} className="pcard-bar-btn">{label}</button>
        </div>
      )}

      {quick && <QuickAdd slug={p.slug} onClose={() => setQuick(false)} />}
    </article>
  )
}

/** Product grid: column counts and gap come from the card design. */
export function ProductGrid({ products, eagerCount = 0 }) {
  return (
    <Reveal stagger className="pgrid">
      {products.map((p, i) => <ProductCard key={p.id} product={p} eager={i < eagerCount} />)}
    </Reveal>
  )
}

export function ProductGridSkeleton({ count = 8, className = '' }) {
  return (
    <div className={className ? `grid ${className}` : 'pgrid'} aria-hidden="true">
      {Array.from({ length: count }).map((_, i) => (
        <div key={i} className="pcard">
          <div className="pcard-media"><div className="pcard-img skeleton grid place-items-center"><LogoPulse /></div></div>
          <div className="pcard-body">
            <div className="skeleton h-3.5 w-4/5 rounded-full" />
            <div className="skeleton mt-2 h-3.5 w-3/5 rounded-full" />
            <div className="mt-3 flex items-center gap-2"><div className="skeleton h-4 w-16 rounded-full" /><div className="skeleton h-3.5 w-10 rounded-full" /></div>
            <div className="skeleton mt-2.5 h-5 w-12 rounded-md" />
          </div>
        </div>
      ))}
    </div>
  )
}
