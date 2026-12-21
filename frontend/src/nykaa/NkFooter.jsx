import { useState } from 'react'
import { Link } from 'react-router'
import Icon from '../components/Icon'
import Logo from '../components/Logo'
import LangToggle from '../i18n/LangToggle'
import ThemeToggle from '../theme/ThemeToggle'
import Block, { useFonts } from '../builder/Block'
import { pageCss } from '../builder/css'
import { Go, rows, v } from '../builder/lib'
import { EDIT, useDoc } from '../builder/store'
import { Collapse, Reveal, Spinner } from '../components/ui'
import { api } from '../lib/api'
import { isEmail } from '../lib/format'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/* ------------------------------------------------------- newsletter card */
function NewsletterCard({ coupon, c }) {
  const { error } = useToast()
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState('')
  const submit = async (e) => {
    e.preventDefault()
    if (EDIT) return
    if (!isEmail(email)) { error(t('Enter a valid email address.')); return }
    setBusy(true)
    try {
      const r = await api.post('/newsletter', { email: email.trim(), source: 'footer' })
      setDone((r && r.message) || 'You are on the list.')
      setEmail('')
    } catch (err) {
      error(err.message)
    } finally {
      setBusy(false)
    }
  }
  const firstOrder = coupon && /first order/i.test(coupon.description || '')
  const heading = v(c, 'title') || (coupon ? (firstOrder && coupon.type === 'percent' && Number(coupon.value) > 0 ? t('Get {0}% off your first order', { 0: Number(coupon.value) }) : firstOrder ? t('Get {0}', { 0: coupon.description }) : coupon.description || coupon.title || t('A welcome offer for you')) : t('Join the list for new drops and offers'))
  const line = v(c, 'text') || (coupon ? t('Use code {0} at checkout. Subscribe for new drops and members-only offers.', { 0: coupon.code }) : t('Be first to know about launches, restocks and members-only offers.'))
  return (
    <div className="relative isolate overflow-hidden rounded-[1.25rem] bg-gradient-to-r from-brand via-brand to-warm px-5 py-6 text-white shadow-lift md:px-9 md:py-7">
      <span className="pointer-events-none absolute -right-14 -top-20 -z-10 h-56 w-56 rounded-full border-[26px] border-white/10" aria-hidden="true" />
      <span className="pointer-events-none absolute -bottom-24 right-32 -z-10 h-44 w-44 rounded-full bg-white/10 blur-2xl" aria-hidden="true" />
      <div className="grid grid-cols-1 items-center gap-5 md:grid-cols-[1.1fr_1fr] md:gap-10">
        <div className="min-w-0 text-center md:text-left">
          <p className="text-balance text-xl font-extrabold leading-tight tracking-tight md:text-[1.6rem]">{heading}</p>
          <p className="mt-1.5 text-sm text-white/90">{line}</p>
        </div>
        {done ? (
          <p className="flex animate-fade-up items-center justify-center gap-3 text-sm font-semibold md:justify-end" role="status">
            <span className="success-ring grid h-10 w-10 shrink-0 place-items-center rounded-full bg-white text-[#008945]"><Icon name="check" className="h-5 w-5" strokeWidth={2.6} /></span>
            <span>{tx('Thank you! {0}', { 0: done })}</span>
          </p>
        ) : (
          <form onSubmit={submit} className="on-light flex h-[3.25rem] min-w-0 items-center rounded-full bg-white pl-5 pr-1.5 shadow-soft">
            <label htmlFor="footer-email" className="sr-only">{t('Email address')}</label>
            <input id="footer-email" type="email" inputMode="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder={v(c, 'placeholder') || t('Enter your email address')} className="h-full min-w-0 flex-1 bg-transparent text-sm text-ink outline-none placeholder:text-muted" />
            <button type="submit" disabled={busy} aria-label={t('Subscribe')} title={t('Subscribe')} className="group flex h-10 w-10 shrink-0 items-center justify-center gap-1.5 rounded-full bg-[#1c1c1e] text-sm font-bold text-white transition-colors duration-200 hover:bg-[#3f414d] disabled:opacity-60 sm:w-auto sm:px-5">{busy ? <Spinner className="h-4 w-4" /> : <><span className="hidden sm:inline">{t('Subscribe')}</span><Icon name="send" className="h-[1.1rem] w-[1.1rem] sm:hidden" strokeWidth={2} /><Icon name="arrow-right" className="nudge hidden h-4 w-4 sm:block" strokeWidth={2} /></>}</button>
          </form>
        )}
      </div>
    </div>
  )
}

