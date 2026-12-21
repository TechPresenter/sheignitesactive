import { Link } from 'react-router'
import Icon from '../components/Icon'
import { Img, Reveal } from '../components/ui'
import { splitTitle } from '../lib/format'
import Ticket from '../builder/Ticket'
import { Go, media, rows, v } from '../builder/lib'
import { getDoc } from '../builder/store'
import { t } from '../i18n'
import StudioCard from './StudioCard'
import { Title } from './shared'

/* ------------------------------------------------------- 5. Classification */
export function Categories({ c, categories, image }) {
  const columns = rows(c, 'links').filter((x) => x.title)
  const fabric = getDoc('home').sections.some((s) => s.type === 'fabric' && !s.hidden)

  // TOP + one tile per category + More, padded with shortcuts so the grid has no ragged last row
  const tiles = [
    { key: 'top', to: '/shop?best=1', top: true },
    ...categories.map((c) => ({ key: c.slug, to: `/shop/${c.slug}`, icon: c.icon || 'spark', name: c.name, label: Number(c.product_count) === 1 ? t('1 style') : t('{0} styles', { 0: c.product_count }) })),
  ]
  const more = { key: 'more', to: '/shop', icon: 'grid', name: t('See all'), label: t('All products') }
  const extras = [{ key: 'new', to: '/shop?new=1', icon: 'spark', name: t('New in'), label: t('Latest drop') }, { key: 'sale', to: '/shop?sale=1', icon: 'tag', name: t('Sale'), label: t('Offers') }]
  let cols = 5
  for (let add = 0; add <= extras.length; add++) {
    const n = tiles.length + add + 1
    if (n % 5 === 0) { tiles.push(...extras.slice(0, add)); cols = 5; break }
    if (n % 6 === 0) { tiles.push(...extras.slice(0, add)); cols = 6; break }
  }
  tiles.push(more)

  return (
    <section className="bg-surface pb-10 pt-14 md:pt-20" aria-label={t('Shop by category')}>
      <Title title={v(c, 'title')} sub={v(c, 'sub')} />
      <div className="inner mt-8">
        {c.shortcuts !== false && columns.length > 0 && <Reveal className="bx-keep relative isolate grid h-44 overflow-hidden bg-[#3d4249] text-center text-white md:h-64" style={{ gridTemplateColumns: `repeat(${columns.length}, minmax(0, 1fr))` }}>
          {image && <Img src={image} alt="" loading="lazy" className="absolute inset-0 -z-10 h-full w-full scale-[1.06] object-cover object-[50%_18%] !opacity-55 grayscale" />}
          <span className="absolute inset-0 -z-10 bg-gradient-to-b from-black/45 via-black/25 to-black/55" aria-hidden="true" />
          {columns.map((x, i) => (
            <Go key={i} to={x.link === '/#fabric' && !fabric ? '/about' : x.link || '/shop'} className={`group flex flex-col items-center px-1 pt-7 transition-colors hover:bg-black/35 md:pt-10 ${i > 0 ? 'border-l border-white/45' : ''}`}>
              <span className="text-[0.66rem] font-light uppercase leading-tight tracking-wide text-white/90 sm:text-sm md:text-lg">{v(x, 'title')}</span>
              <span className="mt-1.5 font-display text-[0.5rem] font-bold uppercase tracking-wide underline decoration-1 underline-offset-[3px] sm:text-[0.62rem] md:text-xs">{v(x, 'label')}</span>
            </Go>
          ))}
        </Reveal>}

        <ul className={`mt-4 grid grid-cols-3 gap-2.5 sm:grid-cols-4 md:gap-4 ${cols === 6 ? 'lg:grid-cols-6' : 'lg:grid-cols-5'}`}>
          {tiles.map((x) => (
            <li key={x.key}>
              <Link to={x.to} className="group flex aspect-[1/0.92] flex-col items-center justify-center rounded-lg bx-card bg-tile px-1 text-center transition-colors duration-200 hover:bg-night hover:text-white">
                {x.top ? (
                  <>
                    <span className="text-sm font-light text-ink group-hover:text-white md:text-base">{t('Hot series')}</span>
                    <span className="mt-1 font-display text-2xl font-extrabold leading-none text-brand md:text-3xl">TOP</span>
                  </>
                ) : (
                  <>
                    <Icon name={x.icon} className="h-7 w-7 text-ink group-hover:text-white md:h-8 md:w-8" strokeWidth={1.1} />
                    <span className="mt-2 text-[0.8rem] leading-tight text-ink group-hover:text-white md:text-[0.95rem]">{x.name}</span>
                    <span className="mt-0.5 text-[0.68rem] font-light lowercase text-muted group-hover:text-white/70 md:text-xs">{x.label}</span>
                  </>
                )}
              </Link>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

/* ---------------------------------------------------------------- 6. Sale */
export function SaleBanner({ c }) {
  return (
    <section className={`${c.pattern === false ? 'bg-sale-btn' : 'sale-pattern'} px-4 py-12 md:py-20`} aria-label={t('Sale')}>
      <Reveal className="on-light relative mx-auto max-w-[34rem] bg-white px-5 py-8 text-center shadow-lift md:px-10 md:py-10">
        {v(c, 'eyebrow') && <span className="absolute -top-2 left-3 w-[4.6rem] bg-[#f6b800] px-1.5 pb-4 pt-2 text-center font-display text-[0.7rem] font-extrabold uppercase leading-[1.05] text-[#111]" style={{ clipPath: 'polygon(0 0, 100% 0, 100% 100%, 50% 82%, 0 100%)' }}>{v(c, 'eyebrow')}</span>}
        <p className="font-display text-[4.2rem] font-extrabold leading-[0.85] text-sale md:text-[5.5rem]">{v(c, 'big')}</p>
        <h2 className="st-display mt-3 text-2xl md:text-[2.1rem]">{v(c, 'title')}</h2>
        {v(c, 'subtitle') && <p className="mx-auto mt-2 max-w-sm text-sm font-light text-ink-soft">{v(c, 'subtitle')}</p>}
        <div className="mx-auto mt-5 grid max-w-sm auto-cols-fr grid-flow-col gap-px overflow-hidden rounded bg-white">
          {v(c, 'cta_text') && <Go to={c.link || '/shop?sale=1'} className="bg-sale-btn px-2 py-2.5 text-white transition-colors hover:bg-wine"><span className="block text-sm font-semibold md:text-base">{v(c, 'cta_text')}</span><span className="block text-[0.68rem] font-light text-white/85">{v(c, 'cta_small')}</span></Go>}
          {v(c, 'cta2') && <Go to={c.link2 || '/shop?best=1'} className="bg-sale-btn px-2 py-2.5 text-white transition-colors hover:bg-wine"><span className="block text-sm font-semibold md:text-base">{v(c, 'cta2')}</span><span className="block text-[0.68rem] font-light text-white/85">{v(c, 'cta2_small')}</span></Go>}
        </div>
        <p className="mt-4 text-[0.55rem] font-light uppercase tracking-[0.28em] text-ink-soft md:text-[0.62rem]">{t('Performance activewear for women')} · She Ignites</p>
      </Reveal>
    </section>
  )
}

/* ------------------------------------------------------------- 7. Coupons */
export function Coupons({ c, coupons }) {
  if (!coupons.length) return null
  return (
    <section className="bg-surface py-12 md:py-16" aria-label={t('Coupons')}>
      <div className="bx-row flex justify-center text-ink"><Icon name="gift" className="h-7 w-7" strokeWidth={1.3} /></div>
      <Title title={v(c, 'title')} sub={v(c, 'sub')} className="mt-1" />
      <ul className="mx-auto mt-9 flex max-w-[46rem] flex-wrap justify-center gap-x-3 gap-y-6 px-4">
        {coupons.slice(0, c.limit || 3).map((x, i) => (
          <Reveal as="li" key={x.code} delay={i * 80} className="w-full sm:w-[calc((100%-1.5rem)/3)] sm:min-w-[14rem]">
            <Ticket coupon={x} />
            <p className="mt-2 flex items-center justify-center gap-1.5 text-xs font-light text-ink-soft">
              <span className="grid h-4 w-4 place-items-center rounded-full bg-brand text-[0.6rem] font-semibold text-white">{i + 1}</span>
              {t('Use code')} <strong className="font-semibold text-ink">{x.code}</strong> {t('at checkout')} ››
            </p>
          </Reveal>
        ))}
      </ul>
    </section>
  )
}



/* --------------------------- 8. Collection banner + "MAIN SERIES" product grid */
export function CollectionBanner({ b }) {
  const [head, tail] = splitTitle(v(b, 'title'), 1)
  return (
    <Reveal as="section" className="bg-soft" aria-label={b.title}>
      <Go to={b.link || '/shop'} className="group relative grid min-h-[13rem] grid-cols-[1fr_1fr] items-center overflow-hidden md:min-h-[23rem] md:grid-cols-[1fr_1.25fr_1fr]">
        <div className="relative z-10 pl-5 md:pl-12">
          {head && <p className="font-display text-sm font-light uppercase tracking-wide text-ink md:text-xl">{head}</p>}
          <p className="st-accent text-[2.3rem] leading-[0.95] md:text-5xl lg:text-[3.9rem]">{tail}{/[.!?।]$/.test(tail) ? '' : '.'}</p>
          <p className="mt-3 inline-flex items-center gap-1.5 text-[0.7rem] font-medium uppercase tracking-[0.12em] text-ink underline-offset-4 group-hover:underline md:mt-5 md:text-xs">{v(b, 'cta_text') || t('Explore')}<Icon name="arrow-right" className="h-3.5 w-3.5" /></p>
        </div>
        <div className="relative h-full min-h-[13rem] overflow-hidden md:min-h-[23rem]">
          {b.image && <Img src={media(b.image, 1200)} alt={b.title || ''} loading="lazy" className="absolute inset-0 h-full w-full object-cover scale-[1.05] object-top transition-transform duration-700 group-hover:scale-[1.09]" />}
        </div>
        <div className="hidden pr-12 text-right md:block">
          {b.eyebrow && <p className="text-sm font-light uppercase tracking-wide text-brand">{v(b, 'eyebrow')}</p>}
          {b.subtitle && <p className="ml-auto mt-1.5 max-w-[15rem] font-accent text-base italic leading-snug text-brand">{v(b, 'subtitle')}</p>}
        </div>
      </Go>
    </Reveal>
  )
}

const SERIES_SUB = { Dress: 'Dress and skirt series', Jumpsuit: 'Jumpsuit series', Set: 'Set series' }

export function ProductBlock({ title = t('Main series'), sub, products, more, moreLabel = t('Explore more'), limit = 8 }) {
  if (!products || !products.length) return null
  // two full rows at most; a single leftover would sit alone in the last row
  let list = products.slice(0, limit)
  if (list.length > 4 && list.length % 4 === 1) list = list.slice(0, -1)
  return (
    <section className="bg-surface pb-14 pt-10 md:pb-20 md:pt-12" aria-label={`${title} ${sub || ''}`}>
      <Title title={title} sub={sub} />
      <div className="inner mt-6">
        <div className="-mx-0.5 flex flex-wrap justify-center gap-y-7">
          {list.map((p, i) => <div key={p.id} className={`w-1/2 px-0.5 md:flex md:w-1/4 [&>article]:w-full ${list.length > 2 && list.length % 2 === 1 && i === list.length - 1 ? 'hidden' : 'flex'}`}><StudioCard product={p} /></div>)}
        </div>
        {more && moreLabel && (
          <div className="mt-10 text-center">
            <Go to={more} className="inline-flex h-10 w-full max-w-sm items-center justify-center gap-1 border border-ink text-base text-ink transition-colors hover:bg-night hover:text-white">{moreLabel} <span aria-hidden="true">›</span></Go>
          </div>
        )}
      </div>
    </section>
  )
}

/** Interleaves banner i with series grid i, like the reference. Either list may be empty. */
export function SeriesFlow({ c, series }) {
  const banners = c.banners === false ? [] : rows(c, 'slides').filter((b) => b.title || b.image)
  const list = (series || []).filter((s) => s.products && s.products.length)
  const out = []
  const n = Math.max(list.length, banners.length)
  for (let i = 0; i < n; i++) {
    if (banners[i]) out.push(<CollectionBanner key={'b' + i} b={banners[i]} />)
    if (list[i]) out.push(<ProductBlock key={'s' + i} title={v(c, 'title')} moreLabel={v(c, 'more')} limit={c.limit || 8} sub={t(SERIES_SUB[list[i].name] || '{0} series', { 0: list[i].name })} products={list[i].products} more={`/shop?series=${encodeURIComponent(list[i].name)}`} />)
  }
  return <>{out}</>
}

/* -------------------------------------------------------- 9. Best sellers */
export function BestSellers({ c, products }) {
  return <ProductBlock title={v(c, 'title')} sub={v(c, 'sub')} products={products} limit={c.limit || 8} more={c.link || '/shop?best=1'} moreLabel={v(c, 'more')} />
}

