import { useEffect, useId, useRef, useState } from 'react'
import Icon, { ICONS } from '../components/Icon'
import { Chooser, Modal } from './Dialogs'
import { DZ, call, defaults, mediaUrl, move, upload } from './util'

/** Draws a form from the field list of a section type. `get`/`set` work on one plain object. */
export default function Fields({ fields, value, set, lang, plainDefaults }) {
  const groups = []
  fields.forEach((f) => {
    if (f.if) {
      const v = value[f.if[0]] ?? (fields.find((x) => x.k === f.if[0]) || {}).d
      if (!f.if[1].split('|').includes(v === true ? '1' : v === false ? '0' : String(v ?? ''))) return
    }
    if (f.g || !groups.length) groups.push({ title: f.g, list: [] })
    groups[groups.length - 1].list.push(f)
  })
  return groups.map((g, i) => (
    <section key={(g.title || '') + i} className="group">
      {g.title && <h3>{g.title}</h3>}
      {g.list.map((f) => <Field key={f.k} f={f} value={value} set={set} lang={lang} plainDefaults={plainDefaults} />)}
    </section>
  ))
}

function Field({ f, value, set, lang, plainDefaults }) {
  const id = useId()
  const hindi = lang === 'hi' && f.tr
  const key = hindi ? f.k + '_hi' : f.k
  const v = value[key] ?? (hindi ? '' : plainDefaults === false ? undefined : f.d)
  const put = (x) => set(key, x)
  const box = useRef(null)
  const wide = { id, value: v ?? '', onChange: (e) => put(e.target.value), placeholder: hindi ? value[f.k] || f.d || '' : undefined }

  if (f.t === 'note') return <p className="note"><Icon name="spark" />{f.l}{f.href && <a href={f.href} target="_blank" rel="noreferrer">{f.label || 'Open'}</a>}</p>
  if (f.t === 'toggle') {
    return <label className="row-toggle"><span>{f.l}</span><input type="checkbox" role="switch" checked={!!v} onChange={(e) => put(e.target.checked)} /><i aria-hidden="true" /></label>
  }
  const token = (k) => {
    const el = box.current
    const at = el && el.selectionStart !== null ? el.selectionStart : String(v || '').length
    put(String(v || '').slice(0, at) + `{{${k}}}` + String(v || '').slice(at))
  }
  const control = {
    text: () => <input ref={box} type="text" maxLength={300} {...wide} />,
    area: () => <textarea ref={box} rows={Math.min(8, Math.max(3, String(v || '').split('\n').length + 1))} maxLength={4000} {...wide} />,
    link: () => <LinkField id={id} v={v} put={put} />,
    image: () => <ImageField v={v} put={put} label={f.l} />,
    color: () => <ColorField id={id} v={v} put={put} d={f.d} label={f.l} />,
    range: () => <RangeField id={id} f={f} v={v} put={put} />,
    select: () => (Object.keys(f.o).length <= 4 && Object.values(f.o).every((x) => x.length < 11) && Object.values(f.o).join('').length < 30
      ? <div className="seg" role="radiogroup" aria-label={f.l}>{Object.entries(f.o).map(([k, l]) => <button key={k} type="button" role="radio" aria-checked={String(v ?? '') === k} onClick={() => put(k)}>{l}</button>)}</div>
      : <select id={id} value={v ?? ''} onChange={(e) => put(e.target.value)}>{Object.entries(f.o).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>),
    font: () => <FontField v={v} put={put} label={f.l} />,
    icon: () => <IconField v={v} put={put} />,
    datetime: () => <div className="inline"><input id={id} type="datetime-local" value={v || ''} onChange={(e) => put(e.target.value)} />{v && <Clear onClick={() => put('')} />}</div>,
    category: () => <select id={id} value={v || ''} onChange={(e) => put(e.target.value)}><option value="">Choose a category</option>{DZ.categories.map((c) => <option key={c.slug} value={c.slug}>{c.name}</option>)}</select>,
    series: () => <select id={id} value={v || ''} onChange={(e) => put(e.target.value)}><option value="">Choose a series</option>{DZ.series.map((s) => <option key={s} value={s}>{s}</option>)}</select>,
    products: () => <ProductsField v={v || []} put={put} />,
    items: () => <ItemsField f={f} v={v || []} put={put} lang={lang} />,
  }[f.t]
  if (!control) return null
  return (
    <div className={`field f-${f.t}`}>
      <div className="lab"><label htmlFor={id}>{f.l}{hindi && <em>हिं</em>}</label>{f.t === 'items' && <small>{(v || []).length}{f.max ? ` of ${f.max}` : ''}</small>}</div>
      {control()}
      {f.tokens && <div className="tokens">{Object.entries(f.tokens).map(([k, l]) => <button key={k} type="button" onClick={() => token(k)} title={`Insert {{${k}}}`}>+ {l}</button>)}</div>}
      {f.help && <p className="help">{f.help}</p>}
    </div>
  )
}

const Clear = ({ onClick, label = 'Clear' }) => <button type="button" className="ib" onClick={onClick} aria-label={label} title={label}><Icon name="x" /></button>

/* ------------------------------------------------------------ colour */
const SWATCHES = ['#ca2329', '#ff7a45', '#f5b400', '#2f6b4f', '#182643', '#7a4fc9', '#c2456b', '#141416', '#6b7280', '#f3f4f6', '#f6efe6', '#ffffff']
function ColorField({ id, v, put, d, label }) {
  const [text, setText] = useState(null)
  const hex = /^#[0-9a-f]{6}/i.test(v || '') ? v.slice(0, 7) : /^#[0-9a-f]{3}$/i.test(v || '') ? '#' + [...v.slice(1)].map((c) => c + c).join('') : ''
  const typed = (x) => {
    setText(x)
    const s = x.trim().startsWith('#') ? x.trim() : '#' + x.trim()
    if (/^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(s)) put(s.toLowerCase())
  }
  return (
    <>
      <div className="inline color">
        <span className={`chip ${hex ? '' : 'none'}`} style={{ background: hex || undefined }}><input id={id} type="color" value={hex || '#ffffff'} onChange={(e) => { setText(null); put(e.target.value) }} /></span>
        <input type="text" className="hex" aria-label={label + ', colour code'} value={text ?? (v || '')} placeholder="Standard" maxLength={9} onChange={(e) => typed(e.target.value)} onBlur={() => setText(null)} />
        {v && v !== d && <Clear onClick={() => { setText(null); put(d || '') }} label="Back to standard" />}
      </div>
      <div className="swatches">{SWATCHES.map((c) => <button key={c} type="button" aria-label={c} aria-pressed={hex === c} style={{ background: c }} onClick={() => { setText(null); put(c) }} />)}</div>
    </>
  )
}

function RangeField({ id, f, v, put }) {
  const set = v !== null && v !== undefined && v !== ''
  const mid = f.d ?? Math.round((f.min + f.max) / 3)
  return (
    <div className={`inline range ${set ? '' : 'unset'}`}>
      <input id={id} type="range" min={f.min} max={f.max} value={set ? v : mid} onChange={(e) => put(Number(e.target.value))} style={{ '--p': ((set ? v : mid) - f.min) / (f.max - f.min) * 100 + '%' }} />
      <span className="num"><input type="number" min={f.min} max={f.max} value={set ? v : ''} placeholder="Auto" aria-label={f.l + ', number'} onChange={(e) => put(e.target.value === '' ? f.d ?? null : Math.min(f.max, Number(e.target.value)))} />{f.u}</span>
      {f.d === null && set && <Clear onClick={() => put(null)} label="Back to standard" />}
    </div>
  )
}

/* ------------------------------------------------------------ links */
export function linkGroups() {
  return [
    ['Pages', [['/', 'Home'], ['/shop', 'All products'], ['/shop?new=1', 'New arrivals'], ['/shop?best=1', 'Best sellers'], ['/shop?sale=1', 'Offers'], ['/reels', 'Reels'], ['/blog', 'Blog'], ['/about', 'Our story'], ['/contact', 'Contact'], ['/faqs', 'FAQs'], ['/size-guide', 'Size guide'], ['/track', 'Track order'], ['/wishlist', 'Wishlist'], ['/cart', 'Bag'], ['/account', 'Account'], ['/sitemap', 'Sitemap']]],
    ['Categories', DZ.categories.map((c) => ['/shop/' + c.slug, c.name])],
    ['Products', DZ.products.map((p) => ['/product/' + p.slug, p.name, p.image])],
    ['Policies', DZ.policies.map((p) => ['/pages/' + p.slug, p.title])],
    ['Articles', DZ.posts.map((p) => ['/blog/' + p.slug, p.title])],
    ['Actions', [['#popup', 'Open the popup'], ['#top', 'Back to the top']]],
  ]
}
function LinkField({ id, v, put }) {
  const [open, setOpen] = useState(false)
  const known = v ? linkGroups().flatMap((g) => g[1]).find((x) => x[0] === v) : null
  return (
    <>
      <div className="inline"><input id={id} type="text" value={v || ''} maxLength={500} placeholder="/shop or https://…" onChange={(e) => put(e.target.value)} /><button type="button" className="btn sm" onClick={() => setOpen(true)}>Choose</button></div>
      {known && <p className="help">{known[1]}</p>}
      {open && <Chooser title="Where should it lead?" groups={linkGroups()} onPick={(x) => { put(x); setOpen(false) }} onClose={() => setOpen(false)} />}
    </>
  )
}

function ProductsField({ v, put }) {
  const [open, setOpen] = useState(false)
  const find = (s) => DZ.products.find((p) => p.slug === s)
  return (
    <>
      <ul className="picks">{v.map((s, i) => { const p = find(s); return <li key={s}>{p && p.image && <img src={p.image} alt="" />}<span>{p ? p.name : s}</span><button type="button" className="ib" disabled={!i} onClick={() => put(move(v, i, i - 1))} aria-label="Move up"><Icon name="chevron-down" className="up" /></button><Clear label="Remove" onClick={() => put(v.filter((x) => x !== s))} /></li> })}</ul>
      <button type="button" className="btn wide" onClick={() => setOpen(true)} disabled={v.length >= 24}><Icon name="plus" />Add products</button>
      {open && <Chooser title="Add products" keep chosen={v} groups={[['Products', DZ.products.map((p) => [p.slug, p.name, p.image, p.price])]]} onPick={(s) => put(v.includes(s) ? v.filter((x) => x !== s) : [...v, s].slice(0, 24))} onClose={() => setOpen(false)} />}
    </>
  )
}

function FontField({ v, put, label }) {
  const [open, setOpen] = useState(false)
  const names = Object.keys(DZ.fonts)
  return (
    <>
      <button type="button" className="select" onClick={() => setOpen(true)}><span style={v ? { fontFamily: `"${v}"` } : undefined}>{v || 'Standard'}</span><Icon name="chevron-down" /></button>
      {open && (
        <Modal title={label} onClose={() => setOpen(false)}>
          <link rel="stylesheet" href={'https://fonts.googleapis.com/css2?' + names.map((n) => 'family=' + n.replace(/ /g, '+')).join('&') + '&display=swap'} />
          <div className="fonts">{['', ...names].map((n) => <button key={n} type="button" aria-pressed={(v || '') === n} onClick={() => { put(n); setOpen(false) }}><b style={n ? { fontFamily: `"${n}"` } : undefined}>{n ? 'Move. Ignite. अभी' : 'As the store'}</b><small>{n || 'Standard'}</small></button>)}</div>
        </Modal>
      )}
    </>
  )
}

function IconField({ v, put }) {
  const [open, setOpen] = useState(false)
  return (
    <>
      <div className="inline"><button type="button" className="select icon" onClick={() => setOpen(true)}>{v ? <Icon name={v} /> : <span>None</span>}<Icon name="chevron-down" /></button>{v && <Clear onClick={() => put('')} />}</div>
      {open && <Modal title="Choose an icon" onClose={() => setOpen(false)}><div className="icons">{ICONS.map((n) => <button key={n} type="button" aria-pressed={v === n} aria-label={n} title={n} onClick={() => { put(n); setOpen(false) }}><Icon name={n} /></button>)}</div></Modal>}
    </>
  )
}

/* ------------------------------------------------------------ pictures */
function ImageField({ v, put, label }) {
  const [open, setOpen] = useState(false)
  return (
    <>
      <div className={`image ${v ? 'has' : ''}`}>
        <button type="button" onClick={() => setOpen(true)} aria-label={(v ? 'Change: ' : 'Choose: ') + label}>{v ? <img src={mediaUrl(v, 480)} alt="" /> : <span><Icon name="plus" />Choose or upload a picture</span>}</button>
        {v && <div><button type="button" className="btn sm" onClick={() => setOpen(true)}>Change</button><button type="button" className="btn sm" onClick={() => put('')}>Remove</button></div>}
      </div>
      {open && <Library onPick={(p) => { put(p); setOpen(false) }} onClose={() => setOpen(false)} current={v} />}
    </>
  )
}

function Library({ onPick, onClose, current }) {
  const [files, setFiles] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [over, setOver] = useState(false)
  const input = useRef(null)
  useEffect(() => { let live = true; call('library').then((r) => { if (!live) return; setFiles(r.files || []); if (!r.ok) setError(r.error) }); return () => { live = false } }, [])
  const send = async (list) => {
    const file = [...(list || [])].find((f) => /^image\//.test(f.type))
    if (!file) return
    setBusy(true); setError('')
    const r = await upload(file)
    setBusy(false)
    if (r.ok) onPick(r.path); else setError(r.error)
  }
  return (
    <Modal title="Pictures" wide onClose={onClose}>
      <div className={`drop ${over ? 'over' : ''}`} onDragOver={(e) => { e.preventDefault(); setOver(true) }} onDragLeave={() => setOver(false)} onDrop={(e) => { e.preventDefault(); setOver(false); send(e.dataTransfer.files) }}>
        <button type="button" className="btn main" disabled={busy} onClick={() => input.current.click()}>{busy ? 'Uploading…' : 'Upload a picture'}</button>
        <span>or drop it here. JPG, PNG, WebP or SVG up to {DZ.uploadMaxText}.</span>
        <input ref={input} type="file" accept="image/*" hidden onChange={(e) => { send(e.target.files); e.target.value = '' }} />
      </div>
      {error && <p className="error" role="alert">{error}</p>}
      {files === null ? <p className="muted">Loading pictures…</p> : !files.length ? <p className="muted">No pictures yet. Upload the first one.</p> : <div className="library">{files.map((f) => <button key={f.path} type="button" aria-pressed={current === f.path} title={f.path} onClick={() => onPick(f.path)}><img src={f.url} alt={f.path} loading="lazy" /></button>)}</div>}
    </Modal>
  )
}

/* ------------------------------------------------------------ lists */
function ItemsField({ f, v, put, lang }) {
  const [open, setOpen] = useState(-1)
  const [drag, setDrag] = useState(null)
  const one = f.one || 'item'
  const full = f.max && v.length >= f.max
  const name = (row, i) => {
    const key = f.name || (f.f.find((x) => ['text', 'area'].includes(x.t) && row[x.k]) || {}).k
    const opt = f.f.find((x) => x.k === key)
    return String((opt && opt.o ? opt.o[row[key]] : row[key]) || `${one[0].toUpperCase()}${one.slice(1)} ${i + 1}`)
  }
  const pic = (row) => { const x = f.f.find((y) => y.t === 'image'); return x && row[x.k] }
  const ico = (row) => { const x = f.f.find((y) => y.t === 'icon'); return x && row[x.k] }
  const edit = (i, k, x) => put(v.map((row, n) => (n === i ? { ...row, [k]: x } : row)))
  return (
    <div className="items">
      {v.map((row, i) => (
        <div key={i} className={`item ${open === i ? 'open' : ''} ${drag === i ? 'drag' : ''}`} onDragOver={(e) => { if (drag !== null) { e.preventDefault(); if (drag !== i) { put(move(v, drag, i)); setDrag(i); setOpen(-1) } } }}>
          <div className="item-head">
            <span className="grip" draggable onDragStart={(e) => { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); setDrag(i) }} onDragEnd={() => setDrag(null)} title="Drag to move"><Grip /></span>
            <button type="button" className="item-name" aria-expanded={open === i} onClick={() => setOpen(open === i ? -1 : i)}>{pic(row) ? <img src={mediaUrl(pic(row), 120)} alt="" /> : ico(row) ? <Icon name={ico(row)} /> : null}<span>{name(row, i)}</span><Icon name="chevron-down" /></button>
          </div>
          {open === i && (
            <div className="item-body">
              <Fields fields={f.f} value={row} set={(k, x) => edit(i, k, x)} lang={lang} />
              <div className="item-foot">
                <button type="button" className="ib" disabled={!i} aria-label="Move up" title="Move up" onClick={() => { put(move(v, i, i - 1)); setOpen(i - 1) }}><Icon name="chevron-down" className="up" /></button>
                <button type="button" className="ib" disabled={i === v.length - 1} aria-label="Move down" title="Move down" onClick={() => { put(move(v, i, i + 1)); setOpen(i + 1) }}><Icon name="chevron-down" /></button>
                <button type="button" className="ib" disabled={full} aria-label="Duplicate" title="Duplicate" onClick={() => { put([...v.slice(0, i + 1), { ...row }, ...v.slice(i + 1)]); setOpen(i + 1) }}><Icon name="copy" /></button>
                <button type="button" className="ib red" aria-label="Delete" title="Delete" onClick={() => { put(v.filter((_, n) => n !== i)); setOpen(-1) }}><Icon name="trash" /></button>
              </div>
            </div>
          )}
        </div>
      ))}
      <button type="button" className="btn wide" disabled={full} onClick={() => { put([...v, defaults(f.f)]); setOpen(v.length) }}><Icon name="plus" />Add {/^[aeiou]/.test(one) ? 'an' : 'a'} {one}</button>
    </div>
  )
}

export const Grip = () => <svg viewBox="0 0 10 16" width="10" height="16" fill="currentColor" aria-hidden="true">{[2, 8, 14].flatMap((y) => [2, 8].map((x) => <circle key={x + '-' + y} cx={x} cy={y} r="1.4" />))}</svg>