/* --------------------------------------------------------------- columns */
const Title = ({ children }) => (
  <h3 className="text-xs font-bold uppercase tracking-[0.16em] text-white">
    {children}
    <span className="mt-2.5 block h-0.5 w-6 rounded-full bg-brand" aria-hidden="true" />
  </h3>
)

/** Link column: open on desktop, a smooth accordion on phones. `links` = [to, label, accent?]. */
function LinkColumn({ title, links, twoCols = false, className = '' }) {
  const [open, setOpen] = useState(false)
  const list = (
    <ul className={twoCols ? 'grid grid-cols-2 gap-x-5 gap-y-2.5' : 'space-y-2.5'}>
      {links.map(([to, label, accent]) => <li key={to + label} className="min-w-0"><Go to={to} className={`foot-link ${accent ? 'is-accent' : ''}`}>{label}</Go></li>)}
    </ul>
  )
  return (
    <div className={`border-b border-white/10 md:border-0 ${className}`}>
      <div className="hidden md:block"><Title>{title}</Title><div className="mt-5">{list}</div></div>
      <button type="button" onClick={() => setOpen((o) => !o)} aria-expanded={open} className="flex w-full items-center justify-between py-4 text-xs font-bold uppercase tracking-[0.16em] text-white md:hidden">{title}<Icon name="chevron-down" className={`h-4 w-4 transition-transform duration-300 ${open ? 'rotate-180' : ''}`} /></button>
      <div className="md:hidden"><Collapse open={open}><div className="pb-5">{list}</div></Collapse></div>
    </div>
  )
}

function ContactLine({ icon, children }) {
  return (
    <li className="flex items-start gap-3">
      <span className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white/[0.07] text-white/80"><Icon name={icon} className="h-4 w-4" /></span>
      <span className="min-w-0 pt-1 text-sm leading-relaxed text-[#b9bcc4]">{children}</span>
    </li>
  )
}

