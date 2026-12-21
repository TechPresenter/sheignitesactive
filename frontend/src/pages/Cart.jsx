import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import Icon from '../components/Icon'
import { CartLine, FreeShippingBar } from '../components/CartDrawer'
import { Button, Card, EmptyState, Notice, PageHeader, PageLoader, PillButton, Spinner } from '../components/ui'
import { api } from '../lib/api'
import { money } from '../lib/format'
import { useTitle } from '../lib/hooks'
import { useCart } from '../context/CartContext'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/** Coupon field with the store's available coupons listed underneath. */
export function CouponBox({ compact = false }) {
  const cart = useCart()
  const { feature } = useStore()
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState(null)
  const [available, setAvailable] = useState([])

  useEffect(() => {
    let alive = true
    api.get('/coupons').then((c) => alive && setAvailable(Array.isArray(c) ? c : [])).catch(() => {})
    return () => { alive = false }
  }, [])

  if (!feature('coupons')) return null
  const applied = cart.quote && cart.quote.coupon

  const apply = async (value) => {
    setBusy(true)
    setMsg(null)
    const r = await cart.applyCoupon(value ?? code)
    setMsg(r)
    if (r.ok) setCode('')
    setBusy(false)
  }

  return (
    <div>
      {applied ? (
        <div className="flex animate-pop items-center justify-between gap-3 rounded-xl bg-ok-tint px-3.5 py-3">
          <p className="flex min-w-0 items-center gap-2 text-sm font-semibold text-ok"><Icon name="tag" className="h-4 w-4 shrink-0" /><span className="truncate">{tx('{0} applied · {1}', { 0: applied.code, 1: applied.label })}</span></p>
          <button type="button" onClick={() => { cart.removeCoupon(); setMsg(null) }} className="shrink-0 text-xs font-bold text-ink hover:text-danger">{t('Remove')}</button>
        </div>
      ) : (
        <>
          <form onSubmit={(e) => { e.preventDefault(); apply() }} className="flex h-11 items-center rounded-full border border-line bg-surface pl-3.5 pr-1 transition-colors focus-within:border-brand">
            <Icon name="tag" className="h-4 w-4 shrink-0 text-brand" />
            <label htmlFor={compact ? 'coupon-c' : 'coupon'} className="sr-only">{t('Coupon code')}</label>
            <input id={compact ? 'coupon-c' : 'coupon'} value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} placeholder={t('Enter coupon code')} autoComplete="off" autoCapitalize="characters" className="h-full min-w-0 flex-1 bg-transparent px-2.5 text-sm font-semibold uppercase tracking-wide outline-none placeholder:font-normal placeholder:normal-case placeholder:tracking-normal" />
            <button type="submit" disabled={busy || !code.trim()} className="flex h-9 items-center rounded-full px-4 text-sm font-bold text-brand transition-colors hover:bg-tile disabled:opacity-40">{busy ? <Spinner className="h-4 w-4" /> : t('Apply')}</button>
          </form>
          {msg && !msg.ok && <p className="mt-1.5 text-xs font-medium text-danger" role="alert">{msg.message}</p>}
          {available.length > 0 && (
            <ul className="mt-2.5 space-y-2">
              {available.slice(0, compact ? 2 : 4).map((c) => (
                <li key={c.code}>
                  <button type="button" onClick={() => apply(c.code)} className="flex w-full items-center justify-between gap-3 rounded-xl border border-dashed border-brand/50 bg-surface px-3.5 py-2.5 text-left transition-colors hover:bg-tile">
                    <span className="min-w-0"><span className="block text-xs font-bold tracking-wide text-brand">{c.code}</span><span className="block truncate text-xs text-muted">{c.description || c.title}</span></span>
                    <span className="shrink-0 text-xs font-bold text-brand">{t('Apply')}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
      {msg && msg.ok && <p className="mt-1.5 text-xs font-medium text-ok" role="status">{msg.message}</p>}
    </div>
  )
}

/** Price details rows. */
export function Totals({ quote, fallbackSubtotal = 0, showCod = false }) {
  const q = quote
  const row = 'flex items-center justify-between text-sm'
  if (!q) return <p className={row}><span className="text-ink-soft">{t('Bag total')}</span><span className="font-semibold text-ink">{money(fallbackSubtotal)}</span></p>
  return (
    <dl className="space-y-2.5">
      <div className={row}><dt className="text-ink-soft">{t('Bag total')}</dt><dd className="font-semibold text-ink">{money(q.subtotal)}</dd></div>
      {Number(q.discount) > 0 && <div className={`${row} text-ok`}><dt>{tx('Coupon discount{0}', { 0: q.coupon ? ` (${q.coupon.code})` : '' })}</dt><dd className="font-semibold">−{money(q.discount)}</dd></div>}
      <div className={row}><dt className="text-ink-soft">{t('Shipping')}</dt><dd className="font-semibold text-ink">{Number(q.shipping_fee) > 0 ? money(q.shipping_fee) : <span className="text-ok">{t('Free')}</span>}</dd></div>
      {showCod && Number(q.cod_fee) > 0 && <div className={row}><dt className="text-ink-soft">{t('Cash on delivery fee')}</dt><dd className="font-semibold text-ink">{money(q.cod_fee)}</dd></div>}
      {Number(q.express_fee) > 0 && <div className={row}><dt className="text-ink-soft">{t('Express delivery')}</dt><dd className="font-semibold text-ink">{money(q.express_fee)}</dd></div>}
      {Number(q.handling_fee) > 0 && <div className={row}><dt className="text-ink-soft">{t('Special handling')}</dt><dd className="font-semibold text-ink">{money(q.handling_fee)}</dd></div>}
      <div className="flex items-baseline justify-between border-t border-line pt-3"><dt className="text-base font-bold text-ink">{t('You pay')}</dt><dd className="text-xl font-bold text-ink">{money(q.total)}</dd></div>
      <p className="text-xs text-muted">{tx('Includes GST of {0}', { 0: money(q.tax) })}</p>
    </dl>
  )
}

export default function Cart() {
  useTitle(t('Your bag'))
  const cart = useCart()
  const navigate = useNavigate()
  const [sp, setSp] = useSearchParams()
  const { success, error } = useToast()
  const { get } = useStore()
  const [restoring, setRestoring] = useState(false)
  const tried = useRef(false)

  // Abandoned-cart recovery link: /cart?restore=TOKEN
  useEffect(() => {
    const token = sp.get('restore')
    if (!token || tried.current) return
    tried.current = true
    setRestoring(true)
    cart.restore(token)
      .then((ok) => (ok ? success(t('Welcome back! We saved your bag.')) : error(t('That saved bag is no longer available.'))))
      .catch(() => error(t('We could not restore that bag.')))
      .finally(() => { setRestoring(false); setSp({}, { replace: true }) })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  return (
    <>
      <PageHeader title={<>{t('Your bag')} {cart.count > 0 && <span className="text-base font-normal text-muted">{tx('({0} item{1})', { 0: cart.count, 1: cart.count === 1 ? '' : 's' })}</span>}</>} crumbs={[{ label: t('Home'), to: '/' }, { label: t('Bag') }]} />
      <div className="container-x pb-12 pt-4">
        {restoring ? <PageLoader label={t('Restoring your bag')} /> : cart.lines.length === 0 ? (
          <EmptyState icon="bag" title={t('Your bag is empty')} text={t('Find something that makes you want to move.')}>
            <PillButton to="/shop">{t('Start shopping')}</PillButton>
            <PillButton to="/shop?new=1" variant="outline">{t('See what is new')}</PillButton>
          </EmptyState>
        ) : (
          <div className="grid grid-cols-1 gap-5 lg:grid-cols-[1fr_23rem]">
            <section aria-label={t('Items in your bag')} className="min-w-0">
              <FreeShippingBar quote={cart.quote} />
              {cart.notices.length > 0 && <Notice type="warn" className="mt-3"><ul className="space-y-1">{cart.notices.map((n, i) => <li key={i}>{n}</li>)}</ul></Notice>}
              <Card as="div" className="mt-3 px-4 md:px-5"><ul className="divide-y divide-line">{cart.lines.map((l) => <CartLine key={`${l.product_id}:${l.variant_id}`} line={l} />)}</ul></Card>
              <Link to="/shop" className="group mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-brand hover:underline"><Icon name="arrow-left" className="h-4 w-4" />{t('Continue shopping')}</Link>
            </section>

            <aside aria-label={t('Price details')}>
              <div className="space-y-3 lg:sticky lg:top-20">
                <Card as="div" className="p-4">
                  <h2 className="mb-3 flex items-center gap-2 text-sm font-bold"><Icon name="tag" className="h-4 w-4 text-brand" />{t('Coupons')}</h2>
                  <CouponBox />
                </Card>
                <Card as="div" className="p-4">
                  <h2 className="mb-3 text-sm font-bold">{t('Price details')}</h2>
                  <Totals quote={cart.quote} fallbackSubtotal={cart.localSubtotal} />
                  <Button className="mt-4 w-full !h-12" onClick={() => navigate('/checkout')} loading={cart.quoting && !cart.quote}><Icon name="lock" className="h-4 w-4" />{t('Proceed to checkout')}</Button>
                </Card>
                <ul className="grid grid-cols-3 gap-2 text-center text-[0.68rem] font-medium text-ink-soft">
                  <li className="rounded-xl bg-tile px-1 py-3"><Icon name="shield" className="mx-auto mb-1 h-5 w-5 text-brand" />{t('Secure payments')}</li>
                  <li className="rounded-xl bg-tile px-1 py-3"><Icon name="refresh" className="mx-auto mb-1 h-5 w-5 text-brand" />{get('return_window_days') || '7'}{t('-day exchange')}</li>
                  <li className="rounded-xl bg-tile px-1 py-3"><Icon name="truck" className="mx-auto mb-1 h-5 w-5 text-brand" />{t('Tracked delivery')}</li>
                </ul>
              </div>
            </aside>
          </div>
        )}
      </div>
    </>
  )
}
