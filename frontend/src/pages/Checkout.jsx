import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import Icon from '../components/Icon'
import { CouponBox, Totals } from './Cart'
import { Breadcrumbs, Button, Checkbox, Collapse, EmptyState, Field, Notice, PillButton, Spinner } from '../components/ui'
import { api } from '../lib/api'
import { beginCheckout } from '../lib/analytics'
import DetectLocation from '../components/DetectLocation'
import PhoneInput, { phoneError } from '../components/PhoneInput'
import { pinLookup } from '../lib/geo'
import { digits, INDIAN_STATES, isEmail, isPhone, isPincode, money } from '../lib/format'
import { useTitle } from '../lib/hooks'
import { runPayment } from '../lib/payments'
import { useCart } from '../context/CartContext'
import { useAuth } from '../context/AuthContext'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'

const EMPTY = { name: '', email: '', phone: '', phone_country: 'IN', whatsapp_same: true, whatsapp: '', address1: '', address2: '', landmark: '', pincode: '', city: '', state: '' }
const GATEWAY_NAME = { cashfree: 'Cashfree', razorpay: 'Razorpay' }

function Step({ n, title, children, aside }) {
  return (
    <section className="rounded-2xl border border-line bg-surface p-4 md:p-6">
      <div className="mb-4 flex items-center justify-between gap-3">
        <h2 className="flex items-center gap-2.5 text-base font-bold md:text-lg"><span className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-brand text-xs font-bold text-white">{n}</span>{title}</h2>
        {aside}
      </div>
      {children}
    </section>
  )
}