/* ---------------------------------------------------------------- footer */
export default function NkFooter() {
  const { settings, categories, pages, home, get, contact } = useStore()
  const doc = useDoc('footer')
  useFonts(doc.settings)
  // Same contact values as the header strip, drawer and contact page; icons render only when set
  const { phone, email, address, maps, hours, waLink, socials, demoTitle } = contact
  const coupons = (home.data && Array.isArray(home.data.coupons) && home.data.coupons) || []
  const year = new Date().getFullYear()
  const strong = 'font-semibold text-white transition-colors hover:text-white hover:underline'
  const columnLinks = (col) => [
    ...(col.source === 'categories' ? categories.map((c) => ['/shop/' + c.slug, c.name]) : col.source === 'policies' ? pages.map((p) => ['/pages/' + p.slug, p.title]) : []),
    ...rows(col, 'links').filter((x) => x.label).map((x) => [x.link, v(x, 'label'), col.source === 'categories']),
  ]

  const part = {
    f_trust: (c) => (
      <div className="border-y border-line bg-surface">
        <ul className={`container-x grid grid-cols-2 gap-y-5 py-5 md:grid-cols-3 lg:divide-x lg:divide-line lg:grid-cols-[repeat(var(--n),minmax(0,1fr))] lg:py-6`} style={{ '--n': rows(c, 'items').length || 1 }}>
          {rows(c, 'items').map((x, i) => (
            <li key={i} className="group flex items-center gap-3 pr-2 lg:justify-center lg:px-4">
              <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-tint text-brand transition-colors duration-200 group-hover:bg-brand group-hover:text-white"><Icon name={x.icon || 'check'} className="h-5 w-5" /></span>
              <p className="min-w-0 text-[0.78rem] leading-snug text-muted"><strong className="block text-sm font-bold text-ink">{v(x, 'title')}</strong>{v(x, 'text')}</p>
            </li>
          ))}
        </ul>
      </div>
    ),
    f_news: (c) => <div className="container-x relative z-10 pt-9"><Reveal><NewsletterCard coupon={coupons[0]} c={c} /></Reveal></div>,
    f_brand: (c) => (
      <div className="container-x">
          <Reveal stagger className="grid grid-cols-1 gap-x-10 gap-y-8 pb-9 lg:grid-cols-[1fr_1.35fr]">
            <div className="flex flex-col items-center text-center md:items-start md:text-left">
              <Logo size="footer" light />
              <p className="mt-5 max-w-sm text-sm leading-relaxed text-[#b9bcc4]">{v(c, 'text')}</p>
              {c.socials !== false && socials.length > 0 && (
                <div className="mt-6">
                  <p className="text-xs font-bold uppercase tracking-[0.16em] text-white">{v(c, 'follow')}</p>
                  <div className="mt-3 flex justify-center gap-2.5 md:justify-start">
                    {socials.map(([name, url, label]) => (
                      <a key={name} href={url} target="_blank" rel="noopener noreferrer" aria-label={label} title={demoTitle || label} className="grid h-10 w-10 place-items-center rounded-full border border-white/25 text-white transition-all duration-200 hover:-translate-y-0.5 hover:border-brand hover:bg-brand"><Icon name={name} className="h-[1.1rem] w-[1.1rem]" /></a>
                    ))}
                  </div>
                </div>
              )}
            </div>
            <div>
              <Title>{v(c, 'contact')}</Title>
              <ul className="mt-5 grid grid-cols-1 gap-x-8 gap-y-3.5 sm:grid-cols-2">
                {address && <ContactLine icon="pin"><span title={demoTitle}>{address}</span>{maps && <a href={maps} target="_blank" rel="noopener noreferrer" className={`group mt-1 flex w-fit items-center gap-1 ${strong}`}>{t('View on Google Maps')}<span className="nudge" aria-hidden="true">→</span></a>}</ContactLine>}
                {!address && maps && <ContactLine icon="pin"><a href={maps} target="_blank" rel="noopener noreferrer" className={strong}>{t('View on Google Maps →')}</a></ContactLine>}
                {phone && <ContactLine icon="phone"><a href={contact.tel} title={demoTitle} className={strong}>{phone}</a>{hours && <span className="block text-xs text-[#9a9da6]">{hours}</span>}</ContactLine>}
                {email && <ContactLine icon="mail"><a href={`mailto:${email}`} title={demoTitle} className={`break-all ${strong}`}>{email}</a></ContactLine>}
                {waLink && <ContactLine icon="whatsapp"><a href={waLink} title={demoTitle} target="_blank" rel="noopener noreferrer" className={strong}>{t('Chat on WhatsApp')}</a></ContactLine>}
                {!phone && !email && !waLink && <ContactLine icon="chat"><Link to="/contact" className={strong}>{t('Write to us')}</Link>{hours && <span className="block text-xs text-[#9a9da6]">{hours}</span>}</ContactLine>}
              </ul>
            </div>
          </Reveal>
      </div>
    ),
    f_links: (c) => (
      <div className="container-x">
        <Reveal stagger className="grid grid-cols-1 gap-x-8 border-t border-white/10 pb-10 md:grid-cols-2 md:gap-y-9 md:pt-9 lg:grid-cols-[var(--cols)]" style={{ '--cols': rows(c, 'columns').map((x) => (x.source === 'categories' ? '1.55fr' : '1fr')).join(' ') || '1fr' }}>
          {rows(c, 'columns').map((col, i) => <LinkColumn key={i} title={v(col, 'title')} links={columnLinks(col)} twoCols={col.source === 'categories'} />)}
        </Reveal>
      </div>
    ),
    f_prefs: (c) => (
      <div className="container-x">
          <div className="flex flex-col items-center gap-4 border-t border-white/10 py-5 md:flex-row md:justify-between">
            <div className="flex flex-wrap items-center justify-center gap-x-6 gap-y-3" role="group" aria-label={t('Preferences')}>
              <span className="hidden text-xs font-bold uppercase tracking-[0.16em] text-white lg:inline">{t('Preferences')}</span>
              <span className="flex items-center gap-2 text-xs font-semibold text-[#b9bcc4]">{t('Theme')}<ThemeToggle /></span>
              <span className="flex items-center gap-2 text-xs font-semibold text-[#b9bcc4]">{t('Language')}<LangToggle /></span>
            </div>
            {c.socials !== false && socials.length > 0 && (
              <ul className="flex items-center gap-1" aria-label={t('Social links')}>
                {socials.map(([name, url, label]) => <li key={name}><a href={url} target="_blank" rel="noopener noreferrer" aria-label={label} title={demoTitle || label} className="grid h-8 w-8 place-items-center rounded-full text-[#b9bcc4] transition-colors duration-200 hover:bg-white/10 hover:text-white"><Icon name={name} className="h-4 w-4" /></a></li>)}
              </ul>
            )}
          </div>
      </div>
    ),
    f_mark: (c) => (
        <div className="foot-mark" aria-hidden="true">
          <span className="foot-mark-tag">{v(c, 'tag')}</span>
          <span className="foot-mark-word" data-text={c.word}>{c.word}</span>
        </div>
    ),
    f_bottom: (c) => (
        <div className="relative border-t border-white/10 bg-black/35">
          <div className="container-x flex flex-col items-center gap-4 py-5 text-center lg:flex-row lg:justify-between lg:text-left">
            <div>
              <p className="text-xs text-[#c9ccd3]">{v(c, 'copy') || tx('© {0} {1}. All rights reserved.', { 0: year, 1: settings.store_name || t('SHE IGNITES ACTIVE & CO') })}</p>
              {c.legal !== false && (get('legal_name') || get('gstin')) && <p className="mt-0.5 text-[0.7rem] text-[#9a9da6]">{get('legal_name')}{get('legal_name') && get('gstin') ? ' · ' : ''}{get('gstin') ? t('GSTIN {0}', { 0: get('gstin') }) : ''}</p>}
            </div>
            <div className="flex flex-col items-center gap-2 sm:flex-row sm:gap-3">
              <p className="flex items-center gap-1.5 whitespace-nowrap text-xs font-semibold text-[#c9ccd3]"><Icon name="lock" className="h-3.5 w-3.5" />{v(c, 'secure')}</p>
              <ul className="flex flex-wrap justify-center gap-1.5" aria-label={t('Accepted payment methods')}>
                {rows(c, 'marks').map((m, i) => <li key={i} className="rounded-md bg-white px-2 py-1 text-[0.62rem] font-extrabold tracking-wide text-[#1c1c1e]">{t(m.text)}</li>)}
              </ul>
            </div>
            <p className="bx-keep text-[0.7rem] text-[#9a9da6]">{t('Website by')} <a href="https://appsgain.in" target="_blank" rel="noopener" className="font-semibold text-[#c9ccd3] transition-colors hover:text-white hover:underline">Appsgain Technologies Private Limited</a></p>
          </div>
        </div>
    ),
  }
  const draw = (s) => <Block key={s.id} s={s}>{part[s.type](s.content || {})}</Block>
  const shown = doc.sections.filter((s) => !s.hidden && part[s.type])
  const light = shown.filter((s) => s.type === 'f_trust' || s.type === 'f_news')
  const card = light.length > 0 && light[light.length - 1].type === 'f_news' // its lower half lies over the dark part

  return (
    <footer id="footer" className="mt-12 pb-14 lg:pb-0">
      <style>{pageCss(doc.settings, 'footer[id]')}</style>
      {light.map(draw)}
      {/* Main footer (always dark, in both themes) */}
      <div className={`bx-bg relative isolate overflow-hidden bg-[#141416] text-white ${card ? '-mt-10 pt-[6.5rem] md:pt-[7rem]' : 'mt-9 pt-12 md:pt-14'}`}>
        <span className="pointer-events-none absolute -left-40 -top-40 -z-10 h-[30rem] w-[30rem] rounded-full opacity-25 blur-3xl" style={{ background: 'radial-gradient(circle, var(--color-brand) 0%, transparent 70%)' }} aria-hidden="true" />
        {shown.filter((s) => !light.includes(s)).map(draw)}
      </div>
    </footer>
  )
}
