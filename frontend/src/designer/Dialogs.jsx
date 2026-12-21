import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import Icon from '../components/Icon'
import { DZ, READY, typeOf } from './util'

export function Modal({ title, children, onClose, wide, foot }) {
  const box = useRef(null)
  useEffect(() => {
    const before = document.activeElement
    const first = box.current.querySelector('input:not([hidden]), .dlg-body button, .dlg-foot button')
    if (first) first.focus()
    const key = (e) => {
      if (e.key === 'Escape') { e.stopPropagation(); onClose() }
      if (e.key !== 'Tab') return
      const all = [...box.current.querySelectorAll('button:not(:disabled), input:not([hidden]), select, textarea, a[href]')]
      const at = all.indexOf(document.activeElement)
      if (e.shiftKey && at <= 0) { e.preventDefault(); all[all.length - 1].focus() } else if (!e.shiftKey && at === all.length - 1) { e.preventDefault(); all[0].focus() }
    }
    const el = box.current
    el.addEventListener('keydown', key)
    return () => { el.removeEventListener('keydown', key); if (before && before.focus) before.focus() }
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  return createPortal(
    <div className="dlg" onMouseDown={(e) => { if (e.target === e.currentTarget) onClose() }}>
      <div ref={box} className={`dlg-box ${wide ? 'wide' : ''}`} role="dialog" aria-modal="true" aria-label={title}>
        <header><h2>{title}</h2><button type="button" className="ib" onClick={onClose} aria-label="Close"><Icon name="x" /></button></header>
        <div className="dlg-body">{children}</div>
        {foot && <div className="dlg-foot">{foot}</div>}
      </div>
    </div>, document.body)
}

/** Question with buttons: choices = [[value, label, 'main'|'red'|'']…]. */
export function Ask({ title, text, choices, onAnswer }) {
  return (
    <Modal title={title} onClose={() => onAnswer(null)} foot={<><button type="button" className="btn" onClick={() => onAnswer(null)}>Cancel</button>{choices.map(([v, l, kind]) => <button key={v} type="button" className={`btn ${kind || ''}`} onClick={() => onAnswer(v)}>{l}</button>)}</>}>
      <p>{text}</p>
    </Modal>
  )
}

/** Searchable list in groups: [[group, [[value, label, image, hint]…]]…]. */
export function Chooser({ title, groups, onPick, onClose, keep, chosen = [] }) {
  const [q, setQ] = useState('')
  const hit = (x) => (x[1] + ' ' + x[0]).toLowerCase().includes(q.trim().toLowerCase())
  const list = groups.map(([g, rows]) => [g, rows.filter(hit)]).filter(([, rows]) => rows.length)
  return (
    <Modal title={title} onClose={onClose} foot={keep && <button type="button" className="btn main" onClick={onClose}>Done</button>}>
      <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search" aria-label="Search" />
      {!list.length && <p className="muted">Nothing found for “{q}”.</p>}
      {list.map(([g, rows]) => (
        <section key={g} className="choose"><h3>{g}</h3>
          <ul>{rows.slice(0, 200).map(([v, l, img, hint]) => <li key={v}><button type="button" aria-pressed={chosen.includes(v)} onClick={() => onPick(v)}>{img && <img src={img} alt="" loading="lazy" />}<span>{l}<small>{hint || (keep ? '' : v)}</small></span>{chosen.includes(v) && <Icon name="check" />}</button></li>)}</ul>
        </section>
      ))}
    </Modal>
  )
}

/** Library of sections that can be added to this page. */
export function AddSection({ doc, present, onAdd, onClose }) {
  const [q, setQ] = useState('')
  const d = DZ.docs[doc]
  const rows = d.allowed.filter((t) => { const x = typeOf(t); return !((x.core || x.single) && present.includes(t)) })
  const cards = rows.flatMap((t) => {
    const x = typeOf(t)
    const g = d.core.includes(t) || x.core ? 'This page' : x.group || 'More'
    return READY[t] ? READY[t].map(([label, desc, content, look]) => ({ t, g, label, desc, icon: x.icon, content, look })) : [{ t, g, label: x.label, desc: x.desc, icon: x.icon }]
  }).filter((c) => (c.label + ' ' + c.desc + ' ' + c.g).toLowerCase().includes(q.trim().toLowerCase()))
  const order = ['This page', 'Building blocks', 'Banners', 'Products', 'Offers', 'Story']
  const groups = [...new Set(cards.map((c) => c.g))].sort((a, b) => (order.indexOf(a) + 99) % 99 - (order.indexOf(b) + 99) % 99)
  return (
    <Modal title="Add a section" wide onClose={onClose}>
      <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search sections" aria-label="Search sections" />
      {!cards.length && <p className="muted">{q ? `Nothing found for “${q}”.` : 'Every section this page can have is already there.'}</p>}
      {groups.map((g) => (
        <section key={g} className="choose"><h3>{g}</h3>
          <div className="addgrid">{cards.filter((c) => c.g === g).map((c) => <button key={c.t + c.label} type="button" onClick={() => onAdd(c.t, c.content, c.look)}><span><Icon name={c.icon || 'grid'} /></span><b>{c.label}</b><small>{c.desc}</small></button>)}</div>
        </section>
      ))}
    </Modal>
  )
}
