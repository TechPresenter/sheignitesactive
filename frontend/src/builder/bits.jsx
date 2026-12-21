import { useState } from 'react'
import Icon from '../components/Icon'
import { Spinner } from '../components/ui'
import { useToast } from '../context/ToastContext'
import { api } from '../lib/api'
import { isEmail } from '../lib/format'
import { t } from '../i18n'
import { EDIT } from './store'

export function Clock({ left, small = false }) {
  if (left === null) return null
  const parts = [[Math.floor(left / 86400), t('days')], [Math.floor(left / 3600) % 24, t('hrs')], [Math.floor(left / 60) % 60, t('min')], [left % 60, t('sec')]]
  return (
    <span className={`inline-flex ${small ? 'gap-1' : 'gap-2 md:gap-3'}`} role="timer">
      {parts.map(([n, label]) => (
        <span key={label} className={small ? 'rounded bg-black/25 px-1.5 py-0.5 text-center text-xs font-bold tabular-nums' : 'bx-card min-w-[4rem] rounded-lg bg-surface px-3 py-2.5 text-center text-ink shadow-soft md:min-w-[5rem]'}>
          {small ? <>{String(n).padStart(2, '0')}<span className="ml-0.5 text-[0.6rem] font-normal opacity-80">{label}</span></> : <><span className="block text-2xl font-bold leading-none tabular-nums md:text-3xl">{String(n).padStart(2, '0')}</span><span className="mt-1 block text-[0.65rem] uppercase tracking-wide opacity-70">{label}</span></>}
        </span>
      ))}
    </span>
  )
}

/** Email sign-up used by the newsletter section and the popups. */
export function SignUp({ source, button, placeholder, thanks, onDone }) {
  const { error } = useToast()
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState(false)
  const submit = async (e) => {
    e.preventDefault()
    if (EDIT) return
    if (!isEmail(email)) { error(t('Enter a valid email address.')); return }
    setBusy(true)
    try {
      await api.post('/newsletter', { email: email.trim(), source })
      setDone(true)
      if (onDone) onDone()
    } catch (err) { error(err.message) } finally { setBusy(false) }
  }
  if (done) return <p className="flex items-center justify-center gap-2 text-sm font-semibold" role="status"><Icon name="check" className="h-5 w-5" strokeWidth={2.4} />{thanks}</p>
  return (
    <form onSubmit={submit} className="bx-keep on-light mx-auto flex h-12 w-full max-w-md items-center rounded-full bg-white pl-5 pr-1.5 text-[#1c1c1e] shadow-soft ring-1 ring-black/10">
      <input type="email" inputMode="email" autoComplete="email" aria-label={t('Email address')} value={email} onChange={(e) => setEmail(e.target.value)} placeholder={placeholder || t('Enter your email address')} className="h-full min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-[#6b6b70]" />
      <button type="submit" disabled={busy} className="bx-btn inline-flex h-9 shrink-0 items-center rounded-full bg-brand px-4 text-sm font-semibold text-white transition-colors hover:bg-brand-dark disabled:opacity-60 sm:px-5">{busy ? <Spinner className="h-4 w-4" /> : button || t('Subscribe')}</button>
    </form>
  )
}

/** Copyable coupon code. */
export function Code({ code, className = '' }) {
  const [done, setDone] = useState(false)
  if (!code) return null
  const copy = async () => { try { await navigator.clipboard.writeText(code); setDone(true); setTimeout(() => setDone(false), 2000) } catch { /* the code stays readable */ } }
  return <button type="button" onClick={copy} aria-label={t('Copy code {0}', { 0: code })} className={`inline-flex items-center gap-2 rounded border border-dashed border-current px-3 py-1.5 text-sm font-bold tracking-wider ${className}`}>{code}<Icon name={done ? 'check' : 'copy'} className="h-3.5 w-3.5" /></button>
}
