import { Link } from 'react-router'
import { useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import HomeBlocks from '../builder/HomeBlocks'
import { EDIT } from '../builder/store'
import { t } from '../i18n'

function Skeleton() {
  return (
    <div role="status" aria-label={t('Loading the store')}>
      <div className="skeleton h-24" />
      <div className="skeleton mt-px h-[33rem]" />
      <div className="inner mt-10 grid grid-cols-2 gap-1 md:grid-cols-4">{[0, 1, 2, 3].map((i) => <div key={i} className={`skeleton aspect-[4/5.6] ${i > 1 ? 'hidden md:block' : ''}`} />)}</div>
    </div>
  )
}

/** Home page: the sections, their order and their look are set in the visual designer. */
export default function StudioHome() {
  useTitle(t('SHE IGNITES ACTIVE & CO — Activewear for women'))
  const { data, loading, error } = useStore().home
  if (loading) return <Skeleton />
  if ((error || !data) && !EDIT) {
    return (
      <div className="container-x py-24 text-center">
        <h1 className="st-display text-3xl">{t('We could not load the store')}</h1>
        <p className="mt-3 text-muted">{error ? error.message : t('Please refresh the page.')}</p>
        <Link to="/shop" className="mt-8 inline-flex h-11 items-center rounded bg-brand px-8 font-semibold text-white">{t('Browse the shop')}</Link>
      </div>
    )
  }
  return <HomeBlocks />
}
