import { useEffect, useState } from 'react'
import Icon from '../components/Icon'
import { LogoMark } from '../components/Logo'
import { Img } from '../components/ui'
import { splitTitle } from '../lib/format'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'
import { Go, media, rows, v } from '../builder/lib'

/* ---------------------------------------------------- 1. Red brand strip */
export function BrandStrip({ c }) {
  const { get } = useStore()
  const chips = rows(c, 'items').filter((x) => x.text)
  const tagline = v(c, 'tagline') || (get('store_tagline') || 'Move. Ignite. Become.').replace(/\./g, '').trim().split(/\s+/).join('  /  ')
  return (
    <section className="bg-brand text-white" aria-label={t('Brand promise')}>
      <div className="flex flex-col items-center justify-center gap-4 px-4 py-5 md:flex-row md:gap-10 md:py-6">
        <div className="flex items-center gap-4">
          <LogoMark className="h-12 w-12 md:h-14 md:w-14" />
          <div className="border-l border-white/60 pl-4">
            <p className="text-[0.95rem] font-medium leading-tight md:text-lg">{v(c, 'title')}</p>
            <p className="mt-1.5 whitespace-nowrap text-[0.6rem] font-light uppercase tracking-[0.42em] text-white/85 md:text-[0.68rem]">{tagline}</p>
          </div>
        </div>
        <ul className="grid w-full max-w-md grid-cols-2 gap-1.5 md:w-auto md:max-w-xl md:grid-cols-[auto_auto]">
          {chips.map((x, i) => <li key={i} className="grid min-h-6 place-items-center border border-white/90 px-2.5 py-0.5 text-center text-[0.62rem] leading-tight italic tracking-wide md:text-xs lg:whitespace-nowrap">{v(x, 'text')}</li>)}
        </ul>
      </div>
    </section>
  )
}

/* ------------------------------------------------------------- 2. Hero */
export function Hero({ c }) {
  const slides = rows(c, 'slides').filter((s) => s.title || s.image)
  const left = c.side === 'left'
  const full = c.side === 'full'
  const [i, setI] = useState(0)
  const [paused, setPaused] = useState(false)
  const n = slides.length
  useEffect(() => {
    if (n < 2 || paused) return undefined
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    const timer = setInterval(() => setI((x) => (x + 1) % n), (c.seconds || 6) * 1000)
    return () => clearInterval(timer)
  }, [n, paused, c.seconds])
  const at = n ? i % n : 0
  if (!n) return null
  const go = (d) => setI((x) => ((x % n) + d + n) % n)
  const arrow = 'absolute top-1/2 z-10 hidden h-12 w-9 -translate-y-1/2 place-items-center bg-white/15 text-white transition-colors hover:bg-brand md:grid'

  return (
    <section className="relative isolate overflow-hidden bg-[#0d0d0d] text-white" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)} aria-roledescription="carousel" aria-label={t('Featured')}>
      {slides.map((s, idx) => {
        const active = idx === at
        const [head, tail] = splitTitle(v(s, 'title'), 1)
        const Heading = idx === 0 ? 'h1' : 'h2'
        const tint = s.bg_color || '#182643'
        return (
          <div key={idx} className={`transition-opacity duration-700 ${active ? 'relative opacity-100' : 'pointer-events-none absolute inset-0 opacity-0'}`} aria-hidden={!active}>
            <div className="bx-bg absolute inset-0 -z-20" style={{ background: `linear-gradient(100deg, #0d0d0d 0%, color-mix(in srgb, ${tint} 45%, #0d0d0d) 55%, color-mix(in srgb, ${tint} 70%, #000) 100%)` }} />
            {s.image && <div className={`absolute inset-y-0 -z-10 w-full overflow-hidden ${full ? 'inset-x-0' : left ? 'left-0 md:w-[56%]' : 'right-0 md:w-[56%]'}`}><img src={media(s.image, 1600)} alt="" loading={idx === 0 ? 'eager' : 'lazy'} fetchPriority={idx === 0 ? 'high' : undefined} className="h-full w-full scale-[1.07] object-cover object-top" /></div>}
            <div className={`absolute inset-0 -z-10 bg-gradient-to-t from-(--hero) via-(--hero)/60 via-45% to-transparent md:from-(--hero) ${full ? 'md:bg-gradient-to-r md:from-0% md:via-(--hero)/50 md:via-45% md:to-85%' : `md:from-[44%] md:via-(--hero)/55 md:via-[56%] md:to-[76%] ${left ? 'md:bg-gradient-to-l' : 'md:bg-gradient-to-r'}`}`} style={{ '--hero': 'var(--bx-base, #0d0d0d)' }} />

            <div className={`flex max-w-2xl flex-col justify-end px-5 pb-12 pt-40 md:justify-center md:px-16 md:py-12 ${left ? 'md:ml-auto md:w-1/2 md:pl-4' : ''}`} style={{ minHeight: c.height || 528 }}>
              <Heading className="st-display text-[2.9rem] !leading-[0.95] text-white sm:text-6xl md:text-[4.6rem]">
                {head && <>{head} </>}
                <span className="st-accent relative inline-block">{tail}<span className="absolute -bottom-1 left-0 h-1.5 w-full bg-brand" aria-hidden="true" /></span>
              </Heading>
              {s.subtitle && <p className="mt-6 max-w-md text-base font-light leading-relaxed text-white/85 md:text-lg">{v(s, 'subtitle')}</p>}
              {s.eyebrow && <p className="mt-5 bx-keep self-start rounded-full bg-white px-4 py-1.5 text-xs font-semibold tracking-wide text-[#111] md:text-sm">{v(s, 'eyebrow')}</p>}
              <div className="mt-7"><Go to={s.link || '/shop'} tabIndex={active ? 0 : -1} className="group inline-flex h-[3.25rem] items-center gap-3 rounded bg-brand px-8 text-sm font-semibold uppercase tracking-[0.1em] text-white transition-colors hover:bg-brand-dark">{v(s, 'cta_text') || t('Shop now')}<Icon name="arrow-right" className="nudge h-4 w-4" strokeWidth={2} /></Go></div>
            </div>
          </div>
        )
      })}

      {n > 1 && (
        <>
          <button onClick={() => go(-1)} aria-label={t('Previous')} data-edit-live className={`${arrow} left-0`}><Icon name="chevron-left" /></button>
          <button onClick={() => go(1)} aria-label={t('Next')} data-edit-live className={`${arrow} right-0`}><Icon name="chevron-right" /></button>
          <div data-edit-live className="absolute inset-x-0 bottom-4 flex items-center justify-center gap-2">
            {slides.map((_, idx) => <button key={idx} onClick={() => setI(idx)} aria-label={t('Go to slide {0}', { 0: idx + 1 })} aria-current={idx === at} className={`h-2 rounded-full transition-all duration-300 ${idx === at ? 'w-7 bg-brand' : 'w-2 bg-white/60 hover:bg-white'}`} />)}
          </div>
        </>
      )}
    </section>
  )
}

