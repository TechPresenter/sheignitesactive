import { useRef, useState } from 'react'
import { Link } from 'react-router'
import Icon from '../../components/Icon'
import PhoneInput, { phoneError } from '../../components/PhoneInput'
import { Button, Card, Checkbox, Collapse, Field, Notice } from '../../components/ui'
import { PasswordField } from './AuthPanel'
import { api, API } from '../../lib/api'
import { getLang } from '../../i18n'
import { useAuth } from '../../context/AuthContext'
import { useStore } from '../../context/StoreContext'
import { useToast } from '../../context/ToastContext'
import { getTheme, setTheme } from '../../theme'
import { useT } from '../../i18n/LanguageProvider'
import { t } from '../../i18n'

export const initialsOf = (name) => String(name || 'S').trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase()

/** Round profile photo, or the initials on the brand gradient. */
export function Avatar({ user, className = 'h-12 w-12 text-base', src }) {
  const url = src || (user && user.avatar)
  if (url) return <img src={url} alt="" className={`shrink-0 rounded-full object-cover ${className}`} />
  return <span className={`grid shrink-0 place-items-center rounded-full bg-gradient-to-br from-brand to-warm font-bold text-white ${className}`} aria-hidden="true">{initialsOf(user && user.name)}</span>
}

/** Upload with progress (the JSON helper cannot report it). Resolves with the customer. */
function uploadAvatar(file, onProgress) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', API + '/account/avatar')
    xhr.withCredentials = true
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest')
    xhr.setRequestHeader('Accept', 'application/json')
    xhr.setRequestHeader('X-Lang', getLang())
    xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(Math.round((e.loaded / e.total) * 100)) }
    xhr.onerror = () => reject(new Error(t('Network problem. Please check your connection and try again.')))
    xhr.onload = () => {
      let json = null
      try { json = JSON.parse(xhr.responseText) } catch { /* not JSON */ }
      if (xhr.status >= 200 && xhr.status < 300 && json && json.ok !== false) resolve(json.data || json)
      else reject(new Error((json && (json.error || (json.errors && json.errors.avatar))) || t('We could not upload that photo.')))
    }
    const body = new FormData()
    body.append('avatar', file)
    xhr.send(body)
  })
}

function AvatarBlock() {
  const { user, setUser } = useAuth()
  const { success, error } = useToast()
  const input = useRef(null)
  const [preview, setPreview] = useState('')
  const [progress, setProgress] = useState(-1)
  const pick = async (e) => {
    const file = e.target.files && e.target.files[0]
    e.target.value = ''
    if (!file) return
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { error(t('Choose a JPG, PNG or WEBP image.')); return }
    if (file.size > 5 * 1024 * 1024) { error(t('That photo is over 5 MB. Please choose a smaller one.')); return }
    const url = URL.createObjectURL(file)
    setPreview(url); setProgress(0)
    try { const u = await uploadAvatar(file, setProgress); setUser(u); success(t('Profile photo updated.')) }
    catch (err) { error(err.message) }
    finally { setProgress(-1); setPreview(''); URL.revokeObjectURL(url) }
  }
  const remove = async () => { try { setUser(await api.del('/account/avatar')); success(t('Profile photo removed.')) } catch (err) { error(err.message) } }
  const busy = progress >= 0
  return (
    <div className="flex items-center gap-4">
      <span className="relative shrink-0">
        <Avatar user={user} src={preview} className="h-20 w-20 text-2xl" />
        {busy && <span className="absolute inset-0 grid place-items-center rounded-full bg-black/55 text-xs font-bold text-white" role="status">{progress}%</span>}
      </span>
      <div className="min-w-0">
        <p className="truncate text-base font-bold text-ink">{user.name}</p>
        <p className="text-xs text-muted">{t('JPG, PNG or WEBP, up to 5 MB.')}</p>
        <div className="mt-2 flex flex-wrap gap-2">
          <button type="button" onClick={() => input.current.click()} disabled={busy} className="chip"><Icon name="edit" className="h-3.5 w-3.5" />{t('Change photo')}</button>
          {user.avatar && <button type="button" onClick={remove} disabled={busy} className="chip">{t('Remove')}</button>}
        </div>
        <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" onChange={pick} className="sr-only" aria-label={t('Profile photo')} tabIndex={-1} />
      </div>
    </div>
  )
}

