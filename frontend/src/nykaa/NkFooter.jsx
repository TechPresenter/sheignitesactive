import { useState } from 'react'
import { Link } from 'react-router'
import Icon from '../components/Icon'
import Logo from '../components/Logo'
import LangToggle from '../i18n/LangToggle'
import ThemeToggle from '../theme/ThemeToggle'
import { Collapse, Reveal, Spinner } from '../components/ui'
import { api } from '../lib/api'
import { isEmail, money } from '../lib/format'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/* ------------------------------------------------------- newsletter card */
function NewsletterCard({ coupon }) {
  const { error } = useToast()
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState('')
  const submit = async (e) => {
    e.preventDefault()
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
  const heading = coupon ? (firstOrder && coupon.type === 'percent' && Number(coupon.value) > 0 ? t('Get {0}% off your first order', { 0: Number(coupon.value) }) : firstOrder ? t('Get {0}', { 0: coupon.description }) : coupon.description || coupon.title || t('A welcome offer for you')) : t('Join the list for new drops and offers')
  const line = coupon ? t('Use code {0} at checkout. Subscribe for new drops and members-only offers.', { 0: coupon.code }) : t('Be first to know about launches, restocks and members-only offers.')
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
            <input id="footer-email" type="email" inputMode="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder={t('Enter your email address')} className="h-full min-w-0 flex-1 bg-transparent text-sm text-ink outline-none placeholder:text-muted" />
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
      {links.map(([to, label, accent]) => <li key={to + label} className="min-w-0"><Link to={to} className={`foot-link ${accent ? 'is-accent' : ''}`}>{label}</Link></li>)}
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
  const { settings, categories, pages, home, get, feature, codEnabled, contact } = useStore()
  // Same contact values as the header strip, drawer and contact page; icons render only when set
  const { phone, email, address, maps, hours, waLink, socials, demoTitle } = contact
  const coupons = (home.data && Array.isArray(home.data.coupons) && home.data.coupons) || []
  const year = new Date().getFullYear()
  const newsletter = feature('newsletter')

  const badges = [
    ['truck', t('Free shipping'), t('Prepaid orders above {0}', { 0: money(settings.free_shipping_min || 1999) })],
    ['refresh', t('Easy returns'), t('{0}-day exchange', { 0: get('return_window_days') || 7 })],
    ['lock', t('Secure payments'), t('UPI, cards, net banking')],
    codEnabled && ['cash', t('Cash on delivery'), t('Pay at your door')],
    ['shield', t('GST invoice'), t('On every order')],
  ].filter(Boolean)

  // Policy pages are split: order-related ones sit under "Customer care", the rest under "Policies"
  const care = (p) => /shipping|delivery|return|refund|cancel/i.test(p.slug)
  const page = (match, label) => { const p = pages.find((x) => x.slug.includes(match)); return p ? ['/pages/' + p.slug, label] : null }
  const shopLinks = [...categories.map((c) => ['/shop/' + c.slug, c.name]), ['/shop?new=1', t('New arrivals'), true], ['/shop?sale=1', t('Offers'), true]]
  const companyLinks = [['/about', t('About us')], ['/contact', t('Contact us')], ['/blog', t('Blog')], ['/faqs', t('FAQs')], ['/reels', t('Reels')], ['/size-guide', t('Size guide')], ['/sitemap', t('Sitemap')]]
  const careLinks = [['/track', t('Track order')], ['/account', t('My account')], ['/account/orders', t('My orders')], ['/wishlist', t('Wishlist')], page('shipping', t('Shipping & delivery')), page('return', t('Returns & refund')), page('cancellation', t('Cancellation'))].filter(Boolean)
  const policyLinks = pages.filter((p) => !care(p)).map((p) => ['/pages/' + p.slug, p.title])
  const marks = ['UPI', 'VISA', t('Mastercard'), 'RuPay', t('Net Banking'), ...(codEnabled ? ['COD'] : [])]
  const strong = 'font-semibold text-white transition-colors hover:text-white hover:underline'

  return (
    <footer className="mt-12 pb-14 lg:pb-0">
      {/* 1. Trust strip */}
      <div className="border-y border-line bg-surface">
        <ul className={`container-x grid grid-cols-2 gap-y-5 py-5 md:grid-cols-3 lg:divide-x lg:divide-line lg:py-6 ${badges.length === 5 ? 'lg:grid-cols-5' : 'lg:grid-cols-4'}`}>
          {badges.map(([icon, title, text]) => (
            <li key={title} className="group flex items-center gap-3 pr-2 lg:justify-center lg:px-4">
              <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-tint text-brand transition-colors duration-200 group-hover:bg-brand group-hover:text-white"><Icon name={icon} className="h-5 w-5" /></span>
              <p className="min-w-0 text-[0.78rem] leading-snug text-muted"><strong className="block text-sm font-bold text-ink">{title}</strong>{text}</p>
            </li>
          ))}
        </ul>
      </div>

      {/* 2. Newsletter call-out overlapping the dark footer */}
      {newsletter && <div className="container-x relative z-10 mt-9"><Reveal><NewsletterCard coupon={coupons[0]} /></Reveal></div>}

      {/* 3. Main footer (always dark, in both themes) */}
      <div className={`relative isolate overflow-hidden bg-[#141416] text-white ${newsletter ? '-mt-10' : 'mt-9'}`}>
        <span className="pointer-events-none absolute -left-40 -top-40 -z-10 h-[30rem] w-[30rem] rounded-full opacity-25 blur-3xl" style={{ background: 'radial-gradient(circle, var(--color-brand) 0%, transparent 70%)' }} aria-hidden="true" />

        <div className={`container-x relative ${newsletter ? 'pt-[6.5rem] md:pt-[7rem]' : 'pt-12 md:pt-14'}`}>
          {/* brand + contact */}
          <Reveal stagger className="grid grid-cols-1 gap-x-10 gap-y-8 pb-9 lg:grid-cols-[1fr_1.35fr]">
            <div className="flex flex-col items-center text-center md:items-start md:text-left">
              <Logo size="footer" light />
              <p className="mt-5 max-w-sm text-sm leading-relaxed text-[#b9bcc4]">{t('Performance activewear for women who move on their own terms. Soft, squat-proof and designed in New Delhi.')}</p>
              {socials.length > 0 && (
                <div className="mt-6">
                  <p className="text-xs font-bold uppercase tracking-[0.16em] text-white">{t('Follow us')}</p>
                  <div className="mt-3 flex justify-center gap-2.5 md:justify-start">
                    {socials.map(([name, url, label]) => (
                      <a key={name} href={url} target="_blank" rel="noopener noreferrer" aria-label={label} title={demoTitle || label} className="grid h-10 w-10 place-items-center rounded-full border border-white/25 text-white transition-all duration-200 hover:-translate-y-0.5 hover:border-brand hover:bg-brand"><Icon name={name} className="h-[1.1rem] w-[1.1rem]" /></a>
                    ))}
                  </div>
                </div>
              )}
            </div>
            <div>
              <Title>{t('Contact us')}</Title>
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

          {/* link groups */}
          <Reveal stagger className="grid grid-cols-1 gap-x-8 border-t border-white/10 pb-10 md:grid-cols-2 md:gap-y-9 md:pt-9 lg:grid-cols-[1.55fr_1fr_1.15fr_1fr]">
            <LinkColumn title={t('Shop by category')} links={shopLinks} twoCols />
            <LinkColumn title={t('Company')} links={companyLinks} />
            <LinkColumn title={t('Customer care')} links={careLinks} />
            <LinkColumn title={t('Policies')} links={policyLinks} />
          </Reveal>

          {/* preferences + compact social row */}
          <div className="flex flex-col items-center gap-4 border-t border-white/10 py-5 md:flex-row md:justify-between">
            <div className="flex flex-wrap items-center justify-center gap-x-6 gap-y-3" role="group" aria-label={t('Preferences')}>
              <span className="hidden text-xs font-bold uppercase tracking-[0.16em] text-white lg:inline">{t('Preferences')}</span>
              <span className="flex items-center gap-2 text-xs font-semibold text-[#b9bcc4]">{t('Theme')}<ThemeToggle /></span>
              <span className="flex items-center gap-2 text-xs font-semibold text-[#b9bcc4]">{t('Language')}<LangToggle /></span>
            </div>
            {socials.length > 0 && (
              <ul className="flex items-center gap-1" aria-label={t('Social links')}>
                {socials.map(([name, url, label]) => <li key={name}><a href={url} target="_blank" rel="noopener noreferrer" aria-label={label} title={demoTitle || label} className="grid h-8 w-8 place-items-center rounded-full text-[#b9bcc4] transition-colors duration-200 hover:bg-white/10 hover:text-white"><Icon name={name} className="h-4 w-4" /></a></li>)}
              </ul>
            )}
          </div>
        </div>

        {/* 4. Big wordmark rising out of the bottom bar */}
        <div className="foot-mark" aria-hidden="true">
          <span className="foot-mark-tag">{get('store_tagline') || 'Move. Ignite. Become.'}</span>
          <span className="foot-mark-word" data-text="SHE IGNITES">SHE IGNITES</span>
        </div>

        {/* 5. Bottom bar */}
        <div className="relative border-t border-white/10 bg-black/35">
          <div className="container-x flex flex-col items-center gap-4 py-5 text-center lg:flex-row lg:justify-between lg:text-left">
            <div>
              <p className="text-xs text-[#c9ccd3]">{tx('© {0} {1}. All rights reserved.', { 0: year, 1: settings.store_name || t('SHE IGNITES ACTIVE & CO') })}</p>
              {(get('legal_name') || get('gstin')) && <p className="mt-0.5 text-[0.7rem] text-[#9a9da6]">{get('legal_name')}{get('legal_name') && get('gstin') ? ' · ' : ''}{get('gstin') ? t('GSTIN {0}', { 0: get('gstin') }) : ''}</p>}
            </div>
            <div className="flex flex-col items-center gap-2 sm:flex-row sm:gap-3">
              <p className="flex items-center gap-1.5 whitespace-nowrap text-xs font-semibold text-[#c9ccd3]"><Icon name="lock" className="h-3.5 w-3.5" />{t('100% secure payments')}</p>
              <ul className="flex flex-wrap justify-center gap-1.5" aria-label={t('Accepted payment methods')}>
                {marks.map((m) => <li key={m} className="rounded-md bg-white px-2 py-1 text-[0.62rem] font-extrabold tracking-wide text-[#1c1c1e]">{m}</li>)}
              </ul>
            </div>
            <p className="text-[0.7rem] text-[#9a9da6]">{t('Website by')} <a href="https://appsgain.in" target="_blank" rel="noopener" className="font-semibold text-[#c9ccd3] transition-colors hover:text-white hover:underline">Appsgain Technologies Private Limited</a></p>
          </div>
        </div>
      </div>
    </footer>
  )
}
