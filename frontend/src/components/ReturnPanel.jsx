import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router'
import Icon from './Icon'
import { Button, Card, Checkbox, Field, Modal, Notice, PageLoader, QtyStepper } from './ui'
import { API, api, qs } from '../lib/api'
import { formatDate, money } from '../lib/format'
import { sendReturn } from '../lib/returns'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'

const variantText = (v) => [v.color, v.size].filter(Boolean).join(' · ')
const TONE = { completed: 'bg-ok-tint text-ok', rejected: 'bg-danger-tint text-danger', cancelled: 'bg-tile text-ink-soft' }

/** One statement per box; all must be ticked. */
const CONDITIONS = {
  mind: [
    'The items are unused, unworn and unwashed. I only tried them on over my own undergarments.',
    'The original tags, labels and packaging are intact, with no stains, odour, or makeup, deodorant or perfume marks.',
  ],
  fault: ['The details and photos I have given are accurate, and I will return the items as I received them.'],
}

function TypeChoice({ value, checked, onChange, title, text }) {
  return (
    <label className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand ${checked ? 'border-brand shadow-[0_0_0_1px_var(--color-brand)]' : 'border-line hover:border-brand/60'}`}>
      <input type="radio" name="return-type" value={value} className="sr-only" checked={checked} onChange={() => onChange(value)} />
      <span className={`mt-0.5 grid h-[1.1rem] w-[1.1rem] shrink-0 place-items-center rounded-full border-2 ${checked ? 'border-brand' : 'border-muted'}`}>{checked && <span className="h-2 w-2 rounded-full bg-brand" />}</span>
      <span><span className="block text-sm font-semibold text-ink">{title}</span><span className="mt-0.5 block text-xs text-muted">{text}</span></span>
    </label>
  )
}

function PhotoPicker({ photos, setPhotos, max, error }) {
  const urls = useMemo(() => photos.map((f) => URL.createObjectURL(f)), [photos])
  useEffect(() => () => urls.forEach((u) => URL.revokeObjectURL(u)), [urls])
  return (
    <div>
      <p className="text-sm font-semibold text-ink">{t('Photos (optional)')}</p>
      <p className="mt-0.5 text-xs text-muted">{t('Up to {0} photos. They help us decide faster when something is damaged or wrong. To send a video, contact us with your order number.', { 0: max })}</p>
      <div className="mt-2 flex flex-wrap gap-2.5">
        {urls.map((u, i) => (
          <span key={u} className="relative">
            <img src={u} alt={t('Photo {0}', { 0: i + 1 })} className="h-20 w-20 rounded-xl bg-tile object-cover" />
            <button type="button" onClick={() => setPhotos(photos.filter((_, x) => x !== i))} aria-label={t('Remove photo {0}', { 0: i + 1 })} className="absolute -right-2 -top-2 grid h-7 w-7 place-items-center rounded-full bg-night text-white"><Icon name="x" className="h-3.5 w-3.5" /></button>
          </span>
        ))}
        {photos.length < max && (
          <label className="grid h-20 w-20 cursor-pointer place-items-center rounded-xl border border-dashed border-line text-muted hover:border-brand hover:text-brand has-focus-visible:outline-2 has-focus-visible:outline-brand">
            <Icon name="plus" className="h-5 w-5" /><span className="sr-only">{t('Add photos')}</span>
            <input type="file" accept="image/jpeg,image/png,image/webp" multiple className="sr-only" onChange={(e) => { setPhotos([...photos, ...Array.from(e.target.files || [])].slice(0, max)); e.target.value = '' }} />
          </label>
        )}
      </div>
      {error && <p className="mt-1.5 text-xs font-medium text-danger" role="alert">{error}</p>}
    </div>
  )
}

function RequestForm({ orderNo, access, options, onDone, onClose }) {
  const { success } = useToast()
  const [type, setType] = useState('return')
  const [picked, setPicked] = useState({}) // id -> { qty, variant_id }
  const [reason, setReason] = useState('')
  const [details, setDetails] = useState('')
  const [photos, setPhotos] = useState([])
  const [agreed, setAgreed] = useState({})
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)

  const why = options.reasons.find((r) => r.key === reason)
  const fault = Boolean(why && why.store_fault)
  const statements = CONDITIONS[fault ? 'fault' : 'mind']
  const items = options.items
  const choices = (it) => it.exchange.filter((v) => fault || v.id !== it.variant_id)
  const clear = (key) => setErrors((er) => ({ ...er, [key]: undefined }))
  const toggle = (it) => { clear('items'); setPicked((p) => { const next = { ...p }; if (next[it.id]) delete next[it.id]; else next[it.id] = { qty: 1, variant_id: 0 }; return next }) }
  const set = (id, change) => { clear('items'); setPicked((p) => ({ ...p, [id]: { ...p[id], ...change } })) }

  const goods = items.reduce((sum, it) => sum + (picked[it.id] ? it.unit_value * picked[it.id].qty : 0), 0)
  const shipping = fault ? 0 : Math.min(options.return_shipping_fee, goods)

  const submit = async (e) => {
    e.preventDefault()
    const er = {}
    if (!Object.keys(picked).length) er.items = t('Choose at least one item.')
    else if (type === 'exchange' && items.some((it) => picked[it.id] && !choices(it).some((v) => v.id === picked[it.id].variant_id && v.stock >= picked[it.id].qty))) er.items = t('Choose a size for every item you want to exchange.')
    if (!reason) er.reason = t('Choose a reason.')
    if (!details.trim() && (fault || reason === 'other')) er.details = t('Tell us what is wrong so we can help.')
    if (!statements.every((s) => agreed[s])) er.conditions = t('Please tick every statement to continue.')
    setErrors(er)
    setMessage('')
    if (Object.keys(er).length) { setMessage(t('Please correct the highlighted fields.')); return }
    setBusy(true)
    try {
      const res = await sendReturn(orderNo, { type, reason, details: details.trim(), conditions: true, items: Object.entries(picked).map(([id, v]) => ({ id: Number(id), qty: v.qty, variant_id: type === 'exchange' ? v.variant_id : null })) }, photos, access)
      success(t('Request {0} sent. We will email you soon.', { 0: res.return_no }))
      onDone(res.order)
    } catch (err) {
      setErrors(err.errors || {})
      setMessage(err.message)
    } finally { setBusy(false) }
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-5">
      <fieldset>
        <legend className="mb-2 text-sm font-semibold text-ink">{t('What would you like?')}</legend>
        <div className="grid gap-2.5 sm:grid-cols-2">
          <TypeChoice value="return" checked={type === 'return'} onChange={setType} title={t('Return for a refund')} text={t('Send the items back and get your money back.')} />
          <TypeChoice value="exchange" checked={type === 'exchange'} onChange={setType} title={t('Exchange for another size')} text={t('Same product, while it is in stock.')} />
        </div>
      </fieldset>

      <Field label={t('Reason')} error={errors.reason}>
        <select className={`field ${errors.reason ? 'err' : ''}`} value={reason} onChange={(e) => { setReason(e.target.value); clear('reason'); clear('details'); clear('conditions') }}>
          <option value="">{t('Choose a reason')}</option>
          {options.reasons.map((r) => <option key={r.key} value={r.key}>{t(r.label)}</option>)}
        </select>
      </Field>

      <fieldset>
        <legend className="text-sm font-semibold text-ink">{t('Which items?')}</legend>
        <ul className="mt-1 divide-y divide-line">
          {items.map((it) => {
            const sel = picked[it.id]
            const sizes = choices(it)
            return (
              <li key={it.id} className={`py-3 ${it.available < 1 ? 'opacity-60' : ''}`}>
                <div className="flex items-start gap-3">
                  <label className="flex min-w-0 flex-1 cursor-pointer items-start gap-3">
                    <input type="checkbox" className="mt-1 h-5 w-5 shrink-0 accent-[var(--color-brand)]" checked={Boolean(sel)} disabled={it.available < 1} onChange={() => toggle(it)} />
                    {it.image && <img src={it.image} alt="" className="h-16 w-12 shrink-0 rounded-lg bg-tile object-cover object-top" />}
                    <span className="min-w-0"><span className="block text-sm font-medium leading-snug text-ink">{it.name}</span><span className="block text-xs text-muted">{variantText(it)}</span>{it.available < 1 && <span className="block text-xs text-muted">{t('Already requested')}</span>}</span>
                  </label>
                  {sel && it.available > 1 && <QtyStepper size="sm" value={sel.qty} min={1} max={it.available} onChange={(qty) => set(it.id, { qty })} />}
                </div>
                {sel && type === 'exchange' && (sizes.length ? (
                  <label className="mt-2.5 block pl-8 text-xs font-semibold text-ink-soft">{t('Exchange for')}
                    <select className="field mt-1" value={sel.variant_id || ''} onChange={(e) => set(it.id, { variant_id: Number(e.target.value) })}>
                      <option value="">{t('Choose size and colour')}</option>
                      {sizes.map((v) => <option key={v.id} value={v.id} disabled={v.stock < sel.qty}>{variantText(v)}{v.stock < sel.qty ? ` (${t('not enough in stock')})` : ''}</option>)}
                    </select>
                  </label>
                ) : <p className="mt-2 pl-8 text-xs text-danger">{t('No other size is in stock. Choose a refund instead.')}</p>)}
              </li>
            )
          })}
        </ul>
        {errors.items && <p className="text-xs font-medium text-danger" role="alert">{errors.items}</p>}
      </fieldset>

      <Field label={fault || reason === 'other' ? t('What is wrong?') : t('Anything else we should know? (optional)')} error={errors.details}>
        <textarea className={`field min-h-20 ${errors.details ? 'err' : ''}`} maxLength={1000} value={details} onChange={(e) => { setDetails(e.target.value); clear('details') }} />
      </Field>

      <PhotoPicker photos={photos} setPhotos={(list) => { clear('photos'); setPhotos(list) }} max={options.max_photos} error={errors.photos} />

      <fieldset className="space-y-2.5 rounded-xl bg-tile p-4">
        <legend className="sr-only">{t('Please confirm')}</legend>
        {statements.map((s) => <Checkbox key={s} checked={Boolean(agreed[s])} onChange={(e) => { clear('conditions'); setAgreed((a) => ({ ...a, [s]: e.target.checked })) }}>{t(s)}</Checkbox>)}
        {errors.conditions && <p className="text-xs font-medium text-danger" role="alert">{errors.conditions}</p>}
      </fieldset>

      {type === 'return' && goods > 0 && (
        <div className="text-sm">
          <dl className="space-y-1.5">
            <div className="flex justify-between"><dt className="text-ink-soft">{t('Value of these items')}</dt><dd className="font-semibold text-ink">{money(goods)}</dd></div>
            {shipping > 0 && <div className="flex justify-between"><dt className="text-ink-soft">{t('Return shipping')}</dt><dd className="font-semibold text-ink">−{money(shipping)}</dd></div>}
            <div className="flex justify-between border-t border-line pt-1.5"><dt className="font-bold text-ink">{t('Estimated refund')}</dt><dd className="font-bold text-ink">{money(goods - shipping)}</dd></div>
          </dl>
          <p className="mt-2 text-xs leading-relaxed text-muted">
            {t('We start the refund within {0} business days after we receive and check the items.', { 0: options.refund_days })}{' '}
            {options.cod ? t('You paid cash on delivery, so we will contact you for a UPI ID or bank account. We never ask for a PIN, OTP or password.') : t('It goes back to the way you paid.')}
          </p>
        </div>
      )}

      {message && <Notice type="error">{message}</Notice>}
      <div className="flex gap-3">
        <Button type="button" variant="soft" className="flex-1" onClick={onClose}>{t('Not now')}</Button>
        <Button type="submit" className="flex-1" loading={busy}>{t('Send request')}</Button>
      </div>
      <p className="text-center text-xs text-muted">{t('Read the full')} <Link to="/pages/return-exchange-refund-policy" target="_blank" className="font-semibold text-brand underline">{t('return and refund policy')}</Link></p>
    </form>
  )
}

function Request({ r, onCancel, busy }) {
  return (
    <li className="py-4 first:pt-0 last:pb-0">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm font-bold text-ink">{r.type === 'exchange' ? t('Exchange') : t('Return')} {r.return_no}</p>
        <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${TONE[r.status] || 'bg-warn-tint text-warn'}`}>{t(r.status_label)}</span>
      </div>
      <p className="mt-1 text-xs text-muted">{t(r.reason)} · {formatDate(r.created_at)}</p>
      <ul className="mt-2 space-y-0.5 text-sm text-ink-soft">
        {r.items.map((i, n) => <li key={n}>{i.name} ({variantText(i)}) × {i.qty}{r.type === 'exchange' && ` → ${variantText({ size: i.exchange_size, color: i.exchange_color })}`}{i.accepted !== null && i.accepted < i.qty ? ` · ${t('{0} accepted', { 0: i.accepted })}` : ''}</li>)}
      </ul>
      {r.message && <p className="mt-2 whitespace-pre-line rounded-xl bg-tile p-3 text-sm text-ink-soft">{r.message}</p>}
      <ol className="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-xs">
        {r.timeline.map((s) => <li key={s.key} className={`flex items-center gap-1.5 ${s.at ? 'font-semibold text-ink' : 'text-muted'}`}><Icon name={s.at ? (s.key === 'rejected' || s.key === 'cancelled' ? 'x' : 'check') : 'clock'} className={`h-3.5 w-3.5 ${s.at ? 'text-ok' : ''}`} strokeWidth={2.4} />{t(s.label)}{s.at && <span className="font-normal text-muted">{formatDate(s.at)}</span>}</li>)}
      </ol>
      {r.awb && !['completed', 'rejected', 'cancelled'].includes(r.status) && <p className="mt-2 text-xs text-muted">{t('Pickup by {0}', { 0: r.courier })} · {r.tracking_url ? <a href={r.tracking_url} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand hover:underline">{r.awb}</a> : r.awb}</p>}
      {r.exchange && <p className="mt-2 text-xs text-muted">{t('Replacement sent with {0}', { 0: r.exchange.courier })} · {r.exchange.tracking_url ? <a href={r.exchange.tracking_url} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand hover:underline">{r.exchange.tracking_no}</a> : r.exchange.tracking_no}</p>}
      {r.can_cancel && <button type="button" disabled={busy} onClick={() => onCancel(r.return_no)} className="mt-2 min-h-10 text-sm font-semibold text-brand underline-offset-2 hover:underline disabled:opacity-50">{t('Cancel this request')}</button>}
    </li>
  )
}

/** Returns, refunds and credit notes of one order, with the request form. Shows nothing until it is relevant. */
export default function ReturnPanel({ order, access = {}, onChange }) {
  const { success, error } = useToast()
  const [open, setOpen] = useState(false)
  const [options, setOptions] = useState(null)
  const [busy, setBusy] = useState(false)
  const returns = order.returns || []
  const refunds = order.refunds || []
  const notes = order.credit_notes || []
  if (!order.can_return && !returns.length && !refunds.length && !order.return_until) return null

  const start = async () => {
    setOpen(true)
    setOptions(null)
    try { setOptions(await api.get(`/orders/${order.order_no}/returns${qs(access)}`)) } catch (e) { setOpen(false); error(e.message) }
  }
  const cancel = async (no) => {
    if (!window.confirm(t('Cancel this request?'))) return
    setBusy(true)
    try {
      const o = await api.post(`/orders/${order.order_no}/returns/${no}/cancel`, access)
      if (onChange) onChange(o)
      success(t('Your request has been cancelled.'))
    } catch (e) { error(e.message) } finally { setBusy(false) }
  }

  return (
    <Card className="p-4 md:p-6" aria-label={t('Returns and refunds')}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-base font-bold">{t('Returns and refunds')}</h2>
          {order.return_until && <p className="mt-0.5 text-sm text-muted">{new Date(order.return_until.replace(' ', 'T')) > new Date() ? t('You can request a return or exchange until {0}.', { 0: formatDate(order.return_until) }) : t('The return window closed on {0}.', { 0: formatDate(order.return_until) })}</p>}
        </div>
        {order.can_return && <Button variant="outline" onClick={start}><Icon name="refresh" className="h-4 w-4" />{t('Return or exchange')}</Button>}
      </div>
      {returns.length > 0 && <ul className="mt-4 divide-y divide-line border-t border-line pt-4">{returns.map((r) => <Request key={r.return_no} r={r} onCancel={cancel} busy={busy} />)}</ul>}
      {refunds.length > 0 && (
        <ul className="mt-4 space-y-2 border-t border-line pt-4 text-sm">
          {refunds.map((r) => (
            <li key={r.refund_no} className="flex flex-wrap items-baseline justify-between gap-x-4">
              <span className="text-ink-soft">{r.status === 'done' ? t('Refunded on {0}', { 0: formatDate(r.done_at) }) : t('Refund being processed')}{r.reference ? ` · ${t('Ref')} ${r.reference}` : ''}</span><strong className="text-ink">{money(r.amount)}</strong>
            </li>
          ))}
          {refunds.some((r) => r.status !== 'done') && <li className="text-xs text-muted">{t('We aim to start refunds within {0} business days. Your bank may need more time to show it.', { 0: order.refund_days })}</li>}
        </ul>
      )}
      {notes.length > 0 && <div className="mt-3 flex flex-wrap gap-x-5 gap-y-1">{notes.map((n) => <a key={n.id} href={`${API}/orders/${order.order_no}/credit-notes/${n.id}${qs({ ...access, format: 'pdf' })}`} download className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand hover:underline"><Icon name="download" className="h-4 w-4" />{t('Credit note {0}', { 0: n.note_no })}</a>)}</div>}

      <Modal open={open} onClose={() => setOpen(false)} title={t('Return or exchange')} wide>
        {!options ? <PageLoader /> : options.open
          ? <RequestForm orderNo={order.order_no} access={access} options={options} onClose={() => setOpen(false)} onDone={(o) => { setOpen(false); if (onChange) onChange(o) }} />
          : <Notice type="warn">{t(options.message)}</Notice>}
      </Modal>
    </Card>
  )
}
