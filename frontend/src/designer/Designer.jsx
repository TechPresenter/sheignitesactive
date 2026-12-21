import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import Icon from '../components/Icon'
import { AddSection, Ask, Modal } from './Dialogs'
import Fields, { Grip } from './Fields'
import { MailPreview, StorePreview } from './Preview'
import { LOOKS, THEMES, call, clone, docOf, makeSection, move, newId, same, summary, typeOf } from './util'

const WHOLE = ['header', 'menu', 'footer', 'site', 'offers', 'popups']
const svg = (d) => <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{d}</svg>
const G = {
  undo: svg(<path d="M8.500 5 4 9.500 8.500 14M4.500 9.500H14a5.500 5.500 0 0 1 0 11h-3" />), redo: svg(<path d="M15.500 5 20 9.500 15.500 14M19.500 9.500H10a5.500 5.500 0 0 0 0 11h3" />),
  desktop: svg(<><rect x="3" y="4.500" width="18" height="12" rx="2" /><path d="M9 20h6M12 16.500V20" /></>), tablet: svg(<><rect x="5" y="3" width="14" height="18" rx="2.500" /><path d="M11 17.800h2" /></>), phone: svg(<><rect x="7" y="3" width="10" height="18" rx="2.500" /><path d="M11 17.800h2" /></>),
  gear: svg(<><path d="M4 7h9M17 7h3M4 17h3M11 17h9" /><circle cx="15" cy="7" r="2" /><circle cx="9" cy="17" r="2" /></>), panels: svg(<><rect x="3.500" y="4.500" width="17" height="15" rx="2" /><path d="M9 4.500v15M15 4.500v15" /></>), dots: svg(<><circle cx="5" cy="12" r=".9" /><circle cx="12" cy="12" r=".9" /><circle cx="19" cy="12" r=".9" /></>),
}

/** Tabs that make sense for a section. */
function tabsFor(doc, type) {
  if (doc === 'emails' || ['coupon_style', 'product_offers', 'sale_badge', 'main_menu', 'phone_extra'].includes(type)) return ['Content']
  if (doc === 'menu') return ['Content', 'Look']
  if (doc === 'header' || doc === 'popups') return ['Content', 'Look', 'Visibility']
  return ['Content', 'Look', 'Visibility', 'Motion']
}
const PART = { Look: 'look', Visibility: 'show', Motion: 'motion' }

