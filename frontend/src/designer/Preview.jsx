import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import Icon from '../components/Icon'
import { DZ, call, typeOf } from './util'

const WIDTHS = { desktop: 1440, tablet: 820, phone: 390 }

/** Keeps a frame of a fixed device width inside the space that is free. */
function useFit(device) {
  const box = useRef(null)
  const [size, setSize] = useState({ w: 0, h: 0 })
  useLayoutEffect(() => {
    const ro = new ResizeObserver(([e]) => setSize({ w: e.contentRect.width, h: e.contentRect.height }))
    ro.observe(box.current)
    return () => ro.disconnect()
  }, [])
  const w = WIDTHS[device]
  const scale = size.w ? Math.min(1, size.w / w) : 1
  const width = device === 'desktop' ? Math.max(w, size.w) : w
  return { box, frame: { width, height: size.h / scale, transform: scale < 1 ? `scale(${scale})` : undefined, marginLeft: device === 'desktop' ? 0 : Math.max(0, (size.w - w * scale) / 2) } }
}

/** The real storefront in a frame. Drafts are sent with postMessage, so nothing has to be saved to be seen. */
export function StorePreview({ path, docs, sel, doc, device, lang, dark, onPick, onKey }) {
  const frame = useRef(null)
  const { box, frame: style } = useFit(device)
  const [ready, setReady] = useState(0)
  const sent = useRef({})
  const latest = useRef({ onPick, onKey })
  useEffect(() => { latest.current = { onPick, onKey } })
  const src = `${DZ.base}${path}${path.includes('?') ? '&' : '?'}si_edit=1&lang=${lang}`
  const post = (m) => frame.current && frame.current.contentWindow && frame.current.contentWindow.postMessage({ si: true, ...m }, window.location.origin)

  useEffect(() => { setReady(0); sent.current = {} }, [src])
  useEffect(() => {
    const on = (e) => {
      if (e.origin !== window.location.origin || !frame.current || e.source !== frame.current.contentWindow || !e.data || !e.data.si) return
      if (e.data.kind === 'ready') { sent.current = {}; setReady((x) => x + 1) }
      if (e.data.kind === 'pick') { latest.current.onPick(e.data.id); document.dispatchEvent(new Event('mousedown')) } // counts as activity for the idle sign-out
      if (e.data.kind === 'key') latest.current.onKey(e.data)
    }
    window.addEventListener('message', on)
    return () => window.removeEventListener('message', on)
  }, [])

  useEffect(() => {
    if (!ready) return undefined
    const id = requestAnimationFrame(() => {
      const out = {}
      Object.entries(docs).forEach(([k, d]) => { if (k !== 'emails' && sent.current[k] !== d) { out[k] = d; sent.current[k] = d } })
      if (Object.keys(out).length) post({ kind: 'docs', docs: out, labels: Object.fromEntries(Object.entries(DZ.types).map(([k, t]) => [k, t.label])) })
    })
    return () => cancelAnimationFrame(id)
  }, [docs, ready])
  useEffect(() => { if (ready) { const id = setTimeout(() => post({ kind: 'select', id: sel ? sel.id : '', type: sel ? sel.type : '', doc, scroll: true }), 60); return () => clearTimeout(id) } return undefined }, [sel && sel.id, doc, ready]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { try { if (ready) frame.current.contentDocument.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light') } catch { /* frame is loading */ } }, [dark, ready])

  return (
    <div ref={box} className={`stage ${device}`}>
      <iframe key={src} ref={frame} src={src} title="Preview of the store" style={style} />
      {!ready && <div className="wait"><span />Opening the preview…</div>}
    </div>
  )
}

const MAIL_CSS = '[data-b]{cursor:pointer}[data-b]:hover{outline:2px solid #2f6fed;outline-offset:-2px}[data-b].on{outline:2px solid #ca2329;outline-offset:-2px}'

/** Emails are drawn by the server exactly as customers get them, with sample data. */
export function MailPreview({ data, sel, device, onPick, notify }) {
  const { box, frame: style } = useFit(device === 'desktop' ? 'tablet' : device)
  const frame = useRef(null)
  const messages = data.sections.filter((s) => s.type.startsWith('msg_') || s.type === 'mail_code' || s.type === 'mail_reset')
  const [last, setLast] = useState('msg_order_confirmation_email')
  const [mail, setMail] = useState(null)
  const [sending, setSending] = useState(false)
  const picked = sel && (messages.includes(sel) ? sel.type : sel.type === 'mail_block' && typeOf('msg_' + sel.content.on).fields.length ? 'msg_' + sel.content.on : '')
  const type = picked || (messages.some((m) => m.type === last) ? last : messages[0] && messages[0].type)
  const scroll = useRef(0)
  useEffect(() => { if (picked) { setLast(picked); scroll.current = 0 } }, [picked])
  useEffect(() => {
    let live = true
    const id = setTimeout(() => call('mail', { data, type }).then((r) => {
      if (!live) return
      if (!r.ok) { notify(r.error, 'bad'); return }
      try { scroll.current = frame.current.contentWindow.scrollY } catch { /* first load */ }
      setMail(r)
    }), 220)
    return () => { live = false; clearTimeout(id) }
  }, [data, type]) // eslint-disable-line react-hooks/exhaustive-deps

  const mark = () => {
    try {
      const d = frame.current.contentDocument
      d.querySelectorAll('[data-b]').forEach((el) => el.classList.toggle('on', !!sel && el.dataset.b === sel.id))
    } catch { /* frame is loading */ }
  }
  useEffect(mark, [sel && sel.id]) // eslint-disable-line react-hooks/exhaustive-deps
  const loaded = () => {
    const d = frame.current.contentDocument
    const st = d.createElement('style')
    st.textContent = MAIL_CSS
    d.head.appendChild(st)
    d.addEventListener('click', (e) => { e.preventDefault(); const b = e.target.closest('[data-b]'); if (b) onPick(b.dataset.b) })
    frame.current.contentWindow.scrollTo(0, scroll.current)
    mark()
  }
  const test = async () => {
    setSending(true)
    const r = await call('testmail', { data, type })
    setSending(false)
    notify(r.ok ? `Test email sent to ${r.to}.` : r.error, r.ok ? 'good' : 'bad')
  }
  return (
    <div className="mail">
      <div className="mail-bar">
        <select value={type} aria-label="Email to show" onChange={(e) => { const s = messages.find((m) => m.type === e.target.value); setLast(e.target.value); if (s) onPick(s.id) }}>{messages.map((m) => <option key={m.type} value={m.type}>{typeOf(m.type).label}{m.hidden ? ' (off)' : ''}</option>)}</select>
        <p><span>Subject</span> {mail ? mail.subject || '—' : ''}</p>
        <button type="button" className="btn sm" disabled={sending} onClick={test} title={'Sends this design to ' + DZ.email}><Icon name="send" />{sending ? 'Sending…' : 'Send test to me'}</button>
      </div>
      <div ref={box} className="stage tablet">{mail && <iframe ref={frame} sandbox="allow-same-origin" srcDoc={mail.html} title="Email preview" style={style} onLoad={loaded} />}</div>
    </div>
  )
}
