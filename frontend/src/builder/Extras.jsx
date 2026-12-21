import { useCallback, useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useLocation } from 'react-router'
import Icon from '../components/Icon'
import { useEscape, useFocusTrap, useLockScroll } from '../lib/hooks'
import { t } from '../i18n'
import Block, { useAllowed, useFonts } from './Block'
import { Clock, Code, SignUp } from './bits'
import { badgeCss, siteCss } from './css'
import { Buttons, Go, Paras, media, onPage, useLeft, v } from './lib'
import { EDIT, useDoc, usePart, useSelected } from './store'

const memory = {
  get: (box, k) => { try { return box.getItem(k) } catch { return null } },
  set: (box, k, x) => { try { box.setItem(k, x) } catch { /* private mode */ } },
}
const DAYS = { day: 1, week: 7, month: 30, never: 3650 }

/** Store-wide colours, fonts and shapes, plus the discount badge. */
export function SiteStyle() {
  const { settings } = useDoc('site')
  const badge = usePart('offers', 'sale_badge')
  useFonts(settings)
  const css = siteCss(settings) + badgeCss(badge && badge.content)
  return css ? <style>{css}</style> : null
}

/* ------------------------------------------------------------ offer bars */
function OfferBar({ s }) {
  const { pathname } = useLocation()
  const c = s.content || {}
  const key = 'si_offer_' + s.id
  const [closed, setClosed] = useState(() => !EDIT && memory.get(sessionStorage, key) === '1')
  const left = useLeft(c.ends)
  const allowed = useAllowed(s)
  if (!allowed || closed || (!EDIT && (left === 0 || !onPage(c.pages, pathname) || pathname.startsWith('/checkout')))) return null
  return (
    <Block s={s}>
      <div className="bg-night text-white" role="region" aria-label={t('Offer')}>
        <div className="container-x relative flex min-h-11 flex-wrap items-center justify-center gap-x-4 gap-y-1.5 py-2 pr-11 text-center text-sm">
          {v(c, 'text') && <p className="font-semibold">{v(c, 'text')}</p>}
          {left !== null && <Clock left={left} small />}
          {c.code && <Code code={c.code} className="!py-0.5 !text-xs" />}
          {v(c, 'button') && <Go to={c.link || '/shop'} className="bx-btn inline-flex h-7 items-center rounded-full bg-brand px-3.5 text-xs font-bold text-white transition-colors hover:bg-brand-dark">{v(c, 'button')}</Go>}
          {c.close !== false && <button type="button" onClick={() => { memory.set(sessionStorage, key, '1'); setClosed(true) }} aria-label={t('Close')} className="absolute right-2 top-1/2 grid h-8 w-8 -translate-y-1/2 place-items-center rounded-full hover:bg-white/15"><Icon name="x" className="h-4 w-4" /></button>}
        </div>
      </div>
    </Block>
  )
}

export function OfferBars({ place }) {
  const doc = useDoc('offers')
  const list = doc.sections.filter((s) => s.type === 'offer_bar' && ((s.content || {}).place || 'bottom') === place)
  if (!list.length) return null
  const bars = list.map((s) => <OfferBar key={s.id} s={s} />)
  return place === 'top' ? bars : <div className="fixed inset-x-0 bottom-[calc(3.6rem+env(safe-area-inset-bottom))] z-[45] lg:bottom-0">{bars}</div>
}

