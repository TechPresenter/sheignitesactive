import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import Icon from '../../components/Icon'
import PhoneInput, { phoneError } from '../../components/PhoneInput'
import { Button, Card, Checkbox, Collapse, Field, Notice } from '../../components/ui'
import { api } from '../../lib/api'
import { isEmail } from '../../lib/format'
import { useAuth } from '../../context/AuthContext'
import { useStore } from '../../context/StoreContext'
import { useToast } from '../../context/ToastContext'
import { t } from '../../i18n'
import { tx } from '../../i18n/rich'

/** 0–4 from length and variety; drives the strength meter. */
export function passwordScore(p) {
  const s = String(p || '')
  if (!s) return 0
  let score = s.length >= 8 ? 1 : 0
  if (s.length >= 12) score++
  if (/[a-z]/.test(s) && /[A-Z]/.test(s)) score++
  if (/\d/.test(s) && /[^A-Za-z0-9]/.test(s)) score++
  else if (/\d/.test(s) || /[^A-Za-z0-9]/.test(s)) score += 0.5
  return Math.max(s.length >= 8 ? 1 : 0.5, Math.min(4, Math.floor(score)))
}

export function PasswordField({ id, label = t('Password'), value, onChange, onBlur, error, autoComplete = 'current-password', meter = false, inputRef }) {
  const [show, setShow] = useState(false)
  const score = passwordScore(value)
  const words = ['', t('Weak'), t('Fair'), t('Good'), t('Strong')]
  const tones = ['bg-line', 'bg-danger', 'bg-[#f0a500]', 'bg-[#7bc043]', 'bg-ok']
  const level = Math.ceil(score)
  return (
    <Field label={label} error={error}>
      <span className="relative block">
        <input id={id} ref={inputRef} type={show ? 'text' : 'password'} autoComplete={autoComplete} value={value} onChange={onChange} onBlur={onBlur} aria-invalid={Boolean(error)} className={`field pr-11 ${error ? 'err' : ''}`} />
        <button type="button" onClick={() => setShow((s) => !s)} aria-label={show ? t('Hide password') : t('Show password')} aria-pressed={show} className="absolute right-1.5 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-full text-muted hover:bg-tile hover:text-ink"><Icon name={show ? 'eye-off' : 'eye'} className="h-4 w-4" /></button>
      </span>
      {meter && value && (
        <span className="mt-1.5 flex items-center gap-2" aria-live="polite">
          <span className="flex flex-1 gap-1">{[1, 2, 3, 4].map((i) => <span key={i} className={`h-1 flex-1 rounded-full transition-colors duration-300 ${i <= level ? tones[level] : 'bg-line'}`} />)}</span>
          <span className="w-12 text-right text-[0.7rem] font-semibold text-muted">{words[level]}</span>
        </span>
      )}
    </Field>
  )
}

/** Six separate digit boxes: auto-advance, paste fills all, backspace moves back. */
function OtpBoxes({ value, onChange, onComplete, error, disabled }) {
  const refs = useRef([])
  const digits = value.padEnd(6, ' ').slice(0, 6).split('')
  useEffect(() => { if (refs.current[0]) refs.current[0].focus() }, [])
  const set = (next) => { const v = next.replace(/\D/g, '').slice(0, 6); onChange(v); if (v.length === 6) onComplete(v) }
  const onInput = (i) => (e) => {
    const typed = e.target.value.replace(/\D/g, '')
    if (!typed) { set(value.slice(0, i) + value.slice(i + 1)); return }
    const v = (value.slice(0, i) + typed + value.slice(i + 1)).slice(0, 6)
    set(v)
    const to = Math.min(5, i + typed.length)
    if (refs.current[to]) refs.current[to].focus()
  }
  const onKey = (i) => (e) => {
    if (e.key === 'Backspace' && !digits[i].trim() && i > 0) { e.preventDefault(); set(value.slice(0, i - 1)); refs.current[i - 1].focus() }
    else if (e.key === 'ArrowLeft' && i > 0) refs.current[i - 1].focus()
    else if (e.key === 'ArrowRight' && i < 5) refs.current[i + 1].focus()
  }
  const onPaste = (e) => { const text = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6); if (text) { e.preventDefault(); set(text); const to = Math.min(5, text.length); if (refs.current[to]) refs.current[to].focus() } }
  return (
    <div className={`flex justify-between gap-2 ${error ? 'shake' : ''}`} role="group" aria-label={t('6-digit code')} onPaste={onPaste}>
      {digits.map((d, i) => (
        <input key={i} ref={(el) => { refs.current[i] = el }} value={d.trim()} onChange={onInput(i)} onKeyDown={onKey(i)} onFocus={(e) => e.target.select()} disabled={disabled} inputMode="numeric" pattern="[0-9]*" maxLength={6} autoComplete={i === 0 ? 'one-time-code' : 'off'} aria-label={t('Digit {0}', { 0: i + 1 })} aria-invalid={Boolean(error)} className={`h-13 w-full min-w-0 rounded-xl border bg-surface text-center text-xl font-bold text-ink outline-none transition-colors focus:border-brand focus:shadow-[0_0_0_3px_color-mix(in_srgb,var(--color-brand)_14%,transparent)] ${error ? 'border-danger' : d.trim() ? 'border-ink' : 'border-[var(--color-field-line)]'}`} />
      ))}
    </div>
  )
}