export default function Designer({ boot }) {
  const [doc, setDoc] = useState(boot.open)
  const [docs, setDocs] = useState(() => Object.fromEntries(Object.entries(boot.state).map(([k, s]) => [k, s.data])))
  const [meta, setMeta] = useState(() => Object.fromEntries(Object.entries(boot.state).map(([k, s]) => [k, { rev: s.rev, draft: s.draft, live: s.live }])))
  const [saved, setSaved] = useState(docs)
  const [path, setPath] = useState(docOf(boot.open).path || '/')
  const [selId, setSel] = useState(() => (['popups', 'emails'].includes(boot.open) && docs[boot.open].sections[0] ? docs[boot.open].sections[0].id : ''))
  const [tab, setTab] = useState('Content')
  const [device, setDevice] = useState('desktop')
  const [lang, setLang] = useState('en')
  const [dark, setDark] = useState(false)
  const [panels, setPanels] = useState(() => window.innerWidth > 1180)
  const [side, setSide] = useState('')          // which panel is open on small screens
  const [open, setOpen] = useState('')          // add | pages | more | history
  const [many, setMany] = useState(null)        // ids while choosing several
  const [ask, setAsk] = useState(null)
  const [note, setNote] = useState(null)
  const [busy, setBusy] = useState('')
  const [, redraw] = useState(0)
  const now = useRef(docs)
  const past = useRef({})

  const data = docs[doc]
  const sel = data.sections.find((s) => s.id === selId) || null
  const dirty = (k) => docs[k] !== saved[k]
  const pending = Object.keys(docs).filter((k) => dirty(k) || meta[k].draft)
  const anyDirty = Object.keys(docs).some(dirty)
  const isCore = (type) => docOf(doc).core.includes(type)
  const once = (type) => !!(typeOf(type).core || typeOf(type).single)
  const fixed = (type) => boot.fixed.includes(type)

  const notify = useCallback((text, kind = 'good') => { const id = Date.now(); setNote({ text, kind, id }); setTimeout(() => setNote((n) => (n && n.id === id ? null : n)), kind === 'bad' ? 7000 : 3200) }, [])

  /* ---------------------------------------------------------- changing and undoing */
  const put = useCallback((k, next) => { now.current = { ...now.current, [k]: next }; setDocs(now.current) }, [])
  const change = useCallback((k, next, tag = '') => {
    const h = past.current[k] || (past.current[k] = { back: [], fwd: [], tag: '', at: 0 })
    // typing in one field is one step
    if (!tag || h.tag !== tag || Date.now() - h.at > 1200) h.back.push(now.current[k])
    if (h.back.length > 120) h.back.shift()
    h.fwd = []; h.tag = tag; h.at = Date.now()
    put(k, next)
  }, [put])
  const step = useCallback((k, dir) => {
    const h = past.current[k]
    const from = h && (dir < 0 ? h.back : h.fwd)
    if (!from || !from.length) return
    ;(dir < 0 ? h.fwd : h.back).push(now.current[k])
    h.tag = ''
    put(k, from.pop())
    redraw((x) => x + 1)
  }, [put])
  const hist = past.current[doc] || { back: [], fwd: [] }

  const sections = (next, tag) => change(doc, { ...now.current[doc], sections: next }, tag)
  const edit = (id, part, k, v) => sections(now.current[doc].sections.map((s) => (s.id === id ? { ...s, [part]: { ...s[part], [k]: v } } : s)), id + part + k)
  const setSetting = (k, v) => change(doc, { ...now.current[doc], settings: { ...now.current[doc].settings, [k]: v } }, 'set' + k)

  const go = (k, keepPath, id) => {
    setDoc(k); setMany(null); setOpen(''); setTab('Content')
    const first = ['popups', 'emails'].includes(k) ? now.current[k].sections[0] : null
    setSel(id || (first ? first.id : ''))
    if (!keepPath && !WHOLE.includes(k) && k !== 'emails') setPath(docOf(k).path || '/')
    window.history.replaceState(null, '', '?page=' + k)
  }
  const pick = (id) => {
    const mine = now.current[doc].sections.find((s) => s.id === id)
    if (mine) { setSel(id); setTab((x) => (tabsFor(doc, mine.type).includes(x) ? x : 'Content')); setSide('right'); return }
    const other = ['header', 'menu', 'footer', 'offers', 'popups'].find((k) => now.current[k].sections.some((s) => s.id === id))
    if (other) { go(other, true, id); setSide('right') }
  }

  const act = {
    toggle: (id) => sections(data.sections.map((s) => (s.id === id ? { ...s, hidden: !s.hidden } : s))),
    move: (id, by) => { const i = data.sections.findIndex((s) => s.id === id); const to = i + by; if (to >= 0 && to < data.sections.length) sections(move(data.sections, i, to)) },
    copy: (id) => { const i = data.sections.findIndex((s) => s.id === id); const x = { ...clone(data.sections[i]), id: newId() }; sections([...data.sections.slice(0, i + 1), x, ...data.sections.slice(i + 1)]); setSel(x.id) },
    remove: (ids) => { sections(data.sections.filter((s) => !ids.includes(s.id))); if (ids.includes(selId)) setSel(''); notify(ids.length > 1 ? `${ids.length} sections deleted. Undo brings them back.` : 'Section deleted. Undo brings it back.') },
    add: (type, content, look) => { const x = makeSection(type, content, look); const i = data.sections.findIndex((s) => s.id === selId); sections(i < 0 ? [...data.sections, x] : [...data.sections.slice(0, i + 1), x, ...data.sections.slice(i + 1)]); setSel(x.id); setTab('Content'); setOpen('') },
  }

  /* ---------------------------------------------------------- saving */
  const send = async (k, publish, force) => {
    const body = now.current[k]
    const r = await call(publish ? 'publish' : 'save', { doc: k, data: body, rev: force ? null : meta[k].rev })
    if (r.conflict) { setAsk({ kind: 'conflict', k, publish, by: r.by }); return false }
    if (!r.ok) { notify(r.error, 'bad'); return false }
    setSaved((s) => ({ ...s, [k]: body }))
    setMeta((m) => ({ ...m, [k]: { rev: r.state.rev, draft: r.state.draft, live: r.state.live } }))
    return true
  }
  const save = async () => {
    const list = Object.keys(docs).filter((k) => now.current[k] !== saved[k])
    if (!list.length) { notify('Everything is saved.'); return }
    setBusy('save')
    let ok = true
    for (const k of list) ok = (await send(k, false)) && ok
    setBusy('')
    if (ok) notify('Draft saved. Visitors see it after Publish.')
  }
  const publish = async (list) => {
    setBusy('publish')
    let ok = true
    for (const k of list) ok = (await send(k, true)) && ok
    setBusy('')
    if (ok) notify(list.length > 1 ? `${list.map((k) => docOf(k).label).join(', ')} are live now.` : `${docOf(list[0]).label} is live now.`)
  }
  const startPublish = () => {
    const others = pending.filter((k) => k !== doc)
    const mine = pending.includes(doc)
    if (!mine && !others.length) { notify('Visitors already see the newest version.'); return }
    if (!others.length) { publish([doc]); return }
    setAsk({ kind: 'publish', others, mine })
  }
  const reload = async (k, action) => {
    const r = await call(action, { doc: k })
    if (!r.ok) { notify(r.error, 'bad'); return }
    put(k, r.state.data)
    past.current[k] = undefined
    setSaved((s) => ({ ...s, [k]: r.state.data }))
    setMeta((m) => ({ ...m, [k]: { rev: r.state.rev, draft: r.state.draft, live: r.state.live } }))
    if (k === doc) setSel('')
  }
  const replaceWith = (next, text) => { change(doc, next); setSel(''); setOpen(''); notify(text) }

  const keys = useRef(null)
  useEffect(() => { keys.current = ({ key, shift }) => { if (key === 's') save(); else step(doc, key === 'y' || shift ? 1 : -1) } })
  useEffect(() => {
    const down = (e) => { if ((e.ctrlKey || e.metaKey) && /^[szy]$/i.test(e.key)) { e.preventDefault(); keys.current({ key: e.key.toLowerCase(), shift: e.shiftKey }) } else if (e.key === 'Escape') setOpen('') }
    document.addEventListener('keydown', down)
    return () => document.removeEventListener('keydown', down)
  }, [])
  useEffect(() => {
    if (!anyDirty) return undefined
    const stop = (e) => { e.preventDefault(); e.returnValue = '' }
    window.addEventListener('beforeunload', stop)
    return () => window.removeEventListener('beforeunload', stop)
  }, [anyDirty])

  const status = dirty(doc) ? ['dirty', 'Not saved'] : meta[doc].draft ? ['draft', 'Draft'] : ['live', 'Published']
  const site = boot.base + path
  const groups = useMemo(() => Object.entries(boot.docs).reduce((m, [k, d]) => ({ ...m, [d.group]: [...(m[d.group] || []), k] }), {}), [boot.docs])
  const canAdd = docOf(doc).allowed.some((t) => !(once(t) && data.sections.some((s) => s.type === t)))

  return (
    <div className={`dz ${panels ? '' : 'solo'} side-${side || 'none'}`}>
      <header className="bar">
        <a className="ib" href="index.php" aria-label="Back to the admin" title="Back to the admin"><Icon name="arrow-left" /></a>
        <div className="pop">
          <button type="button" className="page" aria-expanded={open === 'pages'} onClick={() => setOpen(open === 'pages' ? '' : 'pages')}><b>{docOf(doc).label}</b><Icon name="chevron-down" /></button>
          {open === 'pages' && <div className="menu pages">{Object.entries(groups).map(([g, list]) => <section key={g}><h3>{g}</h3>{list.map((k) => <button key={k} type="button" aria-current={k === doc} onClick={() => go(k)}>{docOf(k).label}{dirty(k) ? <i className="dot dirty" title="Not saved" /> : meta[k].draft ? <i className="dot draft" title="Draft" /> : null}</button>)}</section>)}</div>}
        </div>
        <span className={`status ${status[0]}`}><i />{status[1]}</span>
        <div className="gap" />
        <div className="set">
          <button type="button" className="ib" disabled={!hist.back.length} onClick={() => step(doc, -1)} aria-label="Undo" title="Undo (Ctrl+Z)">{G.undo}</button>
          <button type="button" className="ib" disabled={!hist.fwd.length} onClick={() => step(doc, 1)} aria-label="Redo" title="Redo (Ctrl+Shift+Z)">{G.redo}</button>
        </div>
        <div className="set seg dev" role="radiogroup" aria-label="Screen size">{['desktop', 'tablet', 'phone'].map((d) => <button key={d} type="button" role="radio" aria-checked={device === d} aria-label={{ desktop: 'Computer', tablet: 'Tablet', phone: 'Phone' }[d]} title={{ desktop: 'Computer', tablet: 'Tablet', phone: 'Phone' }[d]} onClick={() => setDevice(d)}>{G[d]}</button>)}</div>
        {doc !== 'emails' && <div className="set seg lng" role="radiogroup" aria-label="Language to edit">{[['en', 'EN'], ['hi', 'हिं']].map(([k, l]) => <button key={k} type="button" role="radio" aria-checked={lang === k} onClick={() => setLang(k)}>{l}</button>)}</div>}
        <div className="gap" />
        <div className="set">
          <button type="button" className="ib" aria-pressed={dark} onClick={() => setDark(!dark)} aria-label="Dark mode preview" title="Show the store in dark mode"><Icon name="moon" /></button>
          <button type="button" className="ib" aria-pressed={!sel && panels} onClick={() => { setSel(''); setPanels(true); setSide('right') }} aria-label="Page settings" title="Colours and fonts of this page">{G.gear}</button>
          <button type="button" className="ib" onClick={() => setOpen('history')} aria-label="History" title="Earlier versions"><Icon name="clock" /></button>
          <button type="button" className="ib" aria-pressed={panels} onClick={() => { setPanels(!panels); setSide(side ? '' : 'left') }} aria-label="Panels" title="Show or hide the panels">{G.panels}</button>
          <div className="pop">
            <button type="button" className="ib" aria-expanded={open === 'more'} onClick={() => setOpen(open === 'more' ? '' : 'more')} aria-label="More" title="More">{G.dots}</button>
            {open === 'more' && (
              <div className="menu right">
                {doc !== 'emails' && <a href={site} target="_blank" rel="noreferrer" onClick={() => setOpen('')}><Icon name="arrow-up-right" />Open this page</a>}
                <button type="button" disabled={!dirty(doc) && !meta[doc].draft} onClick={() => { setOpen(''); setAsk({ kind: 'discard' }) }}><Icon name="refresh" />Throw the draft away</button>
                <button type="button" onClick={() => { setOpen(''); setAsk({ kind: 'original' }) }}><Icon name="trash" />Back to the first design</button>
                <a href="design.php"><Icon name="grid" />Product card design</a>
                <a href="banners.php"><Icon name="zoom" />Banners</a>
              </div>
            )}
          </div>
        </div>
        <button type="button" className="btn" disabled={!!busy || !anyDirty} onClick={save}>{busy === 'save' ? 'Saving…' : 'Save'}</button>
        <button type="button" className="btn main" disabled={!!busy} onClick={startPublish}>{busy === 'publish' ? 'Publishing…' : 'Publish'}</button>
      </header>

      <aside className="left" aria-label="Sections">
        <div className="side-head"><h2>Sections <span>{data.sections.length}</span></h2>{data.sections.length > 1 && doc !== 'emails' && <button type="button" className="link" onClick={() => setMany(many ? null : [])}>{many ? 'Done' : 'Choose several'}</button>}<button type="button" className="ib only-small" onClick={() => setSide('')} aria-label="Close"><Icon name="x" /></button></div>
        {doc === 'site' ? <p className="hint">These colours and fonts apply to the whole store. Choose a ready set on the right or set your own.</p> : !data.sections.length && <p className="hint">{doc === 'popups' ? 'No popup yet. Add the first one, for example a welcome offer with a code.' : 'Nothing here yet. Add the first section.'}</p>}
        <Sections {...{ data, selId, many, setMany, act, isCore, once, fixed, doc, sections }} pick={(id) => { setSel(id); setTab((x) => { const s = data.sections.find((y) => y.id === id); return tabsFor(doc, s.type).includes(x) ? x : 'Content' }); setSide('right') }} onAdd={() => setOpen('add')} canAdd={canAdd} />
        {many && many.length > 0 && (
          <div className="foot several"><b>{many.length} chosen</b>
            <button type="button" className="btn sm" onClick={() => sections(data.sections.map((s) => (many.includes(s.id) && !fixed(s.type) ? { ...s, hidden: true } : s)))}>Hide</button>
            <button type="button" className="btn sm" onClick={() => sections(data.sections.map((s) => (many.includes(s.id) ? { ...s, hidden: false } : s)))}>Show</button>
            <button type="button" className="btn sm red" disabled={!many.some((id) => { const s = data.sections.find((x) => x.id === id); return s && !isCore(s.type) })} onClick={() => { act.remove(many.filter((id) => { const s = data.sections.find((x) => x.id === id); return s && !isCore(s.type) })); setMany([]) }}>Delete</button>
          </div>
        )}
        {canAdd && !(many && many.length) && <div className="foot"><button type="button" className="btn main wide" onClick={() => setOpen('add')}><Icon name="plus" />{{ popups: 'Add a popup', offers: 'Add an offer bar', emails: 'Add an extra part' }[doc] || 'Add section'}</button></div>}
      </aside>

      <main className="mid">
        {doc === 'emails' ? <MailPreview data={data} sel={sel} device={device} onPick={pick} notify={notify} /> : <StorePreview path={path} docs={docs} sel={sel} doc={doc} device={device} lang={lang} dark={dark} onPick={pick} onKey={(e) => keys.current(e)} />}
      </main>

      <aside className="right" aria-label="Settings">
        {sel
          ? <SectionPanel key={sel.id} {...{ sel, doc, tab, setTab, lang, edit, notify }} setPart={(part, v) => sections(data.sections.map((s) => (s.id === sel.id ? { ...s, [part]: v } : s)))} onClose={() => { setSel(''); setSide('') }} />
          : <PagePanel {...{ doc, data, setSetting, lang, go }} setAll={(v) => change(doc, { ...data, settings: { ...data.settings, ...v } })} onClose={() => setSide('')} />}
      </aside>

      <nav className="phone-tabs" aria-label="Panels">{[['left', 'Sections'], ['', 'Preview'], ['right', 'Edit']].map(([k, l]) => <button key={l} type="button" aria-pressed={side === k} onClick={() => setSide(k)}>{l}</button>)}</nav>

      {(open === 'pages' || open === 'more') && <div className="scrim" onClick={() => setOpen('')} aria-hidden="true" />}
      {open === 'add' && <AddSection doc={doc} present={data.sections.map((s) => s.type)} onAdd={act.add} onClose={() => setOpen('')} />}
      {open === 'history' && <History doc={doc} onClose={() => setOpen('')} onUse={(d) => replaceWith(d, 'Earlier version loaded. Publish to make it live.')} notify={notify} />}
      {ask && <Questions ask={ask} doc={doc} onAnswer={async (a) => {
        const q = ask
        setAsk(null)
        if (!a) return
        if (q.kind === 'publish') publish(a === 'all' ? [...(q.mine ? [doc] : []), ...q.others] : [doc])
        if (q.kind === 'discard') { await reload(doc, 'discard'); notify('Draft thrown away.') }
        if (q.kind === 'original') { const r = await call('original', { doc }); if (r.ok) replaceWith(r.data, 'First design loaded. Publish to make it live.'); else notify(r.error, 'bad') }
        if (q.kind === 'conflict') { if (a === 'theirs') await reload(q.k, 'state'); else if (await send(q.k, q.publish, true)) notify(q.publish ? 'Published.' : 'Saved.') }
      }} />}
      <div className="notes" role="status" aria-live="polite">{note && <p key={note.id} className={note.kind}><Icon name={note.kind === 'bad' ? 'alert' : 'check'} />{note.text}</p>}</div>
    </div>
  )
}