/* ---------------------------------------------------- 4. Brand band (dark) */
export function BrandBand({ c, image }) {
  const list = rows(c, 'stats')
  const highlights = rows(c, 'highlights')
  const { get } = useStore()
  return (
    <section className="relative isolate overflow-hidden bg-black text-white" aria-label={t('Why SHE IGNITES')}>
      {image && <Img src={image} alt="" loading="lazy" className="absolute inset-0 -z-20 h-full w-full scale-110 object-cover !opacity-35 blur-[3px] grayscale" />}
      <div className="absolute inset-0 -z-10 bx-bg bg-gradient-to-r from-black/90 via-black/65 to-black/85" />

      <p className="flex justify-between px-4 pt-4 text-[0.68rem] font-light text-white/75 md:px-6"><span>She Ignites</span><span className="hidden sm:inline">{t('Activewear for women')}</span><span>{get('store_tagline') || 'Move. Ignite. Become.'}</span></p>

      <div className="grid items-center gap-10 px-5 pb-10 pt-12 md:grid-cols-[1.1fr_1fr] md:px-28 md:pb-32 md:pt-20">
        <div>
          <h2 className="st-display text-4xl text-white md:text-5xl">{v(c, 'title')}</h2>
          {v(c, 'eyebrow') && <p className="mt-2 text-xl font-light text-white/90 md:text-2xl">{v(c, 'eyebrow')}</p>}
          {v(c, 'text') && <p className="mt-4 max-w-md whitespace-pre-line text-sm font-light leading-relaxed text-white/70">{v(c, 'text')}</p>}
          {v(c, 'cta') && <Go to={c.link || '/about'} className="mt-8 inline-flex items-center gap-2 text-xl font-light text-white underline-offset-8 hover:underline">{v(c, 'cta')}<Icon name="arrow-right" className="h-4 w-4" /></Go>}
        </div>
        <ul className="grid grid-cols-2 gap-x-8 gap-y-9">
          {list.map((s, i) => (
            <li key={i}>
              <p className="st-display text-[1.85rem] !leading-none text-white md:text-[2.6rem] lg:whitespace-nowrap">{s.value}</p>
              <span className="mt-2 block h-0.5 w-7 bg-brand" aria-hidden="true" />
              <p className="mt-2 text-sm font-light text-white/75">{v(s, 'label')}</p>
            </li>
          ))}
        </ul>
      </div>

      {highlights.length > 0 && (
        <ul className="mx-4 mb-6 grid grid-cols-2 gap-y-3 bx-keep on-light rounded-lg bg-white/90 px-2 py-3 text-ink md:absolute md:inset-x-auto md:bottom-7 md:left-1/2 md:mx-0 md:mb-0 md:flex md:-translate-x-1/2 md:px-3">
          {highlights.map((h, i) => (
            <li key={i} className={`flex items-center gap-2.5 px-3 md:px-5 ${i > 0 ? 'md:border-l md:border-ink/25' : ''}`}>
              <Icon name={h.icon || 'check'} className="h-7 w-7 shrink-0" strokeWidth={1.3} />
              <span className="leading-tight"><span className="block whitespace-nowrap text-[0.8rem] font-medium">{v(h, 'title')}</span><span className="block whitespace-nowrap text-[0.68rem] font-light text-ink-soft">{v(h, 'text')}</span></span>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}
