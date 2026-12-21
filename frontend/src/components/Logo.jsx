import { Link } from 'react-router'
import { BASE } from '../lib/api'
import { media } from '../builder/lib'
import { usePart } from '../builder/store'
import { t } from '../i18n'

// Emblem-only mark for small sizes; the full round logo (uploads/brand/logo.jpg) is used in emails, admin login and sharing.
export const LOGO_SRC = BASE + '/uploads/brand/logo-mark.jpg?v=2'

/**
 * The brand emblem in a soft squircle with a thin accent-to-orange gradient ring.
 * The ring turns a little when the logo (or any `.group` parent) is hovered.
 */
export function LogoMark({ className = 'h-[3.25rem] w-[3.25rem]' }) {
  return (
    <span className={`logo-mark ${className}`}>
      <span className="logo-ring" aria-hidden="true" />
      <span className="logo-face">
        <img src={LOGO_SRC} alt="" width="104" height="104" decoding="async" onError={(e) => { e.currentTarget.style.display = 'none' }} />
      </span>
    </span>
  )
}

/** Greyscale emblem with a slow pulse: sits in the middle of loading skeletons. */
export function LogoPulse({ className = 'w-2/5' }) {
  return <span className={`logo-pulse block aspect-square overflow-hidden rounded-full ${className}`} aria-hidden="true"><img src={LOGO_SRC} alt="" className="h-full w-full object-cover" onError={(e) => { e.currentTarget.style.visibility = 'hidden' }} /></span>
}

/** App loader: the emblem with a thin accent ring spinning around it and the wordmark beneath. */
export function LogoLoader({ label = t('Loading') }) {
  return (
    <div className="grid min-h-[55vh] place-items-center" role="status" aria-label={label}>
      <div className="flex flex-col items-center">
        <span className="relative grid h-24 w-24 place-items-center">
          <span className="logo-spin absolute inset-0 rounded-full" aria-hidden="true" />
          <LogoMark className="h-[4.25rem] w-[4.25rem]" />
        </span>
        <span className="mt-4 whitespace-nowrap text-lg font-extrabold italic tracking-tight text-brand">SHE IGNITES</span>
      </div>
    </div>
  )
}

const SIZES = {
  // 44px on phones, 52px from lg up
  header: { mark: 'h-11 w-11 lg:h-[3.25rem] lg:w-[3.25rem]', word: 'text-[1.25rem] lg:text-[1.6rem]', sub: 'text-[0.5rem] lg:text-[0.58rem]' },
  drawer: { mark: 'h-11 w-11', word: 'text-[1.25rem]', sub: 'text-[0.5rem]' },
  footer: { mark: 'h-16 w-16', word: 'text-[1.6rem]', sub: 'text-[0.6rem]' },
  hero: { mark: 'h-20 w-20', word: 'text-[1.9rem]', sub: 'text-[0.66rem]' },
}

/** Shared logo: emblem + "SHE IGNITES" wordmark with a small "ACTIVE & CO" line under it. */
export default function Logo({ size = 'header', light = false, link = true, onClick, stacked = false, className = '' }) {
  const s = SIZES[size] || SIZES.header
  const bar = usePart('header', 'bar')
  const c = (size === 'header' && bar && bar.content) || {}
  const zoom = c.logo_size && c.logo_size !== 100 ? { zoom: c.logo_size / 100 } : undefined
  const body = c.logo ? <img src={media(c.logo, 480)} alt="" className="h-11 w-auto max-w-[13rem] object-contain lg:h-[3.25rem]" style={zoom} /> : (
    <>
      <LogoMark className={s.mark} />
      {c.tagline !== false && <span className={`leading-none ${stacked ? 'text-center' : ''}`}>
        <span className={`block whitespace-nowrap font-extrabold italic tracking-tight ${s.word} ${light ? 'text-white' : 'text-brand'}`}>SHE IGNITES</span>
        <span className={`mt-1 whitespace-nowrap font-semibold tracking-[0.34em] ${s.sub} ${light ? 'text-white/60' : 'text-muted'} ${size === 'header' ? 'hidden min-[380px]:block' : 'block'}`}>ACTIVE &amp; CO</span>
      </span>}
    </>
  )
  const cls = `group flex shrink-0 items-center ${stacked ? 'flex-col gap-3' : 'gap-2.5'} ${className}`
  if (!link) return <span className={cls}>{body}</span>
  return <Link to="/" onClick={onClick} className={cls} style={c.logo ? undefined : zoom} aria-label={t('SHE IGNITES ACTIVE & CO — home')}>{body}</Link>
}
