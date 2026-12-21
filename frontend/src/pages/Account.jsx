import { useEffect, useState } from 'react'
import { Link, NavLink, useNavigate, useParams, useSearchParams } from 'react-router'
import Icon from '../components/Icon'
import { StatusBadge } from '../components/OrderView'
import { Breadcrumbs, Button, Card, Checkbox, EmptyState, Field, Modal, Notice, PageLoader, PillButton, Reveal } from '../components/ui'
import { api } from '../lib/api'
import DetectLocation from '../components/DetectLocation'
import { pinLookup } from '../lib/geo'
import { formatDate, INDIAN_STATES, isPhone, isPincode, money, PAYMENT_LABEL } from '../lib/format'
import { useAsync, useTitle } from '../lib/hooks'
import { useAuth } from '../context/AuthContext'
import { useStore } from '../context/StoreContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'
import AuthPanel, { PasswordField } from './account/AuthPanel'
import Profile, { Avatar, Preferences, SetPasswordCard } from './account/Profile'

/* ------------------------------------------------------------ Auth UI */
function ResetPanel() {
  const auth = useAuth()
  const navigate = useNavigate()
  const { success } = useToast()
  const [sp] = useSearchParams()
  const token = sp.get('token') || ''
  const [password, setPassword] = useState('')
  const [confirm, setConfirm] = useState('')
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    const errs = {}
    if (password.length < 8) errs.password = t('Use at least 8 characters.')
    if (password !== confirm) errs.confirm = t('Passwords do not match.')
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    try {
      const u = await api.post('/auth/reset', { token, password })
      auth.setUser(u)
      success(t('Password updated. You are signed in.'))
      navigate('/account', { replace: true })
    } catch (err) { setErrors({ ...(err.errors || {}), form: err.message }) } finally { setBusy(false) }
  }

  return (
    <div className="bg-soft">
      <div className="container-x py-10">
        <Card as="div" className="mx-auto max-w-md animate-fade-up p-6 shadow-soft">
          <h1 className="text-xl font-bold">{t('Choose a new password')}</h1>
          {!token ? (
            <><Notice type="error" className="mt-4">{t('This reset link is incomplete. Please request a new one.')}</Notice><PillButton to="/account" className="mt-5">{t('Back to sign in')}</PillButton></>
          ) : (
            <form onSubmit={submit} noValidate className="mt-5 space-y-4">
              <PasswordField label={t('New password')} error={errors.password} value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="new-password" meter />
              <PasswordField label={t('Confirm password')} error={errors.confirm} value={confirm} onChange={(e) => setConfirm(e.target.value)} autoComplete="new-password" />
              {errors.form && <Notice type="error">{errors.form}</Notice>}
              <Button type="submit" className="w-full" loading={busy}>{t('Update password')}</Button>
            </form>
          )}
        </Card>
      </div>
    </div>
  )
}

