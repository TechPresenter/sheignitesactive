import { Link } from 'react-router'
import Icon from '../components/Icon'
import { Img, Reveal, Stars } from '../components/ui'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'
import { Go, media, rows, v } from '../builder/lib'
import { Title } from './shared'

/* -------------------------------------------------------------- 10. Fabric */
const FABRIC_TONES = ['#8ea9c4', '#7dbfa6', '#8b9fc4', '#9a92cf', '#9fb3bf', '#a9b59a']

export function Fabric({ c }) {
  const items = rows(c, 'items')
  const year = new Date().getFullYear()
  return (
    <section id="fabric" className="scroll-mt-28 bg-soft" aria-label={t('Fabric and materials')}>
      <div className={`${c.image ? 'bg-cover bg-center' : 'knit'} flex h-36 items-center px-6 md:h-64 md:px-44`} style={{ boxShadow: 'inset 0 0 0 100vmax rgba(24,38,67,.34)', backgroundImage: c.image ? `url("${media(c.image, 2000)}")` : undefined }}>
        <div>
          <h2 className="font-sans text-2xl font-medium tracking-wide !text-white [text-shadow:0_1px_10px_rgba(0,0,0,.55)] md:text-[2rem]">{c.year !== false ? year + ' ' : ''}{v(c, 'head')}</h2>
          <span className="mt-3 block h-0.5 w-14 bg-white" aria-hidden="true" />
        </div>
      </div>
      <div className="px-4 py-6 md:py-8">
        <Reveal className="mx-auto grid max-w-[46rem] grid-cols-2 gap-2.5 bx-card bg-surface p-2.5">
          <div className="flex min-h-[6.5rem] items-center px-2 md:min-h-[7.5rem]">
            <p className="font-accent text-2xl font-black leading-none text-ink md:text-[1.9rem]">{v(c, 'brand')}</p>
          </div>
          {items.map((it, i) => (
            <div key={i} className={`bx-keep ${it.image ? 'bg-cover bg-center' : 'weave'} group relative min-h-[6.5rem] overflow-hidden p-3 text-white md:min-h-[7.5rem] ${items.length % 2 === 0 && i === items.length - 1 ? 'col-span-2' : ''}`} style={{ backgroundColor: it.color || FABRIC_TONES[i % FABRIC_TONES.length], backgroundImage: it.image ? `url("${media(it.image, 800)}")` : undefined, boxShadow: 'inset 0 0 0 20rem rgba(16,22,36,.3)' }}>
              <p className="inline-block border-b border-white/80 pb-0.5 text-xs font-medium drop-shadow-sm md:text-sm">{v(it, 'name')}</p>
              {it.desc && <p className="mt-2 max-w-[15rem] text-[0.68rem] font-light leading-snug text-white/95 drop-shadow-sm md:text-xs">{v(it, 'desc')}</p>}
            </div>
          ))}
        </Reveal>
        {v(c, 'title') && <p className="mx-auto mt-5 max-w-md text-center text-sm font-light text-muted">{v(c, 'title')}</p>}
      </div>
    </section>
  )
}

/* ------------------------------------------------------------- 11. Journey */
const JOURNEY_ICONS = ['edit', 'leaf', 'ruler', 'shield', 'package', 'truck']

