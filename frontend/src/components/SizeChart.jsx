import { useEffect, useState } from 'react'
import Icon from './Icon'
import { api } from '../lib/api'
import { t } from '../i18n'

// Built-in chart, used until the admin's size guide arrives or if that call fails
const FALLBACK = {
  unit: 'in',
  rows: [
    { size: 'XS', bust: '30–32', waist: '24–26', hip: '34–36' },
    { size: 'S', bust: '32–34', waist: '26–28', hip: '36–38' },
    { size: 'M', bust: '34–36', waist: '28–30', hip: '38–40' },
    { size: 'L', bust: '36–38', waist: '30–32', hip: '40–42' },
    { size: 'XL', bust: '38–40', waist: '32–34', hip: '42–44' },
  ],
  how_to: [
    { title: 'Bust', text: 'Measure around the fullest part, keeping the tape level.' },
    { title: 'Waist', text: 'Measure the narrowest part of your natural waistline.' },
    { title: 'Hips', text: 'Stand with feet together and measure the fullest part.' },
  ],
  tips: [],
  note: '',
}

let cache = null
let pending = null
function normalise(r) {
  const rows = (Array.isArray(r && r.rows) ? r.rows : []).filter((x) => x && x.size)
  if (!rows.length) return FALLBACK
  const how = (Array.isArray(r.how_to) ? r.how_to : []).filter((x) => x && x.title)
  return { unit: r.unit === 'cm' ? 'cm' : 'in', rows, how_to: how.length ? how : FALLBACK.how_to, tips: (Array.isArray(r.tips) ? r.tips : []).filter(Boolean).map(String), note: String(r.note || '') }
}

/** The size guide from the admin (`GET /size-guide`), with the built-in chart as fallback. */
export function useSizeGuide() {
  const [guide, setGuide] = useState(cache || FALLBACK)
  useEffect(() => {
    if (cache) return undefined
    let alive = true
    pending = pending || api.get('/size-guide').then(normalise).catch(() => FALLBACK)
    pending.then((g) => { cache = g; if (alive) setGuide(g) })
    return () => { alive = false }
  }, [])
  return guide
}

/** Convert a value or a range such as "30–32" between inches and centimetres (1 in = 2.54 cm). */
export function convert(value, from, to) {
  if (from === to) return value
  return String(value ?? '').replace(/\d+(?:\.\d+)?/g, (n) => {
    const v = from === 'in' ? Number(n) * 2.54 : Number(n) / 2.54
    return String(to === 'cm' ? Math.round(v) : Math.round(v * 2) / 2)
  })
}

/** Body measurement table with an inches / centimetres toggle. */
export default function SizeChart({ intro = true }) {
  const guide = useSizeGuide()
  const [unit, setUnit] = useState('in')
  const cell = (v) => convert(v, guide.unit, unit)
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        {intro ? <p className="max-w-md text-sm text-muted">{t('Body measurements. Between sizes? Size up for a relaxed fit, down for more compression.')}</p> : <span />}
        <div className="inline-flex rounded-full bg-tile p-1" role="radiogroup" aria-label={t('Units')}>
          {[['in', t('Inches')], ['cm', t('Centimetres')]].map(([u, l]) => <button key={u} type="button" role="radio" aria-checked={unit === u} onClick={() => setUnit(u)} className={`rounded-full px-4 py-1.5 text-xs font-semibold transition-colors ${unit === u ? 'bg-surface text-brand shadow-soft' : 'text-ink-soft'}`}>{l}</button>)}
        </div>
      </div>
      <div className="mt-4 overflow-x-auto rounded-xl border border-line">
        <table className="w-full min-w-[22rem] text-sm">
          <thead className="bg-tile text-left text-xs font-semibold text-ink-soft">
            <tr><th className="px-4 py-2.5">{t('Size')}</th><th className="px-4 py-2.5">{t('Bust')}</th><th className="px-4 py-2.5">{t('Waist')}</th><th className="px-4 py-2.5">{t('Hips')}</th></tr>
          </thead>
          <tbody>
            {guide.rows.map((r) => (
              <tr key={r.size} className="border-t border-line">
                <th scope="row" className="px-4 py-2.5 text-left font-bold text-ink">{r.size}</th>
                <td className="px-4 py-2.5">{cell(r.bust)}</td>
                <td className="px-4 py-2.5">{cell(r.waist)}</td>
                <td className="px-4 py-2.5">{cell(r.hip)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {guide.note && <p className="mt-3 text-xs leading-relaxed text-muted">{guide.note}</p>}
    </>
  )
}

/** Short "how to measure" tiles. */
export function MeasureTips() {
  const guide = useSizeGuide()
  return (
    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
      {guide.how_to.slice(0, 3).map((h) => (
        <div key={h.title} className="rounded-xl bg-tile p-3.5"><p className="flex items-center gap-2 text-sm font-semibold text-ink"><Icon name="ruler" className="h-4 w-4 text-brand" />{t(h.title)}</p><p className="mt-1 text-xs leading-relaxed text-muted">{t(h.text)}</p></div>
      ))}
    </div>
  )
}
