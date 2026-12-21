import { Link, useParams } from 'react-router'
import Icon from '../components/Icon'
import { Breadcrumbs, Card, EmptyState, PillButton } from '../components/ui'
import { api } from '../lib/api'
import { formatDate } from '../lib/format'
import { useAsync, useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

export default function Policy() {
  const { slug } = useParams()
  const { pages } = useStore()
  const { data, loading, error } = useAsync((signal) => api.get('/pages/' + slug, { signal }), [slug])
  useTitle(data ? data.title : t('Policies'))

  if (error || (!loading && !data)) return <div className="container-x"><EmptyState icon="search" title={t('Page not found')} text={t('That page may have moved.')}><PillButton to="/">{t('Back home')}</PillButton></EmptyState></div>

  return (
    <div className="bg-soft">
      <div className="container-x pb-12 pt-4 md:pt-5">
        <Breadcrumbs items={[{ label: t('Home'), to: '/' }, { label: data ? data.title : t('Policies') }]} />
        <div className="mt-4 grid grid-cols-1 gap-5 lg:grid-cols-[16.5rem_1fr]">
          <aside aria-label={t('Policies')}>
            <nav className="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 lg:sticky lg:top-20 lg:mx-0 lg:flex-col lg:gap-1 lg:rounded-2xl lg:border lg:border-line lg:bg-surface lg:p-2">
              <p className="hidden px-3 pb-1 pt-2 text-xs font-bold uppercase tracking-wider text-muted lg:block">{t('Policies')}</p>
              {pages.map((p) => (
                <Link key={p.slug} to={`/pages/${p.slug}`} aria-current={p.slug === slug ? 'page' : undefined} className={`flex shrink-0 items-center justify-between gap-3 whitespace-nowrap rounded-full px-3.5 py-2.5 text-sm font-semibold transition-colors lg:whitespace-normal lg:rounded-xl ${p.slug === slug ? 'bg-brand text-white lg:bg-[color-mix(in_srgb,var(--color-brand)_8%,var(--color-surface))] lg:text-brand' : 'bg-surface text-ink-soft ring-1 ring-line hover:text-brand lg:ring-0 lg:hover:bg-tile'}`}>
                  {p.title}<Icon name="chevron-right" className="hidden h-3.5 w-3.5 shrink-0 lg:block" />
                </Link>
              ))}
            </nav>
          </aside>

          <Card as="article" key={slug} className="min-w-0 animate-fade-up p-5 md:p-8" style={{ animationDuration: '.3s' }}>
            {loading || !data ? (
              <div aria-hidden="true"><div className="skeleton h-7 w-2/3 rounded-full" />{[0, 1, 2, 3, 4, 5].map((i) => <div key={i} className="skeleton mt-4 h-3.5 rounded-full" style={{ width: `${95 - i * 7}%` }} />)}</div>
            ) : (
              <>
                <h1 className="text-2xl font-bold text-ink md:text-[1.75rem]">{data.title}</h1>
                {data.effective_from && <p className="mt-1.5 text-sm text-muted">{t('Effective from {0}', { 0: formatDate(data.effective_from) })}{Number(data.version) > 1 && ` · ${t('Version {0}', { 0: data.version })}`}</p>}
                {/* Body is trusted HTML authored in the store admin */}
                <div className="prose-si mt-4 max-w-3xl" dangerouslySetInnerHTML={{ __html: data.body || '' }} />
                {data.updated_at && <p className="mt-8 border-t border-line pt-4 text-xs text-muted">{tx('Last updated {0}', { 0: formatDate(data.updated_at) })}</p>}
                <div className="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-tile p-5">
                  <div><p className="text-base font-bold text-ink">{t('Still have a question?')}</p><p className="text-sm text-muted">{t('Our team is happy to help with orders, sizing and returns.')}</p></div>
                  <PillButton to="/contact" variant="outline">{t('Contact us')}</PillButton>
                </div>
              </>
            )}
          </Card>
        </div>
      </div>
    </div>
  )
}