export function Journey({ c }) {
  const steps = rows(c, 'items')
  if (!steps.length) return null
  return (
    <section aria-label={t('How every piece is made')}>
      <div className="bx-bg bg-soft pb-8 pt-10 md:pt-14"><Title title={v(c, 'title')} sub={v(c, 'sub')} /></div>
      <div className="bx-bg relative isolate overflow-hidden bg-black px-5 py-12 text-white md:py-20">
        <div className="bx-bg pointer-events-none absolute inset-0 -z-10 opacity-60" style={{ background: 'radial-gradient(70% 45% at 50% 0%, #2c2c2c 0%, transparent 70%)' }} />
        <ol className="relative mx-auto max-w-3xl">
          <span className="absolute bottom-2 left-[1.35rem] top-2 w-px bg-white/25 md:left-1/2" aria-hidden="true" />
          {steps.map((s, i) => {
            const right = i % 2 === 1
            return (
              <Reveal as="li" key={i} delay={i * 60} className={`relative flex items-start gap-5 pb-10 last:pb-0 md:w-1/2 md:gap-6 ${right ? 'md:ml-auto md:pl-10' : 'md:flex-row-reverse md:pr-10 md:text-right'}`}>
                <span className="relative z-10 grid h-11 w-11 shrink-0 bx-keep place-items-center border border-white/60 bg-black text-white" style={{ boxShadow: 'inset 0 0 0 3px #000, inset 0 0 0 4px rgba(255,255,255,.25)' }}>
                  <Icon name={s.icon || JOURNEY_ICONS[i % JOURNEY_ICONS.length]} className="h-5 w-5" strokeWidth={1.3} />
                </span>
                <div className="min-w-0">
                  {s.label && <p className="bx-keep text-[0.68rem] font-medium uppercase tracking-[0.2em] text-brand">{v(s, 'label')}</p>}
                  <h3 className="mt-1 font-sans text-lg font-medium normal-case tracking-normal text-white md:text-xl">{t(s.title)}</h3>
                  {s.text && <p className="mt-1.5 text-sm font-light leading-relaxed text-white/65">{v(s, 'text')}</p>}
                </div>
                <span className={`absolute top-5 hidden h-px w-10 bg-white/25 md:block ${right ? 'left-0' : 'right-0'}`} aria-hidden="true" />
              </Reveal>
            )
          })}
        </ol>
      </div>
    </section>
  )
}

/* ----------------------------------------------------------------- 12. Why */
const WHY_ICONS = ['shield', 'stretch', 'drop', 'ruler', 'spark', 'bag']
const WHY_TONES = [
  'linear-gradient(165deg, #5b6672 0%, #2a3038 55%, #101317 100%)',
  'linear-gradient(165deg, #6b6f66 0%, #33362f 55%, #131410 100%)',
  'linear-gradient(165deg, #58606e 0%, #2b2f3a 55%, #10121a 100%)',
  'linear-gradient(165deg, #6a6360 0%, #36302e 55%, #151211 100%)',
  'linear-gradient(165deg, #57636a 0%, #283338 55%, #0f1517 100%)',
  'linear-gradient(165deg, #63616c 0%, #302e38 55%, #131219 100%)',
]

export function Why({ c }) {
  const stats = rows(c, 'stats')
  const cards = rows(c, 'items')
  return (
    <section aria-label={t('Why SHE IGNITES')}>
      <div className="bx-bg relative isolate overflow-hidden px-4 pb-7 pt-24 text-white md:pt-44" style={{ background: 'linear-gradient(180deg, #0a0a0a 0%, #1d0c0e 38%, #5a1015 78%, #781318 100%)' }}>
        <p className="pointer-events-none absolute inset-x-0 top-8 -z-10 select-none whitespace-nowrap text-center st-display text-[15vw] font-extrabold leading-none tracking-tighter text-white/[0.07] md:top-10 md:text-[9.5rem]" aria-hidden="true">{v(c, 'big')}</p>
        <ul className="mx-auto grid max-w-3xl grid-cols-2 gap-y-6 text-center md:grid-cols-4">
          {stats.map((s, i) => (
            <li key={i} className={`px-3 ${i % 2 ? 'border-l border-white/40' : ''} ${i > 0 ? 'md:border-l md:border-white/40' : 'md:border-l-0'}`}>
              <p className="st-display text-3xl font-bold leading-none text-white md:text-[2.6rem]">{s.value}</p>
              <p className="mt-2 text-sm font-light text-white/85">{v(s, 'label')}</p>
            </li>
          ))}
        </ul>
      </div>

      <div className="bx-bg inner bg-surface py-10 md:py-16">
        <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4">
          {cards.map((x, i) => (
            <Reveal as="li" key={i} delay={(i % 3) * 80} className="bx-card bx-keep group relative isolate flex aspect-[2/3] flex-col justify-end overflow-hidden p-4 text-white md:p-5" style={{ background: WHY_TONES[i % WHY_TONES.length] }}>
              {x.image ? <><Img src={media(x.image, 800)} alt="" loading="lazy" className="absolute inset-0 -z-20 h-full w-full object-cover" /><span className="absolute inset-0 -z-10 bg-gradient-to-t from-black/75 via-black/20 to-transparent" aria-hidden="true" /></> : <Icon name={x.icon || WHY_ICONS[i % WHY_ICONS.length]} className="absolute -right-6 -top-4 -z-10 h-44 w-44 text-white/10 transition-transform duration-700 group-hover:scale-110 md:h-56 md:w-56" strokeWidth={0.6} />}
              <p className="font-accent text-3xl italic leading-none md:text-4xl">{String(i + 1).padStart(2, '0')}</p>
              <h3 className="mt-2 font-sans text-lg font-normal normal-case tracking-normal text-white md:text-2xl">{v(x, 'title')}</h3>
              <p className="mt-0.5 text-[0.7rem] font-light text-white/75 md:text-xs">{v(x, 'text')}</p>
              {x.link && <Go to={x.link} aria-label={t('More about {0}', { 0: v(x, 'title') })} className="mt-4 grid h-11 w-11 place-items-center rounded-full border border-white/80 text-[0.52rem] font-medium tracking-[0.08em] transition-colors hover:bg-white hover:text-[#111] md:h-12 md:w-12">{t('MORE')}</Go>}
            </Reveal>
          ))}
        </ul>
      </div>
    </section>
  )
}

