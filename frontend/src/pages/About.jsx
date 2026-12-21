import Icon from '../components/Icon'
import { LogoMark } from '../components/Logo'
import { Img, PageHeader, Reveal, SectionHeading } from '../components/ui'
import PageBlocks from '../builder/PageBlocks'
import { Buttons, Paras, media, rows, v } from '../builder/lib'
import { useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

const STEP_ICONS = ['edit', 'leaf', 'ruler', 'shield', 'package', 'truck']
const PASTELS = ['#fde2e4', '#fff1d6', '#dff1ff', '#e4f5e6', '#efe4ff', '#ffe6d5']

function Intro({ c, photo }) {
  const src = c.image ? media(c.image, 1200) : photo
  return (
    <section className="container-x pb-10 pt-4">
      <div className="bx-card grid grid-cols-1 items-center gap-6 overflow-hidden rounded-3xl md:grid-cols-2 md:gap-0" style={{ background: 'linear-gradient(110deg,#fde9ec 0%,#fff3ea 55%,#e9f1fb 100%)' }}>
        <Reveal className="p-6 md:p-10">
          <p className="text-xs font-bold uppercase tracking-[0.18em] text-brand">{v(c, 'eyebrow')}</p>
          <h2 className="mt-2 text-2xl font-bold leading-tight md:text-[2rem]">{v(c, 'title')}</h2>
          <div className="mt-4 text-[0.95rem] leading-relaxed text-ink-soft"><Paras text={v(c, 'text')} /></div>
          <div className="mt-3 text-sm leading-relaxed text-muted"><Paras text={v(c, 'text2')} /></div>
          <Buttons list={c.buttons} className="bx-row mt-6" />
        </Reveal>
        <div className="relative min-h-[18rem] self-stretch md:min-h-[26rem]">
          {src ? <Img src={src} alt={t('SHE IGNITES activewear')} loading="lazy" className="absolute inset-0 h-full w-full object-cover object-top" /> : <span className="absolute inset-0 grid place-items-center"><LogoMark className="h-36 w-36" /></span>}
          <span className="bx-keep absolute bottom-4 left-4 flex items-center gap-2 rounded-full bg-surface/90 py-1.5 pl-1.5 pr-3.5 text-xs font-semibold text-ink shadow-soft"><LogoMark className="h-7 w-7" />{t('Designed in New Delhi')}</span>
        </div>
      </div>
    </section>
  )
}

const Stats = ({ c }) => (
  <section className="bg-soft py-8">
    <Reveal stagger as="ul" className="container-x grid grid-cols-2 gap-3 md:grid-cols-4">
      {rows(c, 'items').map((s, i) => <li key={i} className="bx-card rounded-2xl bg-surface p-5 text-center"><p className="bx-h whitespace-nowrap text-2xl font-extrabold text-brand md:text-3xl">{s.value}</p><p className="mt-1 text-sm text-ink-soft">{v(s, 'label')}</p></li>)}
    </Reveal>
  </section>
)

const Values = ({ c }) => (
  <section className="container-x py-10">
    {v(c, 'title') && <SectionHeading title={v(c, 'title')} />}
    <Reveal stagger as="ul" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
      {rows(c, 'items').map((x, i) => (
        <li key={i} className="lift bx-card rounded-2xl p-5" style={{ background: x.color || PASTELS[i % PASTELS.length] }}>
          <span className="grid h-11 w-11 place-items-center rounded-full bg-surface text-brand"><Icon name={x.icon || 'heart'} /></span>
          <h3 className="mt-4 text-base font-bold">{v(x, 'title')}</h3>
          <p className="mt-1.5 text-sm leading-relaxed text-ink-soft">{v(x, 'text')}</p>
        </li>
      ))}
    </Reveal>
  </section>
)

const Steps = ({ c }) => (
  <section className="bg-soft py-10">
    <div className="container-x">
      {v(c, 'title') && <SectionHeading title={v(c, 'title')} />}
      <Reveal stagger as="ol" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
        {rows(c, 'items').map((s, i) => (
          <li key={i} className="bx-card rounded-2xl bg-surface p-5">
            <div className="flex items-center justify-between"><span className="grid h-10 w-10 place-items-center rounded-full bg-tile text-brand"><Icon name={s.icon || STEP_ICONS[i % STEP_ICONS.length]} /></span><span className="text-2xl font-extrabold text-line">{String(i + 1).padStart(2, '0')}</span></div>
            <h3 className="mt-3 text-sm font-bold">{v(s, 'title')}</h3>
            <p className="mt-1 text-xs leading-relaxed text-muted">{v(s, 'text')}</p>
          </li>
        ))}
      </Reveal>
    </div>
  </section>
)

const Details = ({ c }) => (
  <section className="container-x py-10">
    {v(c, 'title') && <SectionHeading title={v(c, 'title')} />}
    <Reveal stagger as="ul" className="grid grid-cols-2 gap-3 md:grid-cols-3">
      {rows(c, 'items').map((w, i) => (
        <li key={i} className="bx-card flex items-start gap-3 rounded-2xl border border-line bg-surface p-4">
          <span className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-ok-tint text-ok"><Icon name="check" className="h-4 w-4" strokeWidth={2.6} /></span>
          <span className="min-w-0"><span className="block text-sm font-semibold text-ink">{v(w, 'title')}</span><span className="block text-xs text-muted">{v(w, 'text')}</span></span>
        </li>
      ))}
    </Reveal>
  </section>
)

function Promises({ c }) {
  const { settings, get } = useStore()
  return (
    <section className="container-x pb-12">
      <Reveal stagger className="grid grid-cols-1 gap-3 md:grid-cols-3">
        {rows(c, 'items').map((x, i) => (
          <div key={i} className="bx-card flex gap-3.5 rounded-2xl bg-tile p-5"><span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand text-white"><Icon name={x.icon || 'check'} className="h-[1.1rem] w-[1.1rem]" /></span><div><p className="text-sm font-semibold text-ink">{v(x, 'title')}</p><p className="mt-1 text-xs leading-relaxed text-ink-soft">{v(x, 'text')}</p></div></div>
        ))}
      </Reveal>
      {c.legal !== false && (get('legal_name') || get('gstin')) && <p className="mt-6 text-center text-xs text-muted">{tx('{0} is a brand of {1}{2}{3}', { 0: settings.store_name, 1: get('legal_name'), 2: get('gstin') ? (' ' + t('· GSTIN {0}', { 0: get('gstin') })) : '', 3: get('store_address') ? ` · ${get('store_address')}` : '' })}</p>}
    </section>
  )
}

export default function About() {
  useTitle(t('Our story'))
  const { home } = useStore()
  const hero = home.data && home.data.banners && (home.data.banners.hero || []).find((b) => b.image && !/\.svg(\?|$)/i.test(b.image))
  return (
    <PageBlocks page="about" native={{
      about_head: (c) => <PageHeader title={v(c, 'title')} text={v(c, 'text') || undefined} crumbs={[{ label: t('Home'), to: '/' }, { label: t('Our story') }]} />,
      about_intro: (c) => <Intro c={c} photo={hero && hero.image} />,
      about_stats: (c) => <Stats c={c} />,
      about_values: (c) => <Values c={c} />,
      about_journey: (c) => <Steps c={c} />,
      about_why: (c) => <Details c={c} />,
      about_promises: (c) => <Promises c={c} />,
    }} />
  )
}