/** Sign in with a 6-digit code sent by email (also the "forgot password" path). */
function OtpSignIn({ email: initialEmail, onDone }) {
  const auth = useAuth()
  const [step, setStep] = useState('email')
  const [email, setEmail] = useState(initialEmail || '')
  const [code, setCode] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [info, setInfo] = useState(null)
  const [wait, setWait] = useState(0)
  useEffect(() => { if (wait <= 0) return undefined; const timer = setTimeout(() => setWait((w) => w - 1), 1000); return () => clearTimeout(timer) }, [wait])

  const request = async (e) => {
    if (e) e.preventDefault()
    if (!isEmail(email)) { setError('Enter a valid email address.'); return }
    setBusy(true); setError('')
    try {
      const r = await api.post('/auth/otp/request', { email: email.trim() })
      setInfo(r || {}); setWait(Number(r && r.resend_in) || 45); setCode(''); setStep('code')
    } catch (err) { setError(err.message) } finally { setBusy(false) }
  }
  const verify = async (value) => {
    if (busy) return
    setBusy(true); setError('')
    try { const u = await api.post('/auth/otp/verify', { email: email.trim(), code: value }); auth.signedIn(u); onDone(u) }
    catch (err) { setError((err.errors && err.errors.code) || err.message); setCode('') }
    finally { setBusy(false) }
  }

  if (step === 'email') {
    return (
      <form onSubmit={request} noValidate className="space-y-4">
        <p className="text-sm text-ink-soft">{t('Enter your email and we will send a 6-digit code to sign you in. No password needed.')}</p>
        <Field label={t('Email address')} error={error}><input type="email" inputMode="email" autoComplete="email" value={email} onChange={(e) => { setEmail(e.target.value); setError('') }} placeholder={t('you@example.com')} className={`field ${error ? 'err' : ''}`} /></Field>
        <Button type="submit" loading={busy} className="w-full">{t('Send code')}</Button>
      </form>
    )
  }
  return (
    <div className="space-y-4">
      <p className="text-sm text-ink-soft">{(info && info.message) || t('If an account exists for that email, a code is on its way.')} <span className="font-semibold text-ink">{email}</span> <button type="button" onClick={() => { setStep('email'); setError('') }} className="font-semibold text-brand hover:underline">{t('Change email')}</button></p>
      {info && info.dev_code && <p className="rounded-xl border border-dashed border-brand bg-brand-tint px-3.5 py-2.5 text-xs text-ink-soft"><strong className="font-bold text-brand">{t('Preview mode')}</strong> {t('— email sending is off on this install. Your code is')} <strong className="font-bold tracking-widest text-ink">{info.dev_code}</strong></p>}
      <OtpBoxes value={code} onChange={(v) => { setCode(v); setError('') }} onComplete={verify} error={error} disabled={busy} />
      {error && <p className="text-sm font-medium text-danger" role="alert">{error}</p>}
      <Button onClick={() => verify(code)} loading={busy} disabled={code.length < 6} className="w-full">{t('Verify and sign in')}</Button>
      <p className="text-center text-sm text-muted">{wait > 0 ? <>{t('Resend code in')} <span className="font-semibold text-ink">{wait}s</span></> : <button type="button" onClick={() => request()} disabled={busy} className="font-semibold text-brand hover:underline">{t('Resend code')}</button>}</p>
    </div>
  )
}