/* ------------------------------------------------------------- 13. Process */
const PROCESS_ICONS = ['search', 'ruler', 'lock', 'mail', 'package', 'truck', 'bag']

export function Process({ c }) {
  const steps = rows(c, 'items')
  return (
    <section aria-label={t('Service process')}>
      {(v(c, 'intro') || v(c, 'intro_text')) && <div className={`bx-bg ${c.image ? 'bg-cover bg-center' : 'photo-dark'} px-6 py-12 text-white md:px-44 md:py-20`} style={c.image ? { backgroundImage: `linear-gradient(rgb(0 0 0 / .55), rgb(0 0 0 / .55)), url("${media(c.image, 2000)}")` } : undefined}>
        <h2 className="font-sans text-3xl font-normal normal-case tracking-tight text-white md:text-[2.4rem]">{v(c, 'intro')}</h2>
        <p className="mt-6 max-w-lg text-base font-light leading-snug text-white/90 md:text-lg">{v(c, 'intro_text')}</p>
        <p className="mt-2 max-w-md text-xs font-light leading-relaxed text-white/60">{v(c, 'intro_small')}</p>
      </div>}

      <div className="bx-bg bg-surface px-4 pb-12 pt-10 text-center md:pb-16">
        <Title title={v(c, 'title')} sub={v(c, 'sub')} tone="red" />
        <div className="mx-auto mt-3 flex w-24 items-center gap-0 text-brand" aria-hidden="true">
          <span className="h-px flex-1 bg-current" /><span className="h-3 w-3 rotate-45 border border-current" /><span className="h-px flex-1 bg-current" />
        </div>
        <ol className="mx-auto mt-9 flex max-w-[46rem] flex-wrap justify-center gap-y-8">
          {steps.map((s, i) => (
            <Reveal as="li" key={i} delay={i * 50} className="flex w-1/4 flex-col items-center px-1 md:w-[14.28%]">
              <span className="relative text-ink">
                <Icon name={s.icon || PROCESS_ICONS[i % PROCESS_ICONS.length]} className="h-10 w-10 md:h-11 md:w-11" strokeWidth={1} />
                <span className="absolute -bottom-0.5 -right-1 grid h-4 w-4 place-items-center rounded-full bg-brand text-white"><Icon name="check" className="h-2.5 w-2.5" strokeWidth={3} /></span>
              </span>
              <span className="mt-3 text-[0.8rem] leading-tight text-ink md:text-sm">{v(s, 'title')}</span>
              <span className="mt-0.5 text-[0.62rem] font-light pb-2.5 leading-tight text-ink-soft md:text-[0.7rem]">{v(s, 'desc')}</span>
              <span className="mt-auto grid h-5 w-5 place-items-center rounded-full border border-brand text-[0.66rem] text-brand">{i + 1}</span>
            </Reveal>
          ))}
        </ol>
        {v(c, 'cta') && <div className="mt-9"><Go to={c.link || '/contact'} className="group inline-flex h-10 items-center gap-5 border border-brand px-8 text-sm text-brand transition-colors hover:bg-brand hover:text-white">{v(c, 'cta')}<Icon name="arrow-right" className="nudge h-4 w-4" /></Go></div>}
      </div>
    </section>
  )
}