/* ------------------------------------------------------------ popups */
function PopupBody({ s, close, modal }) {
  const c = s.content || {}
  const [signed, setSigned] = useState(false)
  const src = c.image && media(c.image, 1200)
  const layout = c.layout || 'left'
  const over = layout === 'behind' && !!src
  const sides = (layout === 'left' || layout === 'right') && (!!src || EDIT)
  const x = <button type="button" data-edit-live onClick={close} aria-label={t('Close')} className="absolute right-2.5 top-2.5 z-20 grid h-9 w-9 place-items-center rounded-full bg-white/85 text-[#1c1c1e] shadow-soft transition-colors hover:bg-white"><Icon name="x" className="h-4 w-4" /></button>
  if (layout === 'picture') return <div className="relative">{x}<Go to={(c.buttons && c.buttons[0] && c.buttons[0].link) || ''} onClick={close}>{src ? <img src={src} alt={v(c, 'title')} className="block h-auto w-full" /> : <span className="block p-16 text-center text-sm">{v(c, 'title')}</span>}</Go></div>
  const showCode = c.code && (!c.code_after || !c.email || signed || EDIT)
  return (
    <div className={`bg-surface relative isolate ${sides ? 'grid sm:grid-cols-2' : ''} ${over ? 'text-white' : 'text-ink'}`}>
      {x}
      {src && over && <><img src={src} alt="" className="absolute inset-0 -z-20 h-full w-full object-cover" /><span className="absolute inset-0 -z-10 bg-black/50" aria-hidden="true" /></>}
      {layout !== 'none' && !over && (src || EDIT) && (
        <div className={`relative bg-tile ${sides ? `h-44 sm:h-auto sm:min-h-[22rem] ${layout === 'right' ? 'sm:order-2' : ''}` : 'h-52'}`}>
          {src ? <img src={src} alt="" className="absolute inset-0 h-full w-full object-cover" /> : <span className="absolute inset-0 grid place-items-center text-muted"><Icon name="zoom" className="h-8 w-8" /></span>}
        </div>
      )}
      <div className={`flex flex-col justify-center px-6 py-9 text-center md:px-9 ${modal ? '' : 'sm:px-6 sm:py-7'}`}>
        {v(c, 'eyebrow') && <p className={`text-xs font-bold uppercase tracking-[0.18em] ${over ? 'text-white/85' : 'text-brand'}`}>{v(c, 'eyebrow')}</p>}
        {v(c, 'title') && <h2 id={'popup-' + s.id} className={`mt-2 text-2xl font-bold leading-tight md:text-[1.75rem] ${over ? 'text-white' : ''}`}>{v(c, 'title')}</h2>}
        {v(c, 'text') && <div className={`mt-2.5 text-sm leading-relaxed ${over ? 'text-white/90' : 'text-ink-soft'}`}><Paras text={v(c, 'text')} /></div>}
        {showCode && <div className="mt-5"><Code code={c.code} /></div>}
        {c.email !== false && <div className="mt-5"><SignUp source="popup" button={v(c, 'email_button')} thanks={v(c, 'thanks')} onDone={() => setSigned(true)} /></div>}
        <div onClickCapture={(e) => { if (e.target.closest('a')) setTimeout(close, 0) }}><Buttons list={c.buttons} className="bx-row mt-5 justify-center" /></div>
        {v(c, 'dismiss') && <button type="button" data-edit-live onClick={close} className="mt-4 text-xs underline underline-offset-4 opacity-70 hover:opacity-100">{v(c, 'dismiss')}</button>}
      </div>
    </div>
  )
}

function PopupBox({ s, close }) {
  const c = s.content || {}
  const modal = (c.place || 'center') === 'center'
  const trap = useFocusTrap(modal && !EDIT)
  useLockScroll(modal && !EDIT)
  useEscape(close, true)
  const box = { center: 'm-auto', left: 'bottom-20 left-3 right-3 sm:right-auto sm:left-5 lg:bottom-5', right: 'bottom-20 left-3 right-3 sm:left-auto sm:right-5 lg:bottom-5', bottom: 'inset-x-0 bottom-0' }[c.place || 'center']
  const half = !c.image && !EDIT && ['left', 'right'].includes(c.layout || 'left')   // no picture: only the text half is left
  const width = c.place === 'bottom' ? undefined : `min(${half ? Math.max(340, Math.round((c.width || 720) * 0.62)) : c.width || 720}px, calc(100vw - 1.5rem))`
  const panel = (
    <div ref={trap} role="dialog" aria-modal={modal || undefined} aria-label={v(c, 'title') || t('Offer')} style={{ width }} className={`si-popup ${modal ? `relative max-h-[92vh] ${box}` : `pointer-events-auto absolute max-h-[80vh] ${box}`} overflow-y-auto overflow-x-hidden ${c.place === 'bottom' ? '' : 'rounded-2xl'} shadow-lift`}>
      <Block s={s}><PopupBody s={s} close={close} modal={modal} /></Block>
    </div>
  )
  return createPortal(
    <div className={`fixed inset-0 z-[75] ${modal ? 'flex overflow-y-auto p-3' : 'pointer-events-none'}`}>
      {modal && <div className="absolute inset-0 animate-fade-in" style={{ background: `color-mix(in srgb, ${c.overlay || '#000000'} ${c.overlay_o ?? 55}%, transparent)` }} onClick={close} aria-hidden="true" />}
      {panel}
    </div>, document.body)
}

