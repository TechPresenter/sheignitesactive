import Icon from '../components/Icon'
import { LogoMark } from '../components/Logo'
import { Img, PageHeader, PillButton, Reveal, SectionHeading } from '../components/ui'
import { money } from '../lib/format'
import { useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

const VALUES = [
  ['stretch', 'Fit first', 'Every style is tried across sizes and adjusted before it reaches you.'],
  ['shield', 'Squat-proof, always', 'Dense performance knits chosen to stay opaque through every stretch.'],
  ['leaf', 'Made to last', 'Fabrics picked to keep their shape, colour and softness wash after wash.'],
  ['heart', 'For every woman', 'Designed to feel strong and comfortable, whatever your pace.'],
]
const STEP_ICONS = ['edit', 'leaf', 'ruler', 'shield', 'package', 'truck']
const PASTELS = ['#fde2e4', '#fff1d6', '#dff1ff', '#e4f5e6', '#efe4ff', '#ffe6d5']

export default function About() {
  useTitle(t('Our story'))
  const { settings, get, home } = useStore()
  const content = (home.data && home.data.content) || {}
  const about = content.about || {}
  const stats = (content.brand && content.brand.stats && content.brand.stats.length ? content.brand.stats : home.data && home.data.stats) || []
  const why = Array.isArray(content.why) ? content.why : []
  const journey = Array.isArray(content.journey) ? content.journey : []
  const hero = home.data && home.data.banners && (home.data.banners.hero || []).find((b) => b.image && !/\.svg(\?|$)/i.test(b.image))
  const text = about.text || t('SHE IGNITES ACTIVE & CO is an activewear label for women who move on their own terms. We design soft, squat-proof, sweat-wicking pieces that go from studio to street.')

  return (
    <>
      <PageHeader title={t('Our story')} crumbs={[{ label: t('Home'), to: '/' }, { label: t('Our story') }]} />

      <section className="container-x pb-10 pt-4">
        <div className="grid grid-cols-1 items-center gap-6 overflow-hidden rounded-3xl md:grid-cols-2 md:gap-0" style={{ background: 'linear-gradient(110deg,#fde9ec 0%,#fff3ea 55%,#e9f1fb 100%)' }}>
          <Reveal className="p-6 md:p-10">
            <p className="text-xs font-bold uppercase tracking-[0.18em] text-brand">{get('store_tagline') || t('Move. Ignite. Become.')}</p>
            <h2 className="mt-2 text-2xl font-bold leading-tight md:text-[2rem]">{about.title || t('Activewear with a spark')}</h2>
            <p className="mt-4 text-[0.95rem] leading-relaxed text-ink-soft">{text}</p>
            <p className="mt-3 text-sm leading-relaxed text-muted">{t('Activewear should not ride up, go sheer or lose its shape after a few washes. So we obsess over fabric, fit and finish until every piece earns its place in your gym bag.')}</p>
            <div className="mt-6 flex flex-wrap gap-3"><PillButton to="/shop">{t('Shop the collection')}</PillButton><PillButton to="/contact" variant="light">{t('Talk to us')}</PillButton></div>
          </Reveal>
          <div className="relative min-h-[18rem] self-stretch md:min-h-[26rem]">
            {hero ? <Img src={hero.image} alt={t('SHE IGNITES activewear')} loading="lazy" className="absolute inset-0 h-full w-full object-cover object-top" /> : <span className="absolute inset-0 grid place-items-center"><LogoMark className="h-36 w-36" /></span>}
            <span className="absolute bottom-4 left-4 flex items-center gap-2 rounded-full bg-surface/90 py-1.5 pl-1.5 pr-3.5 text-xs font-semibold text-ink shadow-soft"><LogoMark className="h-7 w-7" />{t('Designed in New Delhi')}</span>
          </div>
        </div>
      </section>

      {stats.length > 0 && (
        <section className="bg-soft py-8">
          <Reveal stagger as="ul" className="container-x grid grid-cols-2 gap-3 md:grid-cols-4">
            {stats.slice(0, 4).map((s, i) => (
              <li key={i} className="rounded-2xl bg-surface p-5 text-center"><p className="whitespace-nowrap text-2xl font-extrabold text-brand md:text-3xl">{s.value}</p><p className="mt-1 text-sm text-ink-soft">{s.label}</p></li>
            ))}
          </Reveal>
        </section>
      )}

      <section className="container-x py-10">
        <SectionHeading title={t('What we stand for')} />
        <Reveal stagger as="ul" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {VALUES.map(([icon, title, d], i) => (
            <li key={title} className="lift rounded-2xl p-5" style={{ background: PASTELS[i % PASTELS.length] }}>
              <span className="grid h-11 w-11 place-items-center rounded-full bg-surface text-brand"><Icon name={icon} /></span>
              <h3 className="mt-4 text-base font-bold">{t(title)}</h3>
              <p className="mt-1.5 text-sm leading-relaxed text-ink-soft">{t(d)}</p>
            </li>
          ))}
        </Reveal>
      </section>

      {journey.length > 0 && (
        <section className="bg-soft py-10">
          <div className="container-x">
            <SectionHeading title={t('How every piece is made')} />
            <Reveal stagger as="ol" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
              {journey.slice(0, 5).map((s, i) => (
                <li key={i} className="rounded-2xl bg-surface p-5">
                  <div className="flex items-center justify-between"><span className="grid h-10 w-10 place-items-center rounded-full bg-tile text-brand"><Icon name={STEP_ICONS[i % STEP_ICONS.length]} /></span><span className="text-2xl font-extrabold text-line">{String(i + 1).padStart(2, '0')}</span></div>
                  <h3 className="mt-3 text-sm font-bold">{s.title}</h3>
                  <p className="mt-1 text-xs leading-relaxed text-muted">{s.text}</p>
                </li>
              ))}
            </Reveal>
          </div>
        </section>
      )}

      {why.length > 0 && (
        <section className="container-x py-10">
          <SectionHeading title={t('The details that matter')} />
          <Reveal stagger as="ul" className="grid grid-cols-2 gap-3 md:grid-cols-3">
            {why.slice(0, 6).map((w) => (
              <li key={w.title} className="flex items-start gap-3 rounded-2xl border border-line bg-surface p-4">
                <span className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-ok-tint text-ok"><Icon name="check" className="h-4 w-4" strokeWidth={2.6} /></span>
                <span className="min-w-0"><span className="block text-sm font-semibold text-ink">{w.title}</span><span className="block text-xs text-muted">{w.text}</span></span>
              </li>
            ))}
          </Reveal>
        </section>
      )}

      <section className="container-x pb-12">
        <Reveal stagger className="grid grid-cols-1 gap-3 md:grid-cols-3">
          {[
            ['truck', t('Shipping across India'), t('Dispatched in {0} business days.{1}', { 0: get('processing_days') || '1–2', 1: Number(settings.free_shipping_min) > 0 ? (' ' + t('Free on prepaid orders above {0}.', { 0: money(settings.free_shipping_min) })) : '' })],
            ['refresh', t('{0}-day easy exchange', { 0: get('return_window_days') || '7' }), t('Not the right fit? Request an exchange or return from your order page.')],
            ['lock', t('Secure payments'), t('UPI, cards and net banking through trusted Indian payment gateways.')],
          ].map(([icon, t, d]) => (
            <div key={t} className="flex gap-3.5 rounded-2xl bg-tile p-5"><span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand text-white"><Icon name={icon} className="h-[1.1rem] w-[1.1rem]" /></span><div><p className="text-sm font-semibold text-ink">{t}</p><p className="mt-1 text-xs leading-relaxed text-ink-soft">{d}</p></div></div>
          ))}
        </Reveal>
        {(get('legal_name') || get('gstin')) && <p className="mt-6 text-center text-xs text-muted">{tx('{0} is a brand of {1}{2}{3}', { 0: settings.store_name, 1: get('legal_name'), 2: get('gstin') ? (' ' + t('· GSTIN {0}', { 0: get('gstin') })) : '', 3: get('store_address') ? ` · ${get('store_address')}` : '' })}</p>}
      </section>
    </>
  )
}
