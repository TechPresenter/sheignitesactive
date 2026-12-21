import { useState } from 'react'
import { Link } from 'react-router'
import Icon from '../components/Icon'
import ProductCard from '../components/ProductCard'
import { Carousel, Collapse, Img, Reveal } from '../components/ui'
import { useStore } from '../context/StoreContext'
import { api, qs } from '../lib/api'
import { useAsync } from '../lib/hooks'
import { MainBanner, OfferStrip, WideBanner } from '../nykaa/NkBanners'
import ReelsSection from '../nykaa/Reels'
import Showcase from '../nykaa/Showcase'
import StudioCard from '../studio/StudioCard'
import { isPhoto } from '../studio/shared'
import { BrandBand, BrandStrip, Hero } from '../studio/TopSections'
import { BestSellers, Categories, CollectionBanner, Coupons, SaleBanner, SeriesFlow } from '../studio/ShopSections'
import { About, Fabric, Journey, Process, Reach, Testimonials, Why } from '../studio/StorySections'
import { t } from '../i18n'
import { EDIT, labelOf } from './store'
import { Buttons, Go, Paras, media, rows, useLeft, v } from './lib'
import { Clock, Code, SignUp } from './bits'

/* ------------------------------------------------------------ shared bits */
const Head = ({ c }) => (v(c, 'title') || v(c, 'sub')) ? (
  <div className="mb-7 text-center">
    {v(c, 'title') && <h2 className="text-2xl font-bold leading-tight text-ink md:text-[2rem]">{v(c, 'title')}</h2>}
    {v(c, 'sub') && <p className="mt-1.5 text-sm text-muted md:text-base">{v(c, 'sub')}</p>}
  </div>
) : null
const Eyebrow = ({ c, className = 'text-brand' }) => (v(c, 'eyebrow') ? <p className={`mb-2 text-xs font-bold uppercase tracking-[0.18em] ${className}`}>{v(c, 'eyebrow')}</p> : null)
const PAD = 'px-4 py-12 md:px-8 md:py-16'
const cols = (c, d, m) => ({ '--c': c.columns || d, '--m': c.columns_m || m })
const COLS = 'grid grid-cols-[repeat(var(--m),minmax(0,1fr))] sm:grid-cols-[repeat(min(3,var(--c)),minmax(0,1fr))] lg:grid-cols-[repeat(var(--c),minmax(0,1fr))]'
/** Designer only: tells why a section shows nothing instead of leaving a gap that cannot be clicked. */
const Blank = ({ type, text }) => (EDIT ? <div className="m-3 rounded-lg border border-dashed border-line px-4 py-8 text-center text-sm text-muted"><strong className="block text-ink">{labelOf(type)}</strong>{text}</div> : null)

/* ------------------------------------------------------------ building blocks */
function Text({ c }) {
  return (
    <section className={`mx-auto max-w-3xl text-center ${PAD}`}>
      <Eyebrow c={c} />
      {v(c, 'title') && <h2 className="text-2xl font-bold leading-tight text-ink md:text-[2.1rem]">{v(c, 'title')}</h2>}
      {v(c, 'text') && <div className="mt-4 text-base leading-relaxed text-ink-soft"><Paras text={v(c, 'text')} /></div>}
      <Buttons list={c.buttons} className="bx-row mt-7 justify-center" />
    </section>
  )
}

function ImageText({ c }) {
  return (
    <section className={PAD}>
      <div className="mx-auto grid max-w-6xl items-center gap-8 md:grid-cols-2 md:gap-14">
        <Reveal className={`overflow-hidden rounded-xl bg-tile ${c.side === 'right' ? 'md:order-2' : ''}`}>
          <div style={{ aspectRatio: c.ratio || '4/3' }}>{c.image ? <Img src={media(c.image, 1200)} alt={v(c, 'title')} loading="lazy" className="h-full w-full object-cover" /> : <span className="grid h-full place-items-center text-muted"><Icon name="zoom" className="h-8 w-8" /></span>}</div>
        </Reveal>
        <div>
          <Eyebrow c={c} />
          {v(c, 'title') && <h2 className="text-2xl font-bold leading-tight text-ink md:text-[2.1rem]">{v(c, 'title')}</h2>}
          {v(c, 'text') && <div className="mt-4 text-base leading-relaxed text-ink-soft"><Paras text={v(c, 'text')} /></div>}
          {rows(c, 'points').length > 0 && <ul className="mt-5 space-y-2.5">{rows(c, 'points').map((p, i) => <li key={i} className="flex gap-2.5 text-sm text-ink"><Icon name="check" className="mt-0.5 h-4 w-4 shrink-0 text-brand" strokeWidth={2.4} />{v(p, 'text')}</li>)}</ul>}
          <Buttons list={c.buttons} className="bx-row mt-7" />
        </div>
      </div>
    </section>
  )
}

