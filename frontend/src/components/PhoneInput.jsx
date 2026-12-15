import { useEffect, useMemo, useRef, useState } from 'react'
import Icon from './Icon'
import { Portal } from './ui'
import { api } from '../lib/api'
import { flagUrl } from '../lib/flags'
import { getLang } from '../i18n'
import { t } from '../i18n'

// Used until GET /countries answers (and if it fails)
const FALLBACK = [['IN', '91'], ['AE', '971'], ['US', '1'], ['GB', '44'], ['CA', '1'], ['AU', '61'], ['SG', '65'], ['NP', '977'], ['BD', '880'], ['LK', '94'], ['SA', '966'], ['QA', '974'], ['KW', '965'], ['OM', '968'], ['BH', '973'], ['MY', '60'], ['DE', '49'], ['FR', '33'], ['NZ', '64'], ['ZA', '27']].map(([iso, dial]) => ({ iso, dial }))
let cache = null
let pending = null
function useCountries() {
  const [list, setList] = useState(cache || FALLBACK)
  useEffect(() => {
    if (cache) return undefined
    let alive = true
    pending = pending || api.get('/countries').then((r) => { const rows = (Array.isArray(r) ? r : []).filter((c) => c && c.iso && c.dial).map((c) => ({ iso: String(c.iso).toUpperCase(), dial: String(c.dial).replace(/\D/g, '') })); return rows.length ? rows : FALLBACK }).catch(() => FALLBACK)
    pending.then((rows) => { cache = rows; if (alive) setList(rows) })
    return () => { alive = false }
  }, [])
  return list
}
export const dialOf = (iso, list = cache || FALLBACK) => (list.find((c) => c.iso === iso) || {}).dial || '91'

/** '' when the number is fine for the country, otherwise the message to show. */
export function phoneError(country, number, { required = true } = {}) {
  const n = String(number || '').replace(/\D/g, '')
  if (!n) return required ? t('Enter your mobile number.') : ''
  if ((country || 'IN') === 'IN') return /^[6-9]\d{9}$/.test(n) ? '' : t('Enter a valid 10-digit mobile number.')
  return n.length >= 4 && n.length <= 14 ? '' : t('Enter a valid mobile number.')
}

export function Flag({ iso, className = 'h-3.5 w-5' }) {
  const src = flagUrl(iso)
  return src ? <img src={src} alt="" width="20" height="15" loading="lazy" className={`shrink-0 rounded-[2px] object-cover ring-1 ring-black/10 ${className}`} /> : <span className={`shrink-0 rounded-[2px] bg-tile ${className}`} />
}

/**
 * Country button (flag, dial code) with a searchable list, then the number field.
 * `locked` shows the flag and code but does not let the country change.
 */
