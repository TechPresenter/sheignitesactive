import { useEffect } from 'react'
import { Link } from 'react-router'
import Icon from '../components/Icon'
import { Carousel, Img, Reveal, Stars } from '../components/ui'
import { money } from '../lib/format'
import { useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { MainBanner, OfferStrip, WideBanner } from './NkBanners'
import CategoryIcon from '../components/CategoryIcon'
import ReelsSection from './Reels'
import Showcase from './Showcase'
import ProductCard from '../components/ProductCard'
import { LogoPulse } from '../components/Logo'
import { t } from '../i18n'

const PASTELS = ['#fde2e4', '#fff1d6', '#dff1ff', '#e4f5e6', '#efe4ff', '#ffe6d5', '#dff4f1', '#fdeef4', '#eaeeff']
const MOODS = ['linear-gradient(135deg,#6f9fd6,#b9d6f3)', 'linear-gradient(135deg,#d9916c,#f3cbb4)', 'linear-gradient(135deg,#e0a94a,#f7dc9f)', 'linear-gradient(135deg,#8ea383,#cbdac1)']
const ORDER = ['main_banner', 'offer_strip', 'wide_banner', 'reels', 'showcase', 'hero', 'offers', 'sale', 'category_deals', 'new_arrivals', 'best_sellers', 'collections', 'series', 'trending', 'categories', 'activities', 'more', 'testimonials', 'shop_all']
const ABOVE_FOLD = ['main_banner', 'offer_strip', 'hero'] // never delayed by the scroll reveal
const isPhoto = (src) => !!src && !/\.svg(\?|$)/i.test(src)

/* ---------- building blocks ---------- */

const Title = ({ children, to, more = t('View all') }) => (
  <div className="mb-4 flex items-end justify-between gap-4">
    <h2 className="text-[1.3rem] font-bold text-ink md:text-[1.45rem]">{children}</h2>
    {to && <Link to={to} className="group shrink-0 text-sm font-semibold text-brand hover:underline">{more} <span className="nudge">→</span></Link>}
  </div>
)

const ShopNow = ({ label = t('Shop now') }) => (
  <span className="inline-flex h-9 shrink-0 items-center gap-1 rounded-full bg-surface px-4 text-[0.82rem] font-bold text-brand shadow-soft">{label} <span className="nudge">→</span></span>
)

const ViewAll = ({ to, label = t('View all') }) => (
  <Link to={to} className="group mt-5 flex h-11 items-center justify-center rounded-full border border-brand bg-surface text-sm font-semibold text-brand transition-colors hover:bg-brand hover:text-white">{label} <span className="nudge ml-1">→</span></Link>
)

/* ---------- sections ---------- */

function Hero({ cards }) {
  if (!cards.length) return null
  return (
    <section className="container-x pt-4 md:pt-5" aria-label={t('Featured offers')}>
      <Carousel autoplay={5000} dots label={t('Featured offers')}>
        {cards.map((b, i) => (
          <Link key={b.id || i} to={b.link || '/shop'} className="group relative aspect-square w-[82vw] shrink-0 snap-start overflow-hidden rounded-2xl sm:w-[26rem] lg:w-[30.5rem]" style={{ background: b.bg_color || '#2f4463' }}>
            {b.image && <Img src={b.image} alt="" loading={i < 2 ? 'eager' : 'lazy'} className="absolute inset-0 h-full w-full object-cover object-top transition-transform duration-700 group-hover:scale-[1.03]" />}
            <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/10 to-transparent" />
            {b.eyebrow && <span className="absolute left-0 top-0 rounded-br-xl bg-surface/90 px-3 py-1.5 text-[0.7rem] font-bold uppercase tracking-wide text-ink">{b.eyebrow}</span>}
            <div className="absolute inset-x-0 bottom-0 flex items-end justify-between gap-3 p-4 md:p-5">
              <div className="min-w-0 text-white">
                <p className="text-xl font-bold leading-tight md:text-2xl">{b.title}</p>
                {b.subtitle && <p className="mt-0.5 line-clamp-2 text-sm font-medium text-white/90 md:text-base">{b.subtitle}</p>}
              </div>
              <ShopNow />
            </div>
          </Link>
        ))}
      </Carousel>
    </section>
  )
}

function Offers({ offers }) {
  const { success } = useToast()
  if (!offers.length) return null
  const copy = (o) => {
    if (!o.code) return
    if (navigator.clipboard) navigator.clipboard.writeText(o.code).catch(() => {})
    success(t('Code {0} copied. Apply it in your bag.', { 0: o.code }))
  }
  return (
    <section className="container-x mt-5" aria-label={t('Offers')}>
      <Carousel inset autoplay={7000} label={t('Offers')}>
        {offers.map((o, i) => (
          <button key={i} type="button" onClick={() => copy(o)} className="flex h-[4.5rem] w-[88vw] shrink-0 snap-start items-center gap-4 rounded-xl border border-brand/40 bg-surface px-4 text-left transition-colors hover:border-brand sm:w-[36rem]">
            <span className="grid h-11 min-w-[6.5rem] shrink-0 place-items-center rounded-md bg-brand px-3 text-xs font-extrabold tracking-wide text-white">{o.badge}</span>
            <span className="h-9 w-px shrink-0 bg-night/70" aria-hidden="true" />
            <span className="min-w-0 flex-1 text-[0.95rem] font-bold leading-snug text-ink md:text-[1.05rem]">{o.title}</span>
            {o.code && <span className="hidden shrink-0 items-center gap-1 text-xs font-semibold text-brand sm:flex"><Icon name="copy" className="h-3.5 w-3.5" />{t('Copy')}</span>}
          </button>
        ))}
      </Carousel>
    </section>
  )
}

function Sale({ banner }) {
  if (!banner) return null
  return (
    <section className="container-x mt-6">
      <Link to={banner.link || '/shop?sale=1'} className="group relative flex min-h-[9.5rem] items-center justify-between gap-6 overflow-hidden rounded-2xl px-6 py-7 md:px-12" style={{ background: 'linear-gradient(100deg,#dff0ff 0%,#fde9ec 55%,#ffe7da 100%)' }}>
        <div className="min-w-0">
          {banner.eyebrow && <p className="text-xs font-bold uppercase tracking-[0.18em] text-brand">{banner.eyebrow}</p>}
          <p className="mt-1 text-3xl font-extrabold uppercase leading-none tracking-tight text-info md:text-5xl">{banner.title}</p>
          {banner.subtitle && <p className="mt-2 max-w-2xl text-sm font-semibold text-ink md:text-lg">{banner.subtitle}</p>}
        </div>
        <span className="hidden sm:block"><ShopNow label={banner.cta_text || t('Shop now')} /></span>
      </Link>
    </section>
  )
}

function CategoryDeals({ categories }) {
  if (!categories.length) return null
  return (
    <section className="mt-8 bg-surface py-2">
      <div className="container-x">
        <Title to="/shop" more={t('All categories')}>{t('Top deals by category')}</Title>
        <Carousel stagger>
          {categories.map((c) => (
            <Link key={c.slug} to={'/shop/' + c.slug} className="group w-[40vw] shrink-0 snap-start text-center sm:w-[14.2rem]">
              <div className="relative aspect-[3/4] overflow-hidden rounded-xl bg-tile">
                {c.cover && <Img src={c.cover} alt={c.name} loading="lazy" className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105" />}
                <span className="absolute inset-x-0 bottom-2 mx-auto w-fit max-w-[88%] truncate rounded-md bg-surface/85 px-2 py-1 text-[0.68rem] font-medium text-ink backdrop-blur">{c.name}</span>
              </div>
              <p className="mt-2.5 text-[1.02rem] font-bold text-ink">{c.max_discount > 0 ? t('Up to {0}% off', { 0: c.max_discount }) : t('From {0}', { 0: money(c.min_price) })}</p>
              <p className="text-sm text-ink-soft">{c.max_discount > 0 && c.min_price ? t('{0} from {1}', { 0: c.name, 1: money(c.min_price) }) : c.name}</p>
            </Link>
          ))}
        </Carousel>
      </div>
    </section>
  )
}

/** Band above a product shelf, drawn from the design saved in Admin → Product design → Section banners. */
function ShelfBanner({ b, image }) {
  const img = b.layout === 'text_only' || b.image_source === 'none' ? null : (b.image || image || null)
  useEffect(() => {
    if (!b.font || b.font === 'Inter') return
    const id = 'gf-' + b.font.replace(/\s+/g, '-')
    if (document.getElementById(id)) return
    const link = document.createElement('link')
    link.id = id; link.rel = 'stylesheet'
    link.href = `https://fonts.googleapis.com/css2?family=${encodeURIComponent(b.font).replace(/%20/g, '+')}:wght@500;600;700;800&display=swap`
    document.head.appendChild(link)
  }, [b.font])
  const vars = {
    '--sb-from': b.bg_from, '--sb-to': b.bg_to, '--sb-angle': `${b.bg_angle}deg`, '--sb-text': b.text_color, '--sb-title': b.title_color, '--sb-accent': b.accent,
    '--sb-btn-bg': b.button_bg, '--sb-btn-color': b.button_color, '--sb-h': `${b.height}px`, '--sb-h-m': `${b.height_mobile}px`, '--sb-radius': `${b.radius}px`,
    '--sb-img-w': `${b.image_width}%`, '--sb-fit': b.image_fit, '--sb-focus': b.image_focus, '--sb-overlay': b.overlay / 100, '--sb-overlay-color': b.overlay_color,
    '--sb-title-size': `${b.title_size}px`, '--sb-title-weight': b.title_weight, ...(b.font && b.font !== 'Inter' ? { '--sb-font': `"${b.font}", Inter, sans-serif` } : {}),
  }
  const attrs = { className: 'sb', style: vars, 'data-layout': b.layout, 'data-has-img': img ? '1' : '0', 'data-align': b.align, 'data-valign': b.valign, 'data-fade': b.image_fade ? '1' : '0', 'data-joined': b.joined ? '1' : '0', 'data-hover': b.hover }
  const body = (
    <>
      <span className="sb-deco" data-deco={b.deco} aria-hidden="true" />
      {img && <img className="sb-img" src={img} alt="" loading="lazy" decoding="async" draggable={false} />}
      <span className="sb-overlay" aria-hidden="true" />
      <span className="sb-copy">
        {b.eyebrow && <span className="sb-eyebrow" data-style={b.eyebrow_style}>{t(b.eyebrow)}</span>}
        {b.title && <span className="sb-title block">{t(b.title)}</span>}
        {b.subtitle && <span className="sb-sub block">{t(b.subtitle)}</span>}
        {b.button_text && <span className="sb-btn" data-style={b.button_style} data-shape={b.button_shape}>{t(b.button_text)} <span aria-hidden="true">→</span></span>}
      </span>
    </>
  )
  const label = t(b.title) || undefined
  return /^https?:\/\//i.test(b.link) ? <a href={b.link} aria-label={label} {...attrs}>{body}</a> : <Link to={b.link} aria-label={label} {...attrs}>{body}</Link>
}

function ProductShelf({ title, products, to, banner, image }) {
  if (!products.length) return null
  const on = Boolean(banner && banner.enabled)
  return (
    <section className="mt-9">
      {on && <div className={`container-x ${banner.joined ? '' : 'mb-3'}`}><ShelfBanner b={banner} image={image} /></div>}
      {!on && <div className="container-x"><Title>{title}</Title></div>}
      <div className="bg-soft py-4">
        <div className="container-x">
          <Carousel stagger>{products.map((p) => <div key={p.id} className="w-[44vw] shrink-0 snap-start sm:w-[13.25rem]"><ProductCard product={p} /></div>)}</Carousel>
          <ViewAll to={to} />
        </div>
      </div>
    </section>
  )
}

function Popular({ banners }) {
  if (!banners.length) return null
  return (
    <section className="container-x mt-9">
      <Title>{t('Popular this season')}</Title>
      <Carousel stagger>
        {banners.map((b, i) => (
          <Link key={b.id || i} to={b.link || '/shop'} className="group relative aspect-[16/9] w-[86vw] shrink-0 snap-start overflow-hidden rounded-2xl sm:w-[32rem]" style={{ background: b.bg_color || '#1c1c1e' }}>
            {b.image && <Img src={b.image} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover object-top transition-transform duration-700 group-hover:scale-[1.03]" />}
            <div className="absolute inset-0 bg-gradient-to-t from-black/75 via-black/5 to-transparent" />
            {b.eyebrow && <span className="absolute left-0 top-0 rounded-br-xl bg-surface/90 px-3 py-1.5 text-[0.7rem] font-bold uppercase tracking-wide text-ink">{b.eyebrow}</span>}
            <div className="absolute inset-x-0 bottom-0 flex items-end justify-between gap-3 p-4">
              <div className="min-w-0 text-white"><p className="text-lg font-bold leading-tight md:text-xl">{b.title}</p>{b.subtitle && <p className="line-clamp-1 text-sm text-white/90">{b.subtitle}</p>}</div>
              <ShopNow />
            </div>
          </Link>
        ))}
      </Carousel>
    </section>
  )
}

function TheEdit({ series, categories }) {
  const tiles = [
    ...series.map((s) => ({ key: 's-' + s.name, label: s.name, caption: `${s.products.length} styles in the ${s.name.toLowerCase()} series`, to: '/shop?series=' + encodeURIComponent(s.name), image: (s.products.find((p) => isPhoto(p.image)) || s.products[0] || {}).image })),
    ...categories.map((c) => ({ key: 'c-' + c.slug, label: c.name, caption: c.max_discount > 0 ? t('Up to {0}% off', { 0: c.max_discount }) : t('From {0}', { 0: money(c.min_price) }), to: '/shop/' + c.slug, image: c.cover })),
  ].slice(0, 12)
  if (!tiles.length) return null
  return (
    <section className="mt-10 bg-gradient-to-b from-[#fbeee6] to-surface py-8">
      <div className="container-x">
        <div className="mb-6 text-center">
          <p className="text-3xl font-extrabold italic tracking-tight text-brand">SHE IGNITES <span className="font-light not-italic text-ink">{t('EDIT')}</span></p>
          <p className="mt-1 text-[0.72rem] font-semibold uppercase tracking-[0.3em] text-ink-soft">{t('The best of the collection')}</p>
        </div>
        <Reveal stagger className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
          {tiles.map((tile) => (
            <Link key={tile.key} to={tile.to} className="group">
              <div className="relative aspect-square overflow-hidden rounded-xl bg-tile">
                {tile.image && <Img src={tile.image} alt={tile.label} loading="lazy" className="h-full w-full object-cover object-top transition-transform duration-500 group-hover:scale-105" />}
                <span className="absolute bottom-0 left-0 rounded-tr-lg bg-surface px-2.5 py-1 text-[0.7rem] font-bold uppercase tracking-wider text-ink">{tile.label}</span>
              </div>
              <p className="mt-2 truncate text-[0.82rem] font-medium text-ink">{tile.caption}</p>
            </Link>
          ))}
        </Reveal>
        <div className="mt-7 text-center"><Link to="/shop" className="inline-flex h-12 items-center rounded-full bg-brand px-14 text-[0.95rem] font-bold text-white transition-colors hover:bg-brand-dark">{t('Explore all products')}</Link></div>
      </div>
    </section>
  )
}

function Trending({ products }) {
  if (!products.length) return null
  return (
    <section className="container-x mt-9">
      <Title>{t('Trending now')}</Title>
      <Reveal stagger className="grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4">
        {products.slice(0, 4).map((p) => (
          <Link key={p.id} to={'/product/' + p.slug} className="group">
            <div className="aspect-[3/4] overflow-hidden rounded-xl bg-tile">{p.image && <Img src={p.image} alt={p.name} loading="lazy" className="h-full w-full object-cover object-top transition-transform duration-500 group-hover:scale-105" />}</div>
            <p className="mt-2.5 truncate text-[1.02rem] font-bold text-ink">{p.new_arrival ? t('New launch') : p.discount_pct > 0 ? t('Up to {0}% off', { 0: p.discount_pct }) : t('Bestseller')}</p>
            <p className="truncate text-sm text-ink-soft">{p.name}</p>
          </Link>
        ))}
      </Reveal>
    </section>
  )
}

function HelpChoosing({ categories }) {
  if (!categories.length) return null
  return (
    <section className="container-x mt-9">
      <Title>{t('Need help choosing? Start here!')}</Title>
      <Carousel stagger>
        {categories.map((c, i) => (
          <Link key={c.slug} to={'/shop/' + c.slug} className="on-light group relative h-[8.5rem] w-[7.6rem] shrink-0 snap-start overflow-hidden rounded-xl p-2.5" style={{ background: PASTELS[i % PASTELS.length], '--ci-body': `color-mix(in oklab, ${PASTELS[i % PASTELS.length]}, #000 16%)` }}>
            <p className="text-[0.74rem] font-bold leading-tight text-brand">{c.name}</p>
            {c.image
              ? <Img src={c.image} alt="" loading="lazy" className="cat-float absolute -bottom-1 -right-1 h-[4.75rem] w-[4.75rem] rounded-tl-2xl object-cover" />
              : <CategoryIcon category={c} className="cat-float absolute -bottom-0.5 -right-0.5 h-[4.6rem] w-[4.6rem]" />}
            <span className="absolute bottom-2 left-2 grid h-7 w-7 place-items-center rounded-full border border-ink/50 text-ink"><Icon name="arrow-right" className="h-3.5 w-3.5" /></span>
          </Link>
        ))}
      </Carousel>
    </section>
  )
}

function Activities({ items, photos }) {
  if (!items.length) return null
  return (
    <section className="container-x mt-9">
      <div className="overflow-hidden rounded-2xl" style={{ background: 'linear-gradient(100deg,#f7dfc9 0%,#f3e9dc 40%,#cfe0f3 100%)' }}>
        <div className="px-6 py-7 text-center md:py-9">
          <p className="text-2xl font-bold text-ink md:text-3xl">{t('Find your move')}</p>
          <p className="text-sm font-medium text-ink-soft md:text-base">{t('Stretch. Lift. Run. Rest.')}</p>
        </div>
      </div>
      <Reveal stagger className="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
        {items.slice(0, 4).map((a, i) => (
          <Link key={a.title} to={'/shop?q=' + encodeURIComponent(a.title)} className="group relative h-28 overflow-hidden rounded-xl md:h-32" style={{ background: MOODS[i % MOODS.length] }}>
            {photos.length > 0 && <Img src={photos[i % photos.length]} alt="" loading="lazy" className="absolute inset-y-0 right-0 h-full w-3/5 object-cover object-top opacity-80 mix-blend-multiply transition-transform duration-500 group-hover:scale-105" />}
            <div className="absolute inset-x-0 bottom-0 p-3 text-white"><p className="text-lg font-bold leading-tight drop-shadow">{a.title}</p><p className="text-xs font-medium text-white/95 drop-shadow">{a.text}</p></div>
          </Link>
        ))}
      </Reveal>
    </section>
  )
}

function More({ products }) {
  if (!products.length) return null
  return (
    <section className="container-x mt-9">
      <Title to="/shop">{t('More to love')}</Title>
      <Carousel stagger>
        {products.map((p) => (
          <Link key={p.id} to={'/product/' + p.slug} className="group w-[42vw] shrink-0 snap-start sm:w-[14.2rem]">
            <div className="relative aspect-[3/4] overflow-hidden rounded-xl bg-tile">
              {p.image && <Img src={p.image} alt={p.name} loading="lazy" className="h-full w-full object-cover object-top transition-transform duration-500 group-hover:scale-105" />}
              <span className="absolute bottom-2 left-2 rounded-md bg-surface/85 px-2 py-1 text-[0.68rem] font-medium text-ink backdrop-blur">{p.new_arrival ? t('New launch') : p.best_seller ? t('Bestseller') : p.category}</span>
            </div>
            <p className="mt-2.5 text-[1.02rem] font-bold text-ink">{p.discount_pct > 0 ? t('Flat {0}% off', { 0: p.discount_pct }) : money(p.price)}</p>
            <p className="truncate text-sm text-ink-soft">{p.name}</p>
          </Link>
        ))}
      </Carousel>
    </section>
  )
}

function Reviews({ items }) {
  if (!items.length) return null
  return (
    <section className="mt-10 bg-soft py-8">
      <div className="container-x">
        <Title>{t('Loved by our customers')}</Title>
        <Carousel stagger>
          {items.map((t, i) => (
            <figure key={i} className="flex w-[82vw] shrink-0 snap-start flex-col rounded-xl bg-surface p-5 sm:w-[21rem]">
              <Stars value={t.rating} />
              {t.title && <figcaption className="mt-2 font-bold text-ink">{t.title}</figcaption>}
              <blockquote className="mt-1 line-clamp-4 flex-1 text-sm leading-relaxed text-ink-soft">{t.body}</blockquote>
              <p className="mt-4 flex items-center justify-between gap-3 border-t border-line pt-3 text-xs"><span className="font-semibold text-ink">{t.name}</span>{t.product_slug && <Link to={'/product/' + t.product_slug} className="truncate font-medium text-brand hover:underline">{t.product_name}</Link>}</p>
            </figure>
          ))}
        </Carousel>
      </div>
    </section>
  )
}

function ShopAll({ products }) {
  if (!products.length) return null
  return (
    <section className="container-x mt-10">
      <Title>{t('Fresh on the shelves')}</Title>
      <Carousel stagger>
        {products.map((p) => (
          <Link key={p.id} to={'/product/' + p.slug} className="group w-[62vw] shrink-0 snap-start text-center sm:w-[17.5rem]">
            <div className="aspect-[4/3] overflow-hidden rounded-xl bg-tile">{p.image && <Img src={p.image} alt={p.name} loading="lazy" className="h-full w-full object-cover object-top transition-transform duration-500 group-hover:scale-105" />}</div>
            <p className="mt-2.5 text-[1.02rem] font-bold text-ink">{p.discount_pct > 0 ? t('Up to {0}% off', { 0: p.discount_pct }) : money(p.price)}</p>
            <p className="truncate text-sm text-ink-soft">{p.name}</p>
          </Link>
        ))}
      </Carousel>
      <Link to="/shop" className="group mt-6 flex h-12 items-center justify-center gap-2 rounded-md bg-brand text-[0.95rem] font-bold text-white transition-colors hover:bg-brand-dark">{t('Shop all')} <Icon name="chevron-right" className="nudge h-4 w-4" /></Link>
    </section>
  )
}

/* ---------- page ---------- */

function HomeSkeleton() {
  return (
    <div className="container-x pb-12 pt-4" role="status" aria-label={t('Loading the store')}>
      <div className="flex gap-4 overflow-hidden">{[0, 1, 2].map((i) => <div key={i} className="skeleton aspect-square w-[82vw] shrink-0 rounded-2xl sm:w-[26rem] lg:w-[30.5rem]" />)}</div>
      <div className="skeleton mt-5 h-[4.5rem] rounded-xl" />
      <div className="skeleton mt-6 h-36 rounded-2xl" />
      <div className="mt-8 grid grid-cols-2 gap-4 md:grid-cols-5">{[0, 1, 2, 3, 4].map((i) => <div key={i} className={i > 1 ? 'hidden md:block' : ''}><div className="skeleton grid aspect-[3/4] place-items-center rounded-xl"><LogoPulse /></div><div className="skeleton mt-2.5 h-3.5 w-4/5 rounded-full" /><div className="skeleton mt-2 h-4 w-1/2 rounded-full" /></div>)}</div>
    </div>
  )
}

export default function NkHome() {
  useTitle(t('SHE IGNITES ACTIVE & CO — Activewear for women'))
  const { home } = useStore()
  const { data, loading, error } = home

  if (loading) return <HomeSkeleton />
  if (error || !data) {
    return (
      <div className="container-x py-24 text-center">
        <h1 className="text-3xl font-bold text-ink">{t('We could not load the store')}</h1>
        <p className="mt-3 text-muted">{error ? error.message : t('Please refresh the page.')}</p>
        <Link to="/shop" className="mt-8 inline-flex h-11 items-center rounded-full bg-brand px-8 font-bold text-white">{t('Browse the shop')}</Link>
      </div>
    )
  }

  const banners = data.banners || {}
  const content = data.content || {}
  const hero = banners.hero || []
  const collections = banners.collection || []
  const categories = data.categories || []
  const series = data.series || []
  const newIn = data.new_arrivals || []
  const shelfBanners = data.shelf_banners || {}
  const best = data.best_sellers || []
  const featured = data.featured || []
  const sections = Array.isArray(data.sections) && data.sections.length ? data.sections.filter((s) => ORDER.includes(s)) : ORDER
  const photos = [...hero, ...collections].map((b) => b.image).filter(isPhoto)

  // Products not already shown higher up the page
  const shown = new Set([...newIn, ...best].map((p) => p.id))
  const all = new Map()
  series.forEach((s) => s.products.forEach((p) => all.set(p.id, p)))
  const rest = [...all.values()].filter((p) => !shown.has(p.id))
  const moreList = rest.length >= 4 ? rest : [...all.values()]

  const view = {
    main_banner: () => <MainBanner banners={banners.home_main} />,
    offer_strip: () => <OfferStrip banners={banners.home_strip} />,
    wide_banner: () => <WideBanner banners={banners.home_wide} />,
    reels: () => <ReelsSection reels={data.reels} />,
    showcase: () => <Showcase showcase={data.showcase} />,
    hero: () => <Hero cards={[...hero, ...collections]} />,
    offers: () => <Offers offers={data.offers || []} />,
    sale: () => <Sale banner={(banners.sale || [])[0]} />,
    category_deals: () => <CategoryDeals categories={categories} />,
    new_arrivals: () => <ProductShelf title={t('New arrivals')} products={newIn} to="/shop?new=1" banner={shelfBanners.new_arrivals} image={photos[0]} />,
    best_sellers: () => <ProductShelf title={t('Bestsellers')} products={best} to="/shop?best=1" banner={shelfBanners.best_sellers} image={photos[1] || photos[0]} />,
    collections: () => <Popular banners={collections.length ? collections : hero} />,
    series: () => <TheEdit series={series} categories={categories} />,
    trending: () => <Trending products={featured} />,
    categories: () => <HelpChoosing categories={categories} />,
    activities: () => <Activities items={content.activities || []} photos={photos} />,
    more: () => <More products={moreList} />,
    testimonials: () => <Reviews items={data.testimonials || []} />,
    shop_all: () => <ShopAll products={[...all.values()].slice().reverse().slice(0, 10)} />,
  }

  return (
    <div className="pb-12">
      <h1 className="sr-only">{t('SHE IGNITES ACTIVE & CO — activewear for women')}</h1>
      {sections.map((key, i) => (i === 0 || ABOVE_FOLD.includes(key) ? <div key={key}>{view[key]()}</div> : <Reveal key={key}>{view[key]()}</Reveal>))}
    </div>
  )
}