/* ------------------------------------------------------------ left: list of sections */
function Sections({ data, selId, many, setMany, act, isCore, once, fixed, doc, sections, pick, onAdd, canAdd }) {
  const [drag, setDrag] = useState('')
  const list = useRef(null)
  useEffect(() => { const el = list.current && list.current.querySelector('.on'); if (el) el.scrollIntoView({ block: 'nearest' }) }, [selId])
  const over = (id) => { if (!drag || drag === id) return; const from = data.sections.findIndex((s) => s.id === drag); const to = data.sections.findIndex((s) => s.id === id); sections(move(data.sections, from, to), 'drag' + drag) }
  const name = (t) => t.label
  return (
    <ul ref={list} className="cards">
      {data.sections.map((s, i) => {
        const type = typeOf(s.type)
        const on = s.id === selId
        const text = summary(s)
        return (
          <li key={s.id} className={`${on ? 'on' : ''} ${s.hidden ? 'off' : ''} ${drag === s.id ? 'drag' : ''}`} onDragOver={(e) => { if (drag) { e.preventDefault(); over(s.id) } }}>
            <div className="card-main">
              {many ? <input type="checkbox" checked={many.includes(s.id)} aria-label={'Choose ' + name(type)} onChange={() => setMany(many.includes(s.id) ? many.filter((x) => x !== s.id) : [...many, s.id])} />
                : doc !== 'emails' && <span className="grip" draggable onDragStart={(e) => { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); setDrag(s.id) }} onDragEnd={() => setDrag('')} title="Drag to move"><Grip /></span>}
              <button type="button" className="card-name" aria-pressed={on} onClick={() => (many ? setMany(many.includes(s.id) ? many.filter((x) => x !== s.id) : [...many, s.id]) : pick(s.id))}><span className="ic"><Icon name={type.icon || 'grid'} /></span><span><b>{name(type)}</b><small>{text}</small></span></button>
              {!fixed(s.type) && <button type="button" className="ib eye" onClick={() => act.toggle(s.id)} aria-pressed={!s.hidden} aria-label={(s.hidden ? 'Show ' : 'Hide ') + name(type)} title={s.hidden ? 'Hidden. Click to show' : 'Visible. Click to hide'}><Icon name={s.hidden ? 'eye-off' : 'eye'} /></button>}
            </div>
            {on && !many && doc !== 'emails' && (
              <div className="card-acts">
                <button type="button" className="ib" disabled={!i} onClick={() => act.move(s.id, -1)} aria-label="Move up" title="Move up"><Icon name="chevron-down" className="up" /></button>
                <button type="button" className="ib" disabled={i === data.sections.length - 1} onClick={() => act.move(s.id, 1)} aria-label="Move down" title="Move down"><Icon name="chevron-down" /></button>
                <button type="button" className="ib" disabled={once(s.type)} onClick={() => act.copy(s.id)} aria-label="Duplicate" title={once(s.type) ? 'This section can exist only once' : 'Duplicate'}><Icon name="copy" /></button>
                {canAdd && <button type="button" className="ib" onClick={onAdd} aria-label="Add a section below" title="Add a section below"><Icon name="plus" /></button>}
                <button type="button" className="ib red" disabled={isCore(s.type)} onClick={() => act.remove([s.id])} aria-label="Delete" title={isCore(s.type) ? 'This part belongs to the page. Hide it with the eye' : 'Delete'}><Icon name="trash" /></button>
              </div>
            )}
            {on && doc === 'emails' && s.type === 'mail_block' && <div className="card-acts"><button type="button" className="ib" onClick={() => act.copy(s.id)} aria-label="Duplicate"><Icon name="copy" /></button><button type="button" className="ib red" onClick={() => act.remove([s.id])} aria-label="Delete"><Icon name="trash" /></button></div>}
          </li>
        )
      })}
    </ul>
  )
}

