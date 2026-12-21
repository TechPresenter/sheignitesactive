import { useToast } from '../context/ToastContext'
import { money } from '../lib/format'
import { t } from '../i18n'
import { v } from './lib'
import { usePart } from './store'

/** One coupon code as a ticket; tapping copies the code. Its look is set under Offers → Coupon tickets. */
export default function Ticket({ coupon: c }) {
  const { success, error } = useToast()
  const s = usePart('offers', 'coupon_style')
  const d = (s && s.content) || {}
  const copy = async () => {
    try { await navigator.clipboard.writeText(c.code); success(t('Code {0} copied. Apply it in your bag.', { 0: c.code })) } catch { error(t('Your code is {0}', { 0: c.code })) }
  }
  const big = c.type === 'percent' ? `${Number(c.value)}%` : c.type === 'fixed' ? money(c.value) : t('FREE')
  const shape = d.shape || 'ticket'
  const main = d.bg || 'var(--color-brand)'
  const look = shape === 'dashed'
    ? { border: `1.5px dashed ${main}`, color: d.text || main, borderRadius: d.radius ?? 4 }
    : { background: d.bg2 ? `linear-gradient(120deg, ${main}, ${d.bg2})` : main, color: d.text || '#ffffff', borderRadius: d.radius ?? 4 }
  return (
    <button type="button" data-part="coupon_style" onClick={copy} aria-label={t('Copy coupon code {0}', { 0: c.code })} style={look} className={`bx-keep ${shape === 'ticket' ? 'ticket' : ''} flex h-[5.2rem] w-full items-stretch text-left transition-transform duration-200 hover:-translate-y-0.5`}>
      <span className="flex w-[66%] flex-col justify-center pl-4 pr-2">
        <span className="flex items-baseline gap-1.5"><span className="font-display text-[2.1rem] font-bold leading-none">{big}</span><span className="text-[0.7rem] font-light uppercase tracking-wider">{c.type === 'free_shipping' ? t('shipping') : t('off')}</span></span>
        <span className="mt-1 truncate text-[0.72rem] font-light opacity-90">{c.title || c.description}</span>
      </span>
      <span className="flex w-[34%] flex-col items-center justify-center gap-0.5 border-l border-dashed border-current px-1.5 text-center">
        <span className="text-[0.62rem] font-light leading-tight">{Number(c.min_order) > 0 ? t('Orders over {0}', { 0: money(c.min_order) }) : t('Any order')}</span>
        <span className="text-[0.7rem] font-semibold tracking-[0.14em]">{v(d, 'get') || t('GET')}</span>
        {d.barcode !== false && shape !== 'dashed' && <span className="barcode mt-0.5 block h-3.5 w-14" aria-hidden="true" />}
      </span>
    </button>
  )
}