function Popup({ s, busy }) {
  const { pathname } = useLocation()
  const c = s.content || {}
  const key = 'si_popup_' + s.id
  const [open, setOpen] = useState(false)
  const allowed = useAllowed(s)
  const fits = allowed && onPage(c.pages, pathname) && !/^\/(checkout|order)/.test(pathname)

  const show = useCallback(() => {
    if (busy.current) return
    busy.current = s.id
    setOpen(true)
  }, [busy, s.id])
  const close = useCallback(() => {
    if (busy.current === s.id) busy.current = ''
    memory.set(sessionStorage, key, '1')
    memory.set(localStorage, key, String(Date.now()))
    setOpen(false)
  }, [busy, key, s.id])

  useEffect(() => {
    if (!fits) return undefined
    if (c.trigger === 'click') {
      window.addEventListener('si:popup', show)
      return () => window.removeEventListener('si:popup', show)
    }
    if (c.repeat === 'visit' && memory.get(sessionStorage, key)) return undefined
    const last = Number(memory.get(localStorage, key)) || 0
    if (DAYS[c.repeat || 'week'] && Date.now() - last < DAYS[c.repeat || 'week'] * 864e5) return undefined
    if (c.trigger === 'scroll') {
      const on = () => { const h = document.documentElement.scrollHeight - window.innerHeight; if (h > 0 && (window.scrollY / h) * 100 >= (c.scroll || 50)) { window.removeEventListener('scroll', on); show() } }
      window.addEventListener('scroll', on, { passive: true })
      return () => window.removeEventListener('scroll', on)
    }
    if (c.trigger === 'exit') {
      // phones have no pointer that leaves the window, so a quick scroll back up counts there
      let y = window.scrollY
      const out = (e) => { if (!e.relatedTarget && e.clientY <= 0) { off(); show() } }
      const up = () => { const now = window.scrollY; if (y - now > 140 && now > 300 && window.matchMedia('(hover: none)').matches) { off(); show() } y = now }
      const off = () => { document.removeEventListener('mouseout', out); window.removeEventListener('scroll', up) }
      document.addEventListener('mouseout', out)
      window.addEventListener('scroll', up, { passive: true })
      return off
    }
    const timer = setTimeout(show, (c.delay ?? 8) * 1000)
    return () => clearTimeout(timer)
  }, [fits, pathname, key, show, c.trigger, c.repeat, c.scroll, c.delay])

  // leaving for a page where it does not belong closes it
  useEffect(() => { if (open && !fits) { if (busy.current === s.id) busy.current = ''; setOpen(false) } }, [open, fits, busy, s.id])
  return open ? <PopupBox s={s} close={close} /> : null
}

export function Popups() {
  const doc = useDoc('popups')
  const picked = useSelected()
  const busy = useRef('')
  if (EDIT) {
    const s = picked.doc === 'popups' && (doc.sections.find((x) => x.id === picked.id) || doc.sections[0])
    return s ? <PopupBox key={s.id} s={{ ...s, hidden: false }} close={() => {}} /> : null
  }
  return doc.sections.filter((s) => !s.hidden).map((s) => <Popup key={s.id} s={s} busy={busy} />)
}
