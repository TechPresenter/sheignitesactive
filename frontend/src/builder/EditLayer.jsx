import { useEffect, useState } from 'react'
import { useLocation } from 'react-router'
import { tell } from './store'

const find = (id, type) => document.querySelector(`[data-b="${CSS.escape(id)}"]`) || (type ? document.querySelector(`[data-part="${CSS.escape(type)}"]`) : null)

/** Designer preview only: outlines sections, reports clicks to the editor and keeps links from leaving the page. */
export default function EditLayer() {
  const [hover, setHover] = useState('')
  const [picked, setPicked] = useState('')
  const [, tick] = useState(0)
  const { pathname } = useLocation()

  useEffect(() => { tell({ kind: 'ready', path: pathname }) }, [pathname])
  useEffect(() => {
    const block = (e) => (e.target && e.target.closest ? e.target.closest('[data-b]') : null)
    const click = (e) => {
      const b = block(e)
      if (e.target.closest && e.target.closest('[data-edit-live]')) return // sliders and tabs keep working
      e.preventDefault()
      e.stopPropagation()
      if (b) { setPicked(b.dataset.b); tell({ kind: 'pick', id: b.dataset.b }) }
    }
    const over = (e) => { const b = block(e); setHover(b ? b.dataset.b : '') }
    const stop = (e) => { e.preventDefault(); e.stopPropagation() }
    const select = (e) => {
      setPicked(e.detail.id || '')
      const el = e.detail.id && find(e.detail.id, e.detail.type)
      if (el && e.detail.scroll) { const r = el.getBoundingClientRect(); if (r.top < 60 || r.top > window.innerHeight * 0.55) window.scrollTo({ top: Math.max(0, r.top + window.scrollY - 150), behavior: 'smooth' }) }
    }
    const keys = (e) => { if ((e.ctrlKey || e.metaKey) && /^[szy]$/i.test(e.key)) { e.preventDefault(); tell({ kind: 'key', key: e.key.toLowerCase(), shift: e.shiftKey }) } }
    document.addEventListener('click', click, true)
    document.addEventListener('submit', stop, true)
    document.addEventListener('mouseover', over)
    document.addEventListener('mouseleave', () => setHover(''))
    document.addEventListener('keydown', keys, true)
    window.addEventListener('si:select', select)
    const timer = setInterval(() => tick((x) => x + 1), 120)
    const onScroll = () => tick((x) => x + 1)
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => {
      document.removeEventListener('click', click, true); document.removeEventListener('submit', stop, true); document.removeEventListener('mouseover', over)
      document.removeEventListener('keydown', keys, true); window.removeEventListener('si:select', select); window.removeEventListener('scroll', onScroll); clearInterval(timer)
    }
  }, [])

  const frame = (id, strong) => {
    const el = id && find(id)
    if (!el) return null
    const r = el.getBoundingClientRect()
    if (!r.width || r.bottom < 0 || r.top > window.innerHeight) return null
    return (
      <div key={(strong ? 's' : 'h') + id} className={`si-frame ${strong ? 'is-on' : ''}`} style={{ top: r.top, left: r.left, width: r.width, height: r.height }}>
        <span style={r.top < 22 ? { top: -r.top, transform: 'none' } : undefined}>{el.dataset.label}</span>
      </div>
    )
  }
  return <div aria-hidden="true">{hover !== picked && frame(hover, false)}{frame(picked, true)}</div>
}
