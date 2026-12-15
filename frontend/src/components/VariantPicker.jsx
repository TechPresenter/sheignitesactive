import { useMemo } from 'react'
import { t } from '../i18n'

/** Resolve the chosen { color, size } to a variant and its stock. */
export function useVariant(product, value) {
  return useMemo(() => {
    const variants = (product && product.variants) || []
    if (!variants.length) return { variant: null, needsChoice: false, stock: product ? product.stock ?? (product.in_stock ? 10 : 0) : 0 }
    const hasColor = variants.some((v) => v.color)
    const hasSize = variants.some((v) => v.size)
    const match = variants.find((v) => (!hasColor || v.color === value.color) && (!hasSize || v.size === value.size))
    return { variant: match || null, needsChoice: !match, stock: match ? match.stock : 0, hasColor, hasSize }
  }, [product, value.color, value.size])
}

/** Which saved size applies to a product, from its category. */
const sizeKey = (product) => { const c = String((product && (product.category_slug || product.category)) || '').toLowerCase(); return /bra/.test(c) ? 'bra' : /legging|short|skirt|pant|bottom/.test(c) ? 'bottom' : 'top' }

export function initialVariant(product, prefs) {
  const variants = (product && product.variants) || []
  const colors = (product && product.colors) || []
  // Pre-select the first colour that has stock; the shopper picks the size.
  const color = (colors.find((c) => variants.some((v) => v.color === c.name && v.stock > 0)) || colors[0] || {}).name || null
  const sizes = (product && product.sizes) || []
  // the shopper's saved size, when this colour has it in stock
  const mine = prefs && prefs.sizes && prefs.sizes[sizeKey(product)]
  const preferred = mine && sizes.includes(mine) && variants.some((v) => v.size === mine && (!color || v.color === color) && v.stock > 0) ? mine : null
  return { color, size: sizes.length === 1 ? sizes[0] : preferred }
}

/** Colour swatches and size pills that honour per-variant stock. */
export default function VariantPicker({ product, value, onChange, onSizeGuide, error }) {
  const variants = product.variants || []
  const colors = product.colors || []
  const sizes = product.sizes || []
  const stockFor = (color, size) => {
    const v = variants.find((x) => (!colors.length || x.color === color) && (!sizes.length || x.size === size))
    return v ? v.stock : 0
  }

  return (
    <div className="space-y-5">
      {colors.length > 0 && (
        <div>
          <p className="mb-2.5 text-sm"><span className="font-semibold text-ink">{t('Colour:')}</span> <span className="text-ink-soft">{value.color || t('Select')}</span></p>
          <div className="flex flex-wrap gap-3" role="radiogroup" aria-label={t('Colour')}>
            {colors.map((c) => {
              const active = value.color === c.name
              const any = variants.some((v) => v.color === c.name && v.stock > 0)
              return (
                <button key={c.name} type="button" role="radio" aria-checked={active} aria-label={c.name + (any ? '' : (' ' + t('(sold out)')))} title={c.name} onClick={() => onChange({ color: c.name, size: value.size && stockFor(c.name, value.size) > 0 ? value.size : null })}
                  className={`relative h-9 w-9 rounded-full transition-transform duration-200 hover:scale-110 ${active ? 'ring-2 ring-brand ring-offset-2' : 'ring-1 ring-black/15'} ${any ? '' : 'opacity-40'}`} style={{ background: c.hex || '#ccc' }}>
                  {!any && <span className="absolute inset-0 m-auto h-px w-full rotate-45 bg-night/70" />}
                </button>
              )
            })}
          </div>
        </div>
      )}

      {sizes.length > 0 && (
        <div>
          <div className="mb-2.5 flex items-center justify-between">
            <p className="text-sm"><span className="font-semibold text-ink">{t('Size:')}</span> <span className="text-ink-soft">{value.size || t('Select')}</span></p>
            {onSizeGuide && <button type="button" onClick={onSizeGuide} className="text-xs font-semibold text-brand hover:underline">{t('Size guide')}</button>}
          </div>
          <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={t('Size')}>
            {sizes.map((s) => {
              const stock = stockFor(value.color, s)
              const active = value.size === s
              return (
                <button key={s} type="button" role="radio" aria-checked={active} aria-label={t('Size {0}{1}', { 0: s, 1: stock > 0 ? '' : (' ' + t('(sold out)')) })} disabled={stock <= 0} onClick={() => onChange({ ...value, size: s })}
                  className={`h-10 min-w-12 rounded-full border px-4 text-sm font-semibold transition-all duration-200 ${active ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand'} ${stock <= 0 ? 'cursor-not-allowed text-muted line-through opacity-50 hover:border-line hover:text-muted' : ''}`}>
                  {s}
                </button>
              )
            })}
          </div>
          {error && <p className="mt-2 text-xs font-semibold text-danger" role="alert">{error}</p>}
        </div>
      )}
    </div>
  )
}
