import { useEffect, useLayoutEffect, useRef } from 'react'
import { getLang } from '../i18n'
import { useAuth } from '../context/AuthContext'
import { EDIT, getFonts, labelOf } from './store'
import { sectionCss } from './css'
import { when } from './lib'

/** Load a Google font once when a design uses it (published pages already carry the link). */
export function useFonts(...looks) {
  const names = looks.flatMap((l) => (l ? [l.font_h, l.font_b] : [])).filter(Boolean).join('|')
  useEffect(() => {
    const fonts = getFonts()
    names.split('|').filter((f) => fonts[f]).forEach((f) => {
      const href = `https://fonts.googleapis.com/css2?family=${f.replace(/ /g, '+')}:wght@${fonts[f]}&display=swap`
      if ([...document.querySelectorAll('link[rel="stylesheet"]')].some((x) => x.href === href)) return
      const el = document.createElement('link')
      el.rel = 'stylesheet'
      el.href = href
      document.head.appendChild(el)
    })
  }, [names])
}

/** Who, when and in which language. Screen sizes are handled in CSS. The designer always shows the section. */
export function useAllowed(s) {
  const { user } = useAuth()
  const show = s.show || {}
  if (s.hidden) return false
  if (EDIT) return true
  if (show.who === 'guest' && user) return false
  if (show.who === 'member' && !user) return false
  if (show.lang && show.lang !== getLang()) return false
  const now = Date.now()
  return !(show.from && now < when(show.from)) && !(show.to && now > when(show.to))
}

/** Attributes for an element that is itself the section (used by sticky header rows). */
export function blockProps(s) {
  return { 'data-b': s.id, 'data-h': (s.motion && s.motion.hover) || undefined, 'data-label': EDIT ? labelOf(s.type) : undefined }
}
export const BlockStyle = ({ s }) => { useFonts(s.look); const css = sectionCss(s.id, s.look, s.show); return css ? <style>{css}</style> : null }

/** Plays the entrance animation when the section scrolls into view. */
function useEntrance(motion) {
  const ref = useRef(null)
  const kind = (motion && motion.in) || ''
  const on = kind && kind !== 'none'
  useLayoutEffect(() => {
    const el = ref.current
    if (!el || !on) return undefined
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined
    el.classList.add('mo', 'mo-' + kind)
    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
      if (e.isIntersecting) { el.classList.add('mo-in'); if (!motion.again) io.unobserve(el) } else if (motion.again && e.intersectionRatio === 0) el.classList.remove('mo-in')
    }), { threshold: [0, 0.05], rootMargin: '0px 0px -6% 0px' })
    io.observe(el)
    return () => { io.disconnect(); el.classList.remove('mo', 'mo-' + kind, 'mo-in') }
  }, [kind, on, motion && motion.again, motion && motion.speed, motion && motion.delay]) // eslint-disable-line react-hooks/exhaustive-deps
  return ref
}

/** One section of a page with everything set in the designer. */
export default function Block({ s, children }) {
  const ref = useEntrance(s.motion)
  if (!useAllowed(s)) return null
  const m = s.motion || {}
  const style = m.in && m.in !== 'none' ? { '--mo-t': (m.speed || 700) + 'ms', '--mo-d': (m.delay || 0) + 'ms' } : undefined
  return (
    <>
      <BlockStyle s={s} />
      <div ref={ref} {...blockProps(s)} className={m.in === 'none' ? 'mo-off' : undefined} style={style}>{children}</div>
    </>
  )
}
