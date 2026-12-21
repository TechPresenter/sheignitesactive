import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router'
import Icon from './Icon'
import { ErrorBoundary } from './ui'
import { BASE, api } from '../lib/api'
import { useStore } from '../context/StoreContext'
import { whatsappLink } from '../lib/format'
import { retryImport } from '../lib/hooks'
import { t } from '../i18n'

const ChatWidget = lazy(retryImport(() => import('./ChatWidget')))

const DESIGN = { position: 'left', color: 'var(--color-brand)', color_dark: 'var(--color-brand-dark)', launcher: 'icon', launcher_label: 'Chat with us', launcher_icon: 'chat', title: '', subtitle: '', avatar: null, radius: 20, typing_speed: 14, auto_open: 0, nudge: '', sound: false, show_mobile: true, hide_on: [] }
const session = {
  get: (k) => { try { return sessionStorage.getItem(k) } catch { return null } },
  set: (k) => { try { sessionStorage.setItem(k, '1') } catch { /* private mode */ } },
}
const isPhone = () => window.matchMedia('(max-width: 639px)').matches
const hex = (c, fallback) => (/^#[0-9a-f]{3,8}$/i.test(String(c || '').trim()) ? String(c).trim() : fallback)

/** A soft, short "pop" made with WebAudio (no asset file). */
let audio = null
function pop() {
  try {
    const Ctx = window.AudioContext || window.webkitAudioContext
    if (!Ctx) return
    audio = audio || new Ctx()
    const t = audio.currentTime
    const osc = audio.createOscillator()
    const gain = audio.createGain()
    osc.type = 'sine'
    osc.frequency.setValueAtTime(880, t)
    osc.frequency.exponentialRampToValueAtTime(520, t + 0.12)
    gain.gain.setValueAtTime(0.0001, t)
    gain.gain.exponentialRampToValueAtTime(0.1, t + 0.015)
    gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.2)
    osc.connect(gain)
    gain.connect(audio.destination)
    osc.start(t)
    osc.stop(t + 0.22)
  } catch { /* audio is optional */ }
}

/** Round button that appears after scrolling and returns to the top. */
function BackToTop() {
  const [show, setShow] = useState(false)
  useEffect(() => {
    const on = () => setShow(window.scrollY > 700)
    on()
    window.addEventListener('scroll', on, { passive: true })
    return () => window.removeEventListener('scroll', on)
  }, [])
  return (
    <button type="button" onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })} aria-label={t('Back to top')} tabIndex={show ? 0 : -1} className={`grid h-10 w-10 place-items-center rounded-full bg-surface text-ink shadow-lift ring-1 ring-line transition-all duration-300 hover:text-brand ${show ? 'translate-y-0 opacity-100' : '!pointer-events-none translate-y-3 opacity-0'}`}>
      <Icon name="chevron-down" className="h-5 w-5 rotate-180" />
    </button>
  )
}

/**
 * Floating actions. The assistant launcher sits bottom-left by default (admin can move it),
 * WhatsApp and back-to-top stay bottom-right so they never overlap. Everything clears the
 * mobile tab bar and the sticky bars on product and checkout pages.
 */
