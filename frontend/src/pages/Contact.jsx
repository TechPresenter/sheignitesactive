import { useState } from 'react'
import Icon from '../components/Icon'
import { Button, Card, Field, Notice, PageHeader } from '../components/ui'
import { api } from '../lib/api'
import { isEmail, isPhone, whatsappLink } from '../lib/format'
import { useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { useAuth } from '../context/AuthContext'
import PageBlocks from '../builder/PageBlocks'
import { v } from '../builder/lib'
import { t } from '../i18n'

const SUBJECTS = ['Order or delivery', 'Sizing and fit', 'Returns and exchanges', 'Payment', 'Wholesale or collaboration', 'Something else']

export default function Contact() {
  useTitle(t('Contact us'))
  const { get, settings } = useStore()
  const { user } = useAuth()
  const [f, setF] = useState({ name: (user && user.name) || '', email: (user && user.email) || '', phone: (user && user.phone) || '', subject: SUBJECTS[0], order_no: '', message: '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState('')
  const set = (k) => (e) => { setF((x) => ({ ...x, [k]: e.target.value })); setErrors((x) => ({ ...x, [k]: undefined, form: undefined })) }

  const submit = async (e) => {
    e.preventDefault()
    const errs = {}
    if (f.name.trim().length < 2) errs.name = t('Enter your name.')
    if (!isEmail(f.email)) errs.email = t('Enter a valid email address.')
    if (f.phone && !isPhone(f.phone)) errs.phone = t('Enter a valid 10-digit mobile number.')
    if (f.message.trim().length < 10) errs.message = t('Tell us a little more so we can help.')
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    try {
      const r = await api.post('/contact', { ...f, name: f.name.trim(), email: f.email.trim(), phone: f.phone.replace(/\D/g, '').slice(-10), order_no: f.order_no.trim().toUpperCase(), message: f.message.trim() })
      setDone((r && r.message) || 'Thanks! We have received your message.')
    } catch (err) { setErrors({ ...(err.errors || {}), form: err.message }) } finally { setBusy(false) }
  }

  const email = get('store_email')
  const phone = get('store_phone')
  const wa = whatsappLink(get('store_whatsapp'), `Hi ${settings.store_name || 'SHE IGNITES'}, I need some help.`)
  const address = get('store_address')
  const maps = get('store_maps_url')
  const hours = get('support_hours') || t('Mon–Sat, 10 AM to 7 PM')
  const cards = [
    wa && ['whatsapp', t('WhatsApp us'), t('Chat with our team'), wa, 'text-[#25d366]'],
    email && ['mail', t('Email us'), email, `mailto:${email}`, 'text-brand'],
    phone && ['phone', t('Call us'), phone, `tel:${phone.replace(/\s/g, '')}`, 'text-brand'],
  ].filter(Boolean)

  return (
    <PageBlocks page="contact" native={{
      contact_head: (c) => <PageHeader title={v(c, 'title')} text={v(c, 'text')} crumbs={[{ label: t('Home'), to: '/' }, { label: t('Contact') }]} />,
      contact_main: (c) => <div className="bg-soft pb-12 pt-4"><div className="container-x">
        <div className={`grid grid-cols-1 gap-5 ${c.side === 'hide' ? 'mx-auto max-w-3xl' : c.side === 'left' ? 'lg:grid-cols-[23rem_1fr] lg:[&>:first-child]:order-2' : 'lg:grid-cols-[1fr_23rem]'}`}>
          <Card className="bx-card p-5 md:p-7" aria-label={t('Contact form')}>
            {done ? (
              <div className="animate-fade-up py-8 text-center">
                <span className="success-ring mx-auto grid h-16 w-16 place-items-center rounded-full bg-ok text-white">
                  <svg viewBox="0 0 24 24" className="h-8 w-8" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path className="draw-check" d="m5 12.5 4.5 4.5L19 7.5" /></svg>
                </span>
                <h2 className="mt-5 text-xl font-bold">{t('Message received')}</h2>
                <p className="mx-auto mt-2 max-w-md text-sm text-muted">{done}</p>
                <Button variant="outline" className="mt-6" onClick={() => { setDone(''); setF((x) => ({ ...x, message: '', order_no: '' })) }}>{t('Send another message')}</Button>
              </div>
            ) : (
              <form onSubmit={submit} noValidate className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <h2 className="text-base font-bold sm:col-span-2">{v(c, 'form_title')}</h2>
                <Field label={t('Your name')} error={errors.name}><input name="name" className={`field ${errors.name ? 'err' : ''}`} value={f.name} onChange={set('name')} autoComplete="name" /></Field>
                <Field label={t('Email address')} error={errors.email}><input type="email" name="email" className={`field ${errors.email ? 'err' : ''}`} value={f.email} onChange={set('email')} autoComplete="email" inputMode="email" /></Field>
                <Field label={t('Mobile number (optional)')} error={errors.phone}><input type="tel" name="tel" className={`field ${errors.phone ? 'err' : ''}`} value={f.phone} onChange={set('phone')} inputMode="numeric" maxLength={14} autoComplete="tel-national" /></Field>
                <Field label={t('Order number (optional)')} error={errors.order_no}><input className="field uppercase" value={f.order_no} onChange={set('order_no')} maxLength={20} placeholder={t('SI…')} autoComplete="off" /></Field>
                <Field label={t('What is this about?')} className="sm:col-span-2">
                  <span className="relative block">
                    <select className="field appearance-none pr-10" value={f.subject} onChange={set('subject')}>{SUBJECTS.map((s) => <option key={s} value={s}>{t(s)}</option>)}</select>
                    <Icon name="chevron-down" className="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink" />
                  </span>
                </Field>
                <Field label={t('Message')} error={errors.message} className="sm:col-span-2"><textarea className={`field min-h-36 ${errors.message ? 'err' : ''}`} value={f.message} onChange={set('message')} maxLength={4000} placeholder={t('How can we help?')} /></Field>
                {errors.form && <Notice type="error" className="sm:col-span-2">{errors.form}</Notice>}
                <div className="sm:col-span-2"><Button type="submit" loading={busy} className="!h-12 px-8">{v(c, 'button') || t('Send message')}<Icon name="send" className="h-4 w-4" /></Button></div>
              </form>
            )}
          </Card>

          {c.side !== 'hide' && <aside className="space-y-3" aria-label={t('Contact details')}>
            {cards.map(([icon, title, text, href, tone]) => (
              <a key={title} href={href} target={href.startsWith('http') ? '_blank' : undefined} rel="noopener noreferrer" className="lift group flex items-center gap-3.5 rounded-2xl border border-line bg-surface p-4">
                <span className={`grid h-11 w-11 shrink-0 place-items-center rounded-full bg-tile ${tone}`}><Icon name={icon} /></span>
                <span className="min-w-0"><span className="block text-xs text-muted">{title}</span><span className="block truncate text-sm font-semibold text-ink">{text}</span></span>
                <Icon name="arrow-right" className="nudge ml-auto h-4 w-4 shrink-0 text-brand" />
              </a>
            ))}
            {address && (
              <Card as="div" className="p-5">
                <p className="flex items-center gap-2 text-sm font-bold text-ink"><Icon name="pin" className="h-4 w-4 text-brand" />{t('Visit or write to us')}</p>
                <p className="mt-2 text-sm font-semibold text-ink">{settings.store_name}</p>
                <address className="mt-1 text-sm not-italic leading-relaxed text-ink-soft">{address}</address>
                {maps && <a href={maps} target="_blank" rel="noopener noreferrer" className="group mt-4 inline-flex h-10 items-center gap-1.5 rounded-full border border-brand px-5 text-sm font-bold text-brand transition-colors hover:bg-brand hover:text-white">{t('Open in Google Maps')}<Icon name="arrow-up-right" className="nudge h-4 w-4" /></a>}
                {get('gstin') && <p className="mt-4 border-t border-line pt-3 text-xs text-muted">{get('legal_name')}{get('legal_name') ? ' · ' : ''}GSTIN {get('gstin')}</p>}
              </Card>
            )}
            <div className="flex items-start gap-3 rounded-2xl bg-surface p-4 ring-1 ring-line">
              <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-tile text-brand"><Icon name="clock" /></span>
              <p className="text-sm text-ink-soft"><strong className="block font-semibold text-ink">{t('Support hours')}</strong>{hours}{v(c, 'hours_note')}</p>
            </div>
          </aside>}
        </div>
      </div></div>,
    }} />
  )
}
