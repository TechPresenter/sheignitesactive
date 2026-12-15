import { Link } from 'react-router'
import Icon from '../components/Icon'
import CategoryIcon, { categoryArt } from '../components/CategoryIcon'
import { EmptyState, PageHeader, PageLoader, PillButton, Reveal } from '../components/ui'
import { api, BASE } from '../lib/api'
import { useAsync, useTitle } from '../lib/hooks'
import { t } from '../i18n'

/** A category link (/shop/<slug>) gets its garment icon. */
const catOf = (path) => { const m = /^\/shop\/([a-z0-9-]+)$/.exec(String(path || "")); return m && categoryArt({ slug: m[1] }) !== 'generic' ? { slug: m[1] } : null }

export default function Sitemap() {
  useTitle(t('Sitemap'))
  const { data, loading, error } = useAsync(() => api.get('/sitemap'), [])
  const sections = ((data && Array.isArray(data.sections) && data.sections) || []).filter((s) => s && Array.isArray(s.links) && s.links.length)

  return (
    <div className="pb-6">
      <PageHeader crumbs={[{ to: '/', label: t('Home') }, { label: t('Sitemap') }]} title={t('Sitemap')} text={t('Every page of the store in one place.')} />
      <div className="container-x mt-6">
        {loading ? <PageLoader /> : error || sections.length === 0 ? (
          <EmptyState icon="grid" title={t('The sitemap is not available right now')} text={t('Please try again in a little while, or start from the home page.')}>
            <PillButton to="/">{t('Back to home')}</PillButton>
            <PillButton to="/shop" variant="outline">{t('Shop all products')}</PillButton>
          </EmptyState>
        ) : (
          <Reveal stagger className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
            {sections.map((s) => (
              <section key={s.title} className={`rounded-2xl bg-surface p-5 ring-1 ring-line md:p-6 ${s.links.length > 14 ? 'md:col-span-2 xl:col-span-3' : ''}`}>
                <h2 className="flex items-center gap-2.5 text-lg font-bold">{s.title}<span className="rounded-full bg-tile px-2 py-0.5 text-xs font-semibold text-muted">{s.links.length}</span></h2>
                <ul className={`mt-4 grid grid-cols-1 gap-x-6 gap-y-2.5 text-sm ${s.links.length > 14 ? 'sm:grid-cols-2 lg:grid-cols-3' : s.links.length > 6 ? 'sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2' : ''}`}>
                  {s.links.map((l) => <li key={l.path + l.label} className="min-w-0"><Link to={l.path} className="group flex items-center gap-2 text-ink-soft transition-colors hover:text-brand">{catOf(l.path) ? <CategoryIcon category={catOf(l.path)} className="h-6 w-6" /> : <Icon name="chevron-right" className="h-3.5 w-3.5 shrink-0 text-muted transition-transform group-hover:translate-x-0.5 group-hover:text-brand" />}<span className="truncate">{l.label}</span></Link></li>)}
                </ul>
              </section>
            ))}
          </Reveal>
        )}
        <p className="mt-7 text-sm text-muted">{t('For search engines:')} <a href={`${BASE}/sitemap.xml`} className="font-semibold text-brand hover:underline">{t('XML sitemap')}</a></p>
      </div>
    </div>
  )
}
