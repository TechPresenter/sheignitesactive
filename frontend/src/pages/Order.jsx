import { useCallback, useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import Icon from '../components/Icon'
import OrderView from '../components/OrderView'
import { Breadcrumbs, Button, Card, EmptyState, Field, Notice, PageLoader, PillButton } from '../components/ui'
import { api, qs } from '../lib/api'
import { isEmail } from '../lib/format'
import { useTitle } from '../lib/hooks'
import { t } from '../i18n'
import { purchase } from '../lib/analytics'

/** Success mark: ring pops in, then the tick draws itself. */
function SuccessMark({ ok }) {
  return (
    <span className={`success-ring grid h-16 w-16 shrink-0 place-items-center rounded-full ${ok ? 'bg-ok' : 'bg-[#f0a500]'} text-white shadow-lift`}>
      {ok ? (
        <svg viewBox="0 0 24 24" className="h-8 w-8" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path className="draw-check" d="m5 12.5 4.5 4.5L19 7.5" /></svg>
      ) : <Icon name="clock" className="h-8 w-8" strokeWidth={2} />}
    </span>
  )
}

export default function Order() {
  const { orderNo } = useParams()
  const no = String(orderNo || '').toUpperCase()
  const [sp, setSp] = useSearchParams()
  const [order, setOrder] = useState(null)
  const [state, setState] = useState('loading') // loading | ready | locked | error
  const [message, setMessage] = useState('')
  const [contact, setContact] = useState('')
  const [access, setAccess] = useState({})
  const [busy, setBusy] = useState(false)
  const justPlaced = sp.get('placed') === '1'
  const payHint = sp.get('pay')
  useTitle(t('Order {0}', { 0: no }))

  // Analytics: report the sale once, from the browser that just placed it, when it is paid or cash on delivery.
  useEffect(() => {
    if (justPlaced && order && order.status !== 'cancelled' && (order.payment_method === 'cod' || order.payment_status === 'paid')) purchase(order)
  }, [justPlaced, order])

  const load = useCallback(async (acc = {}) => {
    try {
      const o = await api.get(`/orders/${no}${qs(acc)}`)
      setOrder(o)
      setAccess(acc)
      setState('ready')
    } catch (e) {
      if (e.status === 403) { setState('locked'); if (acc.email || acc.phone) setMessage('Those details do not match this order.') }
      else { setState('error'); setMessage(e.message) }
    }
  }, [no])

  useEffect(() => {
    let alive = true
    ;(async () => {
      // Returning from a hosted payment page: confirm with the server first.
      if (sp.get('gateway') === 'cashfree') {
        try {
          const o = await api.post('/payments/cashfree/verify', { order_no: no })
          if (alive) { setOrder(o); setState('ready') }
          const next = new URLSearchParams(sp); next.delete('gateway'); next.set('placed', '1')
          setSp(next, { replace: true })
          return
        } catch { /* fall through to a normal load */ }
      }
      if (alive) load()
    })()
    return () => { alive = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [no])

  const unlock = async (e) => {
    e.preventDefault()
    const v = contact.trim()
    if (!v) return
    setBusy(true)
    setMessage('')
    await load(isEmail(v) ? { email: v } : { phone: v.replace(/\D/g, '').slice(-10) })
    setBusy(false)
  }

  if (state === 'loading') return <div className="py-16"><PageLoader /></div>

  if (state === 'error') {
    return <div className="container-x"><EmptyState icon="search" title={t('Order not found')} text={message || t('Please check the order number and try again.')}><PillButton to="/track">{t('Track an order')}</PillButton></EmptyState></div>
  }

  if (state === 'locked') {
    return (
      <div className="bg-soft">
        <div className="container-x py-12">
          <Card as="div" className="mx-auto max-w-md animate-fade-up p-6 text-center md:p-8">
            <span className="mx-auto grid h-14 w-14 place-items-center rounded-full bg-tile text-brand"><Icon name="lock" /></span>
            <h1 className="mt-4 text-xl font-bold">{t('Verify it is you')}</h1>
            <p className="mt-1.5 text-sm text-muted">{t('Enter the email or mobile number used for order')} <strong className="text-ink">{no}</strong>.</p>
            <form onSubmit={unlock} className="mt-5 space-y-4 text-left">
              <Field label={t('Email or mobile number')} error={message}><input className={`field ${message ? 'err' : ''}`} value={contact} onChange={(e) => setContact(e.target.value)} autoComplete="email" placeholder={t('you@example.com or 98XXXXXXXX')} /></Field>
              <Button type="submit" className="w-full" loading={busy}>{t('View order')}</Button>
            </form>
            <p className="mt-4 text-xs text-muted">{t('Have an account?')} <Link to="/account" className="font-semibold text-brand hover:underline">{t('Sign in')}</Link> {t('to see all your orders.')}</p>
          </Card>
        </div>
      </div>
    )
  }

  const paid = order.payment_status === 'paid' || order.payment_status === 'cod'
  const first = String(order.name || '').split(' ')[0]
  return (
    <div className="bg-soft">
      <div className="container-x pb-12 pt-4 md:pt-5">
        <Breadcrumbs items={[{ label: t('Home'), to: '/' }, { label: t('My orders'), to: '/account/orders' }, { label: order.order_no }]} />
        {justPlaced && order.status !== 'cancelled' ? (
          <div className="mt-4 flex animate-fade-up flex-col items-center gap-4 rounded-2xl border border-line bg-surface p-6 text-center md:flex-row md:p-7 md:text-left">
            <SuccessMark ok={paid} />
            <div className="min-w-0 flex-1">
              <h1 className="text-xl font-bold text-ink md:text-2xl">{paid ? t('Thank you{0}! Your order is confirmed.', { 0: first ? ', ' + first : '' }) : t('Almost there. Finish your payment.')}</h1>
              <p className="mt-1 text-sm text-muted">{paid ? t('We have sent a confirmation to {0}. We will let you know the moment your order ships.', { 0: order.email }) : t('Your order is saved. Complete the payment below to confirm it.')}</p>
            </div>
            <PillButton to="/shop" variant="outline" className="shrink-0">{t('Continue shopping')}</PillButton>
          </div>
        ) : (
          <h1 className="mt-3 text-2xl font-bold text-ink md:text-[1.75rem]">{t('Order details')}</h1>
        )}
        {payHint === 'failed' && order.can_pay && <Notice type="error" className="mt-4">{t('That payment did not go through. No worries, you can try again below.')}</Notice>}
        <div className="mt-4"><OrderView order={order} access={access} onChange={setOrder} /></div>
        <div className="mt-8 flex flex-wrap justify-center gap-3">
          <PillButton to="/shop">{t('Continue shopping')}</PillButton>
          <PillButton to="/account/orders" variant="outline">{t('All my orders')}</PillButton>
        </div>
      </div>
    </div>
  )
}
