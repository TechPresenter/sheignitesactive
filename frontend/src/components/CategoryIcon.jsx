// Illustrated two-tone garment icons (64×64). Colours come from CSS variables so a tile can tint them:
//   --ci-body   filled body        (default: accent tint)
//   --ci-line   outline and seams  (default: ink at 80%)
//   --ci-accent waistbands, zips   (default: brand red)
const BODY = 'var(--ci-body, var(--color-brand-tint))'
const LINE = 'var(--ci-line, color-mix(in srgb, var(--color-ink) 80%, transparent))'
const ACCENT = 'var(--ci-accent, var(--color-brand))'

const body = { fill: BODY, stroke: LINE, strokeWidth: 1.8, strokeLinejoin: 'round', strokeLinecap: 'round' }
const seam = { fill: 'none', stroke: LINE, strokeWidth: 1.1, strokeLinecap: 'round', strokeLinejoin: 'round', opacity: 0.55 }
const band = { fill: ACCENT, stroke: LINE, strokeWidth: 1.8, strokeLinejoin: 'round' }
const trim = { fill: 'none', stroke: ACCENT, strokeWidth: 2.2, strokeLinecap: 'round', strokeLinejoin: 'round' }
const shine = { fill: 'none', stroke: '#fff', strokeWidth: 1.6, strokeLinecap: 'round', opacity: 0.6 }
const Ground = ({ rx = 17 }) => <ellipse cx="32" cy="59" rx={rx} ry="2.3" fill={LINE} opacity="0.16" />