export default function Floating() {
  const { chatEnabled, feature, get, settings } = useStore()
  const location = useLocation()
  const [info, setInfo] = useState(null)
  const [open, setOpen] = useState(false)
  const [mounted, setMounted] = useState(false)
  const [unread, setUnread] = useState(false)
  const [nudge, setNudge] = useState(false)
  const [phone, setPhone] = useState(() => isPhone())
  const openRef = useRef(false)
  openRef.current = open

  useEffect(() => {
    const mq = window.matchMedia('(max-width: 639px)')
    const on = () => setPhone(mq.matches)
    mq.addEventListener('change', on)
    return () => mq.removeEventListener('change', on)
  }, [])

  // The launcher needs the assistant's design before anything is opened
  useEffect(() => {
    if (!chatEnabled) { setInfo(null); return undefined }
    let alive = true
    api.get('/chat').then((r) => alive && setInfo(r || null)).catch(() => alive && setInfo(null))
    return () => { alive = false }
  }, [chatEnabled])

  const raw = (info && info.design) || {}
  const design = { ...DESIGN, ...Object.fromEntries(Object.entries(raw).filter(([, v]) => v !== null && v !== undefined && v !== '')) }
  design.color = hex(raw.color, DESIGN.color)
  design.color_dark = hex(raw.color_dark, raw.color ? hex(raw.color, DESIGN.color_dark) : DESIGN.color_dark)
  const side = design.position === 'right' ? 'right' : 'left'
  const hideOn = Array.isArray(design.hide_on) ? design.hide_on.filter(Boolean) : []
  const chatOn = chatEnabled && info && info.enabled !== false
    && !hideOn.some((p) => location.pathname.startsWith(String(p)))
    && !(phone && design.show_mobile === false)

  const openChat = (viaNudge) => {
    setMounted(true)
    setOpen(true)
    setUnread(false)
    setNudge(false)
    if (viaNudge || design.nudge) session.set('si_chat_nudge')
    if (!session.get('si_chat_opened')) { session.set('si_chat_opened'); api.post('/chat/event', { type: 'open', ref: location.pathname }).catch(() => {}) }
  }

  // Teaser bubble after a few seconds, and an optional one-time auto-open on desktop
  const nudgeText = String(design.nudge || '').trim()
  const autoOpen = Number(design.auto_open) || 0
  useEffect(() => {
    if (!chatOn) return undefined
    const timers = []
    // on the home page the teaser waits until the hero and its button have scrolled away
    let onScroll = null
    const pastHero = (run) => {
      const ready = () => window.location.pathname.replace(/\/$/, '') !== BASE || window.scrollY > 600
      if (ready()) { run(); return }
      onScroll = () => { if (ready()) { window.removeEventListener('scroll', onScroll); run() } }
      window.addEventListener('scroll', onScroll, { passive: true })
    }
    if (nudgeText && !session.get('si_chat_nudge')) { timers.push(setTimeout(() => { if (openRef.current) return; setUnread(true); if (isPhone()) return; pastHero(() => { if (openRef.current) return; setNudge(true); timers.push(setTimeout(() => setNudge(false), 12000)) }) }, 3000)) }
    if (autoOpen > 0 && !isPhone() && !session.get('si_chat_auto')) { timers.push(setTimeout(() => { session.set('si_chat_auto'); if (!openRef.current) openChat(false) }, autoOpen * 1000)) }
    return () => { timers.forEach(clearTimeout); if (onScroll) window.removeEventListener('scroll', onScroll) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [chatOn, nudgeText, autoOpen])

  // Other pages can ask for the assistant (the FAQ page's "Ask our assistant")
  useEffect(() => {
    const on = () => { if (chatOn) openChat(false) }
    window.addEventListener('si:chat-open', on)
    return () => window.removeEventListener('si:chat-open', on)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [chatOn])

  const onIncoming = (away) => { if (away) { setUnread(true); if (design.sound) pop() } }
  const wa = feature('whatsapp_button') ? whatsappLink(get('store_whatsapp'), `Hi ${settings.store_name || 'SHE IGNITES'}, I have a question.`) : ''
  // Sit above the mobile tab bar, and above the sticky pay bar on checkout
  const bottom = /^\/checkout/.test(location.pathname) ? 'bottom-28 lg:bottom-6' : 'bottom-20 lg:bottom-6'
  const vars = { '--chat': design.color, '--chat-dark': design.color_dark }
  const pill = design.launcher === 'pill'

  const launcher = chatOn && (
    <div className={`relative flex items-end gap-2 ${side === 'right' ? 'flex-row-reverse' : ''}`} style={vars}>
      <button type="button" onClick={() => (open ? setOpen(false) : openChat(false))} aria-label={open ? t('Minimise chat') : design.launcher_label || t('Chat with our assistant')} aria-expanded={open} className={`relative flex h-13 items-center justify-center gap-2 rounded-full text-white shadow-lift ring-2 ring-surface transition-transform duration-200 hover:scale-105 ${pill && !open ? 'px-5' : 'w-13'}`} style={{ background: 'linear-gradient(135deg, var(--chat), var(--chat-dark))' }}>
        <Icon name={open ? 'chevron-down' : ['chat', 'spark', 'bag'].includes(design.launcher_icon) ? design.launcher_icon : 'chat'} className="h-6 w-6" strokeWidth={open ? 2 : 1.7} />
        {pill && !open && <span className="whitespace-nowrap text-sm font-bold">{design.launcher_label || t('Chat with us')}</span>}
        {unread && !open && <span className="absolute -right-0.5 -top-0.5 h-3.5 w-3.5 animate-pop rounded-full bg-emerald-400 ring-2 ring-surface" aria-hidden="true" />}
      </button>
      {nudge && !open && (
        <div className={`animate-pop absolute bottom-full mb-2.5 w-max max-w-[15rem] rounded-2xl bg-surface py-2.5 pl-3.5 pr-8 text-sm text-ink shadow-lift ring-1 ring-line ${side === 'right' ? 'right-0 rounded-br-md' : 'left-0 rounded-bl-md'}`}>
          <button type="button" onClick={() => openChat(true)} className="text-left font-medium leading-snug">{nudgeText}</button>
          <button type="button" onClick={() => { setNudge(false); setUnread(false); session.set('si_chat_nudge') }} aria-label={t('Dismiss')} className="absolute right-1.5 top-1.5 grid h-6 w-6 place-items-center rounded-full text-muted hover:bg-tile hover:text-ink"><Icon name="x" className="h-3.5 w-3.5" /></button>
        </div>
      )}
    </div>
  )

  return (
    <>
      {chatOn && mounted && (
        <ErrorBoundary fallback={null} resetKey={open}>
          <Suspense fallback={null}><ChatWidget info={info} design={design} open={open} side={side} onClose={() => setOpen(false)} onIncoming={onIncoming} /></Suspense>
        </ErrorBoundary>
      )}
      {side === 'left' && launcher && <div className={`fab-stack fixed left-4 z-[55] sm:left-5 ${bottom}`}>{launcher}</div>}
      <div className={`fab-stack pointer-events-none fixed right-4 z-[55] flex flex-col items-end gap-3 sm:right-5 [&>*]:pointer-events-auto ${bottom}`}>
        <BackToTop />
        {wa && (
          <a href={wa} target="_blank" rel="noopener noreferrer" aria-label={t('Chat with us on WhatsApp')} className="grid h-13 w-13 place-items-center rounded-full bg-[#25d366] text-white shadow-lift ring-2 ring-surface transition-transform duration-200 hover:scale-105">
            <Icon name="whatsapp" className="h-7 w-7" />
          </a>
        )}
        {side === 'right' && launcher}
      </div>
    </>
  )
}
