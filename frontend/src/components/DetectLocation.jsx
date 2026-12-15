import { useState } from 'react'
import Icon from './Icon'
import { Spinner } from './ui'
import { locate } from '../lib/geo'
import { t } from '../i18n'

const MESSAGES = {
  unsupported: 'This browser cannot share your location. Please type your address.',
  denied: 'Location permission is off. Allow it in your browser, or type your address.',
  timeout: 'Finding your location took too long. Please try again or type your address.',
  unavailable: 'We could not get your location. Please type your address.',
  lookup: 'We found you, but could not match an address. Please type it in.',
}

/**
 * "Detect my location" button with inline status (no alert boxes). Manual entry is never blocked.
 * `variant="link"` is the small text version used beside the product page's PIN checker.
 */
export default function DetectLocation({ onFound, variant = 'button', successText = t('Location found. Please add your house / flat number.'), className = '' }) {
  const [state, setState] = useState('idle') // idle | loading | done | error
  const [message, setMessage] = useState('')
  const run = async () => {
    if (state === 'loading') return
    setState('loading')
    setMessage('')
    try {
      const r = await locate()
      onFound(r)
      setState('done')
      setMessage(successText)
    } catch (e) {
      setState('error')
      setMessage(t(MESSAGES[e.code] || MESSAGES.unavailable))
    }
  }
  const status = message && (
    <p className={`flex animate-fade-in items-start gap-1.5 text-xs font-medium ${state === 'error' ? 'text-danger' : 'text-ok'}`} role="status">
      <Icon name={state === 'error' ? 'alert' : 'check'} className="mt-0.5 h-3.5 w-3.5 shrink-0" strokeWidth={2.4} /><span>{message}</span>
    </p>
  )
  if (variant === 'link') {
    return (
      <div className={className}>
        <button type="button" onClick={run} disabled={state === 'loading'} className="inline-flex items-center gap-1.5 text-xs font-bold text-brand hover:underline disabled:opacity-70">
          {state === 'loading' ? <Spinner className="h-3.5 w-3.5" /> : <Icon name="locate" className="h-3.5 w-3.5" />}{state === 'loading' ? t('Finding your location…') : t('Detect my location')}
        </button>
        {state === 'error' && <div className="mt-1.5">{status}</div>}
      </div>
    )
  }
  return (
    <div className={className}>
      <button type="button" onClick={run} disabled={state === 'loading'} aria-busy={state === 'loading'} className="group inline-flex h-11 w-full items-center justify-center gap-2 rounded-full border border-dashed border-brand bg-brand-tint px-5 text-sm font-bold text-brand transition-colors hover:border-solid disabled:opacity-80 sm:w-auto">
        {state === 'loading' ? <Spinner className="h-4 w-4" /> : <Icon name="locate" className="h-[1.1rem] w-[1.1rem]" />}
        {state === 'loading' ? t('Finding your location…') : t('Detect my location')}
      </button>
      {status && <div className="mt-2">{status}</div>}
    </div>
  )
}
