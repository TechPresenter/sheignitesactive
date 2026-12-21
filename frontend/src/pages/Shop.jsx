import { useEffect, useMemo, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import Icon from '../components/Icon'
import { ProductGrid, ProductGridSkeleton } from '../components/ProductCard'
import { Accordion, Breadcrumbs, Button, EmptyState, Modal, PillButton } from '../components/ui'
import { api, qs } from '../lib/api'
import { money } from '../lib/format'
import { useAsync, useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import PageBlocks from '../builder/PageBlocks'
import { v } from '../builder/lib'
import { t } from '../i18n'
import { track } from '../lib/analytics'
import { tx } from '../i18n/rich'

const SORTS = [
  ['featured', 'Popularity'],
  ['new', 'New arrivals'],
  ['popular', 'Bestselling'],
  ['discount', 'Discount'],
  ['price_asc', 'Price: low to high'],
  ['price_desc', 'Price: high to low'],
]

const PRICE_BANDS = [
  { label: 'Under ₹1,000', min: '', max: '999' },
  { label: '₹1,000 – ₹1,499', min: '1000', max: '1499' },
  { label: '₹1,500 – ₹1,999', min: '1500', max: '1999' },
  { label: '₹2,000 and above', min: '2000', max: '' },
]

/* A radio-style row used by Sort, Price, Discount and Availability */
function Option({ active, onClick, children, count, type = 'radio' }) {
  return (
    <button type="button" role={type === 'radio' ? 'radio' : 'checkbox'} aria-checked={active} onClick={onClick} className="flex w-full items-center gap-2.5 rounded-lg px-1.5 py-1.5 text-left text-sm text-ink-soft transition-colors hover:bg-tile">
      <span className={`grid h-[1.05rem] w-[1.05rem] shrink-0 place-items-center border transition-colors ${type === 'radio' ? 'rounded-full' : 'rounded'} ${active ? 'border-brand bg-brand text-white' : 'border-muted bg-surface'}`}>
        {active && (type === 'radio' ? <span className="h-1.5 w-1.5 rounded-full bg-surface" /> : <Icon name="check" className="h-3 w-3" strokeWidth={3} />)}
      </span>
      <span className={`min-w-0 flex-1 truncate ${active ? 'font-semibold text-ink' : ''}`}>{children}</span>
      {count !== undefined && <span className="text-xs text-muted">{count}</span>}
    </button>
  )
}

function SortOptions({ params, set, onPick }) {
  const current = params.sort || 'featured'
  return (
    <div role="radiogroup" aria-label={t('Sort by')} className="space-y-0.5">
      {SORTS.map(([v, l]) => <Option key={v} active={current === v} onClick={() => { set({ sort: v === 'featured' ? '' : v }); if (onPick) onPick() }}>{t(l)}</Option>)}
    </div>
  )
}

function Filters({ facets, params, set, categories, category, keep, withSort = true }) {
  const sizes = (facets && facets.sizes) || []
  const colors = (facets && facets.colors) || []
  return (
    <div>
      {withSort && <Accordion title={t('Sort by')} defaultOpen right={t((SORTS.find(([v]) => v === (params.sort || 'featured')) || [])[1])}><SortOptions params={params} set={set} /></Accordion>}

      {categories.length > 0 && (
        <Accordion title={t('Category')} defaultOpen>
          <ul className="space-y-0.5">
            <li><Link to={'/shop' + keep} className={`flex items-center justify-between rounded-lg px-1.5 py-1.5 text-sm transition-colors hover:bg-tile ${!category ? 'font-semibold text-brand' : 'text-ink-soft'}`}>{t('All products')}</Link></li>
            {categories.map((c) => (
              <li key={c.slug}><Link to={`/shop/${c.slug}${keep}`} aria-current={category === c.slug ? 'page' : undefined} className={`flex items-center justify-between gap-2 rounded-lg px-1.5 py-1.5 text-sm transition-colors hover:bg-tile ${category === c.slug ? 'font-semibold text-brand' : 'text-ink-soft'}`}><span className="truncate">{c.name}</span><span className="text-xs font-normal text-muted">{c.product_count}</span></Link></li>
            ))}
          </ul>
        </Accordion>
      )}

      {sizes.length > 0 && (
        <Accordion title={t('Size')} defaultOpen right={params.size}>
          <div className="flex flex-wrap gap-2">
            {sizes.map((s) => {
              const active = params.size === s.value
              return <button key={s.value} type="button" aria-pressed={active} onClick={() => set({ size: active ? '' : s.value })} className={`h-9 min-w-11 rounded-full border px-3 text-sm font-semibold transition-all ${active ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand'}`}>{s.value}</button>
            })}
          </div>
        </Accordion>
      )}

      {colors.length > 0 && (
        <Accordion title={t('Colour')} defaultOpen right={params.color}>
          <div className="grid grid-cols-2 gap-x-2 gap-y-1">
            {colors.map((c) => {
              const active = params.color === c.value
              return (
                <button key={c.value} type="button" aria-pressed={active} onClick={() => set({ color: active ? '' : c.value })} className={`flex items-center gap-2 rounded-lg px-1.5 py-1.5 text-left text-sm transition-colors hover:bg-tile ${active ? 'font-semibold text-ink' : 'text-ink-soft'}`}>
                  <span className={`h-5 w-5 shrink-0 rounded-full ${active ? 'ring-2 ring-brand ring-offset-2' : 'ring-1 ring-black/15'}`} style={{ background: c.hex || '#ccc' }} />
                  <span className="truncate">{c.value}</span>
                </button>
              )
            })}
          </div>
        </Accordion>
      )}

      <Accordion title={t('Price')}>
        <div role="radiogroup" aria-label={t('Price')} className="space-y-0.5">
          {PRICE_BANDS.map((b) => {
            const active = (params.min || '') === b.min && (params.max || '') === b.max
            return <Option key={b.label} active={active} onClick={() => set(active ? { min: '', max: '' } : { min: b.min, max: b.max })}>{t(b.label)}</Option>
          })}
        </div>
      </Accordion>

      <Accordion title={t('Discount')}>
        <Option type="check" active={params.sale === '1'} onClick={() => set({ sale: params.sale === '1' ? '' : '1' })}>{t('On sale')}</Option>
        <Option type="check" active={params.new === '1'} onClick={() => set({ new: params.new === '1' ? '' : '1' })}>{t('New arrivals')}</Option>
        <Option type="check" active={params.best === '1'} onClick={() => set({ best: params.best === '1' ? '' : '1' })}>{t('Bestsellers')}</Option>
      </Accordion>

      <Accordion title={t('Availability')}>
        <Option type="check" active={params.in_stock === '1'} onClick={() => set({ in_stock: params.in_stock === '1' ? '' : '1' })}>{t('In stock only')}</Option>
      </Accordion>
    </div>
  )
}

function Pagination({ page, pages, onPage }) {
  if (pages <= 1) return null
  const nums = []
  for (let i = 1; i <= pages; i++) if (i === 1 || i === pages || Math.abs(i - page) <= 1) nums.push(i)
  const btn = 'grid h-10 min-w-10 place-items-center rounded-full border border-line bg-surface px-3 text-sm font-semibold text-ink transition-colors hover:border-brand hover:text-brand disabled:opacity-40 disabled:hover:border-line disabled:hover:text-ink'
  return (
    <nav className="mt-10 flex items-center justify-center gap-2" aria-label={t('Pagination')}>
      <button type="button" onClick={() => onPage(page - 1)} disabled={page <= 1} aria-label={t('Previous page')} className={btn}><Icon name="chevron-left" className="h-4 w-4" /></button>
      {nums.map((n, i) => (
        <span key={n} className="flex items-center gap-2">
          {i > 0 && n - nums[i - 1] > 1 && <span className="text-muted">…</span>}
          <button type="button" onClick={() => onPage(n)} aria-current={n === page ? 'page' : undefined} className={n === page ? 'grid h-10 min-w-10 place-items-center rounded-full bg-brand px-3 text-sm font-bold text-white' : btn}>{n}</button>
        </span>
      ))}
      <button type="button" onClick={() => onPage(page + 1)} disabled={page >= pages} aria-label={t('Next page')} className={btn}><Icon name="chevron-right" className="h-4 w-4" /></button>
    </nav>
  )
}

/** Banner above the offers listing: title and the public coupons as copyable chips. */
function OffersBanner({ coupons }) {
  const { success } = useToast()
  const [copied, setCopied] = useState('')
  const copy = async (code) => {
    try { await navigator.clipboard.writeText(code) } catch { /* clipboard blocked: the code is still visible */ }
    setCopied(code)
    success(t('Code {0} copied', { 0: code }))
    setTimeout(() => setCopied(''), 2000)
  }
  return (
    <div className="container-x mt-4">
      <div className="relative isolate overflow-hidden rounded-2xl bg-gradient-to-r from-brand to-warm px-5 py-6 text-white md:px-8 md:py-7">
        <span className="pointer-events-none absolute -right-12 -top-16 -z-10 h-48 w-48 rounded-full border-[22px] border-white/10" aria-hidden="true" />
        <p className="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.18em] text-white/90"><Icon name="tag" className="h-4 w-4" />{t('Offers')}</p>
        <p className="mt-1.5 text-xl font-extrabold tracking-tight md:text-2xl">{t('Today\'s best prices, in one place')}</p>
        {coupons.length > 0 && (
          <ul className="mt-4 flex flex-wrap gap-2.5">
            {coupons.slice(0, 4).map((c) => (
              <li key={c.code}>
                <button type="button" onClick={() => copy(c.code)} aria-label={t('Copy code {0}', { 0: c.code })} className="on-light flex items-center gap-2.5 rounded-xl border border-dashed border-white/70 bg-white py-2 pl-3 pr-2.5 text-left transition-transform duration-200 hover:-translate-y-0.5">
                  <span><span className="block text-sm font-extrabold tracking-wide text-brand">{c.code}</span>{(c.description || c.title) && <span className="block max-w-[14rem] truncate text-[0.7rem] text-ink-soft">{c.description || c.title}</span>}</span>
                  <span className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-tile text-ink"><Icon name={copied === c.code ? 'check' : 'copy'} className="h-3.5 w-3.5" /></span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}

export default function Shop() {
  const { category } = useParams()
  const [sp, setSp] = useSearchParams()
  const { categories, home } = useStore()
  const { data: couponData } = useAsync(() => api.get('/coupons').catch(() => null), [])
  const [sheet, setSheet] = useState(null) // 'filter' | 'sort' | null
  const searched = sp.get('q') || ''
  useEffect(() => { if (searched) track('search', { search_term: searched }) }, [searched])   // analytics: site search

  const params = useMemo(() => {
    const o = {}
    ;['q', 'sort', 'page', 'min', 'max', 'size', 'color', 'new', 'best', 'sale', 'series', 'in_stock'].forEach((k) => { const v = sp.get(k); if (v) o[k] = v })
    return o
  }, [sp])
  const spKey = sp.toString()

  const { data, loading, error } = useAsync(
    (signal) => api.get('/products' + qs({ ...params, category, per_page: 24 }), { signal }),
    [category, spKey],
  )

  const set = (patch) => {
    const next = new URLSearchParams(sp)
    Object.entries(patch).forEach(([k, v]) => { if (v === '' || v === null || v === undefined) next.delete(k); else next.set(k, v) })
    if (!('page' in patch)) next.delete('page')
    setSp(next, { preventScrollReset: true })
  }
  const clearAll = () => setSp(params.q ? { q: params.q } : {}, { preventScrollReset: true })
  const onPage = (p) => { set({ page: p > 1 ? String(p) : '' }); window.scrollTo({ top: 0, behavior: 'smooth' }) }

  const cat = (data && data.category) || categories.find((c) => c.slug === category)
  const standard = params.q ? t('Results for “{0}”', { 0: params.q })
    : cat ? cat.name
      : params.new ? t('New arrivals')
        : params.best ? t('Bestsellers')
          : params.sale ? t('Offers')
            : params.series ? t('The {0} series', { 0: params.series })
              : t('All products')
  const sub = !params.q && cat && cat.description ? cat.description : null
  useTitle(params.q ? t('Search: {0}', { 0: params.q }) : cat ? cat.name : standard)
  const plain = !cat && !Object.keys(params).some((k) => k !== 'sort' && k !== 'page')

  const activeFilters = [
    params.size && { key: 'size', label: t('Size {0}', { 0: params.size }), clear: { size: '' } },
    params.color && { key: 'color', label: params.color, clear: { color: '' } },
    (params.min || params.max) && { key: 'price', label: params.min && params.max ? `${money(params.min)} – ${money(params.max)}` : params.min ? `${money(params.min)} and above` : t('Under {0}', { 0: money(Number(params.max) + 1) }), clear: { min: '', max: '' } },
    params.in_stock && { key: 'in_stock', label: t('In stock'), clear: { in_stock: '' } },
    params.sale && { key: 'sale', label: t('On sale'), clear: { sale: '' } },
    params.new && { key: 'new', label: t('New arrivals'), clear: { new: '' } },
    params.best && { key: 'best', label: t('Bestsellers'), clear: { best: '' } },
    params.series && { key: 'series', label: `${params.series} series`, clear: { series: '' } },
  ].filter(Boolean)

  const products = (data && data.products) || []
  const total = data ? data.total : 0
  const keepParams = new URLSearchParams(sp)
  keepParams.delete('page')
  const keep = keepParams.toString() ? '?' + keepParams.toString() : ''
  const sortLabel = t((SORTS.find(([v]) => v === (params.sort || 'featured')) || [])[1])
  const filterProps = { facets: data && data.facets, params, set, categories, category, keep }

  return (
    <>
      <PageBlocks page="shop" native={{
      shop_head: (c) => <div className="container-x pb-1 pt-4 md:pt-5">
        <Breadcrumbs items={[{ label: t('Home'), to: '/' }, { label: t('Shop'), to: cat || params.q ? '/shop' : undefined }, ...(cat ? [{ label: cat.name }] : params.q ? [{ label: t('Search') }] : [])]} />
        <h1 className="mt-3 text-2xl font-bold text-ink md:text-[1.75rem]">{(plain && v(c, 'title')) || standard} <span className="text-base font-normal text-muted" role="status">{loading && !data ? '' : `(${total} ${total === 1 ? t('product') : t('products')})`}</span></h1>
        {(sub || (plain && v(c, 'text'))) && <p className="mt-1 max-w-2xl text-sm text-muted">{sub || v(c, 'text')}</p>}
      </div>,
      shop_list: (c) => <>
      {params.sale === '1' && !cat && <OffersBanner coupons={(Array.isArray(couponData) ? couponData : (couponData && couponData.coupons) || (home.data && home.data.coupons) || []).filter((c) => c && c.code)} />}

      {/* Mobile sticky Sort / Filter bar */}
      <div className="sticky top-[3.75rem] z-30 mt-3 grid grid-cols-2 divide-x divide-line border-y border-line bg-surface text-sm font-semibold text-ink lg:hidden">
        <button type="button" onClick={() => setSheet('sort')} className="flex h-11 items-center justify-center gap-2"><Icon name="arrow-up-right" className="h-4 w-4 rotate-45 text-brand" />{t('Sort')}<span className="max-w-[7rem] truncate text-xs font-normal text-muted">{sortLabel}</span></button>
        <button type="button" onClick={() => setSheet('filter')} className="flex h-11 items-center justify-center gap-2"><Icon name="filter" className="h-4 w-4 text-brand" />{t('Filter')}{activeFilters.length > 0 && <span className="grid h-5 min-w-5 place-items-center rounded-full bg-brand px-1 text-[0.65rem] font-bold text-white">{activeFilters.length}</span>}</button>
      </div>

      <div className="container-x pb-12 pt-4">
        <div className={`grid grid-cols-1 gap-6 ${c.filters === 'hide' ? '' : c.filters === 'right' ? 'lg:grid-cols-[1fr_15.5rem] lg:[&>:first-child]:order-2' : 'lg:grid-cols-[15.5rem_1fr]'}`}>
          {c.filters !== 'hide' && <aside className="hidden lg:block" aria-label={t('Filters')}>
            <div className="sticky top-20 max-h-[calc(100vh-6rem)] overflow-y-auto rounded-2xl border border-line bg-surface">
              <div className="flex items-center justify-between border-b border-line px-4 py-3">
                <h2 className="flex items-center gap-2 text-sm font-bold"><Icon name="filter" className="h-4 w-4 text-brand" />{t('Filters')}</h2>
                {activeFilters.length > 0 && <button type="button" onClick={clearAll} className="text-xs font-semibold text-brand hover:underline">{t('Clear all')}</button>}
              </div>
              <div className="px-4"><Filters {...filterProps} /></div>
            </div>
          </aside>}

          <section aria-label={t('Products')} aria-busy={loading} className="min-w-0">
            {activeFilters.length > 0 && (
              <div className="mb-4 flex flex-wrap items-center gap-2">
                {activeFilters.map((f) => (
                  <button key={f.key} type="button" onClick={() => set(f.clear)} className="animate-pop inline-flex items-center gap-1.5 rounded-full bg-tile py-1.5 pl-3 pr-2 text-xs font-semibold text-ink transition-colors hover:bg-line" aria-label={t('Remove filter {0}', { 0: f.label })}>{f.label}<Icon name="x" className="h-3 w-3" strokeWidth={2.4} /></button>
                ))}
                <button type="button" onClick={clearAll} className="px-1 text-xs font-semibold text-brand hover:underline">{t('Clear all')}</button>
              </div>
            )}

            {error && <EmptyState icon="alert" title={t('Something went wrong')} text={error.message}><PillButton to="/shop">{t('Back to shop')}</PillButton></EmptyState>}
            {loading && !data && <ProductGridSkeleton count={8} />}
            {data && products.length === 0 && !loading && (
              <EmptyState icon="search" title={t('No products match')} text={t('Try removing a filter or two, or browse everything we have.')}>
                <Button onClick={clearAll} variant="outline">{t('Clear filters')}</Button>
                <PillButton to="/shop">{t('Shop all products')}</PillButton>
              </EmptyState>
            )}
            {data && products.length > 0 && (
              <div className={`transition-opacity duration-300 ${loading ? 'opacity-50' : ''}`}>
                <ProductGrid key={(category || '') + '|' + spKey} products={products} eagerCount={4} />
                <Pagination page={data.page} pages={data.pages} onPage={onPage} />
              </div>
            )}
          </section>
        </div>
      </div>
      </>,
      }} />

      {/* Mobile bottom sheets */}
      <Modal open={sheet === 'sort'} onClose={() => setSheet(null)} title={t('Sort by')}>
        <SortOptions params={params} set={set} onPick={() => setSheet(null)} />
      </Modal>
      <Modal open={sheet === 'filter'} onClose={() => setSheet(null)} title={t('Filters')} footer={<div className="flex gap-3"><Button variant="outline" className="flex-1" onClick={clearAll}>{t('Clear all')}</Button><Button className="flex-1" onClick={() => setSheet(null)}>{tx('Show {0} {1}', { 0: total, 1: total === 1 ? t('product') : t('products') })}</Button></div>}>
        <Filters {...filterProps} withSort={false} />
      </Modal>
    </>
  )
}