/** Sign in (password or email OTP) and sign up, in one centred card. */
export default function AuthPanel({ initial = 'login' }) {
  const auth = useAuth()
  const { feature } = useStore()
  const { success } = useToast()
  const navigate = useNavigate()
  const [sp] = useSearchParams()
  const next = sp.get('next') && sp.get('next').startsWith('/') ? sp.get('next') : null
  const [mode, setMode] = useState(initial) // login | register
  const [method, setMethod] = useState('password') // password | otp
  const [f, setF] = useState({ name: '', email: '', phone: '', phone_country: 'IN', whatsapp_same: true, whatsapp: '', whatsapp_country: 'IN', password: '', newsletter: false, whatsapp_optin: false })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const refs = { name: useRef(null), email: useRef(null), phone: useRef(null), whatsapp: useRef(null), password: useRef(null) }
  const patch = (p) => { setF((x) => ({ ...x, ...p })); setErrors((x) => ({ ...x, ...Object.fromEntries(Object.keys(p).map((k) => [k, undefined])), form: undefined })) }
  const done = (welcome) => { success(welcome); navigate(next || '/account/orders', { replace: true }) }

  const check = (k) => {
    if (k === 'name') return f.name.trim().length < 2 ? t('Enter your name.') : ''
    if (k === 'email') return isEmail(f.email) ? '' : t('Enter a valid email address.')
    if (k === 'phone') return mode === 'register' ? phoneError(f.phone_country, f.phone) : ''
    if (k === 'whatsapp') return mode === 'register' && !f.whatsapp_same ? phoneError(f.whatsapp_country, f.whatsapp, { required: false }) : ''
    if (k === 'password') return mode === 'register' ? (f.password.length < 8 ? t('Use at least 8 characters.') : '') : f.password ? '' : t('Enter your password.')
    return ''
  }
  const blur = (k) => () => { const m = check(k); if (m) setErrors((x) => ({ ...x, [k]: m })) }

  const submit = async (e) => {
    e.preventDefault()
    const fields = mode === 'register' ? ['name', 'email', 'phone', 'whatsapp', 'password'] : ['email', 'password']
    const errs = Object.fromEntries(fields.map((k) => [k, check(k)]).filter(([, m]) => m))
    setErrors(errs)
    const first = fields.find((k) => errs[k])
    if (first) { if (refs[first].current) refs[first].current.focus(); return }
    setBusy(true)
    try {
      if (mode === 'login') { await auth.login(f.email.trim(), f.password); done('Welcome back!') }
      else {
        await auth.register({ name: f.name.trim(), email: f.email.trim(), phone: f.phone, phone_country: f.phone_country, whatsapp_same: f.whatsapp_same, ...(f.whatsapp_same ? {} : { whatsapp: f.whatsapp, whatsapp_country: f.whatsapp_country }), password: f.password, newsletter: f.newsletter, whatsapp_optin: f.whatsapp_optin })
        done('Your account is ready.')
      }
    } catch (err) {
      const server = err.errors && typeof err.errors === 'object' ? err.errors : {}
      setErrors({ ...server, form: err.message })
      const bad = ['name', 'email', 'phone', 'whatsapp', 'password'].find((k) => server[k])
      if (bad && refs[bad].current) refs[bad].current.focus()
    } finally { setBusy(false) }
  }

  const register = mode === 'register'
  const tabCls = (on) => `relative flex-1 py-3.5 text-sm font-bold transition-colors ${on ? 'text-brand' : 'text-muted hover:text-ink'}`
  const pill = (on) => `flex-1 rounded-full px-4 py-2 text-xs font-bold transition-colors ${on ? 'bg-surface text-brand shadow-soft' : 'text-ink-soft'}`
  const star = <span className="text-danger" aria-hidden="true"> *</span>

  return (
    <div className="bg-soft">
      <div className="container-x py-8 md:py-12">
        <Card as="div" className="mx-auto max-w-md animate-fade-up overflow-hidden shadow-soft">
          <div className="bg-gradient-to-r from-brand to-warm px-6 py-5 text-white">
            <h1 className="text-xl font-bold !text-white">{register ? t('Create your account') : t('Sign in')}</h1>
            <p className="mt-0.5 text-sm text-white/90">{register ? t('Faster checkout, order tracking and early access.') : t('Track orders and check out faster.')}</p>
          </div>
          <div className="flex border-b border-line" role="tablist">
            {[['login', t('Sign in')], ['register', t('Create account')]].map(([k, l]) => <button key={k} type="button" role="tab" aria-selected={mode === k} onClick={() => { setMode(k); setErrors({}) }} className={tabCls(mode === k)}>{l}{mode === k && <span className="absolute inset-x-6 bottom-0 h-0.5 rounded-full bg-brand" />}</button>)}
          </div>

          <div className="p-6">
            {!register && (
              <div className="mb-5 flex rounded-full bg-tile p-1" role="group" aria-label={t('Sign-in method')}>
                <button type="button" aria-pressed={method === 'password'} onClick={() => setMethod('password')} className={pill(method === 'password')}>{t('Password')}</button>
                <button type="button" aria-pressed={method === 'otp'} onClick={() => setMethod('otp')} className={pill(method === 'otp')}>{t('Email OTP')}</button>
              </div>
            )}

            {!register && method === 'otp' ? <OtpSignIn email={f.email} onDone={() => done('Welcome back!')} /> : (
              <form onSubmit={submit} noValidate className="space-y-4">
                {errors.form && <Notice type="error">{errors.form}</Notice>}
                {register && <Field label={<>{tx('Full name{0}', { 0: star })}</>} error={errors.name}><input ref={refs.name} name="name" autoComplete="name" value={f.name} onChange={(e) => patch({ name: e.target.value })} onBlur={blur('name')} aria-required="true" className={`field ${errors.name ? 'err' : ''}`} /></Field>}
                <Field label={<>{tx('Email address{0}', { 0: register && star })}</>} error={errors.email}><input ref={refs.email} type="email" name="email" inputMode="email" autoComplete="email" value={f.email} onChange={(e) => patch({ email: e.target.value })} onBlur={blur('email')} placeholder={t('you@example.com')} aria-required="true" className={`field ${errors.email ? 'err' : ''}`} /></Field>
                {register && (
                  <>
                    <Field label={<>{tx('Mobile number{0}', { 0: star })}</>} error={errors.phone}><PhoneInput inputRef={refs.phone} country={f.phone_country} number={f.phone} onChange={(v) => patch({ phone: v.number, phone_country: v.country })} onBlur={blur('phone')} error={errors.phone} /></Field>
                    <div>
                      <Checkbox checked={f.whatsapp_same} onChange={(e) => patch({ whatsapp_same: e.target.checked })}><span className="inline-flex items-center gap-1.5"><Icon name="whatsapp" className="h-4 w-4 text-[#25d366]" />{t('My WhatsApp number is the same')}</span></Checkbox>
                      <Collapse open={!f.whatsapp_same}><div className="pt-3"><Field label={t('WhatsApp number')} error={errors.whatsapp}><PhoneInput inputRef={refs.whatsapp} glyph="whatsapp" country={f.whatsapp_country} number={f.whatsapp} onChange={(v) => patch({ whatsapp: v.number, whatsapp_country: v.country })} onBlur={blur('whatsapp')} error={errors.whatsapp} autoComplete="off" /></Field></div></Collapse>
                    </div>
                  </>
                )}
                <PasswordField inputRef={refs.password} label={<>{tx('Password{0}', { 0: register && star })}</>} value={f.password} onChange={(e) => patch({ password: e.target.value })} onBlur={register ? blur('password') : undefined} error={errors.password} autoComplete={register ? 'new-password' : 'current-password'} meter={register} />
                {!register && <p className="-mt-1 text-right"><button type="button" onClick={() => setMethod('otp')} className="text-sm font-semibold text-brand hover:underline">{t('Forgot password?')}</button></p>}
                {register && (
                  <div className="space-y-2.5">
                    {feature('newsletter') && <Checkbox checked={f.newsletter} onChange={(e) => patch({ newsletter: e.target.checked })}>{t('Email me new drops and offers')}</Checkbox>}
                    <Checkbox checked={f.whatsapp_optin} onChange={(e) => patch({ whatsapp_optin: e.target.checked })}>{t('WhatsApp offers and updates')}</Checkbox>
                  </div>
                )}
                <Button type="submit" loading={busy} className="w-full">{register ? t('Create account') : t('Sign in')}</Button>
                {register && <p className="text-center text-xs leading-relaxed text-muted">{t('By creating an account you agree to our')} <Link to="/pages/terms-conditions" className="font-semibold text-ink-soft underline">{t('Terms')}</Link> {t('and')} <Link to="/pages/privacy-policy" className="font-semibold text-ink-soft underline">{t('Privacy Policy')}</Link>.</p>}
              </form>
            )}
          </div>
        </Card>
      </div>
    </div>
  )
}