/* ------------------------------------------------------------ right: one section */
const CLIP = 'dz_look'
function SectionPanel({ sel, doc, tab, setTab, lang, edit, setPart, notify, onClose }) {
  const type = typeOf(sel.type)
  const tabs = tabsFor(doc, sel.type)
  const at = tabs.includes(tab) ? tab : 'Content'
  const part = PART[at]
  const fields = part ? typeOf('_' + part).fields : type.fields
  const changed = part && Object.keys(sel[part] || {}).length > 0
  const clip = () => { try { return JSON.parse(localStorage.getItem(CLIP)) } catch { return null } }
  return (
    <>
      <div className="side-head big"><span className="ic"><Icon name={type.icon || 'grid'} /></span><div><h2>{type.label}</h2><p>{type.desc}</p></div><button type="button" className="ib" onClick={onClose} aria-label="Close"><Icon name="x" /></button></div>
      {tabs.length > 1 && <div className="tabs" role="tablist">{tabs.map((x) => <button key={x} type="button" role="tab" aria-selected={x === at} onClick={() => setTab(x)}>{x}</button>)}</div>}
      <div className="form" key={at}>
        {at === 'Look' && (
          <section className="group"><h3>Ready looks</h3>
            <div className="looks">{LOOKS.map(([n, l]) => <button key={n} type="button" title={n} aria-pressed={same(sel.look, l)} onClick={() => setPart('look', { ...l })}><i style={{ background: l.bg === 'gradient' ? `linear-gradient(${l.angle}deg, ${l.bg1}, ${l.bg2})` : l.bg1 || 'repeating-linear-gradient(45deg,#fff 0 5px,#eceef1 5px 10px)' }} />{n}</button>)}</div>
            <div className="inline tight">
              <button type="button" className="btn sm" onClick={() => { localStorage.setItem(CLIP, JSON.stringify(sel.look || {})); notify('Look copied. Open another section and paste it.') }}>Copy look</button>
              <button type="button" className="btn sm" onClick={() => { const l = clip(); if (l) setPart('look', l); else notify('Copy a look first.', 'bad') }}>Paste look</button>
              {changed && <button type="button" className="btn sm" onClick={() => setPart('look', {})}>Reset</button>}
            </div>
          </section>
        )}
        {at === 'Content' && !fields.length && <p className="hint">This part fills itself from your store. Change how it looks in the tab “Look”.</p>}
        {at === 'Content' && lang === 'hi' && fields.some((f) => f.tr) && <p className="note"><Icon name="globe" />You are writing the Hindi text. Empty fields show the English text.</p>}
        <Fields fields={fields} value={sel[part || 'content'] || {}} set={(k, v) => edit(sel.id, part || 'content', k, v)} lang={lang} />
      </div>
    </>
  )
}

