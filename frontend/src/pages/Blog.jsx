import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import Icon from '../components/Icon'
import { EmptyState, Img, PillButton, Reveal, Spinner } from '../components/ui'
import { api, qs } from '../lib/api'
import { formatDate, isEmail, money } from '../lib/format'
import { useAsync, useDebounced, useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import PageBlocks from '../builder/PageBlocks'
import { v } from '../builder/lib'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

const labelOf = (post) => post.category || (Array.isArray(post.tags) && post.tags[0]) || ''
const initial = (s) => String(s || 'S').trim().charAt(0).toUpperCase()

/** "12 Dec 2026 · 4 min read" */
export function PostMeta({ post, className = '' }) {
  return (
    <span className={className}>
      {post.published_at && <time dateTime={post.published_at}>{formatDate(post.published_at)}</time>}
      {post.published_at && post.read_minutes ? ' · ' : ''}
      {post.read_minutes ? t('{0} min read', { 0: post.read_minutes }) : ''}
    </span>
  )
}

/** Cover with zoom on hover and a soft blur-up; a gradient with the category initial when there is no image. */
export function PostCover({ post, eager = false, className = '' }) {
  return (
    <span className={`relative block overflow-hidden bg-tile ${className}`}>
      {post.cover
        ? <Img src={post.cover} alt={post.cover_alt || ''} loading={eager ? 'eager' : 'lazy'} className="blur-up absolute inset-0 h-full w-full object-cover transition-transform duration-700 ease-out group-hover:scale-105" />
        : <span className="absolute inset-0 grid place-items-center bg-gradient-to-br from-brand to-warm text-6xl font-extrabold italic text-white/35" aria-hidden="true">{initial(labelOf(post) || post.title)}</span>}
    </span>
  )
}

const Pill = ({ children, className = '' }) => <span className={`w-fit rounded-full bg-brand px-2.5 py-1 text-[0.68rem] font-bold uppercase tracking-wide text-white shadow-soft ${className}`}>{children}</span>

/** Grid card: 16:10 cover, category pill on the cover edge, title, excerpt and an author row. */
export function PostCard({ post }) {
  const label = labelOf(post)
  return (
    <Link to={`/blog/${post.slug}`} className="lift group flex h-full flex-col overflow-hidden rounded-2xl bg-surface ring-1 ring-line">
      <span className="relative block">
        <PostCover post={post} className="aspect-[16/10]" />
        {label && <Pill className="absolute -bottom-3 left-4">{label}</Pill>}
      </span>
      <span className="flex flex-1 flex-col px-4 pb-4 pt-6 md:px-5">
        <span className="line-clamp-2 text-[1.05rem] font-bold leading-snug text-ink transition-colors group-hover:text-brand">{post.title}</span>
        {post.excerpt && <span className="mt-2 line-clamp-3 text-sm leading-relaxed text-muted">{post.excerpt}</span>}
        <span className="mt-auto flex items-center gap-2.5 pt-4 text-xs text-muted">
          <span className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand-tint text-[0.7rem] font-bold text-brand" aria-hidden="true">{initial(post.author)}</span>
          <span className="min-w-0 truncate">{post.author && <span className="font-semibold text-ink-soft">{post.author} · </span>}<PostMeta post={post} /></span>
        </span>
      </span>
    </Link>
  )
}

/** Large lead story: cover with a gradient overlay and the text on top. */
function LeadCard({ post }) {
  const label = labelOf(post)
  return (
    <Link to={`/blog/${post.slug}`} className="group relative flex min-h-[21rem] flex-col justify-end overflow-hidden rounded-3xl bg-night text-white md:min-h-[27rem]">
      <PostCover post={post} eager className="!absolute inset-0" />
      <span className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/35 to-transparent" aria-hidden="true" />
      <span className="relative flex flex-col p-5 md:p-8">
        {label && <Pill>{label}</Pill>}
        <span className="mt-3 max-w-2xl text-2xl font-extrabold leading-tight tracking-tight md:text-[2.1rem]">{post.title}</span>
        {post.excerpt && <span className="mt-2 line-clamp-2 max-w-xl text-sm text-white/85 md:text-base">{post.excerpt}</span>}
        <span className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-white/80">
          <span>{post.author && <span className="font-semibold text-white">{post.author} · </span>}<PostMeta post={post} /></span>
          <span className="inline-flex items-center gap-1 text-sm font-bold text-white">{t('Read article')} <span className="nudge">→</span></span>
        </span>
      </span>
    </Link>
  )
}

/** Compact horizontal card used beside the lead story and in "Popular reads". */
function SideCard({ post, small = false }) {
  const label = labelOf(post)
  return (
    <Link to={`/blog/${post.slug}`} className={`group flex min-w-0 items-stretch gap-3.5 ${small ? '' : 'lift h-full overflow-hidden rounded-2xl bg-surface ring-1 ring-line'}`}>
      <PostCover post={post} className={small ? 'h-16 w-20 shrink-0 rounded-xl' : 'w-[38%] shrink-0 sm:w-[42%]'} />
      <span className={`flex min-w-0 flex-1 flex-col justify-center ${small ? '' : 'py-4 pr-4'}`}>
        {label && !small && <span className="mb-1.5 text-[0.68rem] font-bold uppercase tracking-wide text-brand">{label}</span>}
        <span className={`font-bold leading-snug text-ink transition-colors group-hover:text-brand ${small ? 'line-clamp-2 text-sm' : 'line-clamp-3 text-base md:text-[1.05rem]'}`}>{post.title}</span>
        <PostMeta post={post} className="mt-1.5 text-xs text-muted" />
      </span>
    </Link>
  )
}

function GridSkeleton() {
  return (
    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
      {[0, 1, 2, 3, 4, 5].map((i) => <div key={i} className="overflow-hidden rounded-2xl bg-surface ring-1 ring-line"><div className="skeleton aspect-[16/10]" /><div className="space-y-2.5 p-5"><div className="skeleton h-5 w-11/12 rounded" /><div className="skeleton h-4 w-full rounded" /><div className="skeleton h-4 w-2/3 rounded" /></div></div>)}
    </div>
  )
}

function MiniNewsletter() {
  const { error } = useToast()
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState(false)
  const submit = async (e) => {
    e.preventDefault()
    if (!isEmail(email)) { error(t('Enter a valid email address.')); return }
    setBusy(true)
    try { await api.post('/newsletter', { email: email.trim(), source: 'blog' }); setDone(true) } catch (err) { error(err.message) } finally { setBusy(false) }
  }
  return (
    <div className="relative isolate overflow-hidden rounded-2xl bg-gradient-to-br from-brand to-warm p-5 text-white">
      <span className="pointer-events-none absolute -right-10 -top-12 -z-10 h-36 w-36 rounded-full border-[18px] border-white/10" aria-hidden="true" />
      <p className="text-lg font-extrabold leading-tight">{t('New stories, straight to you')}</p>
      <p className="mt-1 text-sm text-white/90">{t('Fit guides, launches and offers. No spam.')}</p>
      {done ? <p className="mt-4 flex animate-fade-up items-center gap-2 text-sm font-semibold" role="status"><Icon name="check" className="h-4 w-4" strokeWidth={2.6} />{t('Thank you! You are on the list.')}</p> : (
        <form onSubmit={submit} className="on-light mt-4 flex h-11 items-center rounded-full bg-white pl-4 pr-1">
          <label htmlFor="blog-email" className="sr-only">{t('Email address')}</label>
          <input id="blog-email" type="email" inputMode="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder={t('Your email address')} className="h-full min-w-0 flex-1 bg-transparent text-sm text-ink outline-none placeholder:text-muted" />
          <button type="submit" disabled={busy} aria-label={t('Subscribe')} className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-[#1c1c1e] text-white transition-colors hover:bg-[#3f414d] disabled:opacity-60">{busy ? <Spinner className="h-4 w-4" /> : <Icon name="arrow-right" className="h-4 w-4" strokeWidth={2} />}</button>
        </form>
      )}
    </div>
  )
}

function ShopTheEdit({ products }) {
  if (!products.length) return null
  return (
    <div className="rounded-2xl bg-surface p-5 ring-1 ring-line">
      <div className="flex items-center justify-between"><h2 className="text-base font-bold">{t('Shop the edit')}</h2><Link to="/shop?best=1" className="group text-xs font-bold text-brand">{t('View all')} <span className="nudge">→</span></Link></div>
      <ul className="mt-4 space-y-3.5">
        {products.slice(0, 3).map((p) => (
          <li key={p.id}>
            <Link to={`/product/${p.slug}`} className="group flex items-center gap-3">
              <span className="relative h-[4.5rem] w-14 shrink-0 overflow-hidden rounded-lg bg-tile">{p.image && <Img src={p.image} alt="" loading="lazy" className="absolute inset-0 h-full w-full object-cover object-top" />}</span>
              <span className="min-w-0"><span className="line-clamp-2 text-sm font-medium leading-snug text-ink group-hover:text-brand">{p.name}</span><span className="mt-0.5 block text-sm font-bold text-ink">{money(p.price)}{Number(p.discount_pct) > 0 && <span className="ml-1.5 text-xs font-semibold text-ok">{tx('{0}% off', { 0: p.discount_pct })}</span>}</span></span>
            </Link>
          </li>
        ))}
      </ul>
    </div>
  )
}

/** Numbered pills with previous / next. */
function Pagination({ page, pages, onPage }) {
  if (pages <= 1) return null
  const nums = []
  for (let i = 1; i <= pages; i++) if (i === 1 || i === pages || Math.abs(i - page) <= 1) nums.push(i); else if (nums[nums.length - 1] !== '…') nums.push('…')
  const pill = 'grid h-10 min-w-10 place-items-center rounded-full px-3 text-sm font-semibold transition-colors'
  return (
    <nav aria-label={t('Pagination')} className="mt-9 flex flex-wrap items-center justify-center gap-1.5">
      <button type="button" disabled={page <= 1} onClick={() => onPage(page - 1)} aria-label={t('Previous page')} className={`${pill} bg-surface text-ink ring-1 ring-line hover:text-brand disabled:opacity-40`}><Icon name="chevron-left" className="h-4 w-4" /></button>
      {nums.map((n, i) => (n === '…' ? <span key={'e' + i} className="px-1 text-muted">…</span> : <button key={n} type="button" onClick={() => onPage(n)} aria-current={n === page ? 'page' : undefined} className={`${pill} ${n === page ? 'bg-brand text-white' : 'bg-surface text-ink ring-1 ring-line hover:text-brand'}`}>{n}</button>))}
      <button type="button" disabled={page >= pages} onClick={() => onPage(page + 1)} aria-label={t('Next page')} className={`${pill} bg-surface text-ink ring-1 ring-line hover:text-brand disabled:opacity-40`}><Icon name="chevron-right" className="h-4 w-4" /></button>
    </nav>
  )
}

export default function Blog() {
  useTitle(t('The SHE IGNITES journal'))
  const { home } = useStore()
  const [params, setParams] = useSearchParams()
  const page = Math.max(1, parseInt(params.get('page') || '1', 10) || 1)
  const tag = params.get('tag') || ''
  const category = params.get('category') || ''
  const q = params.get('q') || ''
  const [search, setSearch] = useState(q)
  const term = useDebounced(search.trim(), 350)
  const go = (next, scroll = true) => {
    const p = new URLSearchParams(params)
    Object.entries(next).forEach(([k, v]) => { if (v) p.set(k, v); else p.delete(k) })
    setParams(p, { preventScrollReset: true })
    if (scroll) { const el = document.getElementById('journal-list'); if (el) window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - 90, behavior: 'smooth' }) }
  }
  // the search field filters through ?q= once typing pauses
  useEffect(() => { if (term !== q) go({ q: term, page: '' }, false) }, [term]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { setSearch(q) }, [q])

  const { data, loading, error } = useAsync(() => api.get('/blog' + qs({ page, tag, category, q })), [page, tag, category, q])
  const posts = (data && Array.isArray(data.posts) && data.posts) || []
  const tags = (data && Array.isArray(data.tags) && data.tags) || []
  const categories = ((data && Array.isArray(data.categories) && data.categories) || []).filter((c) => c && c.name)
  const pages = (data && Number(data.pages)) || 1
  const total = (data && Number(data.total)) || posts.length
  const filtered = Boolean(tag || category || q)
  const showFeatured = page === 1 && !filtered
  let featured = []
  if (showFeatured) {
    featured = ((data && Array.isArray(data.featured) && data.featured) || []).slice(0, 3)
    if (!featured.length) featured = posts.filter((p) => p.featured).slice(0, 3)
    if (!featured.length) featured = posts.slice(0, Math.min(3, Math.max(1, posts.length - 3)))
  }
  const featuredIds = new Set(featured.map((p) => p.slug))
  const rest = posts.filter((p) => !featuredIds.has(p.slug))
  const grid = rest.length ? rest : (showFeatured ? [] : posts)
  const popular = [...featured, ...posts.filter((p) => !featuredIds.has(p.slug))].slice(0, 4)
  const best = (home.data && Array.isArray(home.data.best_sellers) && home.data.best_sellers) || []
  const pillCls = (on) => `shrink-0 rounded-full px-4 py-2 text-sm font-semibold transition-all duration-300 ${on ? 'bg-brand text-white shadow-soft' : 'bg-surface text-ink-soft ring-1 ring-line hover:text-brand'}`

  return (
    <PageBlocks page="blog" native={{
      blog_hero: (c) => <header className="journal-hero border-b border-line">
        <div className="container-x py-9 text-center md:py-14">
          <p className="text-xs font-bold uppercase tracking-[0.22em] text-brand">{v(c, 'eyebrow')}</p>
          <h1 className="mx-auto mt-3 max-w-3xl text-[1.9rem] font-extrabold leading-[1.1] tracking-tight text-ink md:text-[3rem]">{v(c, 'title')}</h1>
          <p className="mx-auto mt-3 max-w-xl text-sm text-ink-soft md:text-base">{v(c, 'text')}</p>
          {c.search !== false && <form role="search" onSubmit={(e) => { e.preventDefault(); go({ q: search.trim(), page: '' }) }} className="mx-auto mt-6 flex h-13 max-w-xl items-center gap-3 rounded-full bg-surface pl-5 pr-2 shadow-soft ring-1 ring-line transition-shadow focus-within:ring-2 focus-within:ring-brand">
            <Icon name="search" className="h-5 w-5 shrink-0 text-muted" />
            <label htmlFor="journal-search" className="sr-only">{t('Search the journal')}</label>
            <input id="journal-search" type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Search the journal')} autoComplete="off" enterKeyHint="search" className="h-full min-w-0 flex-1 bg-transparent text-[0.95rem] text-ink outline-none placeholder:text-muted" />
            {search && <button type="button" onClick={() => setSearch('')} aria-label={t('Clear search')} className="grid h-9 w-9 shrink-0 place-items-center rounded-full text-muted hover:bg-tile hover:text-ink"><Icon name="x" className="h-4 w-4" /></button>}
          </form>}
        </div>
      </header>,

      blog_list: (c) => <div className="container-x pb-6">
        {/* Featured */}
        {c.featured !== false && showFeatured && !loading && featured.length > 0 && (
          <Reveal as="section" aria-label={t('Featured stories')} className={`mt-8 grid grid-cols-1 gap-5 ${featured.length > 1 ? 'lg:grid-cols-[1.55fr_1fr]' : ''}`}>
            <LeadCard post={featured[0]} />
            {featured.length > 1 && <div className={`grid grid-cols-1 gap-5 ${featured.length > 2 ? 'sm:grid-cols-2 lg:grid-cols-1 lg:grid-rows-2' : ''}`}>{featured.slice(1).map((p) => <SideCard key={p.slug} post={p} />)}</div>}
          </Reveal>
        )}

        {/* Filters */}
        <div id="journal-list" className="mt-8 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
          {categories.length > 0 ? (
            <div className="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 py-1 sm:mx-0 sm:px-0" role="group" aria-label={t('Categories')}>
              <button type="button" onClick={() => go({ category: '', page: '' })} aria-pressed={!category} className={pillCls(!category)}>{t('All')}</button>
              {categories.map((c) => <button key={c.name} type="button" onClick={() => go({ category: c.name, page: '' })} aria-pressed={category === c.name} className={pillCls(category === c.name)}>{c.name}{c.count !== undefined && <span className={`ml-1.5 text-xs font-bold ${category === c.name ? 'text-white/80' : 'text-muted'}`}>{c.count}</span>}</button>)}
            </div>
          ) : <h2 className="text-xl font-bold md:text-2xl">{filtered ? t('Results') : t('Latest stories')}</h2>}
          {tags.length > 0 && (
            <div className="no-scrollbar -mx-4 flex shrink-0 gap-x-3.5 gap-y-1 overflow-x-auto px-4 text-sm sm:mx-0 sm:flex-wrap sm:px-0 lg:max-w-[45%] lg:justify-end">
              {tags.slice(0, 8).map((x) => <button key={x} type="button" onClick={() => go({ tag: tag === x ? '' : x, page: '' })} aria-pressed={tag === x} className={`shrink-0 font-medium transition-colors hover:text-brand ${tag === x ? 'font-bold text-brand' : 'text-muted'}`}>#{x}</button>)}
            </div>
          )}
        </div>
        {filtered && !loading && (
          <p className="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted" role="status">
            {total} {total === 1 ? t('story') : t('stories')}{q && <> {tx('for “{0}”', { 0: q })}</>}{category && <> {tx('in {0}', { 0: category })}</>}{tag && <> {tx('tagged #{0}', { 0: tag })}</>}
            <button type="button" onClick={() => { setSearch(''); go({ q: '', tag: '', category: '', page: '' }) }} className="font-semibold text-brand hover:underline">{t('Clear filters')}</button>
          </p>
        )}

        {/* Grid + side rail */}
        <div className={`mt-6 grid grid-cols-1 gap-8 ${c.side === false ? '' : 'lg:grid-cols-[minmax(0,1fr)_18.75rem]'}`}>
          <div className="min-w-0">
            {loading ? <GridSkeleton /> : error || posts.length === 0 ? (
              <EmptyState icon={error ? 'spark' : 'search'} title={error ? t('The journal is taking a short break') : filtered ? t('No stories match that') : t('No stories here yet')} text={error ? t('Please try again in a little while.') : filtered ? t('Try another word or clear the filters to see everything.') : t('New stories are on their way. Meanwhile, explore the collection.')}>
                {filtered && !error && <PillButton variant="outline" icon={null} onClick={() => { setSearch(''); go({ q: '', tag: '', category: '', page: '' }) }}>{t('Reset filters')}</PillButton>}
                <PillButton to="/shop">{t('Shop all products')}</PillButton>
              </EmptyState>
            ) : (
              <>
                <Reveal stagger className="grid grid-cols-1 gap-x-5 gap-y-6 sm:grid-cols-2 xl:grid-cols-3">
                  {(c.featured === false && showFeatured ? posts : grid).map((p) => <PostCard key={p.id || p.slug} post={p} />)}
                </Reveal>
                <Pagination page={page} pages={pages} onPage={(n) => go({ page: n > 1 ? String(n) : '' })} />
              </>
            )}
          </div>

          {c.side !== false && <aside className="grid grid-cols-1 content-start gap-5 sm:grid-cols-2 lg:sticky lg:top-24 lg:grid-cols-1 lg:self-start" aria-label={t('More from the journal')}>
            {popular.length > 0 && (
              <div className="rounded-2xl bg-surface p-5 ring-1 ring-line">
                <h2 className="text-base font-bold">{t('Popular reads')}</h2>
                <ol className="mt-4 space-y-4">
                  {popular.map((p, i) => <li key={p.slug} className="flex items-center gap-3"><span className="w-5 shrink-0 text-lg font-extrabold italic text-brand/50" aria-hidden="true">{i + 1}</span><SideCard post={p} small /></li>)}
                </ol>
              </div>
            )}
            <MiniNewsletter />
            <ShopTheEdit products={best} />
          </aside>}
        </div>
      </div>,
    }} />
  )
}
