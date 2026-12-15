import { useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router'
import Icon from './Icon'
import { LogoMark } from './Logo'
import { MicButton } from './ui'
import { api } from '../lib/api'
import { money } from '../lib/format'
import { useEscape, useVoice } from '../lib/hooks'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

/* ------------------------------------------------------------ rich text */
const SITE_PATH = '(?:shop|product|pages|track|cart|checkout|account|contact|about|wishlist|order)'
const TOKEN = new RegExp(
  '(\\*\\*([^*]+)\\*\\*)' // 1,2 bold
  + '|(\\[([^\\]]+)\\]\\((https?:\\/\\/[^\\s)]+|\\/[^\\s)]*)\\))' // 3,4,5 markdown link
  + '|(https?:\\/\\/[^\\s<]+[^\\s<.,!?)])' // 6 bare URL
  + `|(^|[\\s(])(\\/${SITE_PATH}(?:[/?#][^\\s<]*[^\\s<.,!?)])?)`, // 7 prefix, 8 bare site path such as /shop/leggings
  'g',
)

/** Safe renderer: line breaks, **bold**, bullets, links, bare URLs and site paths. No raw HTML. */
function RichText({ text, onLink }) {
  const link = 'font-semibold underline underline-offset-2'
  const inline = (s, kp) => {
    const out = []
    let last = 0
    let m
    let i = 0
    TOKEN.lastIndex = 0
    while ((m = TOKEN.exec(s))) {
      if (m.index > last) out.push(s.slice(last, m.index))
      const key = `${kp}-${i++}`
      if (m[1]) out.push(<strong key={key}>{m[2]}</strong>)
      else if (m[3]) out.push(m[5].startsWith('/') ? <Link key={key} to={m[5]} onClick={onLink} className={link}>{m[4]}</Link> : <a key={key} href={m[5]} target="_blank" rel="noopener noreferrer" className={link}>{m[4]}</a>)
      else if (m[6]) out.push(<a key={key} href={m[6]} target="_blank" rel="noopener noreferrer" className={`break-all ${link}`}>{m[6]}</a>)
      else { if (m[7]) out.push(m[7]); out.push(<Link key={key} to={m[8]} onClick={onLink} className={`break-all ${link}`}>{m[8]}</Link>) }
      last = m.index + m[0].length
    }
    if (last < s.length) out.push(s.slice(last))
    return out
  }
  return <>{String(text || '').split(/\n/).map((l, i) => {
    if (!l.trim()) return <span key={i} className="block h-2" />
    const bullet = /^\s*[-•*]\s+/.test(l)
    return <span key={i} className={`block ${bullet ? 'relative pl-3.5' : ''}`}>{bullet && <span className="absolute left-0" aria-hidden="true">•</span>}{inline(l.replace(/^\s*[-•*]\s+/, ''), i)}</span>
  })}</>
}

/** Cut a partly typed reply so half-written markup never shows. */
function typedSlice(full, n) {
  let s = full.slice(0, n)
  const open = s.lastIndexOf('[')
  if (open > -1 && !/\]\([^)]*\)/.test(s.slice(open)) && /^\[[^\]]*\]\(/.test(full.slice(open))) s = s.slice(0, open)
  if ((s.match(/\*\*/g) || []).length % 2 === 1) s += '**'
  return s
}