/* ------------------------------------------------------------ right: the page or the whole store */
function PagePanel({ doc, data, setSetting, setAll, lang, go, onClose }) {
  const site = doc === 'site'
  const plain = ['emails', 'offers', 'popups', 'menu'].includes(doc)
  return (
    <>
      <div className="side-head big"><span className="ic"><Icon name={site ? 'sun' : 'edit'} /></span><div><h2>{site ? 'Colours and fonts' : docOf(doc).label}</h2><p>{site ? 'For every page of the store' : plain ? 'Choose a part on the left to edit it' : 'Colours and fonts of this page'}</p></div><button type="button" className="ib only-small" onClick={onClose} aria-label="Close"><Icon name="x" /></button></div>
      <div className="form">
        {site && <section className="group"><h3>Ready sets</h3><div className="themes">{THEMES.map(([n, t]) => <button key={n} type="button" aria-pressed={Object.keys(t).every((k) => (data.settings[k] || '') === t[k])} onClick={() => setAll(t)}><i style={{ background: t.accent }} /><i style={{ background: t.outer || '#f3f4f6' }} /><span>{n}<small>{t.font_h || 'Standard fonts'}</small></span></button>)}</div></section>}
        {!plain && <Fields fields={typeOf(site ? '_site' : '_page').fields} value={data.settings} set={setSetting} lang={lang} />}
        {!site && doc !== 'emails' && <button type="button" className="btn wide" onClick={() => go('site', true)}><Icon name="sun" />Colours and fonts of the whole store</button>}
      </div>
    </>
  )
}