/** Shown after an OTP sign-in: choose a new password without the current one. */
export function SetPasswordCard() {
  const { user, setUser } = useAuth()
  const { success } = useToast()
  const [hidden, setHidden] = useState(() => { try { return sessionStorage.getItem('si_setpw_hidden') === '1' } catch { return false } })
  const [p, setP] = useState({ password: '', confirm: '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  if (!user || !user.can_set_password || hidden) return null
  const dismiss = () => { setHidden(true); try { sessionStorage.setItem('si_setpw_hidden', '1') } catch { /* private mode */ } }
  const submit = async (e) => {
    e.preventDefault()
    const errs = {}
    if (p.password.length < 8) errs.password = t('Use at least 8 characters.')
    if (p.confirm !== p.password) errs.confirm = t('Passwords do not match.')
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    try { const r = await api.post('/account/password', { password: p.password }); if (r && r.id) setUser(r); else setUser({ ...user, has_password: true, can_set_password: false }); success(t('Password updated.')); dismiss() }
    catch (err) { setErrors({ ...(err.errors || {}), form: err.message }) } finally { setBusy(false) }
  }
  return (
    <Card as="form" onSubmit={submit} noValidate className="relative mb-5 border-brand/40 p-5">
      <button type="button" onClick={dismiss} aria-label={t('Dismiss')} className="absolute right-3 top-3 grid h-8 w-8 place-items-center rounded-full text-muted hover:bg-tile hover:text-ink"><Icon name="x" className="h-4 w-4" /></button>
      <h2 className="flex items-center gap-2 text-base font-bold"><Icon name="lock" className="h-4 w-4 text-brand" />{t('Set a new password')}</h2>
      <p className="mt-1 text-sm text-muted">{t('You signed in with an email code. Choose a new password now so you can use it next time.')}</p>
      {errors.form && <Notice type="error" className="mt-3">{errors.form}</Notice>}
      <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <PasswordField label={t('New password')} value={p.password} onChange={(e) => setP({ ...p, password: e.target.value })} error={errors.password} autoComplete="new-password" meter />
        <PasswordField label={t('Confirm password')} value={p.confirm} onChange={(e) => setP({ ...p, confirm: e.target.value })} error={errors.confirm} autoComplete="new-password" />
      </div>
      <Button type="submit" loading={busy} className="mt-4">{t('Save password')}</Button>
    </Card>
  )
}

const GENDERS = [['female', 'Female'], ['male', 'Male'], ['other', 'Other'], ['', 'Prefer not to say']]

export default function Profile() {
  const { user, setUser } = useAuth()
  const { success } = useToast()
  const [f, setF] = useState({ name: user.name || '', phone: user.phone || '', phone_country: user.phone_country || 'IN', whatsapp_same: user.whatsapp_same !== false, whatsapp: user.whatsapp || '', whatsapp_country: user.whatsapp_country || 'IN', gender: user.gender || '', dob: user.dob || '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [pw, setPw] = useState({ current: '', password: '', confirm: '' })
  const [pwErrors, setPwErrors] = useState({})
  const [pwBusy, setPwBusy] = useState(false)
  const patch = (p) => { setF((x) => ({ ...x, ...p })); setErrors((x) => ({ ...x, ...Object.fromEntries(Object.keys(p).map((k) => [k, undefined])), form: undefined })) }

  const save = async (e) => {
    e.preventDefault()
    const errs = {}
    if (f.name.trim().length < 2) errs.name = t('Enter your name.')
    const pe = phoneError(f.phone_country, f.phone); if (pe) errs.phone = pe
    if (!f.whatsapp_same) { const we = phoneError(f.whatsapp_country, f.whatsapp, { required: false }); if (we) errs.whatsapp = we }
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    try {
      setUser(await api.put('/account/profile', { name: f.name.trim(), phone: f.phone, phone_country: f.phone_country, whatsapp_same: f.whatsapp_same, whatsapp: f.whatsapp_same ? '' : f.whatsapp, whatsapp_country: f.whatsapp_country, gender: f.gender, dob: f.dob || null }))
      success(t('Profile updated.'))
    } catch (err) { setErrors({ ...(err.errors || {}), form: err.message }) } finally { setBusy(false) }
  }
  const needCurrent = user.has_password !== false && !user.can_set_password
  const changePassword = async (e) => {
    e.preventDefault()
    const errs = {}
    if (needCurrent && !pw.current) errs.current = t('Enter your current password.')
    if (pw.password.length < 8) errs.password = t('Use at least 8 characters.')
    if (pw.confirm !== pw.password) errs.confirm = t('Passwords do not match.')
    setPwErrors(errs)
    if (Object.keys(errs).length) return
    setPwBusy(true)
    try { const r = await api.post('/account/password', needCurrent ? { current: pw.current, password: pw.password } : { password: pw.password }); if (r && r.id) setUser(r); setPw({ current: '', password: '', confirm: '' }); success(t('Password updated.')) }
    catch (err) { setPwErrors({ ...(err.errors || {}), form: err.message }) } finally { setPwBusy(false) }
  }

  return (
    <div className="space-y-5">
      <Card as="form" onSubmit={save} noValidate className="p-5 md:p-6">
        <AvatarBlock />
        <h2 className="mt-6 text-base font-bold">{t('Personal details')}</h2>
        {errors.form && <Notice type="error" className="mt-3">{errors.form}</Notice>}
        <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
          <Field label={t('Full name')} error={errors.name}><input name="name" autoComplete="name" value={f.name} onChange={(e) => patch({ name: e.target.value })} className={`field ${errors.name ? 'err' : ''}`} /></Field>
          <Field label={t('Email address')} hint={t('Contact us to change your email.')}><span className="relative block"><input type="email" value={user.email || ''} readOnly aria-readonly="true" className="field cursor-not-allowed bg-tile pr-10 text-muted" /><Icon name="lock" className="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" /></span></Field>
          <Field label={t('Mobile number')} error={errors.phone}><PhoneInput country={f.phone_country} number={f.phone} onChange={(v) => patch({ phone: v.number, phone_country: v.country })} error={errors.phone} /></Field>
          <div>
            <p className="label">{t('WhatsApp number')}</p>
            <Checkbox checked={f.whatsapp_same} onChange={(e) => patch({ whatsapp_same: e.target.checked })} className="mt-2.5"><span className="inline-flex items-center gap-1.5"><Icon name="whatsapp" className="h-4 w-4 text-[#25d366]" />{t('Same as my mobile number')}</span></Checkbox>
            <Collapse open={!f.whatsapp_same}><div className="pt-3"><PhoneInput glyph="whatsapp" country={f.whatsapp_country} number={f.whatsapp} onChange={(v) => patch({ whatsapp: v.number, whatsapp_country: v.country })} error={errors.whatsapp} autoComplete="off" />{errors.whatsapp && <p className="mt-1 text-xs font-medium text-danger">{errors.whatsapp}</p>}</div></Collapse>
          </div>
          <div>
            <p className="label">{t('Gender')}</p>
            <div className="mt-1.5 flex flex-wrap gap-2" role="radiogroup" aria-label={t('Gender')}>{GENDERS.map(([v, l]) => <button key={v || 'none'} type="button" role="radio" aria-checked={f.gender === v} onClick={() => patch({ gender: v })} className={`chip ${f.gender === v ? '!border-brand !bg-brand !text-white' : ''}`}>{t(l)}</button>)}</div>
          </div>
          <Field label={t('Date of birth')} hint={t('Optional. For a birthday surprise.')}><input type="date" value={f.dob || ''} max={new Date().toISOString().slice(0, 10)} onChange={(e) => patch({ dob: e.target.value })} autoComplete="bday" className="field" /></Field>
        </div>
        <Button type="submit" loading={busy} className="mt-5">{t('Save changes')}</Button>
      </Card>

      <Card as="form" onSubmit={changePassword} noValidate className="p-5 md:p-6">
        <h2 className="text-base font-bold">{user.has_password === false ? t('Set a password') : t('Change password')}</h2>
        {!needCurrent && user.has_password !== false && <p className="mt-1 text-sm text-muted">{t('You signed in with an email code, so your current password is not needed right now.')}</p>}
        {pwErrors.form && <Notice type="error" className="mt-3">{pwErrors.form}</Notice>}
        <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
          {needCurrent && <PasswordField label={t('Current password')} value={pw.current} onChange={(e) => setPw({ ...pw, current: e.target.value })} error={pwErrors.current} />}
          <PasswordField label={t('New password')} value={pw.password} onChange={(e) => setPw({ ...pw, password: e.target.value })} error={pwErrors.password} autoComplete="new-password" meter />
          <PasswordField label={t('Confirm password')} value={pw.confirm} onChange={(e) => setPw({ ...pw, confirm: e.target.value })} error={pwErrors.confirm} autoComplete="new-password" />
        </div>
        <Button type="submit" variant="outline" loading={pwBusy} className="mt-5">{t('Update password')}</Button>
      </Card>
    </div>
  )
}

/* ------------------------------------------------------------ preferences */
const SIZES = ['XS', 'S', 'M', 'L', 'XL']
const ACTIVITIES = [['yoga', 'Yoga', 'leaf'], ['gym', 'Gym', 'bolt'], ['running', 'Running', 'truck'], ['tennis', 'Tennis', 'spark'], ['dance', 'Dance', 'heart'], ['everyday', 'Everyday', 'bag']]
const NOTIFY = [['order_whatsapp', 'Order updates on WhatsApp'], ['offers_email', 'Offers by email'], ['offers_whatsapp', 'Offers on WhatsApp'], ['back_in_stock', 'Back-in-stock alerts'], ['review_reminders', 'Review reminders']]
const blankPrefs = (p) => {
  const x = p && typeof p === 'object' ? p : {}
  return { sizes: { top: '', bottom: '', bra: '', ...(x.sizes || {}) }, activities: Array.isArray(x.activities) ? x.activities : [], categories: Array.isArray(x.categories) ? x.categories : [], language: x.language || getLang(), theme: x.theme || getTheme(), notify: { order_whatsapp: true, offers_email: false, offers_whatsapp: false, back_in_stock: true, review_reminders: true, ...(x.notify || {}) } }
}
/** 'system' follows the device; light / dark are saved as the shopper's own choice. */
export function applyThemePref(theme) {
  if (theme === 'system') { try { localStorage.removeItem('si_theme') } catch { /* storage blocked */ } const dark = window.matchMedia('(prefers-color-scheme: dark)').matches; document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light'); setTheme(dark ? 'dark' : 'light'); try { localStorage.removeItem('si_theme') } catch { /* storage blocked */ } } else if (theme === 'light' || theme === 'dark') setTheme(theme)
}

function Switch({ checked, onChange, children }) {
  return (
    <label className="flex cursor-pointer items-center justify-between gap-4 py-3">
      <span className="text-sm font-medium text-ink">{children}</span>
      <span className="relative inline-flex shrink-0">
        <input type="checkbox" role="switch" checked={checked} onChange={(e) => onChange(e.target.checked)} className="peer sr-only" />
        <span className="h-6 w-11 rounded-full bg-line transition-colors duration-200 peer-checked:bg-brand peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand" />
        <span className="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-soft transition-transform duration-200 peer-checked:translate-x-5" />
      </span>
    </label>
  )
}

/** My account → Preferences. One Save button with a dirty state; language and theme also apply at once. */
export function Preferences() {
  const { user, setUser } = useAuth()
  const { categories } = useStore()
  const { success, error } = useToast()
  const { setLang } = useT()
  const [saved, setSaved] = useState(() => JSON.stringify(blankPrefs(user.preferences)))
  const [p, setP] = useState(() => blankPrefs(user.preferences))
  const [busy, setBusy] = useState(false)
  const [tick, setTick] = useState(false)
  const dirty = JSON.stringify(p) !== saved
  const toggle = (key, value) => setP((x) => ({ ...x, [key]: x[key].includes(value) ? x[key].filter((v) => v !== value) : [...x[key], value] }))
  const chip = (on) => `chip ${on ? '!border-brand !bg-brand !text-white' : ''}`

  const save = async (next = p, quiet = false) => {
    setBusy(true)
    try {
      const u = await api.put('/account/preferences', { preferences: next })
      setSaved(JSON.stringify(next))
      if (u && u.id) setUser(u)
      setTick(true); setTimeout(() => setTick(false), 1800)
      if (!quiet) success(t('Preferences saved.'))
      return true
    } catch (err) { error(err.message); return false } finally { setBusy(false) }
  }
  // language and theme apply immediately (and are saved with everything else changed so far)
  const setTheme2 = (theme) => { const next = { ...p, theme }; setP(next); applyThemePref(theme); save(next, true) }
  const setLanguage = async (language) => { if (language === p.language) return; const next = { ...p, language }; setP(next); if (await save(next, true)) setLang(language) }

  return (
    <div className="space-y-5 pb-20">
      <Card className="p-5 md:p-6">
        <div className="flex items-center justify-between gap-3"><h2 className="text-base font-bold">{t('My sizes')}</h2><Link to="/size-guide" className="group text-sm font-bold text-brand">{t('Size guide')} <span className="nudge">→</span></Link></div>
        <p className="mt-1 text-sm text-muted">{t('We will pre-select your size on product pages when it is in stock.')}</p>
        <div className="mt-4 space-y-3.5">
          {[['top', t('Tops')], ['bottom', t('Bottoms')], ['bra', t('Sports bras')]].map(([k, l]) => (
            <div key={k} className="flex flex-wrap items-center gap-x-4 gap-y-2">
              <span className="w-24 text-sm font-semibold text-ink">{l}</span>
              <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={l}>{SIZES.map((s) => <button key={s} type="button" role="radio" aria-checked={p.sizes[k] === s} onClick={() => setP((x) => ({ ...x, sizes: { ...x.sizes, [k]: x.sizes[k] === s ? '' : s } }))} className={`grid h-10 min-w-11 place-items-center rounded-full border px-3 text-sm font-semibold transition-colors ${p.sizes[k] === s ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-ink hover:border-brand'}`}>{s}</button>)}</div>
            </div>
          ))}
        </div>
      </Card>

      <Card className="p-5 md:p-6">
        <h2 className="text-base font-bold">{t('Activities')}</h2>
        <p className="mt-1 text-sm text-muted">{t('Pick everything you do, so we can show what suits you.')}</p>
        <div className="mt-4 flex flex-wrap gap-2">{ACTIVITIES.map(([v, l, icon]) => <button key={v} type="button" aria-pressed={p.activities.includes(v)} onClick={() => toggle('activities', v)} className={chip(p.activities.includes(v))}><Icon name={icon} className="h-4 w-4" />{t(l)}</button>)}</div>
        {categories.length > 0 && (
          <>
            <h2 className="mt-6 text-base font-bold">{t('Favourite categories')}</h2>
            <div className="mt-3 flex flex-wrap gap-2">{categories.map((c) => <button key={c.slug} type="button" aria-pressed={p.categories.includes(c.slug)} onClick={() => toggle('categories', c.slug)} className={chip(p.categories.includes(c.slug))}>{c.name}</button>)}</div>
          </>
        )}
      </Card>

      <Card className="p-5 md:p-6">
        <h2 className="text-base font-bold">{t('Language and theme')}</h2>
        <p className="mt-1 text-sm text-muted">{t('These apply straight away and follow you when you sign in on another device.')}</p>
        <div className="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2">
          <div><p className="label">{t('Language')}</p><div className="mt-1.5 flex flex-wrap gap-2" role="radiogroup" aria-label={t('Language')}>{[['en', t('English')], ['hi', 'हिन्दी']].map(([v, l]) => <button key={v} type="button" role="radio" aria-checked={p.language === v} onClick={() => setLanguage(v)} className={chip(p.language === v)}>{l}</button>)}</div></div>
          <div><p className="label">{t('Theme')}</p><div className="mt-1.5 flex flex-wrap gap-2" role="radiogroup" aria-label={t('Theme')}>{[['light', t('Light'), 'sun'], ['dark', t('Dark'), 'moon'], ['system', t('System'), 'spark']].map(([v, l, icon]) => <button key={v} type="button" role="radio" aria-checked={p.theme === v} onClick={() => setTheme2(v)} className={chip(p.theme === v)}><Icon name={icon} className="h-4 w-4" />{l}</button>)}</div></div>
        </div>
      </Card>

      <Card className="p-5 md:p-6">
        <h2 className="text-base font-bold">{t('Notifications')}</h2>
        <div className="mt-2 divide-y divide-line">{NOTIFY.map(([k, l]) => <Switch key={k} checked={Boolean(p.notify[k])} onChange={(v) => setP((x) => ({ ...x, notify: { ...x.notify, [k]: v } }))}>{t(l)}</Switch>)}</div>
        <p className="mt-2 flex items-center gap-2 text-xs text-muted"><Icon name="mail" className="h-3.5 w-3.5" />{t('Order emails are always sent.')}</p>
      </Card>

      {/* sticky save bar: nothing is lost while there are unsaved changes */}
      <div className={`sticky bottom-16 z-10 flex items-center justify-between gap-3 rounded-2xl bg-raised px-4 py-3 shadow-lift ring-1 ring-line transition-all duration-300 lg:bottom-4 ${dirty || tick ? 'translate-y-0 opacity-100' : 'pointer-events-none translate-y-3 opacity-0'}`} role="status">
        <p className="flex items-center gap-2 text-sm font-semibold text-ink">{dirty ? t('You have unsaved changes') : <><Icon name="check" className="h-4 w-4 text-ok" strokeWidth={2.6} />{t('Saved')}</>}</p>
        {dirty && <div className="flex gap-2"><button type="button" onClick={() => setP(JSON.parse(saved))} className="chip">{t('Discard')}</button><Button onClick={() => save()} loading={busy}>{t('Save preferences')}</Button></div>}
      </div>
    </div>
  )
}