/** Typewriter reveal. Click skips to the end. */
function Typewriter({ text, speed, onDone, onTick, onLink }) {
  const [n, setN] = useState(0)
  const done = useRef(false)
  const finish = () => { if (done.current) return; done.current = true; setN(text.length); onDone() }
  useEffect(() => {
    // keep long replies under ~5 seconds by revealing several characters per tick
    const stepBy = Math.max(1, Math.ceil((text.length * speed) / 5000))
    const t = setInterval(() => {
      setN((x) => {
        const next = Math.min(text.length, x + stepBy)
        if (next >= text.length) { clearInterval(t); setTimeout(finish, 0) }
        return next
      })
    }, Math.max(8, speed))
    return () => clearInterval(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [text, speed])
  useEffect(() => { onTick() }, [n]) // eslint-disable-line react-hooks/exhaustive-deps
  return <span role="button" tabIndex={-1} onClick={finish} className="block cursor-pointer" title={t('Show the full reply')}><RichText text={typedSlice(text, n)} onLink={onLink} /><span className="ml-0.5 inline-block h-3.5 w-0.5 translate-y-0.5 animate-pulse bg-current" aria-hidden="true" /></span>
}

/* ----------------------------------------------------------------- bits */
function Avatar({ src, className = 'h-7 w-7' }) {
  if (src) return <img src={src} alt="" className={`shrink-0 rounded-full bg-surface object-cover ${className}`} />
  return <LogoMark className={className} />
}

function ProductCards({ products, onPick }) {
  return (
    <div className="no-scrollbar -mr-3 mt-2 flex animate-fade-up gap-2.5 overflow-x-auto pb-1 pr-3" style={{ animationDuration: '.35s' }}>
      {products.slice(0, 6).map((p) => (
        <Link key={p.id || p.slug} to={`/product/${p.slug}`} onClick={() => onPick(p)} className="lift flex w-[8.25rem] shrink-0 flex-col overflow-hidden rounded-xl bg-surface ring-1 ring-line">
          <span className="block aspect-[4/5] bg-tile">{p.image && <img src={p.image} alt="" loading="lazy" className="h-full w-full object-cover object-top" />}</span>
          <span className="flex flex-1 flex-col p-2">
            <span className="line-clamp-2 text-xs font-medium leading-snug text-ink">{p.name}</span>
            <span className="mt-0.5 text-xs font-bold text-ink">{money(p.price)}{Number(p.mrp) > Number(p.price) ? <span className="ml-1 font-semibold text-ok">{tx('{0}% off', { 0: p.discount_pct })}</span> : null}</span>
            <span className="mt-1.5 rounded-full py-1 text-center text-[0.68rem] font-bold text-white" style={{ background: 'var(--chat)' }}>{t('View')}</span>
          </span>
        </Link>
      ))}
    </div>
  )
}

const timeOf = (at) => (at ? new Date(at).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' }) : '')

/* ---------------------------------------------------------------- panel */
/**
 * Messenger-style assistant panel. It stays mounted after the first open so a reply that
 * arrives while it is minimised is kept (and reported through `onIncoming`).
 */
export default function ChatWidget({ info, design, open, onClose, onIncoming, side = 'left' }) {
  const location = useLocation()
  const { error: toastError } = useToast()
  const greeting = (info && info.greeting) || t('Hi! I can help you find the right fit, check an order or answer questions about shipping and returns.')
  const [messages, setMessages] = useState(() => {
    const hist = Array.isArray(info && info.history) ? info.history : []
    return hist.length ? hist.map((m, i) => ({ key: 'h' + i, ...m, products: m.products || [], done: true })) : [{ key: 'g', role: 'assistant', content: greeting, done: true }]
  })
  const [text, setText] = useState('')
  const [waiting, setWaiting] = useState(false) // dots while the server works
  const [typingKey, setTypingKey] = useState(null) // message currently being typed out
  const scroller = useRef(null)
  const input = useRef(null)
  const base = useRef('')
  const seq = useRef(0)
  const openRef = useRef(open)
  openRef.current = open
  useEscape(onClose, open)

  const reduced = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  const speed = reduced ? 0 : Math.max(0, Number(design.typing_speed) || 0)
  const busy = waiting || typingKey !== null
  const title = design.title || (info && info.name) || t('Ignite Assistant')
  const subtitle = design.subtitle || t('Online · replies instantly')
  const powered = (info && info.powered_by) || {}
  const poweredLabel = String(powered.label || 'Appsgain Technologies Private Limited').replace(/^powered by\s+/i, '')
  const event = (type, ref) => { api.post('/chat/event', { type, ref }).catch(() => {}) }

  const toBottom = (smooth = true) => { const el = scroller.current; if (el) el.scrollTo({ top: el.scrollHeight, behavior: smooth ? 'smooth' : 'auto' }) }
  useEffect(() => { toBottom(true) }, [messages.length, waiting])
  useEffect(() => {
    if (!open) return undefined
    toBottom(false)
    const phone = window.matchMedia('(max-width: 639px)').matches
    const prev = document.body.style.overflow
    if (phone) document.body.style.overflow = 'hidden'
    else if (input.current) input.current.focus({ preventScroll: true })
    return () => { document.body.style.overflow = prev }
  }, [open])

  // Dictation fills the box; the shopper still presses send
  const voice = useVoice({
    onInterim: (t) => setText((base.current ? base.current + ' ' : '') + t),
    onFinal: (t) => { setText((base.current ? base.current + ' ' : '') + t); if (input.current) input.current.focus() },
    onDenied: () => toastError(t('Allow microphone access to dictate a message')),
  })
  const toggleVoice = () => { base.current = text.trim(); voice.toggle() }

  const send = async (value, fromSuggestion = false) => {
    const msg = String(value ?? text).trim()
    if (!msg || busy) return
    voice.stop()
    setText('')
    if (fromSuggestion) event('suggestion', msg)
    setMessages((m) => [...m, { key: 'u' + (++seq.current), role: 'user', content: msg, at: Date.now(), done: true }])
    setWaiting(true)
    const started = Date.now()
    let reply
    try {
      const r = await api.post('/chat', { message: msg, page: location.pathname })
      reply = { id: r && r.id, content: (r && r.reply) || t('Sorry, I did not catch that.'), products: (r && r.products) || [] }
    } catch (e) {
      reply = { content: e.message || t('I could not reach the assistant just now. Please try again in a moment.'), products: [], error: true }
    }
    // the typing dots stay for a moment so the reply never just snaps in
    const wait = 600 - (Date.now() - started)
    if (wait > 0) await new Promise((res) => { setTimeout(res, wait) })
    const key = 'a' + (++seq.current)
    const instant = speed === 0 || reply.error
    setWaiting(false)
    setMessages((m) => [...m, { key, role: 'assistant', ...reply, at: Date.now(), done: instant, feedback: null }])
    if (!instant) setTypingKey(key)
    if (onIncoming) onIncoming(!openRef.current || document.hidden)
  }

  const finishTyping = (key) => { setMessages((m) => m.map((x) => (x.key === key ? { ...x, done: true } : x))); setTypingKey((k) => (k === key ? null : k)); setTimeout(() => { if (input.current && openRef.current) input.current.focus({ preventScroll: true }) }, 0) }

  const rate = (m, value) => {
    const next = m.feedback === value ? null : value
    setMessages((list) => list.map((x) => (x.key === m.key ? { ...x, feedback: next } : x)))
    if (next) api.post('/chat/feedback', { id: m.id, value: next }).catch(() => {})
  }

  const reset = async () => {
    voice.stop()
    try { await api.del('/chat') } catch { /* ignore */ }
    setTypingKey(null)
    setWaiting(false)
    setMessages([{ key: 'g' + (++seq.current), role: 'assistant', content: greeting, done: true }])
  }

  const onKey = (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send() } }
  const suggestions = (info && Array.isArray(info.suggestions) && info.suggestions.length ? info.suggestions : [t('What size should I pick?'), t('Show me bestsellers'), t('Where is my order?'), t('What is your return policy?')])
  const showSuggestions = !messages.some((m) => m.role === 'user')
  const closeOnPhone = () => { if (window.matchMedia('(max-width: 639px)').matches) onClose() }
  const radius = Math.max(0, Math.min(32, Number(design.radius) || 20))

  return (
    <section
      hidden={!open}
      inert={!open}
      role="dialog"
      aria-label={t('Chat with {0}', { 0: title })}
      className={`chat-panel fixed inset-0 z-[62] flex-col overflow-hidden bg-surface sm:inset-auto sm:bottom-24 sm:h-[min(37.5rem,calc(100vh-7.5rem))] sm:w-[23.75rem] sm:shadow-lift sm:ring-1 sm:ring-line ${side === 'right' ? 'sm:right-5 sm:origin-bottom-right' : 'sm:left-5 sm:origin-bottom-left'} ${open ? 'flex animate-slide-up sm:animate-pop' : ''}`}
      style={{ '--chat': design.color, '--chat-dark': design.color_dark, '--chat-radius': radius + 'px' }}
    >
      <header className="flex items-center gap-3 px-4 py-3 text-white" style={{ background: 'linear-gradient(120deg, var(--chat), var(--chat-dark))', paddingTop: 'max(0.75rem, env(safe-area-inset-top))' }}>
        <span className="relative shrink-0"><Avatar src={design.avatar} className="h-10 w-10" /><span className="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full bg-emerald-400 ring-2 ring-surface" aria-hidden="true" /></span>
        <div className="min-w-0 flex-1">
          <p className="truncate text-[0.95rem] font-bold leading-tight">{title}</p>
          <p className="truncate text-xs text-white/85">{subtitle}</p>
        </div>
        <button type="button" onClick={reset} aria-label={t('Clear conversation')} title={t('Clear conversation')} className="grid h-9 w-9 place-items-center rounded-full transition-colors hover:bg-white/15"><Icon name="trash" className="h-4 w-4" /></button>
        <button type="button" onClick={onClose} aria-label={t('Minimise chat')} title={t('Minimise')} className="grid h-9 w-9 place-items-center rounded-full transition-colors hover:bg-white/15"><Icon name="chevron-down" className="h-5 w-5" strokeWidth={2} /></button>
      </header>

      <div ref={scroller} className="flex-1 overflow-y-auto bg-soft px-3 py-3" aria-live="polite" aria-relevant="additions">
        <p className="mx-auto mb-3 w-fit rounded-full bg-surface px-3 py-0.5 text-[0.66rem] font-semibold text-muted ring-1 ring-line">{t('Today')}</p>
        {messages.map((m, i) => {
          const mine = m.role === 'user'
          const next = messages[i + 1]
          const lastOfGroup = !next || next.role !== m.role
          const typing = m.key === typingKey
          return (
            <div key={m.key} className={`animate-fade-up ${lastOfGroup ? 'mb-3' : 'mb-1'}`} style={{ animationDuration: '.25s' }}>
              <div className={`flex items-end gap-2 ${mine ? 'justify-end' : ''}`}>
                {!mine && (lastOfGroup ? <Avatar src={design.avatar} /> : <span className="w-7 shrink-0" />)}
                <div className={`max-w-[82%] px-3.5 py-2.5 text-sm leading-relaxed ${mine ? 'rounded-2xl rounded-br-md text-white' : `rounded-2xl rounded-bl-md bg-surface ring-1 ring-line ${m.error ? 'text-danger' : 'text-ink'}`}`} style={mine ? { background: 'var(--chat)' } : undefined}>
                  {typing ? <Typewriter text={m.content} speed={speed} onDone={() => finishTyping(m.key)} onTick={() => toBottom(false)} onLink={closeOnPhone} /> : <RichText text={m.content} onLink={closeOnPhone} />}
                </div>
              </div>
              {!mine && m.done && m.products && m.products.length > 0 && <div className="pl-9"><ProductCards products={m.products} onPick={(p) => { event('product_click', p.id); closeOnPhone() }} /></div>}
              {lastOfGroup && m.done && (
                <div className={`mt-1 flex items-center gap-2 text-[0.66rem] text-muted ${mine ? 'justify-end' : 'pl-9'}`}>
                  {m.at && <time dateTime={new Date(m.at).toISOString()}>{timeOf(m.at)}</time>}
                  {!mine && m.id && !m.error && (
                    <span className="flex items-center gap-0.5">
                      <button type="button" onClick={() => rate(m, 1)} aria-label={t('Helpful')} aria-pressed={m.feedback === 1} className={`grid h-6 w-6 place-items-center rounded-full transition-colors hover:bg-surface ${m.feedback === 1 ? 'text-ok' : ''}`}><Icon name="thumb-up" fill={m.feedback === 1} className="h-3.5 w-3.5" /></button>
                      <button type="button" onClick={() => rate(m, -1)} aria-label={t('Not helpful')} aria-pressed={m.feedback === -1} className={`grid h-6 w-6 place-items-center rounded-full transition-colors hover:bg-surface ${m.feedback === -1 ? 'text-danger' : ''}`}><Icon name="thumb-down" fill={m.feedback === -1} className="h-3.5 w-3.5" /></button>
                    </span>
                  )}
                </div>
              )}
            </div>
          )
        })}
        {waiting && (
          <div className="mb-3 flex animate-fade-in items-end gap-2" role="status" aria-label={t('{0} is typing', { 0: title })}>
            <Avatar src={design.avatar} />
            <div className="flex items-center gap-1.5 rounded-2xl rounded-bl-md bg-surface px-4 py-3.5 ring-1 ring-line">
              {[0, 1, 2].map((i) => <span key={i} className="h-1.5 w-1.5 animate-bounce rounded-full" style={{ animationDelay: i * 0.14 + 's', background: 'var(--chat)' }} />)}
            </div>
          </div>
        )}
      </div>

      <div className="border-t border-line bg-surface">
        {showSuggestions && (
          <div className="no-scrollbar flex gap-2 overflow-x-auto px-3 pt-2.5">
            {suggestions.slice(0, 5).map((s) => <button key={s} type="button" onClick={() => send(s, true)} disabled={busy} className="shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors hover:text-white disabled:opacity-50" style={{ borderColor: 'color-mix(in srgb, var(--chat) 40%, #fff)', color: 'var(--chat)' }} onMouseEnter={(e) => { e.currentTarget.style.background = 'var(--chat)'; e.currentTarget.style.color = '#fff' }} onMouseLeave={(e) => { e.currentTarget.style.background = ''; e.currentTarget.style.color = 'var(--chat)' }}>{s}</button>)}
          </div>
        )}
        <form onSubmit={(e) => { e.preventDefault(); send() }} className="flex items-end gap-2 p-2.5">
          <label htmlFor="chat-input" className="sr-only">{t('Message')}</label>
          <div className={`flex min-h-11 min-w-0 flex-1 items-end rounded-3xl bg-tile py-1 pl-4 pr-1.5 transition-shadow focus-within:shadow-[0_0_0_1px_var(--chat)] ${voice.listening ? 'shadow-[0_0_0_1px_var(--chat)]' : ''}`}>
            <textarea id="chat-input" ref={input} rows={1} value={text} onChange={(e) => setText(e.target.value)} onKeyDown={onKey} maxLength={600} placeholder={voice.listening ? t('Listening…') : busy ? t('Assistant is replying…') : t('Type a message…')} autoComplete="off" enterKeyHint="send" disabled={busy} className="max-h-24 min-h-9 min-w-0 flex-1 resize-none bg-transparent py-2 text-sm text-ink outline-none placeholder:text-muted" />
            <span className="mb-0.5"><MicButton voice={{ ...voice, toggle: toggleVoice }} label={t('Dictate a message')} /></span>
          </div>
          <button type="submit" disabled={!text.trim() || busy} aria-label={t('Send message')} className="grid h-11 w-11 shrink-0 place-items-center rounded-full text-white transition-transform hover:scale-105 disabled:opacity-40 disabled:hover:scale-100" style={{ background: 'var(--chat)' }}><Icon name="send" className="h-4 w-4" /></button>
        </form>
        <p className="pb-2 text-center text-[0.66rem] text-muted" style={{ paddingBottom: 'max(0.5rem, env(safe-area-inset-bottom))' }}>
          {t('Powered by')} <a href={powered.url || 'https://appsgain.in'} target="_blank" rel="noopener" className="font-semibold text-ink-soft hover:underline">{poweredLabel}</a>
        </p>
      </div>
    </section>
  )
}
