import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import Icon from '../components/Icon'
import OrderView from '../components/OrderView'
import { Button, Card, Field, Notice, PageHeader, Reveal } from '../components/ui'
import { api, qs } from '../lib/api'
import { isEmail, isPhone } from '../lib/format'
import { useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import PageBlocks from '../builder/PageBlocks'
import { rows, v } from '../builder/lib'
import { t } from '../i18n'

export default function Track() {
  useTitle(t('Track your order'))
  const [sp] = useSearchParams()
  const { get } = useStore()
  const [orderNo, setOrderNo] = useState((sp.get('order') || '').toUpperCase())
  const [contact, setContact] = useState(sp.get('email') || sp.get('phone') || '')
  const [order, setOrder] = useState(null)
  const [access, setAccess] = useState({})
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const lookup = async (e) => {
    if (e) e.preventDefault()
    const no = orderNo.trim().toUpperCase().replace(/[^A-Z0-9]/g, '')
    const c = contact.trim()
    const errs = {}
    if (no.length < 6) errs.orderNo = t('Enter the order number from your confirmation email.')
    if (!isEmail(c) && !isPhone(c)) errs.contact = t('Enter the email or 10-digit mobile used on the order.')
    setErrors(errs)
    if (Object.keys(errs).length) return
    const acc = isEmail(c) ? { email: c } : { phone: c.replace(/\D/g, '').slice(-10) }
    setBusy(true)
    try {
      setOrder(await api.get(`/orders/${no}${qs(acc)}`))
      setAccess(acc)
    } catch (err) {
      setOrder(null)
      setErrors({ form: err.status === 403 ? t('Those details do not match that order. Please check and try again.') : err.message })
    } finally { setBusy(false) }
  }

  // Deep link from emails: /track?order=SI…&email=…
  useEffect(() => { if (sp.get('order') && (sp.get('email') || sp.get('phone'))) lookup() /* eslint-disable-line react-hooks/exhaustive-deps */ }, [])

  return (
    <PageBlocks page="track" native={{
      track_head: (c) => <PageHeader title={v(c, 'title')} text={v(c, 'text') || t('Orders ship within {0} business days and arrive in {1} business days after dispatch.', { 0: get('processing_days') || '1–2', 1: get('delivery_days') || '3–7' })} crumbs={[{ label: t('Home'), to: '/' }, { label: t('Track order') }]} />,
      track_main: (c) => <div className="bg-soft pb-5 pt-4"><div className="container-x">
        <Card as="form" onSubmit={lookup} noValidate className="bx-card grid grid-cols-1 gap-4 p-4 md:grid-cols-[1fr_1fr_auto] md:items-start md:p-6">
          <Field label={t('Order number')} error={errors.orderNo}><input className={`field uppercase ${errors.orderNo ? 'err' : ''}`} value={orderNo} onChange={(e) => setOrderNo(e.target.value.toUpperCase())} placeholder={t('e.g. SI26121419A3D')} autoComplete="off" autoCapitalize="characters" /></Field>
          <Field label={t('Email or mobile number')} error={errors.contact}><input className={`field ${errors.contact ? 'err' : ''}`} value={contact} onChange={(e) => setContact(e.target.value)} placeholder={t('you@example.com')} autoComplete="email" inputMode="email" /></Field>
          <Button type="submit" loading={busy} className="md:mt-[1.55rem]"><Icon name="search" className="h-4 w-4" />{v(c, 'button') || t('Track order')}</Button>
          {errors.form && <Notice type="error" className="md:col-span-3">{errors.form}</Notice>}
        </Card>

        {order && <div className="mt-5 animate-fade-up"><OrderView order={order} access={access} onChange={setOrder} /></div>}
      </div></div>,
      track_tips: (c) => (order ? null : (
        <div className="bg-soft pb-12">
          <Reveal stagger as="ul" className="container-x grid grid-cols-1 gap-3 sm:grid-cols-3">
            {rows(c, 'items').map((x, i) => (
              <li key={i} className="bx-card rounded-2xl border border-line bg-surface p-5"><span className="grid h-10 w-10 place-items-center rounded-full bg-tile text-brand"><Icon name={x.icon || 'mail'} /></span><p className="mt-3 text-sm font-semibold text-ink">{v(x, 'title')}</p><p className="mt-1 text-xs leading-relaxed text-muted">{v(x, 'text')}</p></li>
            ))}
          </Reveal>
        </div>
      )),
    }} />
  )
}
