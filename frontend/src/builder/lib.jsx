import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { BASE } from '../lib/api'
import { getLang, t } from '../i18n'

/** Text of a field: the Hindi value typed in the designer, else the store's own translation. */
export function v(c, key) {
  if (!c) return ''
  if (getLang() === 'hi' && c[key + '_hi']) return c[key + '_hi']
  return c[key] ? t(c[key]) : ''
}
export const rows = (c, key) => (c && Array.isArray(c[key]) ? c[key] : [])

/** Uploaded picture path → resized picture address (same rule as media_url() in PHP). */
export function media(path, width = 1200) {
  if (!path) return ''
  if (/^https:\/\//i.test(path)) return path
  const p = String(path).replace(/^\/+/, '')
  return /\.svg$/i.test(p) ? `${BASE}/uploads/${p}` : `${BASE}/media/${width}/${p}`
}

/** Any link typed in the designer: pages of the store, places on the page, other websites, #popup. */
export function Go({ to, children, className, ...rest }) {
  const href = String(to || '').trim()
  if (!href) return <span className={className} {...rest}>{children}</span>
  if (/^(https?:|mailto:|tel:)/i.test(href)) return <a href={href} className={className} {...(/^http/i.test(href) ? { target: '_blank', rel: 'noopener noreferrer' } : {})} {...rest}>{children}</a>
  const hash = href.includes('#') ? href.slice(href.indexOf('#') + 1) : ''
  const onClick = (e) => {
    if (rest.onClick) rest.onClick(e)
    if (hash === 'popup') { e.preventDefault(); window.dispatchEvent(new Event('si:popup')); return }
    const el = hash && document.getElementById(hash)
    if (el) { e.preventDefault(); el.scrollIntoView({ behavior: 'smooth', block: 'start' }) }
  }
  return <Link to={href.startsWith('#') ? { hash: href } : href} className={className} {...rest} onClick={onClick}>{children}</Link>
}

const BTN = {
  solid: 'bx-btn bg-brand text-white hover:bg-brand-dark',
  outline: 'border border-current hover:bg-black/5',
  text: '!px-0 underline underline-offset-4 hover:no-underline',
}
export function Buttons({ list, className = '' }) {
  const items = (list || []).filter((b) => b && b.label)
  if (!items.length) return null
  return <div className={`flex flex-wrap gap-3 ${className}`}>{items.map((b, i) => <Go key={i} to={b.link || '/shop'} className={`inline-flex h-12 items-center justify-center rounded px-7 text-sm font-semibold transition-colors ${BTN[b.style] || BTN.solid}`}>{v(b, 'label')}</Go>)}</div>
}

/** Plain text from a text area: an empty line starts a new paragraph. */
export function Paras({ text, className = '' }) {
  return String(text || '').split(/\n\s*\n/).filter((x) => x.trim()).map((x, i) => <p key={i} className={`whitespace-pre-line ${i > 0 ? 'mt-4' : ''} ${className}`}>{x.trim()}</p>)
}

/** "2026-12-31T18:00" typed in the designer is Indian time. */
export const when = (s) => (s ? Date.parse(s + ':00+05:30') : NaN)

/** Seconds left until a moment typed in the designer; null when none is set. */
export function useLeft(ends) {
  const at = when(ends)
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    if (!Number.isFinite(at)) return undefined
    const timer = setInterval(() => setNow(Date.now()), 1000)
    return () => clearInterval(timer)
  }, [at])
  return Number.isFinite(at) ? Math.max(0, Math.floor((at - now) / 1000)) : null
}

/** Does a "show on" choice match the address? */
export function onPage(pages, path) {
  if (!pages || pages === 'all') return true
  return { home: path === '/', shop: path.startsWith('/shop'), product: path.startsWith('/product'), blog: path.startsWith('/blog'), cart: path === '/cart' }[pages] || false
}