/* ------------------------------------------------------------- Orders */
function Orders() {
  const { data, loading, error } = useAsync((signal) => api.get('/account/orders', { signal }), [])
  if (loading) return <div className="space-y-3" aria-hidden="true">{[0, 1, 2].map((i) => <div key={i} className="skeleton h-36 rounded-2xl" />)}</div>
  if (error) return <Notice type="error">{error.message}</Notice>
  const orders = data || []
  if (!orders.length) return <Card as="div"><EmptyState icon="package" title={t('No orders yet')} text={t('When you place an order it will show up here.')}><PillButton to="/shop">{t('Start shopping')}</PillButton></EmptyState></Card>
  return (
    <Reveal stagger as="ul" className="space-y-3">
      {orders.map((o) => (
        <li key={o.order_no} className="lift rounded-2xl border border-line bg-surface p-4 md:p-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <p className="text-base font-bold tracking-wide text-ink">{o.order_no}</p>
              <p className="text-xs text-muted">{formatDate(o.created_at)} · {t(PAYMENT_LABEL[o.payment_status] || o.payment_status)}</p>
              {o.return_status && <p className="text-xs font-semibold text-ink-soft">{o.return_status.type === 'exchange' ? t('Exchange requested') : t('Return requested')}</p>}
            </div>
            <div className="flex items-center gap-3"><StatusBadge status={o.status} /><span className="text-base font-bold text-ink">{money(o.total)}</span></div>
          </div>
          <div className="mt-3.5 flex items-center gap-3">
            <div className="flex shrink-0 -space-x-3">
              {(o.items || []).slice(0, 3).map((it, i) => it.image ? <img key={i} src={it.image} alt="" loading="lazy" className="h-14 w-12 rounded-lg bg-tile object-cover object-top ring-2 ring-surface" /> : <span key={i} className="h-14 w-12 rounded-lg bg-tile ring-2 ring-surface" />)}
            </div>
            <p className="line-clamp-2 min-w-0 flex-1 text-sm leading-snug text-ink-soft sm:line-clamp-1">{(o.items || []).map((it) => `${it.name}${it.qty > 1 ? ' × ' + it.qty : ''}`).join(', ')}</p>
            <Link to={`/order/${o.order_no}`} className="group inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border border-brand px-4 text-sm font-bold text-brand transition-colors hover:bg-brand hover:text-white">{t('View')}<Icon name="arrow-right" className="nudge h-4 w-4" /></Link>
          </div>
          {o.can_return && <Link to={`/order/${o.order_no}`} className="mt-3 inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand hover:underline"><Icon name="refresh" className="h-4 w-4" />{t('Return or exchange')}</Link>}
          {o.tracking_no && <p className="mt-3 flex flex-wrap items-center gap-2 border-t border-line pt-3 text-xs text-muted"><Icon name="truck" className="h-4 w-4 text-brand" />{o.courier} · {o.tracking_no}{o.tracking_url && <a href={o.tracking_url} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand hover:underline">{t('Track shipment')}</a>}</p>}
        </li>
      ))}
    </Reveal>
  )
}

/* ---------------------------------------------------------- Addresses */
const BLANK_ADDR = { id: 0, label: 'Home', name: '', phone: '', address1: '', address2: '', landmark: '', city: '', state: '', pincode: '', is_default: false }

function Addresses() {
  const { user } = useAuth()
  const { success, error: toastError } = useToast()
  const [list, setList] = useState(null)
  const [edit, setEdit] = useState(null)
  const [removing, setRemoving] = useState(null)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const [filled, setFilled] = useState([])
  const [areas, setAreas] = useState([])
  const flash = (keys) => { setFilled(keys); setTimeout(() => setFilled([]), 1700) }
  // PIN auto-fill: city and state when they are still empty, localities as suggestions
  const editPin = edit ? edit.pincode : ''
  useEffect(() => {
    if (!isPincode(editPin)) { setAreas([]); return undefined }
    let alive = true
    pinLookup(editPin).then((g) => {
      if (!alive || !g) return
      setAreas(g.areas)
      const keys = []
      setEdit((a) => { if (!a) return a; const next = { ...a }; if (!a.city && g.city) { next.city = g.city; keys.push('city') } if (!a.state && g.state) { next.state = g.state; keys.push('state') } return next })
      if (keys.length) flash(keys)
    })
    return () => { alive = false }
  }, [editPin])

  const load = () => api.get('/account/addresses').then((l) => setList(Array.isArray(l) ? l : [])).catch(() => setList([]))
  useEffect(() => { load() }, [])
  const set = (k) => (e) => { const v = e.target.type === 'checkbox' ? e.target.checked : e.target.value; setEdit((x) => ({ ...x, [k]: v })); setErrors((x) => ({ ...x, [k]: undefined })) }

  const save = async (e) => {
    e.preventDefault()
    const errs = {}
    if (edit.name.trim().length < 2) errs.name = t('Enter a name.')
    if (!isPhone(edit.phone)) errs.phone = t('Enter a valid 10-digit mobile number.')
    if (edit.address1.trim().length < 5) errs.address1 = t('Enter the address.')
    if (!edit.city.trim()) errs.city = t('Enter the city.')
    if (!edit.state) errs.state = t('Select a state.')
    if (!isPincode(edit.pincode)) errs.pincode = t('Enter a valid 6-digit PIN code.')
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    try {
      await api.post('/account/addresses', { ...edit, id: edit.id || undefined, phone: String(edit.phone).replace(/\D/g, '').slice(-10), is_default: edit.is_default ? 1 : 0 })
      success(t('Address saved.'))
      setEdit(null)
      load()
    } catch (err) { setErrors({ ...(err.errors || {}), form: err.message }) } finally { setBusy(false) }
  }
  const remove = async () => {
    try { await api.del('/account/addresses/' + removing.id); success(t('Address removed.')); load() } catch (err) { toastError(err.message) } finally { setRemoving(null) }
  }

  if (!list) return <div className="grid grid-cols-1 gap-3 sm:grid-cols-2" aria-hidden="true">{[0, 1].map((i) => <div key={i} className="skeleton h-40 rounded-2xl" />)}</div>
  const fp = (k) => ({ className: `field ${errors[k] ? 'err' : ''} ${filled.includes(k) ? 'just-filled' : ''}`, value: edit[k] || '', onChange: set(k) })
  const onLocated = (r) => {
    const keys = []
    setEdit((a) => {
      if (!a) return a
      const next = { ...a }
      const line = [r.address1, r.area].filter(Boolean).join(', ')
      if (line && !a.address1) { next.address1 = line; keys.push('address1') } else if (r.area && !a.address2) { next.address2 = r.area; keys.push('address2') }
      if (r.city) { next.city = r.city; keys.push('city') }
      if (r.state) { next.state = r.state; keys.push('state') }
      if (r.pincode) { next.pincode = r.pincode; keys.push('pincode') }
      return next
    })
    flash(keys)
  }
  return (
    <>
      <Reveal stagger className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        {list.map((a) => (
          <div key={a.id} className="rounded-2xl border border-line bg-surface p-5">
            <div className="flex items-center justify-between gap-2">
              <p className="flex items-center gap-2 text-sm font-semibold text-ink"><Icon name={/work|office/i.test(a.label || '') ? 'package' : 'home'} className="h-4 w-4 text-brand" />{a.label || t('Address')}</p>
              {Number(a.is_default) ? <span className="rounded-full bg-ok-tint px-2.5 py-0.5 text-[0.68rem] font-semibold text-ok">{t('Default')}</span> : null}
            </div>
            <address className="mt-2.5 text-sm not-italic leading-relaxed text-ink-soft"><strong className="font-semibold text-ink">{a.name}</strong><br />{a.address1}{a.address2 ? `, ${a.address2}` : ''}<br />{a.city}, {a.state} – {a.pincode}<br />{a.phone}</address>
            <div className="mt-3.5 flex gap-4 border-t border-line pt-3 text-sm font-semibold">
              <button type="button" onClick={() => { setErrors({}); setEdit({ ...BLANK_ADDR, ...a, is_default: Boolean(Number(a.is_default)) }) }} className="flex items-center gap-1.5 text-brand hover:underline"><Icon name="edit" className="h-4 w-4" />{t('Edit')}</button>
              <button type="button" onClick={() => setRemoving(a)} className="flex items-center gap-1.5 text-muted hover:text-danger"><Icon name="trash" className="h-4 w-4" />{t('Remove')}</button>
            </div>
          </div>
        ))}
        <button type="button" onClick={() => { setErrors({}); setEdit({ ...BLANK_ADDR, name: user.name || '', phone: user.phone || '' }) }} className="grid min-h-40 place-items-center rounded-2xl border-2 border-dashed border-line bg-surface text-sm font-semibold text-ink-soft transition-colors hover:border-brand hover:text-brand">
          <span className="flex flex-col items-center gap-2.5"><span className="grid h-11 w-11 place-items-center rounded-full bg-tile text-brand"><Icon name="plus" /></span>{t('Add a new address')}</span>
        </button>
      </Reveal>

      <Modal open={Boolean(edit)} onClose={() => setEdit(null)} title={edit && edit.id ? t('Edit address') : t('New address')} wide>
        {edit && (
          <form onSubmit={save} noValidate className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <DetectLocation onFound={onLocated} className="sm:col-span-2" />
            <Field label={t('Label')}><input placeholder={t('Home, Work…')} maxLength={40} {...fp('label')} /></Field>
            <Field label={t('Full name')} error={errors.name}><input autoComplete="name" {...fp('name')} /></Field>
            <Field label={t('Mobile number')} error={errors.phone}><input type="tel" inputMode="numeric" autoComplete="tel-national" maxLength={14} {...fp('phone')} /></Field>
            <Field label={t('PIN code')} error={errors.pincode}><input inputMode="numeric" autoComplete="postal-code" maxLength={6} {...fp('pincode')} /></Field>
            <Field label={t('House / flat, building, street')} error={errors.address1} className="sm:col-span-2"><input autoComplete="address-line1" {...fp('address1')} /></Field>
            <Field label={t('Area / locality (optional)')}><input autoComplete="address-line2" list="account-areas" {...fp('address2')} /><datalist id="account-areas">{areas.map((a) => <option key={a} value={a} />)}</datalist></Field>
            <Field label={t('Landmark (optional)')}><input {...fp('landmark')} /></Field>
            <Field label={t('City')} error={errors.city}><input autoComplete="address-level2" {...fp('city')} /></Field>
            <Field label={t('State')} error={errors.state}>
              <select autoComplete="address-level1" {...fp('state')}><option value="">{t('Select state')}</option>{INDIAN_STATES.map((s) => <option key={s}>{s}</option>)}</select>
            </Field>
            <Checkbox className="sm:col-span-2" checked={Boolean(edit.is_default)} onChange={set('is_default')}>{t('Make this my default address')}</Checkbox>
            {errors.form && <Notice type="error" className="sm:col-span-2">{errors.form}</Notice>}
            <div className="flex gap-3 sm:col-span-2"><Button variant="soft" className="flex-1" onClick={() => setEdit(null)}>{t('Cancel')}</Button><Button type="submit" className="flex-1" loading={busy}>{t('Save address')}</Button></div>
          </form>
        )}
      </Modal>

      <Modal open={Boolean(removing)} onClose={() => setRemoving(null)} title={t('Remove this address?')}>
        {removing && <p className="text-sm text-ink-soft">{removing.address1}, {removing.city} – {removing.pincode}</p>}
        <div className="mt-5 flex gap-3"><Button variant="soft" className="flex-1" onClick={() => setRemoving(null)}>{t('Keep')}</Button><Button variant="danger" className="flex-1" onClick={remove}>{t('Remove')}</Button></div>
      </Modal>
    </>
  )
}

/* ------------------------------------------------------------ Profile */
const TABS = [['orders', 'My orders', 'package', 'Orders'], ['addresses', 'Saved addresses', 'pin', 'Addresses'], ['profile', 'Profile and password', 'user', 'Profile'], ['preferences', 'Preferences', 'spark', 'Preferences']]

export default function Account() {
  const { view } = useParams()
  const { user, loading, logout } = useAuth()
  const { feature } = useStore()
  const navigate = useNavigate()
  const { toast } = useToast()
  useTitle(user ? t('My account') : t('Sign in'))

  if (view === 'reset') return <ResetPanel />
  if (loading) return <div className="py-16"><PageLoader /></div>
  if (!user) return <AuthPanel initial={view === 'register' ? 'register' : 'login'} />

  const tab = TABS.some(([k]) => k === view) ? view : 'orders'
  const title = t((TABS.find(([k]) => k === tab) || TABS[0])[1])
  const item = (on) => `flex min-w-0 flex-col items-center justify-center gap-1.5 rounded-xl px-1 py-2.5 text-center text-[0.7rem] font-semibold leading-tight transition-colors lg:flex-row lg:justify-start lg:gap-2.5 lg:whitespace-nowrap lg:px-3.5 lg:text-left lg:text-sm ${on ? 'bg-[color-mix(in_srgb,var(--color-brand)_10%,var(--color-surface))] text-brand' : 'text-ink-soft hover:text-brand lg:hover:bg-tile'}`
  const lbl = (long, short) => <><span className="max-w-full truncate lg:hidden">{t(short)}</span><span className="hidden lg:inline">{t(long)}</span></>
  return (
    <div className="bg-soft">
      <div className="container-x pb-12 pt-4 md:pt-5">
        <Breadcrumbs items={[{ label: t('Home'), to: '/' }, { label: t('My account'), to: tab === 'orders' ? undefined : '/account' }, ...(tab === 'orders' ? [] : [{ label: title }])]} />
        <div className="mt-4 grid grid-cols-1 gap-5 lg:grid-cols-[16.5rem_minmax(0,1fr)]">
          <aside className="min-w-0" aria-label={t('Account menu')}>
            <div className="lg:sticky lg:top-20">
              <Card as="div" className="hidden p-4 lg:block">
                <div className="flex items-center gap-3">
                  <Avatar user={user} />
                  <div className="min-w-0"><p className="truncate text-sm font-bold text-ink">{user.name}</p><p className="truncate text-xs text-muted">{user.email}</p></div>
                </div>
              </Card>
              <nav className="grid grid-cols-4 gap-1 rounded-2xl border border-line bg-surface p-1.5 lg:mt-3 lg:flex lg:flex-col lg:p-2">
                {TABS.map(([k, l, icon, short]) => <NavLink key={k} to={`/account/${k}`} className={() => item(tab === k)}><Icon name={icon} className="h-5 w-5 shrink-0 lg:h-[1.1rem] lg:w-[1.1rem]" />{lbl(l, short)}</NavLink>)}
                {feature('wishlist') && <Link to="/wishlist" className={item(false)}><Icon name="heart" className="h-5 w-5 shrink-0 lg:h-[1.1rem] lg:w-[1.1rem]" />{lbl('Wishlist', 'Wishlist')}</Link>}
                <Link to="/track" className={item(false)}><Icon name="truck" className="h-5 w-5 shrink-0 lg:h-[1.1rem] lg:w-[1.1rem]" />{lbl('Track an order', 'Track order')}</Link>
                <button type="button" onClick={async () => { await logout(); toast(t('You are signed out.')); navigate('/') }} className={item(false)}><Icon name="logout" className="h-5 w-5 shrink-0 lg:h-[1.1rem] lg:w-[1.1rem]" />{lbl('Sign out', 'Sign out')}</button>
              </nav>
            </div>
          </aside>
          <section className="min-w-0" aria-label={title}>
            <h1 className="mb-4 text-xl font-bold text-ink md:text-2xl">{tab === 'orders' ? t('Hello, {0}', { 0: String(user.name || 'there').split(' ')[0] }) : title}{tab === 'orders' && <span className="mt-0.5 block text-sm font-normal text-muted">{t('Here are your orders.')}</span>}</h1>
            <div key={tab} className="animate-fade-up" style={{ animationDuration: '.3s' }}>
              <SetPasswordCard />
              {tab === 'orders' && <Orders />}
              {tab === 'addresses' && <Addresses />}
              {tab === 'profile' && <Profile />}
              {tab === 'preferences' && <Preferences />}
            </div>
          </section>
        </div>
      </div>
    </div>
  )
}