/* -------------------------------------------------------- 14. Testimonials */
export function Testimonials({ c, items }) {
  if (!items || !items.length) return null
  return (
    <section className="bg-soft px-4 py-12 md:py-16" aria-label={t('Customer reviews')}>
      <Title title={v(c, 'title')} sub={v(c, 'sub')} />
      <ul className="no-scrollbar mx-auto mt-8 flex max-w-[62rem] snap-x gap-3 overflow-x-auto pb-2 md:grid md:grid-cols-3 md:gap-4 md:overflow-visible">
        {items.slice(0, c.limit || 6).map((r, i) => (
          <Reveal as="li" key={i} delay={(i % 3) * 70} className="flex w-[82%] shrink-0 snap-start flex-col rounded-lg bx-card bg-surface p-5 md:w-auto md:p-6">
            <Stars value={r.rating || 5} />
            {r.title && <p className="mt-3 text-base font-medium text-ink">{r.title}</p>}
            <p className="mt-1.5 flex-1 text-sm font-light leading-relaxed text-ink-soft">{r.body}</p>
            <div className="mt-5 flex items-center justify-between gap-3 border-t border-line pt-3 text-sm">
              <span className="font-medium text-ink">{r.name}</span>
              {r.product_slug && <Link to={`/product/${r.product_slug}`} className="min-w-0 truncate text-xs font-light text-brand underline underline-offset-2">{r.product_name}</Link>}
            </div>
          </Reveal>
        ))}
      </ul>
    </section>
  )
}

/* --------------------------------------------------------------- 15. Reach */
function DotGlobe() {
  // Dots on a sphere: rows of latitude, denser toward the middle, clipped to the upper cap
  const dots = []
  const R = 400
  for (let lat = 4; lat < 60; lat += 2.6) {
    const y = R - R * Math.sin((lat * Math.PI) / 180) * 1.02
    const rowR = R * Math.cos((lat * Math.PI) / 180)
    const count = Math.max(8, Math.round(rowR / 5.2))
    for (let k = 0; k <= count; k++) {
      const lon = -90 + (180 * k) / count
      const x = 400 + rowR * Math.sin((lon * Math.PI) / 180)
      // carve soft "land" shapes with a cheap trig mask so it reads as a globe, not a grid
      const land = Math.sin(lon * 0.055 + lat * 0.09) + Math.cos(lon * 0.031 - lat * 0.12) * 0.9
      if (land > -0.15) dots.push([x, y, 1.5 + (1 - Math.abs(lon) / 90) * 0.7])
    }
  }
  return (
    <svg viewBox="0 0 800 250" className="mx-auto block w-full max-w-3xl" aria-hidden="true">
      <defs>
        <linearGradient id="globe-fade" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor="#fff" stopOpacity="1" /><stop offset="1" stopColor="#fff" stopOpacity=".25" /></linearGradient>
        <mask id="globe-mask"><rect width="800" height="250" fill="url(#globe-fade)" /></mask>
      </defs>
      <g fill="var(--color-brand)" mask="url(#globe-mask)" transform="translate(0 4)">
        {dots.map(([x, y, r], i) => <circle key={i} cx={x.toFixed(1)} cy={(y - 68).toFixed(1)} r={r.toFixed(1)} />)}
      </g>
    </svg>
  )
}

