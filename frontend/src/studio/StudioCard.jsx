import { useState } from 'react'
import { Link } from 'react-router'
import Icon from '../components/Icon'
import { Img, Price } from '../components/ui'
import { WishButton } from '../components/ProductCard'
import QuickAdd from '../components/QuickAdd'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'

/** Catalogue-style tile: tall photo, tiny grey line, centred name, style number and price. */
export default function StudioCard({ product: p }) {
  const { feature } = useStore()
  const [quick, setQuick] = useState(false)
  const year = new Date().getFullYear()
  return (
    <article className="group relative flex min-w-0 flex-col text-center">
      <div className="relative aspect-[4/5.6] overflow-hidden bg-tile">
        <Link to={`/product/${p.slug}`} aria-label={p.name} className="block h-full w-full">
          {p.image ? (
            <>
              <Img src={p.image} alt={p.name} loading="lazy" className="absolute inset-0 h-full w-full object-cover object-top transition-transform duration-700 group-hover:scale-[1.04]" />
              {p.image2 && <img src={p.image2} alt="" loading="lazy" decoding="async" className="absolute inset-0 h-full w-full object-cover object-top opacity-0 transition-opacity duration-500 group-hover:opacity-100" />}
            </>
          ) : <span className="grid h-full w-full place-items-center text-muted"><Icon name="bag" className="h-10 w-10" strokeWidth={1} /></span>}
        </Link>
        {p.discount_pct > 0 && <span data-part="sale_badge" className="sale-tag pointer-events-none absolute left-0 top-2.5 bg-brand px-2 py-0.5 text-[0.68rem] font-semibold text-white">−{p.discount_pct}%</span>}
        {feature('wishlist') && <WishButton product={p} className="absolute right-2 top-2 grid h-8 w-8 place-items-center rounded bg-black/20 text-white transition-colors hover:bg-black/40" iconClass="h-[1.05rem] w-[1.05rem]" />}
        {p.in_stock ? (
          <button type="button" onClick={() => setQuick(true)} aria-label={t('Add {0} to bag', { 0: p.name })} className="absolute inset-x-0 bottom-0 flex h-9 items-center justify-center gap-1.5 bg-night/90 text-[0.7rem] font-medium uppercase tracking-[0.1em] text-white transition-all duration-200 hover:bg-brand focus-visible:translate-y-0 md:h-10 md:translate-y-full md:group-hover:translate-y-0">
            <Icon name="plus" className="h-3.5 w-3.5" strokeWidth={2} />{t('Add to bag')}
          </button>
        ) : <span className="absolute inset-x-0 bottom-0 bg-surface/90 py-2 text-[0.68rem] font-medium uppercase tracking-[0.14em] text-muted">{t('Sold out')}</span>}
      </div>
      <div className="flex flex-1 flex-col items-center px-1 pt-3">
        <p className="text-[0.7rem] text-muted">{p.new_arrival ? t('{0} New Arrival', { 0: year }) : p.category}</p>
        <h3 className="mt-0.5 !font-normal text-[0.9rem] leading-snug tracking-normal text-ink md:text-[0.95rem]"><Link to={`/product/${p.slug}`} className="line-clamp-2 hover:text-brand">{p.name}</Link></h3>
        {p.sku && <p className="mt-1 text-[0.68rem] uppercase tracking-[0.06em] text-ink-soft">{p.sku}</p>}
        <Price price={p.price} mrp={p.mrp} className="mt-auto justify-center pt-1.5" />
      </div>
      {quick && <QuickAdd slug={p.slug} onClose={() => setQuick(false)} />}
    </article>
  )
}