const ART = {
  bra: (
    <>
      <Ground />
      <path {...body} d="M19 8h5c0 8 3 14 8 14s8-6 8-14h5c0 8 2 13 7 18l-1.600 14H13.600L12 26c5-5 7-10 7-18Z" />
      <path {...band} d="M13.600 40h36.800l-.600 7H14.200l-.600-7Z" />
      <path {...seam} d="M32 22v18M20.500 31c3.500 3.600 8 3.600 11.500 0 3.500 3.600 8 3.600 11.500 0" />
      <path {...shine} d="M16.500 28.500c.600 3 .900 5.500 1.100 8" />
    </>
  ),
  tee: (
    <>
      <Ground />
      <path {...body} d="M22 9c3 4.500 17 4.500 20 0l12 6 4 12-9 3-2-5v29H17V25l-2 5-9-3 4-12 12-6Z" />
      <path {...trim} d="M22 9c3 6.500 17 6.500 20 0" />
      <path {...seam} d="M17 25l2-8M47 25l-2-8M17 49.500h30" />
      <path {...shine} d="M21 28v14" />
    </>
  ),
  leggings: (
    <>
      <Ground rx={14} />
      <path {...body} d="M17.200 13h29.600L44 55.500h-8L32.600 25h-1.200L28 55.500h-8L17.200 13Z" />
      <path {...band} d="M18 7h28l.800 6.500H17.200L18 7Z" />
      <path {...seam} d="M22 17l1.800 35M42 17l-1.800 35M32 13.500V25" />
      <path {...trim} d="M20.300 51h7.400M36.300 51h7.400" />
      <path {...shine} d="M24.500 19l.900 14" />
    </>
  ),
  shorts: (
    <>
      <Ground />
      <path {...body} d="M13.200 18h37.600L54 45H36.500L32 29l-4.500 16H10l3.200-27Z" />
      <path {...band} d="M14 11.500h36l.800 7H13.200l.800-7Z" />
      <path {...seam} d="M32 18.500V29M11 40.500h17.500M35.500 40.500H53M19 19c0 4-1.500 7-4.500 8.500M45 19c0 4 1.500 7 4.500 8.500" />
      <path {...trim} d="M30 18.500c-.500 2.500-1.500 4-3 5M34 18.500c.500 2.500 1.500 4 3 5" />
      <path {...shine} d="M17 24l-1 9" />
    </>
  ),
  skirt: (
    <>
      <Ground rx={20} />
      <path {...body} d="M20 16h24l12 34-6 2.500-6-2.500-6 2.500-6-2.500-6 2.500-6-2.500-6 2.500L8 50l12-34Z" />
      <path {...band} d="M20 9.500h24V16H20z" />
      <path {...seam} d="M25 16.500l-5 33.500M29.500 16.500L26 52M34.500 16.500L38 52M39 16.500l5 33.500" />
      <path {...shine} d="M22 21l-6 20" />
    </>
  ),
  dress: (
    <>
      <Ground rx={20} />
      <path {...body} d="M24 6h3c0 6 2 9 5 9s5-3 5-9h3c0 6 2 9 5 12l-3 12 12 24H10l12-24-3-12c3-3 5-6 5-12Z" />
      <path {...trim} d="M22.200 30h19.600" />
      <path {...seam} d="M27 33.500L22 53M32 33v20.500M37 33.500L42 53M32 15v14" />
      <path {...shine} d="M22.500 34l-6.500 15" />
    </>
  ),
  jumpsuit: (
    <>
      <Ground rx={14} />
      <path {...body} d="M24 5h3c0 5 2 7.500 5 7.500S37 10 37 5h3c0 5 2 8 5 10l-2 13 3 28.500H36L32.600 34h-1.200L28 56.500H18L21 28l-2-13c3-2 5-5 5-10Z" />
      <path {...band} d="M20.700 26h22.600l-.300 4.500H21l-.300-4.500Z" />
      <path {...seam} d="M32 12.500V26M32 30.500V34M22.500 34l-1.700 20M41.500 34l1.700 20" />
      <path {...shine} d="M22.500 17l.900 7" />
    </>
  ),
  jacket: (
    <>
      <Ground rx={20} />
      <path {...body} d="M23 8l5-2h8l5 2 12 6 5 32-8 2-3-22v28H17V26l-3 22-8-2 5-32 12-6Z" />
      <path {...seam} d="M17 26l1.500-9M47 26l-1.500-9M17 50h30M6.800 42.500l7.700 1.900M57.200 42.500l-7.700 1.900M23 31h5M36 31h5" />
      <path {...trim} d="M32 9.500V54" />
      <path {...body} d="M23 8l5 6 4-4.500 4 4.500 5-6-5-2h-8l-5 2Z" />
      <rect x="30.300" y="17" width="3.400" height="5.500" rx="1" fill={ACCENT} stroke={LINE} strokeWidth="1" />
      <path {...shine} d="M20.500 30v14" />
    </>
  ),
  set: (
    <>
      <Ground rx={15} />
      <path {...body} d="M20 6h4c0 5 3 8 8 8s8-3 8-8h4c0 5 2 8 5 11l-1.600 9.500H16.600L15 17c3-3 5-6 5-11Z" />
      <path {...trim} d="M17 22.500h30" />
      <path {...body} d="M16.200 37h31.600L45 56.500h-8.500L32.600 43h-1.200L27.500 56.500H19L16.200 37Z" />
      <path {...band} d="M17 31h30l.800 6.500H16.200L17 31Z" />
      <path {...seam} d="M32 14v8M32 37.500V43M21.500 41l1.200 12.500M42.500 41l-1.200 12.500" />
      <path {...shine} d="M18.500 18.500l.700 3M20.500 41.500l.800 8" />
    </>
  ),
  generic: (
    <>
      <Ground rx={20} />
      <path fill="none" stroke={LINE} strokeWidth="1.800" strokeLinecap="round" d="M28.500 12.500a3.800 3.800 0 1 1 5.800 3.200c-1.500 1-2.300 2-2.300 3.800V22" />
      <path {...body} d="M32 22l23 15.500c2.500 1.700 1.300 5.500-1.700 5.500H10.700c-3 0-4.200-3.800-1.700-5.500L32 22Z" />
      <path {...trim} d="M17 39h30" />
      <path {...shine} d="M22 33l-6 4" />
    </>
  ),
}

const ALIASES = { bra: 'bra', 'sports-bras': 'bra', tee: 'tee', top: 'tee', 'tops-tees': 'tee', leggings: 'leggings', shorts: 'shorts', skirt: 'skirt', skirts: 'skirt', dress: 'dress', dresses: 'dress', jumpsuit: 'jumpsuit', jumpsuits: 'jumpsuit', jacket: 'jacket', jackets: 'jacket', set: 'set', sets: 'set' }

/** Pick the artwork from a category's `icon` key, falling back to its slug. */
export function categoryArt(category) {
  if (!category) return 'generic'
  return ALIASES[category.icon] || ALIASES[category.slug] || Object.keys(ALIASES).map((k) => (String(category.slug || '').includes(k) ? ALIASES[k] : null)).find(Boolean) || 'generic'
}

export default function CategoryIcon({ category, name, className = 'h-7 w-7', ...rest }) {
  const key = name && ART[name] ? name : categoryArt(category)
  return <svg viewBox="0 0 64 64" className={`shrink-0 ${className}`} aria-hidden="true" focusable="false" {...rest}>{ART[key]}</svg>
}