function Banner({ c }) {
  const place = { left: 'items-start text-left', center: 'items-center text-center', right: 'items-end text-right' }[c.place] || 'items-start text-left'
  const shade = (c.shade ?? 40) / 100
  const veil = c.place === 'center' ? `rgb(0 0 0 / ${shade})` : `linear-gradient(${c.place === 'right' ? 270 : 90}deg, rgb(0 0 0 / ${Math.min(0.95, shade * 1.5)}), rgb(0 0 0 / ${shade * 0.35}))`
  return (
    <section className="relative isolate overflow-hidden bg-[#2a2a2e] text-white">
      {c.image && (
        <picture className="absolute inset-0 -z-20">
          {c.image_mobile && <source media="(max-width: 767px)" srcSet={media(c.image_mobile, 900)} />}
          <img src={media(c.image, 2000)} alt="" loading="lazy" className="h-full w-full object-cover" />
        </picture>
      )}
      {c.image && <span className="absolute inset-0 -z-10" style={{ background: veil }} aria-hidden="true" />}
      <div className={`mx-auto flex min-h-(--hm) max-w-6xl flex-col justify-center px-6 py-10 md:min-h-(--h) md:px-14 ${place}`} style={{ '--h': (c.height || 420) + 'px', '--hm': (c.height_m || 420) + 'px' }}>
        <Eyebrow c={c} className="text-white/85" />
        {v(c, 'title') && <h2 className="max-w-2xl text-3xl font-bold leading-[1.08] text-white md:text-5xl">{v(c, 'title')}</h2>}
        {v(c, 'text') && <div className="mt-4 max-w-xl text-base text-white/90 md:text-lg"><Paras text={v(c, 'text')} /></div>}
        <Buttons list={c.buttons} className="bx-row mt-7" />
      </div>
    </section>
  )
}