/* ------------------------------------------------------------ dialogs */
function History({ doc, onClose, onUse, notify }) {
  const [list, setList] = useState(null)
  const [busy, setBusy] = useState(0)
  useEffect(() => { let live = true; call('history', { doc }).then((r) => { if (live) setList(r.ok ? r.versions : []) }); return () => { live = false } }, [doc])
  const use = async (id) => { setBusy(id); const r = await call('version', { doc, id }); setBusy(0); if (r.ok) onUse(r.data); else notify(r.error, 'bad') }
  return (
    <Modal title={`Earlier versions: ${docOf(doc).label}`} onClose={onClose}>
      {list === null ? <p className="muted">Loading…</p> : !list.length ? <p className="muted">No versions yet. Every Save and Publish adds one here, and the last 40 are kept.</p>
        : <ul className="versions">{list.map((v, i) => <li key={v.id}><span className={`status ${v.kind === 'publish' ? 'live' : 'draft'}`}><i />{v.kind === 'publish' ? 'Published' : 'Saved'}</span><span><b>{v.at}</b><small>{v.by}</small></span><button type="button" className="btn sm" disabled={!!busy} onClick={() => use(v.id)}>{busy === v.id ? 'Loading…' : i ? 'Load' : 'Load newest'}</button></li>)}</ul>}
    </Modal>
  )
}

