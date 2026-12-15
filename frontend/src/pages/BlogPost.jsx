import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import Icon from '../components/Icon'
import { LogoMark } from '../components/Logo'
import { ProductGrid } from '../components/ProductCard'
import { Breadcrumbs, Collapse, EmptyState, Img, PageLoader, PillButton, Reveal } from '../components/ui'
import { PostCard, PostMeta } from './Blog'
import { api } from '../lib/api'
import { useAsync, useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'

const slugify = (s, i) => (String(s || '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '') || 'section') + '-' + i

/** Thin bar under the header that fills as the article is read. */
function ReadingProgress({ target }) {
  const bar = useRef(null)
  useEffect(() => {
    let raf = 0
    const update = () => {
      raf = 0
      const el = target.current
      if (!el || !bar.current) return
      const r = el.getBoundingClientRect()
      const span = Math.max(1, r.height - window.innerHeight * 0.6)
      bar.current.style.transform = `scaleX(${Math.min(1, Math.max(0, (120 - r.top) / span))})`
    }
    const on = () => { if (!raf) raf = requestAnimationFrame(update) }
    update()
    window.addEventListener('scroll', on, { passive: true })
    window.addEventListener('resize', on)
    return () => { window.removeEventListener('scroll', on); window.removeEventListener('resize', on); cancelAnimationFrame(raf) }
  }, [target])
  return <div className="pointer-events-none fixed inset-x-0 top-[3.75rem] z-40 h-[3px] lg:top-[4.5rem]" aria-hidden="true"><div ref={bar} className="h-full origin-left bg-gradient-to-r from-brand to-warm" style={{ transform: 'scaleX(0)' }} /></div>
}

/** Share buttons: copy link (with a toast), WhatsApp, X and Facebook. */
function Share({ title, vertical = false, compact = false }) {
  const { success } = useToast()
  const [copied, setCopied] = useState(false)
  const url = typeof window !== 'undefined' ? window.location.href : ''
  const copy = async () => {
    try { await navigator.clipboard.writeText(url) } catch { /* clipboard blocked: the link is still in the address bar */ }
    setCopied(true)
    success(t('Link copied'))
    setTimeout(() => setCopied(false), 2000)
  }
  const u = encodeURIComponent(url)
  const txt = encodeURIComponent(title)
  const btn = `grid shrink-0 place-items-center rounded-full bg-surface text-ink ring-1 ring-line transition-all duration-200 hover:-translate-y-0.5 hover:bg-brand hover:text-white hover:ring-brand ${compact ? 'h-9 w-9' : 'h-10 w-10'}`
  return (
    <div className={`flex items-center gap-2 ${vertical ? 'flex-wrap' : ''}`} role="group" aria-label={t('Share this article')}>
      <button type="button" onClick={copy} aria-label={t('Copy link')} title={t('Copy link')} className={btn}><Icon name={copied ? 'check' : 'copy'} className="h-4 w-4" /></button>
      <a href={`https://wa.me/?text=${txt}%20${u}`} target="_blank" rel="noopener noreferrer" aria-label={t('Share on WhatsApp')} title="WhatsApp" className={btn}><Icon name="whatsapp" className="h-[1.05rem] w-[1.05rem]" /></a>
      <a href={`https://twitter.com/intent/tweet?text=${txt}&url=${u}`} target="_blank" rel="noopener noreferrer" aria-label={t('Share on X')} title="X" className={btn}><span className="text-[0.85rem] font-black leading-none" aria-hidden="true">𝕏</span></a>
      <a href={`https://www.facebook.com/sharer/sharer.php?u=${u}`} target="_blank" rel="noopener noreferrer" aria-label={t('Share on Facebook')} title="Facebook" className={btn}><Icon name="facebook" className="h-[1.05rem] w-[1.05rem]" /></a>
    </div>
  )
}

function TocList({ items, active, onPick }) {
  return (
    <ol className="space-y-0.5 text-sm">
      {items.map((h) => (
        <li key={h.id}>
          <a href={'#' + h.id} onClick={(e) => { e.preventDefault(); const el = document.getElementById(h.id); if (el) window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - 100, behavior: 'smooth' }); if (onPick) onPick() }} aria-current={active === h.id ? 'true' : undefined} className={`block border-l-2 py-1.5 leading-snug transition-colors ${h.level === 3 ? 'pl-6 text-[0.82rem]' : 'pl-3.5'} ${active === h.id ? 'border-brand font-semibold text-brand' : 'border-line text-muted hover:text-ink'}`}>{h.text}</a>
        </li>
      ))}
    </ol>
  )
}

export default function BlogPost() {
  const { slug } = useParams()
  const { home } = useStore()
  const { data: post, loading, error } = useAsync(() => api.get('/blog/' + encodeURIComponent(slug)), [slug])
  useTitle(post ? post.title : t('Blog'))
  const article = useRef(null)
  const body = useRef(null)
  const [toc, setToc] = useState([])
  const [active, setActive] = useState('')
  const [tocOpen, setTocOpen] = useState(false)

  // Build the table of contents from the article's h2 / h3 headings and track the one in view
  useEffect(() => {
    const root = body.current
    if (!root || !post) { setToc([]); return undefined }
    const heads = [...root.querySelectorAll('h2, h3')]
    const items = heads.map((h, i) => { if (!h.id) h.id = slugify(h.textContent, i); return { id: h.id, text: h.textContent.trim(), level: h.tagName === 'H3' ? 3 : 2 } }).filter((h) => h.text)
    setToc(items)
    setActive(items[0] ? items[0].id : '')
    root.querySelectorAll('table').forEach((t) => { if (!t.parentElement.classList.contains('table-wrap')) { const w = document.createElement('div'); w.className = 'table-wrap'; t.parentNode.insertBefore(w, t); w.appendChild(t) } })
    root.querySelectorAll('img').forEach((img) => { img.loading = 'lazy'; img.decoding = 'async' })
    root.querySelectorAll('a[href^="http"]').forEach((a) => { a.target = '_blank'; a.rel = 'noopener noreferrer' })
    if (!heads.length) return undefined
    const io = new IntersectionObserver((entries) => {
      const seen = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)
      if (seen[0]) setActive(seen[0].target.id)
    }, { rootMargin: '-100px 0px -65% 0px' })
    heads.forEach((h) => io.observe(h))
    return () => io.disconnect()
  }, [post])

  // The mobile share bar sits above the tab bar; lift the floating buttons clear of it
  useEffect(() => {
    if (!post) return undefined
    document.body.dataset.lift = '1'
    return () => { delete document.body.dataset.lift }
  }, [post])

  if (loading) return <PageLoader />
  if (error || !post) {
    return (
      <div className="container-x">
        <EmptyState icon="spark" title={t('We could not find that story')} text={t('It may have been moved or unpublished.')}>
          <PillButton to="/blog">{t('Back to the journal')}</PillButton>
        </EmptyState>
      </div>
    )
  }
  const label = post.category || (Array.isArray(post.tags) && post.tags[0]) || ''
  const tags = Array.isArray(post.tags) ? post.tags : []
  const related = Array.isArray(post.related) ? post.related.slice(0, 3) : []
  const products = ((home.data && Array.isArray(home.data.best_sellers) && home.data.best_sellers) || []).slice(0, 4)
  const author = post.author || 'SHE IGNITES'

  return (
    <article ref={article} className="pb-6">
      <ReadingProgress target={article} />
      <div className="container-x pt-4 md:pt-5"><Breadcrumbs items={[{ to: '/', label: t('Home') }, { to: '/blog', label: t('Blog') }, { label: post.title }]} /></div>

      <header className="container-x mt-6 max-w-[56rem] md:mt-8 md:text-center">
        {label && <Link to={post.category ? `/blog?category=${encodeURIComponent(post.category)}` : `/blog?tag=${encodeURIComponent(label)}`} className="inline-block rounded-full bg-brand-tint px-3 py-1 text-xs font-bold uppercase tracking-wide text-brand transition-colors hover:bg-brand hover:text-white">{label}</Link>}
        <h1 className="mt-3.5 text-[1.85rem] font-extrabold leading-[1.12] tracking-tight text-ink md:text-[2.85rem]">{post.title}</h1>
        {post.excerpt && <p className="mx-auto mt-3.5 max-w-2xl text-base leading-relaxed text-ink-soft md:text-lg">{post.excerpt}</p>}
        <div className="mt-5 flex flex-wrap items-center gap-x-5 gap-y-3 md:justify-center">
          <p className="flex items-center gap-2.5 text-sm text-muted">
            <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand-tint text-sm font-bold text-brand" aria-hidden="true">{author.charAt(0).toUpperCase()}</span>
            <span><span className="block font-semibold leading-tight text-ink">{author}</span><PostMeta post={post} className="text-xs" /></span>
          </p>
          <span className="hidden md:block"><Share title={post.title} compact /></span>
        </div>
      </header>

      {post.cover && (
        <div className="container-x mt-7 max-w-[68rem] md:mt-9">
          <div className="relative aspect-[16/9] overflow-hidden rounded-[1.25rem] bg-tile"><Img src={post.cover} alt={post.cover_alt || post.title} loading="eager" fetchPriority="high" className="blur-up absolute inset-0 h-full w-full object-cover" /></div>
        </div>
      )}

      <div className="container-x mt-8 grid grid-cols-1 max-w-[68rem] gap-10 lg:grid-cols-[minmax(0,45rem)_1fr] md:mt-10">
        <div className="min-w-0">
          {toc.length > 1 && (
            <div className="mb-7 overflow-hidden rounded-2xl bg-surface ring-1 ring-line lg:hidden">
              <button type="button" onClick={() => setTocOpen((o) => !o)} aria-expanded={tocOpen} className="flex w-full items-center justify-between px-4 py-3.5 text-sm font-bold text-ink">{t('On this page')}<Icon name="chevron-down" className={`h-4 w-4 transition-transform duration-300 ${tocOpen ? 'rotate-180' : ''}`} /></button>
              <Collapse open={tocOpen}><div className="px-4 pb-4"><TocList items={toc} active={active} onPick={() => setTocOpen(false)} /></div></Collapse>
            </div>
          )}

          {/* Sanitised HTML from the store's admin editor */}
          <div ref={body} className="prose-si prose-article" dangerouslySetInnerHTML={{ __html: post.body || '' }} />

          {tags.length > 0 && (
            <div className="mt-9 flex flex-wrap items-center gap-2 border-t border-line pt-6">
              <span className="mr-1 text-sm font-semibold text-ink">{t('Tags')}</span>
              {tags.map((x) => <Link key={x} to={`/blog?tag=${encodeURIComponent(x)}`} className="chip">#{x}</Link>)}
            </div>
          )}

          <div className="mt-7 flex flex-col gap-4 rounded-2xl bg-soft p-5 ring-1 ring-line sm:flex-row sm:items-center md:p-6">
            <LogoMark className="h-14 w-14" />
            <div className="min-w-0 flex-1">
              <p className="text-xs font-bold uppercase tracking-wider text-muted">{t('Written by')}</p>
              <p className="text-base font-bold text-ink">{author}</p>
              <p className="mt-0.5 text-sm text-ink-soft">{t('Activewear designed in New Delhi for women who move on their own terms.')}</p>
            </div>
            <PillButton to="/about" variant="outline" size="sm">{t('Our story')}</PillButton>
          </div>
        </div>

        <aside className="hidden lg:block" aria-label={t('Article tools')}>
          <div className="sticky top-28 space-y-7">
            {toc.length > 1 && (
              <nav aria-label={t('On this page')}>
                <p className="mb-3 text-xs font-bold uppercase tracking-[0.16em] text-ink">{t('On this page')}</p>
                <TocList items={toc} active={active} />
              </nav>
            )}
            <div>
              <p className="mb-3 text-xs font-bold uppercase tracking-[0.16em] text-ink">{t('Share')}</p>
              <Share title={post.title} vertical />
            </div>
          </div>
        </aside>
      </div>

      {(post.prev || post.next) && (
        <nav aria-label={t('More articles')} className="container-x mt-10 grid grid-cols-1 max-w-[68rem] gap-4 sm:grid-cols-2">
          {post.prev ? <Link to={`/blog/${post.prev.slug}`} className="lift group rounded-2xl bg-surface p-5 ring-1 ring-line"><span className="flex items-center gap-1 text-xs font-bold uppercase tracking-wider text-muted"><Icon name="chevron-left" className="h-3.5 w-3.5" />{t('Previous article')}</span><span className="mt-1.5 line-clamp-2 block font-bold text-ink group-hover:text-brand">{post.prev.title}</span></Link> : <span />}
          {post.next && <Link to={`/blog/${post.next.slug}`} className="lift group rounded-2xl bg-surface p-5 text-right ring-1 ring-line"><span className="flex items-center justify-end gap-1 text-xs font-bold uppercase tracking-wider text-muted">{t('Next article')}<Icon name="chevron-right" className="h-3.5 w-3.5" /></span><span className="mt-1.5 line-clamp-2 block font-bold text-ink group-hover:text-brand">{post.next.title}</span></Link>}
        </nav>
      )}

      <Reveal as="section" className="container-x mt-11">
        <div className="relative isolate overflow-hidden rounded-3xl bg-gradient-to-r from-brand to-warm px-5 py-7 text-white md:px-9 md:py-9">
          <span className="pointer-events-none absolute -right-12 -top-16 -z-10 h-52 w-52 rounded-full border-[24px] border-white/10" aria-hidden="true" />
          <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
              <p className="text-xl font-extrabold tracking-tight md:text-2xl">{t('Shop the collection')}</p>
              <p className="mt-1 text-sm text-white/90">{t('Soft, squat-proof activewear made for every kind of movement.')}</p>
            </div>
            <span className="block"><PillButton to="/shop" variant="light">{t('Explore all products')}</PillButton></span>
          </div>
        </div>
        {products.length > 0 && <div className="mt-6"><ProductGrid products={products} /></div>}
      </Reveal>

      {related.length > 0 && (
        <section className="container-x mt-11">
          <div className="flex items-end justify-between"><h2 className="text-xl font-bold md:text-2xl">{t('Keep reading')}</h2><Link to="/blog" className="group text-sm font-bold text-brand">{t('All stories')} <span className="nudge">→</span></Link></div>
          <Reveal stagger className="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">{related.map((p) => <PostCard key={p.id || p.slug} post={p} />)}</Reveal>
        </section>
      )}

      {/* Mobile share bar, directly above the tab bar */}
      <div className="fixed inset-x-0 bottom-[3.4rem] z-30 flex items-center justify-between gap-3 border-t border-line bg-surface/95 px-4 py-2 backdrop-blur md:hidden">
        <span className="text-xs font-bold uppercase tracking-wider text-muted">{t('Share')}</span>
        <Share title={post.title} compact />
      </div>
    </article>
  )
}
