import { createContext, useCallback, useContext, useMemo, useRef, useState } from 'react'
import Icon from '../components/Icon'
import { t } from '../i18n'

const ToastContext = createContext(null)
export const useToast = () => useContext(ToastContext)

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([])
  const seq = useRef(0)

  // Slide out first, then remove
  const dismiss = useCallback((id) => {
    setToasts((t) => t.map((x) => (x.id === id ? { ...x, leaving: true } : x)))
    setTimeout(() => setToasts((t) => t.filter((x) => x.id !== id)), 220)
  }, [])
  const push = useCallback((message, type = 'info', ms = 3600) => {
    const text = message === null || message === undefined ? '' : String(message)
    if (!text) return
    const id = ++seq.current
    setToasts((t) => [...t.slice(-2), { id, message: text, type }])
    setTimeout(() => dismiss(id), ms)
  }, [dismiss])

  const value = useMemo(() => ({
    toast: push,
    success: (m) => push(m, 'success'),
    error: (m) => push(m, 'error', 5200),
  }), [push])

  const tone = { error: 'bg-danger text-white', success: 'bg-night text-white', info: 'bg-night text-white' }
  const icon = { error: 'alert', success: 'check', info: 'spark' }

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div className="pointer-events-none fixed inset-x-0 top-4 z-[90] flex flex-col items-center gap-2 px-4" aria-live="polite" role="status">
        {toasts.map((item) => (
          <div key={item.id} className={`pointer-events-auto flex max-w-md items-center gap-2.5 rounded-full py-2.5 pl-3 pr-2 text-sm font-semibold shadow-lift ${item.leaving ? 'toast-out' : 'toast-in'} ${tone[item.type] || tone.info}`}>
            <span className={`grid h-6 w-6 shrink-0 place-items-center rounded-full ${item.type === 'success' ? 'bg-ok' : 'bg-white/20'}`}><Icon name={icon[item.type] || icon.info} className="h-3.5 w-3.5" strokeWidth={2.4} /></span>
            <span className="min-w-0">{item.message}</span>
            <button type="button" onClick={() => dismiss(item.id)} aria-label={t('Dismiss')} className="grid h-7 w-7 shrink-0 place-items-center rounded-full opacity-70 hover:bg-white/15 hover:opacity-100"><Icon name="x" className="h-3.5 w-3.5" /></button>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  )
}