function Questions({ ask, doc, onAnswer }) {
  const label = docOf(doc).label
  if (ask.kind === 'publish') {
    const names = ask.others.map((k) => docOf(k).label).join(', ')
    return <Ask title="Publish" text={ask.mine ? `${names} also ${ask.others.length > 1 ? 'have' : 'has'} changes that visitors do not see yet.` : `${label} has no new changes, but ${names} ${ask.others.length > 1 ? 'have' : 'has'}.`} choices={[...(ask.mine ? [['one', `Only ${label}`]] : []), ['all', ask.mine ? 'Publish everything' : `Publish ${names}`, 'main']]} onAnswer={onAnswer} />
  }
  if (ask.kind === 'discard') return <Ask title="Throw the draft away?" text={`${label} goes back to what visitors see now. Saved versions stay in the history.`} choices={[['yes', 'Throw away', 'red']]} onAnswer={onAnswer} />
  if (ask.kind === 'original') return <Ask title="Back to the first design?" text={`${label} is set back to the design the store started with. Nothing changes for visitors until you publish, and Undo brings your version back.`} choices={[['yes', 'Load first design', 'main']]} onAnswer={onAnswer} />
  return <Ask title={`${docOf(ask.k).label} was changed by ${ask.by || 'somebody else'}`} text="Another admin saved this page after you opened it. Keep your version, or load theirs and lose your changes to this page." choices={[['theirs', 'Load theirs'], ['mine', 'Keep mine', 'main']]} onAnswer={onAnswer} />
}