const QUERY = { new: { new: 1 }, best: { best: 1 }, sale: { sale: 1 }, latest: { sort: 'new' } }
function Products({ c }) {
  const picks = rows(c, 'picks')
  const source = c.source || 'new'
  const query = source === 'pick' ? { slugs: picks.join(','), per_page: 24 } : source === 'category' ? { category: c.category } : source === 'series' ? { series: c.series } : QUERY[source]
  const ready = source === 'pick' ? picks.length > 0 : source === 'category' ? Boolean(c.category) : source === 'series' ? Boolean(c.series) : true
  const limit = source === 'pick' ? 24 : c.limit || 8
  const key = JSON.stringify([query, limit, ready])
  const { data, loading } = useAsync((signal) => (ready ? api.get('/products' + qs({ per_page: limit, ...query }), { signal }).catch(() => null) : Promise.resolve(null)), [key])
  let list = (data && data.products) || []
  if (source === 'pick') list = picks.map((slug) => list.find((p) => p.slug === slug)).filter(Boolean)
  list = list.slice(0, limit)
  if (!list.length && !loading) return <Blank type="products" text={ready ? 'No products match this choice yet.' : 'Choose the products on the right.'} />
  const one = (p) => {
    if (c.card === 'catalogue') return <StudioCard product={p} />
    if (c.card === 'plain') return <Link to={`/product/${p.slug}`} aria-label={p.name} className="group block aspect-[4/5] overflow-hidden rounded bg-tile">{p.image && <Img src={p.image} alt={p.name} loading="lazy" className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105" />}</Link>
    return <ProductCard product={p} className="h-full" />
  }
  const n = c.columns || 4
  const m = c.columns_m || 2
  const gap = c.gap ?? 16
  return (
    <section className={PAD}>
      <div className="mx-auto max-w-[76rem]">
        <Head c={c} />
        {loading && !data ? <div className={COLS} style={{ ...cols(c, 4, 2), gap }}>{Array.from({ length: n }, (_, i) => <div key={i} className={`skeleton aspect-[4/5] ${i >= m ? 'hidden lg:block' : ''}`} />)}</div>
          : c.layout === 'slider' ? (
            <Carousel label={v(c, 'title') || t('Products')}>{list.map((p) => <div key={p.id} className="w-(--wm) shrink-0 snap-start md:w-(--w)" style={{ '--w': `calc((100% - ${n - 1} * 0.75rem) / ${n})`, '--wm': `calc((100% - ${m} * 0.75rem) / ${m + 0.25})` }}>{one(p)}</div>)}</Carousel>
          ) : <Reveal stagger className={COLS} style={{ ...cols(c, 4, 2), gap }}>{list.map((p) => <div key={p.id} className="min-w-0">{one(p)}</div>)}</Reveal>}
        {v(c, 'more') && <div className="mt-8 text-center"><Go to={c.link || '/shop'} className="inline-flex h-11 items-center gap-1 rounded border border-ink px-8 text-sm font-medium text-ink transition-colors hover:bg-night hover:text-white">{v(c, 'more')} <span aria-hidden="true">›</span></Go></div>}
      </div>
    </section>
  )
}

function Cards({ c }) {
  const box = { filled: 'bx-card bg-soft p-6 md:p-7', border: 'bx-card border border-line bg-surface p-6 md:p-7', plain: '' }[c.style || 'filled']
  return (
    <section className={PAD}>
      <div className="mx-auto max-w-6xl">
        <Head c={c} />
        <Reveal stagger as="ul" className={`${COLS} gap-4 md:gap-5`} style={cols(c, 3, 1)}>
          {rows(c, 'items').map((x, i) => (
            <li key={i} className={`h-full rounded-xl ${box}`}>
              <Go to={x.link} className="block h-full">
                {x.image ? <span className="mb-4 block aspect-[4/3] overflow-hidden rounded-lg bg-tile"><Img src={media(x.image, 800)} alt="" loading="lazy" className="h-full w-full object-cover" /></span>
                  : x.icon && <Icon name={x.icon} className="mb-4 h-7 w-7 text-brand" strokeWidth={1.5} />}
                {v(x, 'title') && <h3 className="text-base font-bold text-ink md:text-lg">{v(x, 'title')}</h3>}
                {v(x, 'text') && <p className="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-ink-soft">{v(x, 'text')}</p>}
              </Go>
            </li>
          ))}
        </Reveal>
      </div>
    </section>
  )
}

function Numbers({ c }) {
  return (
    <section className={`${PAD} bg-soft`}>
      {v(c, 'title') && <h2 className="mb-8 text-center text-2xl font-bold text-ink md:text-[2rem]">{v(c, 'title')}</h2>}
      <ul className="mx-auto flex max-w-5xl flex-wrap justify-center gap-y-8 text-center">
        {rows(c, 'items').map((x, i) => (
          <li key={i} className="w-1/2 px-3 md:w-auto md:min-w-[11rem] md:flex-1">
            {x.icon && <Icon name={x.icon} className="mx-auto mb-2 h-6 w-6 text-brand" strokeWidth={1.5} />}
            <p className="bx-h text-3xl font-extrabold leading-none text-ink md:text-[2.6rem]">{x.value}</p>
            <p className="mt-2 text-sm text-muted">{v(x, 'label')}</p>
          </li>
        ))}
      </ul>
    </section>
  )
}

function Gallery({ c }) {
  const items = rows(c, 'items').filter((x) => x.image)
  if (!items.length) return <Blank type="gallery" text="Add pictures on the right." />
  return (
    <section className={PAD}>
      <div className="mx-auto max-w-[76rem]">
        <Head c={c} />
        <Reveal stagger as="ul" className={COLS} style={{ ...cols(c, 4, 2), gap: c.gap ?? 8 }}>
          {items.map((x, i) => (
            <li key={i}>
              <Go to={x.link} className="group relative block overflow-hidden rounded-lg bg-tile" style={{ aspectRatio: c.ratio || '1/1' }}>
                <Img src={media(x.image, 800)} alt={v(x, 'caption')} loading="lazy" className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105" />
                {v(x, 'caption') && <span className="bx-keep absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-3 pb-2.5 pt-8 text-sm text-white">{v(x, 'caption')}</span>}
              </Go>
            </li>
          ))}
        </Reveal>
      </div>
    </section>
  )
}

const youTube = (url) => { const m = String(url || '').match(/^https:\/\/(?:www\.|m\.)?(?:youtube\.com\/(?:watch\?(?:.*&)?v=|shorts\/|embed\/)|youtu\.be\/)([\w-]{11})/); return m ? m[1] : '' }
function Video({ c }) {
  const [play, setPlay] = useState(false)
  const id = youTube(c.url)
  const file = /^(https:\/\/[^\s"'<>]+|\/?[\w./-]+)\.(mp4|webm)(\?[^\s"'<>]*)?$/i.test(c.url || '') ? c.url : ''
  if (!id && !file) return <Blank type="video" text="Paste a YouTube link or an MP4 address on the right." />
  const poster = media(c.poster, 1600) || (id ? `https://i.ytimg.com/vi/${id}/hqdefault.jpg` : '')
  return (
    <section className={PAD}>
      <Head c={c} />
      <div className="relative mx-auto overflow-hidden rounded-xl bg-black" style={{ aspectRatio: c.ratio || '16/9', maxWidth: c.ratio === '9/16' ? '22rem' : c.ratio === '1/1' ? '36rem' : '60rem' }}>
        {play && id && <iframe src={`https://www.youtube-nocookie.com/embed/${id}?autoplay=1&rel=0`} title={v(c, 'title') || t('Video')} allow="autoplay; encrypted-media; fullscreen" allowFullScreen className="h-full w-full" />}
        {play && !id && <video src={file} poster={poster || undefined} controls autoPlay playsInline className="h-full w-full object-contain" />}
        {!play && (
          <button type="button" onClick={() => setPlay(true)} aria-label={t('Play video')} className="group grid h-full w-full place-items-center">
            {poster && <img src={poster} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover" />}
            <span className="relative grid h-16 w-16 place-items-center rounded-full bg-brand text-white shadow-lift transition-transform group-hover:scale-110"><Icon name="play" className="h-7 w-7" /></span>
          </button>
        )}
      </div>
    </section>
  )
}

function Faq({ c }) {
  const [open, setOpen] = useState(0)
  return (
    <section className={PAD}>
      <div className="mx-auto max-w-3xl">
        <Head c={c} />
        <ul className="divide-y divide-line border-y border-line">
          {rows(c, 'items').map((x, i) => (
            <li key={i}>
              <button type="button" data-edit-live onClick={() => setOpen(open === i ? -1 : i)} aria-expanded={open === i} className="flex w-full items-center justify-between gap-4 py-4 text-left text-base font-semibold text-ink">{v(x, 'q')}<Icon name="chevron-down" className={`h-5 w-5 shrink-0 transition-transform duration-300 ${open === i ? 'rotate-180' : ''}`} /></button>
              <Collapse open={open === i}><p className="whitespace-pre-line pb-5 text-sm leading-relaxed text-ink-soft">{v(x, 'a')}</p></Collapse>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

function Logos({ c }) {
  const items = rows(c, 'items').filter((x) => x.image)
  if (!items.length) return <Blank type="logos" text="Add logos on the right." />
  return (
    <section className={PAD}>
      <Head c={c} />
      <ul className="bx-row mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-x-12 gap-y-8">
        {items.map((x, i) => <li key={i}><Go to={x.link}><img src={media(x.image, 480)} alt={x.alt} loading="lazy" style={{ height: c.height || 44 }} className={`w-auto max-w-[12rem] object-contain transition ${c.grey !== false ? 'opacity-70 grayscale hover:opacity-100 hover:grayscale-0' : ''}`} /></Go></li>)}
      </ul>
    </section>
  )
}

const Cta = ({ c }) => (
  <section className={`${PAD} bg-night text-center text-white`}>
    {v(c, 'title') && <h2 className="text-3xl font-bold leading-tight text-white md:text-[2.6rem]">{v(c, 'title')}</h2>}
    {v(c, 'text') && <div className="mx-auto mt-3 max-w-xl text-base text-white/85"><Paras text={v(c, 'text')} /></div>}
    <Buttons list={c.buttons} className="bx-row mt-7 justify-center" />
  </section>
)

const Newsletter = ({ c }) => (
  <section className={`${PAD} bg-soft text-center`}>
    {v(c, 'title') && <h2 className="text-2xl font-bold text-ink md:text-[2rem]">{v(c, 'title')}</h2>}
    {v(c, 'text') && <p className="mx-auto mb-6 mt-2 max-w-lg text-sm text-muted md:text-base">{v(c, 'text')}</p>}
    <SignUp source="section" button={v(c, 'button')} thanks={v(c, 'thanks')} />
  </section>
)

function Countdown({ c }) {
  const left = useLeft(c.ends)
  if (left === 0 && c.hide !== false && !EDIT) return null
  return (
    <section className={`${PAD} bg-soft text-center`}>
      {v(c, 'title') && <h2 className="text-2xl font-bold text-ink md:text-[2.1rem]">{v(c, 'title')}</h2>}
      {v(c, 'text') && <div className="mx-auto mt-2 max-w-xl text-sm text-ink-soft md:text-base"><Paras text={v(c, 'text')} /></div>}
      {left !== null ? <div className="mt-6"><Clock left={left} /></div> : <Blank type="countdown" text="Choose when the offer ends." />}
      {c.code && <div className="mt-6 text-ink"><Code code={c.code} /></div>}
      <Buttons list={c.buttons} className="bx-row mt-6 justify-center" />
    </section>
  )
}

function Marquee({ c }) {
  const items = rows(c, 'items').filter((x) => v(x, 'text'))
  if (!items.length) return <Blank type="marquee" text="Add texts on the right." />
  // repeat short lists so one round is always wider than the screen
  const all = Array.from({ length: Math.max(1, Math.ceil(8 / items.length)) }, () => items).flat()
  const line = (copy) => (
    <ul className="flex shrink-0 items-center" aria-hidden={copy || undefined}>
      {all.map((x, i) => <li key={i} aria-hidden={i >= items.length || undefined} className="flex items-center whitespace-nowrap font-semibold"><span className="px-6">{v(x, 'text')}</span><span className="opacity-60" aria-hidden="true">✦</span></li>)}
    </ul>
  )
  const size = c.size || 22
  return <section className="overflow-hidden bg-night py-3.5 text-white"><div className="si-marquee flex w-max" style={{ '--t': (c.speed || 24) + 's', fontSize: `clamp(12px, calc(${Math.round(size * 0.55)}px + 1vw), ${size}px)` }}>{line(false)}{line(true)}</div></section>
}

const Spacer = ({ c }) => <div className="flex items-center px-4" style={{ height: c.height ?? 48 }} aria-hidden="true">{c.line && <span className="mx-auto h-px w-full max-w-6xl bg-line" />}</div>

/* ------------------------------------------------------------ the library */
const PLAIN = { text: Text, image_text: ImageText, banner: Banner, products: Products, cards: Cards, numbers: Numbers, gallery: Gallery, video: Video, faq: Faq, logos: Logos, cta: Cta, newsletter: Newsletter, countdown: Countdown, marquee: Marquee, spacer: Spacer, hero: Hero, ticker: BrandStrip, sale: SaleBanner, fabric: Fabric, journey: Journey, why: Why, process: Process, reach: Reach }

/** Draws one section of the library from its content. Sections that show store data take it from the home feed. */
export default function Section({ s }) {
  const { home, feature } = useStore()
  const data = (home && home.data) || {}
  const c = s.content || {}
  const Plain = PLAIN[s.type]
  if (Plain) return <Plain c={c} />

  const b = data.banners || {}
  const photos = [...(b.hero || []), ...(b.collection || [])].map((x) => x.image).filter(isPhoto)
  const photo = (i) => (c.image ? media(c.image, 1600) : photos.length ? photos[i % photos.length] : null)
  const show = (ok, node, text) => (ok ? node : home && home.loading ? null : <Blank type={s.type} text={text} />)
  const has = (x) => Array.isArray(x) && x.length > 0
  switch (s.type) {
    case 'main_banner': return show(has(b.home_main), <MainBanner banners={b.home_main} />, 'No banner is switched on for this place.')
    case 'offer_strip': return show(has(b.home_strip), <OfferStrip banners={b.home_strip} />, 'No banner is switched on for this place.')
    case 'wide_banner': return show(has(b.home_wide), <WideBanner banners={b.home_wide} />, 'No banner is switched on for this place.')
    case 'showcase': return show(data.showcase, <div className="st-showcase"><Showcase showcase={data.showcase} /></div>, 'The phone slider has no products yet.')
    case 'reels': return show(data.reels, <div className="st-reels"><ReelsSection reels={data.reels} /></div>, 'There are no published reels yet.')
    case 'brand_band': return <BrandBand c={c} image={photo(0)} />
    case 'categories': return <Categories c={c} categories={data.categories || []} image={photo(1)} />
    case 'coupons': return feature('coupons') ? show(has(data.coupons), <Coupons c={c} coupons={data.coupons || []} />, 'No coupon is shown on the site yet.') : <Blank type="coupons" text="Coupons are switched off in Features." />
    case 'series': return show(has(data.series), <SeriesFlow c={c} series={data.series || []} />, 'No products with a series yet.')
    case 'collections': return rows(c, 'slides').map((x, i) => <CollectionBanner key={i} b={x} />)
    case 'best_sellers': return show(has(data.best_sellers), <BestSellers c={c} products={data.best_sellers || []} />, 'No product is marked as best seller yet.')
    case 'testimonials': return show(has(data.testimonials), <Testimonials c={c} items={data.testimonials} />, 'There are no approved reviews yet.')
    case 'about': return <About c={c} image={photo(2)} />
    default: return null
  }
}
