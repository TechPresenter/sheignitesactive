import { useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import { Breadcrumbs, EmptyState, PageLoader, PillButton } from '../components/ui'
import { ReelCard, ReelsHeader, ReelViewer, reelDesign, usableReels, useReelPlayback } from '../nykaa/Reels'
import { api } from '../lib/api'
import { useAsync, useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'

export default function Reels() {
  useTitle(t('Shop by Reels'))
  const { home } = useStore()
  const [params, setParams] = useSearchParams()
  const { data, loading } = useAsync(() => api.get('/reels').catch(() => null), [])
  // fall back to what the home feed sent if the reels endpoint does not answer
  const source = data || (home.data && home.data.reels) || null
  const items = usableReels(source)
  const design = reelDesign(source && source.design)
  const root = useRef(null)
  const [playing, setPlaying] = useReelPlayback({ ...design, autoplay: design.autoplay === 'inview' ? 'hover' : design.autoplay }, root)
  const [open, setOpen] = useState(null) // { index, comments }

  // deep link: /reels?reel={id} opens that reel (this is also the share URL)
  const wanted = params.get('reel')
  useEffect(() => {
    if (!wanted || open || !items.length) return
    const index = items.findIndex((r) => String(r.id) === wanted)
    if (index >= 0) setOpen({ index, comments: false })
  }, [wanted, items.length]) // eslint-disable-line react-hooks/exhaustive-deps
  const setReelParam = (id) => { const p = new URLSearchParams(params); if (id) p.set('reel', String(id)); else p.delete('reel'); setParams(p, { replace: true, preventScrollReset: true }) }

  return (
    <div ref={root} className={`reels-band pb-10 ${design.autoDark ? 'auto-dark' : ''}`} style={design.vars}>
      <div className="container-x pt-4 md:pt-5">
        <Breadcrumbs items={[{ to: '/', label: t('Home') }, { label: t('Reels') }]} />
        <div className="mt-6"><ReelsHeader design={design} as="h1" /></div>
        {loading && !source ? <PageLoader /> : items.length === 0 ? (
          <EmptyState icon="reel" title={t('No reels yet')} text={t('New videos are on their way. Meanwhile, explore the collection.')}>
            <PillButton to="/shop">{t('Shop all products')}</PillButton>
          </EmptyState>
        ) : (
          <div className="mt-8 grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4 lg:grid-cols-4 xl:grid-cols-5">
            {items.map((r, i) => <ReelCard key={r.id} reel={r} design={design} className="!w-full" playing={playing === String(r.id) && !open} onPlay={() => setPlaying(String(r.id))} onStop={() => setPlaying((p) => (p === String(r.id) ? null : p))} onOpen={(comments) => { setPlaying(null); setOpen({ index: i, comments }) }} />)}
          </div>
        )}
      </div>
      {open && <ReelViewer items={items} design={design} start={open.index} comments={open.comments} onChange={(r) => setReelParam(r.id)} onClose={() => { setOpen(null); setReelParam('') }} />}
    </div>
  )
}