export function Reach({ c }) {
  const { codEnabled } = useStore()
  const stats = c.show_stats ? rows(c, 'stats') : []
  const rows = [
    ['UPI', 'VISA', 'Mastercard', 'RuPay', t('Net Banking')],
    [codEnabled ? t('Cash on delivery') : null, t('GST invoice'), t('Easy exchange'), t('Live tracking')].filter(Boolean),
  ]
  const markStyle = ['st-display font-extrabold tracking-tight', 'st-display font-extrabold italic tracking-tight', 'font-sans font-medium', 'st-display font-bold italic', 'font-sans font-light tracking-wide']
  return (
    <section className="bg-soft pt-12 md:pt-16" aria-label={v(c, 'title')}>
      <Title title={v(c, 'title')} sub={v(c, 'text')} className="px-4" />
      {stats.length > 0 && (
        <ul className="mx-auto mt-8 grid max-w-[42rem] grid-cols-2 gap-y-6 px-4 text-center md:grid-cols-4">
          {stats.map((s, i) => (
            <li key={i}>
              <p className="st-display text-3xl font-bold leading-none text-brand md:text-[2.2rem]">{s.value}</p>
              <p className="mt-1.5 text-xs font-light text-ink-soft">{v(s, 'label')}</p>
            </li>
          ))}
        </ul>
      )}
      {c.globe !== false && <div className="mt-6 px-4"><DotGlobe /></div>}
      {c.marks !== false && <div className="bx-keep mt-8 px-5 py-8 text-white first:mt-0 md:px-28 md:py-11" style={{ background: 'linear-gradient(180deg, #182643 0%, #0c1427 100%)' }}>
        {rows.map((row, r) => (
          <ul key={r} className={`flex flex-wrap items-center justify-center gap-x-8 gap-y-4 md:justify-between ${r > 0 ? 'mt-7 border-t border-white/20 pt-7' : ''}`}>
            {row.map((m, i) => <li key={m} className={`text-xl text-white md:text-[1.7rem] ${markStyle[(i + r) % markStyle.length]}`}>{m}</li>)}
          </ul>
        ))}
        <p className="mt-7 text-center text-[0.68rem] font-light uppercase tracking-[0.22em] text-white/55">{v(c, 'foot')}</p>
      </div>}
    </section>
  )
}

/* --------------------------------------------------------------- 16. About */
export function About({ c, image }) {
  const full = v(c, 'text')
  const sentences = full.split(/(?<=[.!?।])\s+/).filter(Boolean)
  const cut = Math.max(1, Math.ceil(sentences.length / 2))
  const paras = /\n\s*\n/.test(full) ? full.split(/\n\s*\n/) : [sentences.slice(0, cut).join(' '), sentences.slice(cut).join(' ')].filter(Boolean)
  return (
    <section className="relative isolate overflow-hidden bg-[#2b2b2b] px-5 pb-28 pt-12 text-center text-white md:pb-36 md:pt-16" aria-label={t('About us')}>
      {image && <div className="absolute inset-y-0 right-0 -z-20 w-full overflow-hidden md:w-1/2"><Img src={image} alt="" loading="lazy" className="h-full w-full scale-[1.07] object-cover object-top !opacity-30 grayscale" /></div>}
      <div className="absolute inset-0 -z-10 bg-(--ab)/60 md:bg-transparent md:bg-gradient-to-r md:from-(--ab) md:from-50% md:via-(--ab)/75 md:via-70% md:to-(--ab)/30" style={{ '--ab': 'var(--bx-base, #2b2b2b)' }} />
      <Title title={v(c, 'title')} sub={v(c, 'sub')} tone="white" />
      <div className="mx-auto mt-8 max-w-2xl space-y-4">
        {paras.map((p, i) => <p key={i} className={i === 0 ? 'text-sm font-light leading-relaxed text-white md:text-base' : 'text-xs font-light leading-relaxed text-white/70 md:text-sm'}>{p}</p>)}
      </div>
      {v(c, 'cta') && <div className="mt-9"><Go to={c.link || '/contact'} className="group inline-flex h-10 items-center gap-5 border border-white/80 px-8 text-sm text-white transition-colors hover:bg-white hover:text-[#111]">{v(c, 'cta')}<Icon name="arrow-right" className="nudge h-4 w-4" /></Go></div>}
      {/* Red brush stroke along the bottom edge */}
      {c.brush !== false && <svg viewBox="0 0 1200 90" preserveAspectRatio="none" className="absolute inset-x-0 bottom-0 -z-10 h-14 w-full md:h-20" aria-hidden="true">
        <path fill="var(--color-brand)" d="M0 62c40-9 70 4 118-6 52-11 96-22 158-18 70 5 96 16 170 8 62-7 104-24 176-22 78 2 110 22 190 20 66-2 98-18 164-20 58-2 96 10 148 6 30-2 52-8 76-6v66H0Z" />
        <path fill="var(--color-brand)" fillOpacity=".55" d="M60 48c50-12 120-20 190-14 40 3 70 12 120 8M640 30c70-10 150-6 220 4 50 7 110 6 170-4" stroke="var(--color-brand)" strokeWidth="5" strokeLinecap="round" />
      </svg>}
    </section>
  )
}
