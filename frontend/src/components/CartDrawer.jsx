import { Link, useNavigate } from 'react-router'
import Icon from './Icon'
import { Button, Drawer, QtyStepper, Spinner } from './ui'
import { money } from '../lib/format'
import { useCart } from '../context/CartContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/** Animated progress toward free shipping. */
export function FreeShippingBar({ quote, className = '' }) {
  if (!quote || !quote.free_shipping_min) return null
  const min = Number(quote.free_shipping_min) || 0
  const gap = Number(quote.free_shipping_gap) || 0
  const free = Number(quote.shipping_fee) === 0
  const pct = free ? 100 : min > 0 ? Math.max(6, Math.min(100, Math.round(((min - gap) / min) * 100))) : 100
  return (
    <div className={`rounded-xl bg-tile px-3.5 py-3 ${className}`}>
      <p className={`flex items-center gap-2 text-xs font-semibold ${free ? 'text-ok' : 'text-ink'}`}>
        <Icon name="truck" className="h-4 w-4 shrink-0" />
        {free ? t('Yay! You get free shipping on this order.') : gap > 0 ? <span>{t('Add')} <strong>{money(gap)}</strong> {t('more for free shipping on prepaid orders')}</span> : t('Free shipping applies on prepaid orders')}
      </p>
      <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-surface" role="progressbar" aria-valuenow={pct} aria-valuemin="0" aria-valuemax="100" aria-label={t('Progress to free shipping')}>
        <div className={`h-full rounded-full transition-[width] duration-700 ease-out ${free ? 'bg-ok' : 'bg-brand'}`} style={{ width: pct + '%' }} />
      </div>
    </div>
  )
}

export function CartLine({ line, onNavigate, compact = false, narrow = false }) {
  const cart = useCart()
  return (
    <li className={`flex gap-3.5 py-4 ${narrow ? 'max-sm:gap-2.5 max-sm:py-3' : ''}`}>
      <Link to={`/product/${line.slug}`} onClick={onNavigate} className="shrink-0" aria-label={line.name}>
        {line.image ? <img src={line.image} alt="" loading="lazy" className={`${compact ? 'h-24 w-[4.75rem]' : 'h-28 w-[5.5rem] md:h-32 md:w-24'} ${narrow ? 'max-sm:h-[4.5rem] max-sm:w-14 max-sm:rounded-lg' : ''} rounded-xl bg-tile object-cover object-top`} /> : <span className="grid h-24 w-[4.75rem] place-items-center rounded-xl bg-tile text-muted"><Icon name="bag" /></span>}
      </Link>
      <div className="flex min-w-0 flex-1 flex-col">
        <div className={`flex items-start justify-between gap-3 ${narrow ? 'max-sm:gap-1' : ''}`}>
          <Link to={`/product/${line.slug}`} onClick={onNavigate} className={`line-clamp-2 text-sm font-medium leading-snug text-ink hover:text-brand ${narrow ? 'max-sm:text-[0.8rem]' : ''}`}>{line.name}</Link>
          <button type="button" onClick={() => cart.remove(line)} aria-label={t('Remove {0}', { 0: line.name })} className={`-mr-1 grid h-8 w-8 shrink-0 place-items-center rounded-full text-muted transition-colors hover:bg-tile hover:text-danger ${narrow ? 'max-sm:-mt-1 max-sm:h-7 max-sm:w-7' : ''}`}><Icon name="trash" className="h-4 w-4" /></button>
        </div>
        {(line.color || line.size) && <p className="mt-0.5 text-xs text-muted">{[line.color, line.size ? `Size ${line.size}` : null].filter(Boolean).join(' · ')}</p>}
        <div className={`mt-auto flex items-center justify-between pt-2.5 ${narrow ? 'max-sm:flex-wrap max-sm:gap-x-2 max-sm:gap-y-1.5 max-sm:pt-2' : ''}`}>
          <QtyStepper size="sm" value={line.qty} onChange={(q) => cart.setQty(line, q)} label={t('Quantity of {0}', { 0: line.name })} />
          <span className="text-sm font-bold text-ink">{money(line.price * line.qty)}</span>
        </div>
      </div>
    </li>
  )
}

export default function CartDrawer() {
  const cart = useCart()
  const navigate = useNavigate()
  const q = cart.quote
  const go = (path) => { cart.closeCart(); navigate(path) }

  return (
    <Drawer narrow open={cart.open} onClose={cart.closeCart} label={t('Shopping bag')} title={<>{t('Bag')} <span className="text-sm font-medium text-muted">{tx('({0} item{1})', { 0: cart.count, 1: cart.count === 1 ? '' : 's' })}</span></>}>
      {cart.lines.length === 0 ? (
        <div className="flex flex-1 flex-col items-center justify-center px-8 text-center max-sm:px-4">
          <span className="grid h-20 w-20 place-items-center rounded-full bg-tile text-brand"><Icon name="bag" className="h-8 w-8" strokeWidth={1.4} /></span>
          <p className="mt-5 text-lg font-bold text-ink">{t('Your bag is empty')}</p>
          <p className="mt-1 text-sm text-muted">{t('Find something that makes you want to move.')}</p>
          <Button className="mt-6" onClick={() => go('/shop')}>{t('Start shopping')}</Button>
        </div>
      ) : (
        <>
          <div className="flex-1 overflow-y-auto px-5 max-sm:px-3">
            <FreeShippingBar quote={q} className="mt-4" />
            {cart.notices.length > 0 && <ul className="mt-3 space-y-1 rounded-xl bg-warn-tint px-3.5 py-3 text-xs font-medium text-warn">{cart.notices.map((n, i) => <li key={i}>{n}</li>)}</ul>}
            <ul className="divide-y divide-line">{cart.lines.map((l) => <CartLine key={`${l.product_id}:${l.variant_id}`} line={l} onNavigate={cart.closeCart} compact narrow />)}</ul>
          </div>
          <div className="border-t border-line bg-surface px-5 pb-5 pt-4 shadow-[0_-8px_20px_-16px_rgb(0_0_0/0.3)] max-sm:px-3 max-sm:pb-4 max-sm:pt-3">
            {q && Number(q.discount) > 0 && <p className="mb-1 flex justify-between text-sm font-medium text-ok"><span>{tx('Discount{0}', { 0: q.coupon ? ` (${q.coupon.code})` : '' })}</span><span>−{money(q.discount)}</span></p>}
            <p className="flex flex-wrap items-baseline justify-between gap-x-2">
              <span className="text-sm font-semibold text-ink">{t('Subtotal')}</span>
              <span className="flex items-center gap-2 text-xl font-bold text-ink max-sm:text-lg">{cart.quoting && <Spinner className="h-4 w-4 text-brand" />}{money(q ? q.subtotal - q.discount : cart.localSubtotal)}</span>
            </p>
            <p className="mt-0.5 text-xs text-muted">{t('Inclusive of all taxes. Shipping calculated at checkout.')}</p>
            <Button className="mt-3.5 w-full !h-12 max-sm:!h-11 max-sm:!px-3" onClick={() => go('/checkout')}><Icon name="lock" className="h-4 w-4 shrink-0" /><span className="max-sm:hidden">{t('Proceed to checkout')}</span><span className="sm:hidden">{t('Checkout')}</span></Button>
            <button type="button" onClick={() => go('/cart')} className="mt-2.5 block w-full text-center text-sm font-semibold text-brand hover:underline max-sm:text-xs">{t('View bag and apply coupon')}</button>
          </div>
        </>
      )}
    </Drawer>
  )
}