/** Selectable tile (saved address, payment option). */
function Choice({ checked, onChange, title, text, right, icon, disabled, name }) {
  return (
    <label className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-all duration-200 ${checked ? 'border-brand bg-[color-mix(in_srgb,var(--color-brand)_5%,var(--color-surface))] shadow-[0_0_0_1px_var(--color-brand)]' : 'border-line hover:border-brand/60'} ${disabled ? 'cursor-not-allowed opacity-50' : ''}`}>
      <input type="radio" name={name} className="sr-only" checked={checked} onChange={onChange} disabled={disabled} />
      <span className={`mt-0.5 grid h-[1.1rem] w-[1.1rem] shrink-0 place-items-center rounded-full border-2 transition-colors ${checked ? 'border-brand' : 'border-muted'}`}>{checked && <span className="h-2 w-2 animate-pop rounded-full bg-brand" />}</span>
      <span className="min-w-0 flex-1">
        <span className="flex items-center gap-2 text-sm font-semibold text-ink">{icon && <Icon name={icon} className="h-4 w-4 shrink-0 text-brand" />}<span className="truncate">{title}</span></span>
        {text && <span className="mt-0.5 block text-xs leading-relaxed text-muted">{text}</span>}
      </span>
      {right && <span className="shrink-0 text-sm font-semibold text-ink">{right}</span>}
    </label>
  )
}

export default function Checkout() {
  useTitle(t('Checkout'))
  const cart = useCart()
  const { user, loading: authLoading } = useAuth()
  const { settings, feature, codEnabled, gateways, get } = useStore()
  // India only: the server refuses other countries until international delivery is built
  const international = false
  const { error: toastError } = useToast()
  const navigate = useNavigate()

  const [form, setForm] = useState(EMPTY)
  const [errors, setErrors] = useState({})
  const [addresses, setAddresses] = useState([])
  const [addressId, setAddressId] = useState('new')
  const [pinInfo, setPinInfo] = useState(null)
  const [areas, setAreas] = useState([])
  const [filled, setFilled] = useState([])
  // briefly highlight fields that were filled for the shopper
  const flash = (keys) => { setFilled(keys); setTimeout(() => setFilled([]), 1700) }
  const onLocated = (r) => {
    const keys = []
    setForm((f) => {
      const next = { ...f }
      const line = [r.address1, r.area].filter(Boolean).join(', ')
      if (line && !f.address1) { next.address1 = line; keys.push('address1') } else if (r.area && !f.address2) { next.address2 = r.area; keys.push('address2') }
      if (r.city) { next.city = r.city; keys.push('city') }
      if (r.state) { next.state = r.state; keys.push('state') }
      if (r.pincode) { next.pincode = r.pincode; keys.push('pincode') }
      return next
    })
    setErrors((er) => ({ ...er, address1: undefined, city: undefined, state: undefined, pincode: undefined }))
    flash(keys)
  }
  const [method, setMethod] = useState('')
  const [express, setExpress] = useState(false)
  const [note, setNote] = useState('')
  const [saveAddress, setSaveAddress] = useState(true)
  const [waOptin, setWaOptin] = useState(true)
  const [newsletter, setNewsletter] = useState(false)
  const [quote, setQuote] = useState(null)
  const [quoting, setQuoting] = useState(false)
  const [placing, setPlacing] = useState(false)
  const [formError, setFormError] = useState('')
  const [summaryOpen, setSummaryOpen] = useState(false)
  const placed = useRef(false)

  const set = (k) => (e) => { const v = e.target.value; setForm((f) => ({ ...f, [k]: v })); setErrors((er) => ({ ...er, [k]: undefined })) }

  // Analytics: checkout started (once per visit to this page)
  const began = useRef(false)
  useEffect(() => {
    if (began.current || !cart.lines.length) return
    began.current = true
    beginCheckout(cart.lines, cart.coupon)
  }, [cart.lines, cart.coupon])

  // Prefill from the signed-in customer and their saved addresses
  useEffect(() => {
    if (!user) return
    setForm((f) => ({ ...f, name: f.name || user.name || '', email: f.email || user.email || '', phone: f.phone || user.phone || '', phone_country: f.phone ? f.phone_country : (international && user.phone_country) || 'IN', whatsapp_same: f.whatsapp ? f.whatsapp_same : user.whatsapp_same !== false, whatsapp: f.whatsapp || (user.whatsapp_same === false && (user.whatsapp_country || 'IN') === 'IN' ? user.whatsapp || '' : '') }))
    api.get('/account/addresses').then((list) => {
      const arr = Array.isArray(list) ? list : []
      setAddresses(arr)
      const def = arr.find((a) => Number(a.is_default)) || arr[0]
      if (def) pickAddress(def)
    }).catch(() => {})
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user])

  const pickAddress = (a) => {
    setAddressId(String(a.id))
    setForm((f) => ({ ...f, name: a.name || f.name, phone: a.phone || f.phone, address1: a.address1 || '', address2: a.address2 || '', landmark: a.landmark || '', pincode: a.pincode || '', city: a.city || '', state: a.state || '' }))
    setErrors({})
  }
  const newAddress = () => { setAddressId('new'); setForm((f) => ({ ...f, address1: '', address2: '', landmark: '', pincode: '', city: '', state: '' })) }

  // Payment options available right now
  const codAllowed = codEnabled && (!pinInfo || pinInfo.cod !== false)
  const options = useMemo(() => {
    const preferred = settings.default_gateway
    const online = [...gateways].sort((a, b) => (a === preferred ? -1 : b === preferred ? 1 : 0))
    return [...online, ...(codEnabled ? ['cod'] : [])]
  }, [gateways, codEnabled, settings.default_gateway])
  useEffect(() => {
    if (!options.length) return
    if (!method || !options.includes(method) || (method === 'cod' && !codAllowed)) setMethod(options.find((o) => o !== 'cod' || codAllowed) || options[0])
  }, [options, method, codAllowed])

  // PIN serviceability, plus city / state auto-fill when those are still empty
  useEffect(() => {
    if (!isPincode(form.pincode)) { setPinInfo(null); setAreas([]); return undefined }
    let alive = true
    pinLookup(form.pincode).then((g) => {
      if (!alive || !g) return
      setAreas(g.areas)
      const filled = []
      setForm((f) => { const next = { ...f }; if (!f.city && g.city) { next.city = g.city; filled.push('city') } if (!f.state && g.state) { next.state = g.state; filled.push('state') } return next })
      if (filled.length) flash(filled)
    })
    api.get('/pincode/' + form.pincode).then((r) => alive && setPinInfo(r)).catch(() => alive && setPinInfo(null))
    return () => { alive = false }
  }, [form.pincode])

  // Authoritative totals for the chosen payment method and PIN
  const itemsKey = JSON.stringify(cart.items)
  useEffect(() => {
    if (!cart.items.length) { setQuote(null); return undefined }
    let alive = true
    setQuoting(true)
    const t = setTimeout(() => {
      api.post('/cart/quote', { items: cart.items, coupon: cart.coupon || null, payment_method: method === 'cod' ? 'cod' : 'online', express, pincode: isPincode(form.pincode) ? form.pincode : null })
        .then((q) => alive && setQuote(q)).catch(() => {}).finally(() => alive && setQuoting(false))
    }, 150)
    return () => { alive = false; clearTimeout(t) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [itemsKey, cart.coupon, method, express, form.pincode])

  // Abandoned-cart capture once we have a way to reach the shopper
  useEffect(() => {
    if (!isEmail(form.email) && !isPhone(form.phone)) return undefined
    const t = setTimeout(() => cart.sync({ email: form.email, phone: form.phone, name: form.name }), 1200)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [form.email, form.phone, form.name])

  const validate = () => {
    const e = {}
    if (form.name.trim().length < 2) e.name = t('Enter your full name.')
    if (!isEmail(form.email)) e.email = t('Enter a valid email address.')
    const phoneMsg = phoneError(form.phone_country, form.phone)
    if (phoneMsg) e.phone = t(phoneMsg)
    if (!form.whatsapp_same && form.whatsapp && !isPhone(form.whatsapp)) e.whatsapp = t('Enter a valid 10-digit mobile number.')
    if (form.address1.trim().length < 5) e.address1 = t('Enter your house / flat and street.')
    if (!isPincode(form.pincode)) e.pincode = t('Enter a valid 6-digit PIN code.')
    else if (pinInfo && pinInfo.serviceable === false) e.pincode = pinInfo.message || t('We do not deliver to this PIN code yet.')
    if (form.city.trim().length < 2) e.city = t('Enter your city.')
    if (!form.state) e.state = t('Select your state.')
    if (!method) e.method = t('Choose a payment method.')
    return e
  }

  const placeOrder = async (ev) => {
    if (ev) ev.preventDefault()
    if (placing) return
    setFormError('')
    const e = validate()
    setErrors(e)
    if (Object.keys(e).length) {
      setFormError(t('Please correct the highlighted fields.'))
      const first = document.querySelector('[data-err="1"]')
      if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); if (first.focus) first.focus({ preventScroll: true }) }
      return
    }
    setPlacing(true)
    try {
      const res = await api.post('/orders', {
        items: cart.items,
        coupon: cart.coupon || null,
        payment_method: method === 'cod' ? 'cod' : 'online',
        gateway: method === 'cod' ? undefined : method,
        express: Boolean(express && quote && quote.express),
        note: note.trim(),
        save_address: Boolean(user && saveAddress && addressId === 'new'),
        newsletter,
        whatsapp_optin: waOptin,
        cart_token: cart.getToken() || undefined,
        address: { ...form, name: form.name.trim(), email: form.email.trim(), phone: form.phone_country === 'IN' ? digits(form.phone).slice(-10) : digits(form.phone), phone_country: form.phone_country, whatsapp: form.whatsapp_same ? (form.phone_country === 'IN' ? digits(form.phone).slice(-10) : '') : digits(form.whatsapp).slice(-10), city: form.city.trim() },
      })
      const order = res.order
      placed.current = true
      cart.clear()
      if (!res.payment) { navigate(`/order/${order.order_no}?placed=1`, { replace: true }); return }
      let outcome = 'pending'
      try {
        const r = await runPayment(order.order_no, res.payment, { accent: get('theme_accent') || '#ca2329', storeName: settings.store_name })
        outcome = r.status
      } catch (payErr) {
        toastError(payErr.message)
      }
      navigate(`/order/${order.order_no}?placed=1${outcome === 'paid' ? '' : '&pay=' + outcome}`, { replace: true })
    } catch (err) {
      if (err.errors && !err.errors.quote) setErrors((x) => ({ ...x, ...err.errors }))
      setFormError(err.message)
      if (err.status === 409) cart.requote(cart.lines, cart.coupon)
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } finally {
      setPlacing(false)
    }
  }

  const fieldProps = (k) => ({ className: `field ${errors[k] ? 'err' : ''} ${filled.includes(k) ? 'just-filled' : ''}`, value: form[k], onChange: set(k), 'data-err': errors[k] ? '1' : undefined, 'aria-invalid': Boolean(errors[k]) })

  if (!cart.lines.length && !placed.current) {
    return <div className="container-x"><EmptyState icon="bag" title={t('Nothing to check out')} text={t('Your bag is empty. Add a few favourites and come back.')}><PillButton to="/shop">{t('Start shopping')}</PillButton></EmptyState></div>
  }

  if (!authLoading && !user && !feature('guest_checkout')) {
    return <div className="container-x"><EmptyState icon="user" title={t('Sign in to check out')} text={t('Create an account or sign in to place your order and track it later.')}><PillButton to="/account?next=/checkout">{t('Sign in or register')}</PillButton></EmptyState></div>
  }

  const total = quote ? quote.total : cart.localSubtotal
  const blocking = (quote && quote.errors) || []
  const online = options.filter((o) => o !== 'cod')

  const summary = (
    <>
      <ul className="divide-y divide-line">
        {cart.lines.map((l) => (
          <li key={`${l.product_id}:${l.variant_id}`} className="flex gap-3 py-3 first:pt-0">
            <span className="relative shrink-0">
              {l.image ? <img src={l.image} alt="" className="h-[4.5rem] w-14 rounded-lg bg-tile object-cover object-top" /> : <span className="block h-[4.5rem] w-14 rounded-lg bg-tile" />}
              <span className="absolute -right-1.5 -top-1.5 grid h-5 min-w-5 place-items-center rounded-full bg-night px-1 text-[0.65rem] font-bold text-white">{l.qty}</span>
            </span>
            <span className="min-w-0 flex-1">
              <span className="line-clamp-2 text-sm font-medium leading-snug text-ink">{l.name}</span>
              {(l.color || l.size) && <span className="mt-0.5 block text-xs text-muted">{[l.color, l.size ? `Size ${l.size}` : null].filter(Boolean).join(' · ')}</span>}
            </span>
            <span className="shrink-0 text-sm font-semibold text-ink">{money(l.price * l.qty)}</span>
          </li>
        ))}
      </ul>
      <div className="mt-4"><CouponBox compact /></div>
      <div className="mt-4 border-t border-line pt-4"><Totals quote={quote} fallbackSubtotal={cart.localSubtotal} showCod /></div>
    </>
  )

  const payLabel = method === 'cod' ? t('Place order') : t('Pay {0}', { 0: money(total) })

  return (
    <div className="bg-soft">
      <form onSubmit={placeOrder} noValidate className="container-x pb-32 pt-4 md:pt-5 lg:pb-12">
        <Breadcrumbs items={[{ label: t('Home'), to: '/' }, { label: t('Bag'), to: '/cart' }, { label: t('Checkout') }]} />
        <h1 className="mt-3 flex items-center gap-2 text-2xl font-bold text-ink md:text-[1.75rem]">{t('Checkout')} <span className="inline-flex items-center gap-1 rounded-full bg-surface px-2.5 py-1 text-xs font-semibold text-ok ring-1 ring-line"><Icon name="lock" className="h-3.5 w-3.5" />{t('100% secure')}</span></h1>

        {/* Mobile order summary toggle */}
        <div className="mt-4 overflow-hidden rounded-2xl border border-line bg-surface lg:hidden">
          <button type="button" onClick={() => setSummaryOpen((o) => !o)} aria-expanded={summaryOpen} className="flex w-full items-center justify-between gap-3 px-4 py-3.5 text-sm font-semibold text-ink">
            <span className="flex items-center gap-2"><Icon name="bag" className="h-4 w-4 text-brand" />{summaryOpen ? t('Hide') : t('Show')} {t('order summary')}<Icon name="chevron-down" className={`h-4 w-4 transition-transform duration-300 ${summaryOpen ? 'rotate-180' : ''}`} /></span>
            <span className="text-base font-bold">{money(total)}</span>
          </button>
          <Collapse open={summaryOpen}><div className="border-t border-line p-4">{summary}</div></Collapse>
        </div>

        <div className="mt-4 grid grid-cols-1 gap-5 lg:grid-cols-[1fr_24rem]">
          <div className="min-w-0 space-y-4">
            {formError && <Notice type="error">{formError}</Notice>}
            {blocking.length > 0 && <Notice type="warn"><ul className="space-y-1">{blocking.map((m, i) => <li key={i}>{m}</li>)}</ul></Notice>}

            <Step n="1" title={t('Contact details')} aside={!user && <Link to="/account?next=/checkout" className="shrink-0 text-xs font-semibold text-brand hover:underline"><span className="hidden sm:inline">{t('Have an account?')} </span>{t('Sign in')}</Link>}>
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <Field label={t('Email address')} error={errors.email} hint={t('For your order confirmation and invoice.')}><input type="email" name="email" autoComplete="email" inputMode="email" placeholder={t('you@example.com')} {...fieldProps('email')} /></Field>
                <Field label={t('Mobile number')} error={errors.phone} hint={t('For delivery updates.')}><PhoneInput country={form.phone_country} number={form.phone} locked={!international} error={errors.phone} onChange={(v) => { setForm((f) => ({ ...f, phone: v.number, phone_country: v.country })); setErrors((er) => ({ ...er, phone: undefined })) }} /></Field>
                <div className="sm:col-span-2">
                  <Checkbox checked={form.whatsapp_same} onChange={(e) => setForm((f) => ({ ...f, whatsapp_same: e.target.checked }))}><span className="inline-flex items-center gap-1.5"><Icon name="whatsapp" className="h-4 w-4 text-[#25d366]" />{t('My WhatsApp number is the same as my mobile')}</span></Checkbox>
                  <Collapse open={!form.whatsapp_same}><div className="max-w-sm pt-3"><Field label={t('WhatsApp number (optional)')} error={errors.whatsapp}><PhoneInput glyph="whatsapp" country="IN" locked number={form.whatsapp} error={errors.whatsapp} autoComplete="off" onChange={(v) => { setForm((f) => ({ ...f, whatsapp: v.number })); setErrors((er) => ({ ...er, whatsapp: undefined })) }} /></Field></div></Collapse>
                </div>
              </div>
              <div className="mt-4 space-y-2.5">
                <Checkbox checked={waOptin} onChange={(e) => setWaOptin(e.target.checked)}><span className="inline-flex items-center gap-1.5"><Icon name="whatsapp" className="h-4 w-4 text-[#25d366]" />{t('Send my order updates on WhatsApp')}</span></Checkbox>
                {feature('newsletter') && <Checkbox checked={newsletter} onChange={(e) => setNewsletter(e.target.checked)}>{t('Email me new drops and offers')}</Checkbox>}
              </div>
            </Step>

            <Step n="2" title={t('Delivery address')}>
              {addresses.length > 0 && (
                <div className="mb-5 grid grid-cols-1 gap-2.5 sm:grid-cols-2" role="radiogroup" aria-label={t('Saved addresses')}>
                  {addresses.map((a) => (
                    <Choice key={a.id} name="address" checked={addressId === String(a.id)} onChange={() => pickAddress(a)} title={`${a.name}${a.label ? ` · ${a.label}` : ''}`} text={`${a.address1}${a.address2 ? ', ' + a.address2 : ''}, ${a.city}, ${a.state} – ${a.pincode} · ${a.phone}`} />
                  ))}
                  <Choice name="address" checked={addressId === 'new'} onChange={newAddress} title={t('Use a new address')} icon="plus" />
                </div>
              )}
              <DetectLocation onFound={onLocated} className="mb-4" />
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <Field label={t('Full name')} error={errors.name} className="sm:col-span-2"><input name="name" autoComplete="name" placeholder={t('Name of the person receiving the order')} {...fieldProps('name')} /></Field>
                <Field label={t('House / flat, building, street')} error={errors.address1} className="sm:col-span-2"><input name="address-line1" autoComplete="address-line1" placeholder={t('Flat 12, Rose Apartments, MG Road')} {...fieldProps('address1')} /></Field>
                <Field label={t('Area / locality (optional)')} error={errors.address2}><input name="address-line2" autoComplete="address-line2" list="checkout-areas" {...fieldProps('address2')} /><datalist id="checkout-areas">{areas.map((a) => <option key={a} value={a} />)}</datalist></Field>
                <Field label={t('Landmark (optional)')} error={errors.landmark}><input placeholder={t('Near…')} autoComplete="off" {...fieldProps('landmark')} /></Field>
                <Field label={t('PIN code')} error={errors.pincode}>
                  <input name="postal-code" inputMode="numeric" maxLength={6} autoComplete="postal-code" placeholder={t('6-digit PIN')} {...fieldProps('pincode')} onChange={(e) => { const v = e.target.value.replace(/\D/g, ''); setForm((f) => ({ ...f, pincode: v })); setErrors((er) => ({ ...er, pincode: undefined })) }} />
                  {pinInfo && !errors.pincode && <span className={`mt-1 flex animate-fade-in items-start gap-1.5 text-xs font-medium ${pinInfo.serviceable ? 'text-ok' : 'text-danger'}`}><Icon name={pinInfo.serviceable ? 'check' : 'alert'} className="mt-0.5 h-3.5 w-3.5 shrink-0" strokeWidth={2.4} />{pinInfo.message}</span>}
                </Field>
                <Field label={t('City')} error={errors.city}><input name="address-level2" autoComplete="address-level2" {...fieldProps('city')} /></Field>
                <Field label={t('State')} error={errors.state} className="sm:col-span-2">
                  <span className="relative block">
                    <select name="address-level1" autoComplete="address-level1" {...fieldProps('state')} className={`field appearance-none pr-10 ${errors.state ? 'err' : ''} ${filled.includes('state') ? 'just-filled' : ''} ${form.state ? '' : 'text-muted'}`}>
                      <option value="">{t('Select state / union territory')}</option>
                      {INDIAN_STATES.map((s) => <option key={s} value={s}>{s}</option>)}
                    </select>
                    <Icon name="chevron-down" className="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink" />
                  </span>
                </Field>
              </div>
              {user && addressId === 'new' && <Checkbox className="mt-4" checked={saveAddress} onChange={(e) => setSaveAddress(e.target.checked)}>{t('Save this address to my account')}</Checkbox>}
              {quote && quote.express && (
                <div className="mt-5">
                  <p className="mb-2 text-sm font-semibold text-ink">{t('Delivery speed')}</p>
                  <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2" role="radiogroup" aria-label={t('Delivery speed')}>
                    <Choice name="speed" checked={!express} onChange={() => setExpress(false)} title={t('Standard')} text={settings.delivery_days ? t('About {0} business days after dispatch', { 0: settings.delivery_days }) : undefined} />
                    <Choice name="speed" checked={express} onChange={() => setExpress(true)} title={t('Express')} text={quote.express.days ? t('About {0} business days after dispatch', { 0: quote.express.days }) : undefined} right={`+ ${money(quote.express.fee)}`} />
                  </div>
                </div>
              )}
              <Field label={t('Order note (optional)')} className="mt-4"><textarea className="field min-h-20" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} placeholder={t('Delivery instructions, gift note…')} /></Field>
            </Step>

            <Step n="3" title={t('Payment')}>
              {options.length === 0 ? (
                <Notice type="warn">{t('Payments are being set up. Please check back shortly or contact us to place your order.')}</Notice>
              ) : (
                <div className="grid gap-2.5" role="radiogroup" aria-label={t('Payment method')} data-err={errors.method ? '1' : undefined}>
                  {online.map((o) => (
                    <Choice key={o} name="payment" checked={method === o} onChange={() => setMethod(o)} icon="lock" title={online.length > 1 ? t('Pay online · {0}', { 0: GATEWAY_NAME[o] || o }) : t('Pay online')} text={t('UPI, credit and debit cards, net banking and wallets. Secured by {0}.', { 0: GATEWAY_NAME[o] || o })} right={<span className="hidden gap-1 sm:flex">{['UPI', t('Cards'), t('Net banking')].map((b) => <span key={b} className="rounded-md bg-surface px-1.5 py-0.5 text-[0.62rem] font-semibold text-ink-soft ring-1 ring-line">{b}</span>)}</span>} />
                  ))}
                  {options.includes('cod') && <Choice name="payment" checked={method === 'cod'} onChange={() => setMethod('cod')} disabled={!codAllowed} icon="cash" title={t('Cash on delivery')} text={codAllowed ? t('Pay in cash or UPI when your order arrives.') : t('Not available for this PIN code. Please pay online.')} right={Number(settings.cod_fee) > 0 ? `+ ${money(settings.cod_fee)}` : 'Free'} />}
                  {errors.method && <p className="text-xs font-medium text-danger">{errors.method}</p>}
                </div>
              )}
              {method && method !== 'cod' && quote && Number(quote.shipping_fee) === 0 && <p className="mt-3 flex items-center gap-2 text-xs font-semibold text-ok"><Icon name="truck" className="h-4 w-4" />{t('Free shipping applied to this prepaid order.')}</p>}
            </Step>

            <p className="flex flex-wrap items-center justify-center gap-x-5 gap-y-1.5 py-1 text-xs text-muted">
              <span className="inline-flex items-center gap-1.5"><Icon name="shield" className="h-4 w-4 text-ok" />{t('Secure payments')}</span>
              <span className="inline-flex items-center gap-1.5"><Icon name="refresh" className="h-4 w-4 text-ok" />{get('return_window_days') || '7'}{t('-day easy exchange')}</span>
              <span className="inline-flex items-center gap-1.5"><Icon name="copy" className="h-4 w-4 text-ok" />{t('GST invoice on every order')}</span>
            </p>
          </div>

          <aside aria-label={t('Order summary')} className="hidden lg:block">
            <div className="sticky top-20 rounded-2xl border border-line bg-surface p-5">
              <h2 className="mb-4 flex items-center justify-between text-base font-bold">{t('Order summary')} {quoting && <Spinner className="h-4 w-4 text-brand" />}</h2>
              {summary}
              <Button type="submit" className="mt-4 w-full !h-12" loading={placing} disabled={options.length === 0 || blocking.length > 0}><Icon name="lock" className="h-4 w-4" />{payLabel}</Button>
              <p className="mt-3 text-center text-[0.7rem] leading-relaxed text-muted">{t('By placing your order you agree to our')} <Link to="/pages/terms-conditions" className="underline hover:text-brand">{t('Terms')}</Link>, <Link to="/pages/privacy-policy" className="underline hover:text-brand">{t('Privacy Policy')}</Link> {t('and')} <Link to="/pages/return-exchange-refund-policy" className="underline hover:text-brand">{t('Returns Policy')}</Link>.</p>
            </div>
          </aside>
        </div>

        {/* Mobile sticky pay bar */}
        <div className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-surface px-4 pt-2.5 shadow-lift lg:hidden" style={{ paddingBottom: 'max(0.625rem, env(safe-area-inset-bottom))' }}>
          <div className="flex items-center gap-4">
            <div><p className="text-[0.68rem] font-semibold text-muted">{t('You pay')}</p><p className="text-lg font-bold leading-tight text-ink">{money(total)}</p></div>
            <Button type="submit" className="flex-1 !h-12" loading={placing} disabled={options.length === 0 || blocking.length > 0}><Icon name="lock" className="h-4 w-4" />{method === 'cod' ? t('Place order') : t('Pay securely')}</Button>
          </div>
          <p className="mt-1.5 text-center text-[0.62rem] text-muted">{t('By ordering you agree to our')} <Link to="/pages/terms-conditions" className="underline">{t('Terms')}</Link> {t('and')} <Link to="/pages/return-exchange-refund-policy" className="underline">{t('Returns Policy')}</Link>.</p>
        </div>
      </form>
    </div>
  )
}
