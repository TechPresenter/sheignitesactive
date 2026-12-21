import { useState } from 'react'
import { Link } from 'react-router'
import Icon from './Icon'
import ReturnPanel from './ReturnPanel'
import { Button, Card, Field, Modal, Notice } from './ui'
import { API, api, qs } from '../lib/api'
import { formatDate, money, PAYMENT_LABEL, STATUS_LABEL } from '../lib/format'
import { runPayment } from '../lib/payments'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

const STEPS = ['placed', 'confirmed', 'shipped', 'delivered']
const STEP_ICON = { placed: 'bag', confirmed: 'check', packed: 'package', shipped: 'truck', delivered: 'home', cancelled: 'x', returned: 'refresh' }
const GATEWAY_NAME = { cashfree: 'Cashfree', razorpay: 'Razorpay' }

export function StatusBadge({ status }) {
  const tone = { delivered: 'bg-ok-tint text-ok', cancelled: 'bg-danger-tint text-danger', returned: 'bg-danger-tint text-danger', shipped: 'bg-info-tint text-info' }[status] || 'bg-warn-tint text-warn'
  return <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ${tone}`}><Icon name={STEP_ICON[status] || 'spark'} className="h-3.5 w-3.5" />{t(STATUS_LABEL[status] || status)}</span>
}

/** Status timeline; the connectors of completed steps fill in one after another. */
function Timeline({ order }) {
  const tl = order.timeline || []
  const cancelled = order.status === 'cancelled' || order.status === 'returned'
  const rank = { placed: 0, confirmed: 1, packed: 1, shipped: 2, delivered: 3 }
  const reached = (key) => (cancelled ? tl.some((t) => t.key === key && t.at) || key === 'cancelled' : (rank[order.status] ?? 0) >= STEPS.indexOf(key))
  const steps = cancelled ? tl : STEPS.map((key) => tl.find((t) => t.key === key) || { key, label: t(STATUS_LABEL[key]), at: null })
  return (
    <ol className="grid sm:grid-flow-col sm:auto-cols-fr">
      {steps.map((s, i) => {
        const done = reached(s.key)
        const bad = s.key === 'cancelled'
        const nextDone = i < steps.length - 1 && reached(steps[i + 1].key)
        return (
          <li key={s.key} className="relative flex gap-3.5 pb-6 last:pb-0 sm:flex-col sm:items-center sm:gap-2.5 sm:pb-0 sm:text-center">
            {i < steps.length - 1 && (
              <span className="absolute left-[1.05rem] top-9 h-[calc(100%-2.25rem)] w-0.5 overflow-hidden rounded-full bg-line sm:left-1/2 sm:top-[1.05rem] sm:h-0.5 sm:w-full" aria-hidden="true">
                {nextDone && <span className={`block h-full w-full origin-top rounded-full sm:origin-left ${bad || steps[i + 1].key === 'cancelled' ? 'bg-danger' : 'bg-ok'} grow-line`} style={{ animationDelay: `${i * 260 + 150}ms` }} />}
              </span>
            )}
            <span className={`relative z-10 grid h-9 w-9 shrink-0 place-items-center rounded-full transition-colors ${bad ? 'bg-danger text-white' : done ? 'bg-ok text-white' : 'bg-surface text-muted ring-1 ring-line'} ${done ? 'animate-pop' : ''}`} style={done ? { animationDelay: `${i * 260}ms` } : undefined}><Icon name={STEP_ICON[s.key] || 'check'} className="h-4 w-4" strokeWidth={2} /></span>
            <span className="min-w-0">
              <span className={`block text-sm font-semibold ${done ? 'text-ink' : 'text-muted'}`}>{s.label}</span>
              <span className="block text-xs text-muted">{s.at ? formatDate(s.at, true) : done ? '' : t('Pending')}</span>
            </span>
          </li>
        )
      })}
    </ol>
  )
}

/**
 * Full order detail: status timeline, tracking, items, totals, invoice, cancel and pay-again.
 * `access` = { email, phone } for guests who opened the order from the tracking form.
 */
export default function OrderView({ order, access = {}, onChange }) {
  const { settings, gateways, get } = useStore()
  const { success, error } = useToast()
  const [cancelOpen, setCancelOpen] = useState(false)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState('')
  const a = order.address || {}
  const accessBody = { ...(access.email ? { email: access.email } : {}), ...(access.phone ? { phone: access.phone } : {}) }
  const invoiceUrl = `${API}/orders/${order.order_no}/invoice${qs(accessBody)}`
  const invoicePdfUrl = `${API}/orders/${order.order_no}/invoice${qs({ ...accessBody, format: 'pdf' })}`

  const cancel = async () => {
    setBusy('cancel')
    try {
      const o = await api.post(`/orders/${order.order_no}/cancel`, { reason: reason.trim() || t('Cancelled by customer'), ...accessBody })
      if (onChange) onChange(o)
      setCancelOpen(false)
      success(t('Your order has been cancelled.'))
    } catch (e) { error(e.message) } finally { setBusy('') }
  }

  const pay = async (gateway) => {
    setBusy('pay:' + gateway)
    try {
      const res = await api.post(`/orders/${order.order_no}/pay`, { gateway, ...accessBody })
      const r = await runPayment(order.order_no, res.payment, { accent: get('theme_accent') || '#ca2329', storeName: settings.store_name })
      const fresh = r.order || await api.get(`/orders/${order.order_no}${qs(accessBody)}`)
      if (onChange) onChange(fresh)
      if (r.status === 'paid') success(t('Payment received. Thank you!'))
      else if (r.status === 'failed') error(r.error || t('Payment failed. Please try again.'))
    } catch (e) { error(e.message) } finally { setBusy('') }
  }

  const payGateways = gateways.length ? gateways : (order.payment_gateway ? [order.payment_gateway] : [])
  const payTone = order.payment_status === 'paid' ? 'bg-ok-tint text-ok' : order.payment_status === 'failed' ? 'bg-danger-tint text-danger' : 'bg-tile text-ink-soft'

  return (
    <div className="space-y-4">
      <Card className="p-4 md:p-6" aria-label={t('Order status')}>
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="text-xs text-muted">{t('Order number')}</p>
            <p className="text-xl font-bold tracking-wide text-ink">{order.order_no}</p>
            <p className="text-xs text-muted">{tx('Placed on {0}', { 0: formatDate(order.created_at, true) })}</p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <StatusBadge status={order.status} />
            <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${payTone}`}>{t(PAYMENT_LABEL[order.payment_status] || order.payment_status)}</span>
          </div>
        </div>
        <Timeline order={order} />

        {order.can_pay && (
          <Notice type="warn" className="mt-6">
            <p>{t('Your payment is not complete yet. Your items are reserved for a short time.')}</p>
            <div className="mt-3 flex flex-wrap gap-2">
              {payGateways.map((g) => <Button key={g} onClick={() => pay(g)} loading={busy === 'pay:' + g} className="!h-9"><Icon name="lock" className="h-4 w-4" />{t('Complete payment')}{payGateways.length > 1 ? ` · ${GATEWAY_NAME[g] || g}` : ''}</Button>)}
            </div>
          </Notice>
        )}

        {(order.tracking_no || order.courier) && (
          <div className="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-xl bg-tile p-4">
            <div className="flex items-center gap-3">
              <span className="grid h-10 w-10 place-items-center rounded-full bg-surface text-brand"><Icon name="truck" /></span>
              <div><p className="text-sm font-semibold text-ink">{order.courier || t('Courier partner')}</p><p className="text-xs text-muted">{t('Tracking ID:')} <span className="font-semibold text-ink">{order.tracking_no || t('To be updated')}</span></p></div>
            </div>
            {order.tracking_url && <a href={order.tracking_url} target="_blank" rel="noopener noreferrer" className="group inline-flex h-10 items-center gap-1.5 rounded-full bg-brand px-5 text-sm font-bold text-white hover:bg-brand-dark">{t('Track shipment')}<Icon name="arrow-up-right" className="nudge h-4 w-4" /></a>}
          </div>
        )}
      </Card>

      <ReturnPanel order={order} access={accessBody} onChange={onChange} />

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_22rem]">
        <Card className="p-4 md:p-6" aria-label={t('Items')}>
          <h2 className="text-base font-bold">{t('Items in this order')}</h2>
          <ul className="mt-2 divide-y divide-line">
            {(order.items || []).map((it, i) => (
              <li key={it.id || i} className="flex gap-3.5 py-3.5">
                {it.image ? <img src={it.image} alt="" loading="lazy" className="h-24 w-[4.75rem] shrink-0 rounded-xl bg-tile object-cover object-top" /> : <span className="h-24 w-[4.75rem] shrink-0 rounded-xl bg-tile" />}
                <div className="min-w-0 flex-1">
                  <p className="line-clamp-2 text-sm font-medium leading-snug text-ink">{it.name}</p>
                  <p className="mt-0.5 text-xs text-muted">{[it.color, it.size ? `Size ${it.size}` : null].filter(Boolean).join(' · ')}</p>
                  <p className="mt-1.5 text-xs text-muted">{tx('Qty {0} × {1}', { 0: it.qty, 1: money(it.price) })}</p>
                </div>
                <p className="shrink-0 text-sm font-bold text-ink">{money(it.total)}</p>
              </li>
            ))}
          </ul>
        </Card>

        <aside className="space-y-4">
          <Card className="p-4 md:p-5" aria-label={t('Payment summary')}>
            <h2 className="text-base font-bold">{t('Price details')}</h2>
            <dl className="mt-3 space-y-2.5 text-sm">
              <div className="flex justify-between"><dt className="text-ink-soft">{t('Bag total')}</dt><dd className="font-semibold text-ink">{money(order.subtotal)}</dd></div>
              {Number(order.discount) > 0 && <div className="flex justify-between text-ok"><dt>{tx('Discount{0}', { 0: order.coupon_code ? ` (${order.coupon_code})` : '' })}</dt><dd className="font-semibold">−{money(order.discount)}</dd></div>}
              <div className="flex justify-between"><dt className="text-ink-soft">{t('Shipping')}</dt><dd className="font-semibold text-ink">{Number(order.shipping_fee) > 0 ? money(order.shipping_fee) : <span className="text-ok">{t('Free')}</span>}</dd></div>
              {Number(order.cod_fee) > 0 && <div className="flex justify-between"><dt className="text-ink-soft">{t('COD fee')}</dt><dd className="font-semibold text-ink">{money(order.cod_fee)}</dd></div>}
              {Number(order.express_fee) > 0 && <div className="flex justify-between"><dt className="text-ink-soft">{t('Express delivery')}</dt><dd className="font-semibold text-ink">{money(order.express_fee)}</dd></div>}
              {Number(order.handling_fee) > 0 && <div className="flex justify-between"><dt className="text-ink-soft">{t('Special handling')}</dt><dd className="font-semibold text-ink">{money(order.handling_fee)}</dd></div>}
              <div className="flex items-baseline justify-between border-t border-line pt-3"><dt className="font-bold text-ink">{t('Total')}</dt><dd className="text-xl font-bold text-ink">{money(order.total)}</dd></div>
            </dl>
            <p className="mt-1 text-xs text-muted">{tx('Includes GST of {0} · {1}', { 0: money(order.tax), 1: order.payment_method === 'cod' ? t('Cash on delivery') : t('Paid online{0}', { 0: order.payment_gateway ? (' ' + t('via') + ' ') + (GATEWAY_NAME[order.payment_gateway] || order.payment_gateway) : '' }) })}</p>
            <div className="mt-4 grid grid-cols-2 gap-2">
              <a href={invoiceUrl} target="_blank" rel="noopener noreferrer" className="flex h-10 items-center justify-center gap-2 rounded-full border border-brand px-2 text-sm font-bold text-brand transition-colors hover:bg-brand hover:text-white"><Icon name="copy" className="h-4 w-4 shrink-0" /><span className="truncate">{t('View invoice')}</span></a>
              <a href={invoicePdfUrl} download className="flex h-10 items-center justify-center gap-2 rounded-full bg-brand px-2 text-sm font-bold text-white transition-colors hover:bg-brand-dark"><Icon name="download" className="h-4 w-4 shrink-0" /><span className="truncate">{t('Download PDF')}</span></a>
            </div>
            {order.invoice_no && <p className="mt-2 text-center text-xs text-muted">{t('Invoice {0}', { 0: order.invoice_no })}</p>}
          </Card>

          <Card className="p-4 md:p-5" aria-label={t('Delivery address')}>
            <h2 className="text-base font-bold">{t('Delivering to')}</h2>
            <address className="mt-2 text-sm not-italic leading-relaxed text-ink-soft">
              <strong className="font-semibold text-ink">{order.name}</strong><br />
              {a.address1}{a.address2 ? <><br />{a.address2}</> : null}{a.landmark ? <><br />{t('Near')} {a.landmark}</> : null}<br />
              {a.city}, {a.state} – {a.pincode}<br />
              {order.phone}
            </address>
            {order.customer_note && <p className="mt-3 rounded-xl bg-tile p-3 text-xs text-muted">{tx('Note: {0}', { 0: order.customer_note })}</p>}
          </Card>

          <div className="flex flex-wrap gap-2.5">
            {order.can_cancel && <Button variant="danger" className="flex-1" onClick={() => setCancelOpen(true)}>{t('Cancel order')}</Button>}
            <Link to="/contact" className="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-full border border-line bg-surface px-5 text-sm font-bold text-ink transition-colors hover:border-brand hover:text-brand"><Icon name="chat" className="h-4 w-4" />{t('Need help?')}</Link>
          </div>
        </aside>
      </div>

      <Modal open={cancelOpen} onClose={() => setCancelOpen(false)} title={t('Cancel this order?')}>
        <p className="text-sm leading-relaxed text-ink-soft">{t('We will cancel order')} <strong className="text-ink">{order.order_no}</strong>.{order.payment_status === 'paid' ? (' ' + t('Your refund of {0} will be initiated to the original payment method within 5–7 business days.', { 0: money(order.total) })) : ''}</p>
        <Field label={t('Reason (optional)')} className="mt-4"><textarea className="field min-h-24" maxLength={200} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('Ordered the wrong size, changed my mind…')} /></Field>
        <div className="mt-5 flex gap-3">
          <Button variant="soft" className="flex-1" onClick={() => setCancelOpen(false)}>{t('Keep order')}</Button>
          <Button variant="danger" className="flex-1" onClick={cancel} loading={busy === 'cancel'}>{t('Yes, cancel')}</Button>
        </div>
      </Modal>
    </div>
  )
}
