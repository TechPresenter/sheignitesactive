import { Link } from 'react-router'
import Icon from '../components/Icon'
import SizeChart, { useSizeGuide } from '../components/SizeChart'
import { PageHeader, PillButton, Reveal } from '../components/ui'
import { useTitle } from '../lib/hooks'
import PageBlocks from '../builder/PageBlocks'
import { v } from '../builder/lib'
import { t } from '../i18n'

/** Simple line figure with the three tape positions marked. */
function Figure() {
  const line = { fill: 'none', stroke: 'currentColor', strokeWidth: 1.6, strokeLinecap: 'round', strokeLinejoin: 'round' }
  const tape = { fill: 'none', stroke: 'var(--color-brand)', strokeWidth: 2, strokeDasharray: '5 4', strokeLinecap: 'round' }
  const dot = { fill: 'var(--color-brand)' }
  const num = { fill: '#fff', fontSize: 11, fontWeight: 700, textAnchor: 'middle', dominantBaseline: 'central' }
  return (
    <svg viewBox="0 0 240 360" role="img" aria-label={t('Where to measure: bust, waist and hips')} className="mx-auto h-auto w-full max-w-[15rem] text-ink-soft">
      <circle cx="120" cy="38" r="20" {...line} />
      <path d="M110 57v10c-20 4-34 12-38 26l-14 62M130 57v10c20 4 34 12 38 26l14 62" {...line} />
      <path d="M84 98c2 26 6 44 10 60-6 18-12 34-12 52l8 132M156 98c-2 26-6 44-10 60 6 18 12 34 12 52l-8 132M120 232v110" {...line} />
      <path d="M78 122c26 10 58 10 84 0" {...tape} /><path d="M94 160c16 6 36 6 52 0" {...tape} /><path d="M82 206c24 9 52 9 76 0" {...tape} />
      {[[190, 122, 1], [190, 160, 2], [190, 206, 3]].map(([x, y, n]) => <g key={n}><line x1={n === 2 ? 148 : 164} y1={y} x2={x - 11} y2={y} stroke="var(--color-brand)" strokeWidth="1" /><circle cx={x} cy={y} r="10" {...dot} /><text x={x} y={y} {...num}>{n}</text></g>)}
    </svg>
  )
}

const FIT_TIPS = [
  ['Between two sizes?', 'Size up for a relaxed, everyday fit. Size down if you like firm compression for high-impact training.'],
  ['Measure over light clothing', 'Use a soft tape, keep it level and snug but not tight, and breathe normally.'],
  ['Check the product page', 'Each product lists its fit and the size the model is wearing, so you can compare.'],
  ['Still unsure?', 'Exchanges for a different size are easy within the return window.'],
]

export default function SizeGuide() {
  useTitle(t('Size guide'))
  const guide = useSizeGuide()
  // the admin can supply its own tips; otherwise the built-in ones show
  const tips = guide.tips.length ? guide.tips.map((text) => ['', text]) : FIT_TIPS
  return (
    <PageBlocks page="size" native={{
      size_head: (c) => <PageHeader crumbs={[{ to: '/', label: t('Home') }, { label: t('Size guide') }]} title={v(c, 'title')} text={v(c, 'text')} />,
      size_main: (c) => <div className="container-x grid pb-6 pt-6 grid-cols-1 gap-6 lg:grid-cols-[20rem_1fr] lg:gap-8">
        <Reveal className="bx-card rounded-2xl bg-surface p-5 ring-1 ring-line md:p-6">
          <h2 className="text-lg font-bold">{v(c, 'measure')}</h2>
          <div className="mt-4 rounded-xl bg-tile py-5"><Figure /></div>
          <ol className="mt-5 space-y-3.5">
            {guide.how_to.map(({ title, text }, i) => (
              <li key={title} className="flex gap-3">
                <span className="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand text-xs font-bold text-white">{i + 1}</span>
                <p className="text-sm leading-relaxed text-ink-soft"><strong className="block font-semibold text-ink">{t(title)}</strong>{t(text)}</p>
              </li>
            ))}
          </ol>
        </Reveal>

        <div className="min-w-0 space-y-6">
          <Reveal className="bx-card rounded-2xl bg-surface p-5 ring-1 ring-line md:p-6">
            <h2 className="text-lg font-bold">{v(c, 'chart')}</h2>
            <p className="mb-4 mt-1 text-sm text-muted">{t('Body measurements for sizes XS to XL. Switch between inches and centimetres.')}</p>
            <SizeChart intro={false} />
          </Reveal>

          <Reveal className="bx-card rounded-2xl bg-surface p-5 ring-1 ring-line md:p-6">
            <h2 className="text-lg font-bold">{v(c, 'tips')}</h2>
            <ul className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
              {tips.map(([title, text]) => (
                <li key={title + text} className="flex gap-3 rounded-xl bg-tile p-4">
                  <Icon name="check" className="mt-0.5 h-4 w-4 shrink-0 text-ok" strokeWidth={2.4} />
                  <p className="text-sm leading-relaxed text-ink-soft">{title && <strong className="block font-semibold text-ink">{t(title)}</strong>}{t(text)}</p>
                </li>
              ))}
            </ul>
          </Reveal>

          {c.article !== false && <Reveal>
            <div className="flex flex-col items-start justify-between gap-4 rounded-2xl bg-brand-tint p-5 md:flex-row md:items-center md:p-6">
              <div>
                <p className="text-base font-bold text-ink">{t('Want a step-by-step walkthrough?')}</p>
                <p className="mt-0.5 text-sm text-ink-soft">{t('Read our fit article on finding your size in leggings and sports bras.')}</p>
              </div>
              <div className="flex flex-wrap gap-3">
                <Link to="/blog/find-your-activewear-size" className="group inline-flex h-11 items-center gap-1.5 rounded-full border border-brand bg-surface px-5 text-sm font-bold text-brand transition-colors hover:bg-brand hover:text-white">{t('Read the fit article')} <span className="nudge">→</span></Link>
                <PillButton to="/shop">{t('Shop all products')}</PillButton>
              </div>
            </div>
          </Reveal>}
        </div>
      </div>,
    }} />
  )
}