export default function PhoneInput({ id, country = 'IN', number = '', onChange, onBlur, error, locked = false, glyph, autoComplete = 'tel-national', placeholder, inputRef }) {
  const countries = useCountries()
  const [open, setOpen] = useState(false)
  const [q, setQ] = useState('')
  const [cursor, setCursor] = useState(0)
  const wrap = useRef(null)
  const search = useRef(null)
  const iso = country || 'IN'
  const names = useMemo(() => { try { return new Intl.DisplayNames([getLang()], { type: 'region' }) } catch { return null } }, [])
  const nameOf = (c) => { try { return (names && names.of(c)) || c } catch { return c } }
  const rows = useMemo(() => {
    const all = countries.map((c) => ({ ...c, name: nameOf(c.iso) }))
    const rest = all.filter((c) => c.iso !== 'IN').sort((a, b) => a.name.localeCompare(b.name))
    const india = all.filter((c) => c.iso === 'IN')
    const term = q.trim().toLowerCase().replace(/^\+/, '')
    const list = [...india, ...rest] // India pinned on top
    return term ? list.filter((c) => c.name.toLowerCase().includes(term) || c.dial.startsWith(term) || c.iso.toLowerCase() === term) : list
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [countries, q])
  const [phone] = useState(() => typeof window !== 'undefined' && window.matchMedia('(max-width: 639px)').matches)

  useEffect(() => {
    if (!open) return undefined
    setQ(''); setCursor(0)
    const timer = setTimeout(() => { if (search.current) search.current.focus() }, 30)
    const away = (e) => { if (!phone && wrap.current && !wrap.current.contains(e.target)) setOpen(false) }
    document.addEventListener('mousedown', away)
    return () => { clearTimeout(timer); document.removeEventListener('mousedown', away) }
  }, [open, phone])

  const pick = (c) => { setOpen(false); onChange({ country: c.iso, number: String(number || '') }) }
  const onKey = (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); setCursor((c) => Math.min(rows.length - 1, c + 1)) }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setCursor((c) => Math.max(0, c - 1)) }
    else if (e.key === 'Enter') { e.preventDefault(); if (rows[cursor]) pick(rows[cursor]) }
    else if (e.key === 'Escape') { e.stopPropagation(); setOpen(false) }
  }
  const max = iso === 'IN' ? 10 : 14
  const list = (
    <div className="flex min-h-0 flex-1 flex-col" onKeyDown={onKey}>
      <label className="m-2 flex h-10 shrink-0 items-center gap-2 rounded-lg bg-tile px-3"><Icon name="search" className="h-4 w-4 shrink-0 text-muted" /><span className="sr-only">{t('Search country')}</span><input ref={search} value={q} onChange={(e) => { setQ(e.target.value); setCursor(0) }} placeholder={t('Search country or code')} autoComplete="off" className="h-full min-w-0 flex-1 bg-transparent text-sm text-ink outline-none placeholder:text-muted" /></label>
      <ul role="listbox" aria-label={t('Country')} className="min-h-0 flex-1 overflow-y-auto pb-1.5">
        {rows.map((c, i) => (
          <li key={c.iso} role="option" aria-selected={c.iso === iso}>
            <button type="button" onClick={() => pick(c)} onMouseEnter={() => setCursor(i)} ref={i === cursor ? (el) => { if (el && open) el.scrollIntoView({ block: 'nearest' }) } : undefined} className={`flex w-full items-center gap-3 px-3.5 py-2.5 text-left text-sm transition-colors ${i === cursor ? 'bg-tile' : ''} ${c.iso === iso ? 'font-semibold text-brand' : 'text-ink'}`}>
              <Flag iso={c.iso} /><span className="min-w-0 flex-1 truncate">{c.name}</span><span className="shrink-0 text-muted">+{c.dial}</span>
            </button>
          </li>
        ))}
        {rows.length === 0 && <li className="px-4 py-4 text-sm text-muted">{t('No country matches that.')}</li>}
      </ul>
    </div>
  )
  return (
    <div ref={wrap} className="relative" onClick={(e) => { if (!e.target.closest('button, input')) e.preventDefault() }}>
      <div className={`field flex items-stretch !p-0 focus-within:border-brand ${error ? 'err' : ''}`}>
        {/* the number field comes first in the DOM so a wrapping label points at it; the country button is shown before it */}
        <input id={id} ref={inputRef} type="tel" inputMode="numeric" autoComplete={autoComplete} maxLength={max} value={number || ''} onBlur={onBlur} onChange={(e) => onChange({ country: iso, number: e.target.value.replace(/\D/g, '').slice(0, max) })} placeholder={placeholder || (iso === 'IN' ? t('10-digit mobile') : t('Mobile number'))} aria-invalid={Boolean(error)} className="h-full min-w-0 flex-1 rounded-r-[inherit] bg-transparent px-3 py-2.5 text-ink outline-none placeholder:text-muted" />
        <button type="button" disabled={locked} onClick={() => setOpen((o) => !o)} aria-haspopup="listbox" aria-expanded={open} aria-label={t('Country code: {0} +{1}', { 0: nameOf(iso), 1: dialOf(iso, countries) })} className={`order-first flex shrink-0 items-center gap-1.5 rounded-l-[inherit] border-r border-line pl-3 pr-2 text-sm font-semibold text-ink ${locked ? 'cursor-default' : 'hover:bg-tile'}`}>
          {glyph && <Icon name={glyph} className="h-4 w-4 text-[#25d366]" />}
          <Flag iso={iso} /><span>+{dialOf(iso, countries)}</span>{!locked && <Icon name="chevron-down" className={`h-3.5 w-3.5 text-muted transition-transform ${open ? 'rotate-180' : ''}`} />}
        </button>
      </div>
      {open && !phone && <div className="panel-down absolute left-0 top-full z-30 mt-1.5 flex max-h-72 w-72 flex-col overflow-hidden rounded-xl bg-raised shadow-lift ring-1 ring-line">{list}</div>}
      {open && phone && (
        <Portal>
          <div className="fixed inset-0 z-[90] flex flex-col justify-end">
            <div className="absolute inset-0 animate-fade-in bg-black/50" onClick={() => setOpen(false)} aria-hidden="true" />
            <div role="dialog" aria-modal="true" aria-label={t('Choose country')} className="relative flex h-[75dvh] animate-slide-up flex-col rounded-t-3xl bg-surface pb-[env(safe-area-inset-bottom)]">
              <div className="flex shrink-0 items-center justify-between px-4 pt-4"><p className="text-base font-bold text-ink">{t('Choose country')}</p><button type="button" onClick={() => setOpen(false)} aria-label={t('Close')} className="grid h-9 w-9 place-items-center rounded-full bg-tile text-ink"><Icon name="x" className="h-4 w-4" /></button></div>
              {list}
            </div>
          </div>
        </Portal>
      )}
    </div>
  )
}
