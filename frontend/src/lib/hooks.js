import { useEffect, useRef, useState } from 'react'

/** Set document.title for the current route. */
export function useTitle(title) {
  useEffect(() => {
    if (!title) return
    document.title = title.includes('SHE IGNITES') ? title : `${title} · SHE IGNITES`
  }, [title])
}

export function useDebounced(value, delay = 300) {
  const [v, setV] = useState(value)
  useEffect(() => {
    const t = setTimeout(() => setV(value), delay)
    return () => clearTimeout(t)
  }, [value, delay])
  return v
}

/** Lock page scroll while an overlay is open. */
export function useLockScroll(locked) {
  useEffect(() => {
    if (!locked) return
    const prev = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => { document.body.style.overflow = prev }
  }, [locked])
}

export function useEscape(handler, active = true) {
  useEffect(() => {
    if (!active) return
    const fn = (e) => e.key === 'Escape' && handler()
    window.addEventListener('keydown', fn)
    return () => window.removeEventListener('keydown', fn)
  }, [handler, active])
}

/** Data loader with loading / error state. `deps` re-run the loader. */
export function useAsync(loader, deps = []) {
  const [state, setState] = useState({ data: null, error: null, loading: true })
  const ref = useRef(0)
  useEffect(() => {
    const id = ++ref.current
    const ctrl = new AbortController()
    setState((s) => ({ ...s, loading: true, error: null }))
    loader(ctrl.signal)
      .then((data) => { if (id === ref.current) setState({ data, error: null, loading: false }) })
      .catch((error) => { if (error.name !== 'AbortError' && id === ref.current) setState({ data: null, error, loading: false }) })
    return () => ctrl.abort()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)
  return state
}

export function useScrolled(threshold = 24) {
  const [scrolled, setScrolled] = useState(false)
  useEffect(() => {
    const fn = () => setScrolled(window.scrollY > threshold)
    fn()
    window.addEventListener('scroll', fn, { passive: true })
    return () => window.removeEventListener('scroll', fn)
  }, [threshold])
  return scrolled
}

/** Load a third-party script once. */
const scripts = {}
export function loadScript(src) {
  if (!scripts[src]) {
    scripts[src] = new Promise((resolve, reject) => {
      const el = document.createElement('script')
      el.src = src
      el.async = true
      el.onload = () => resolve()
      el.onerror = () => { delete scripts[src]; reject(new Error('Could not load ' + src)) }
      document.head.appendChild(el)
    })
  }
  return scripts[src]
}

/**
 * Keep keyboard focus inside an open dialog / drawer and give it back on close.
 * Returns a ref for the container element.
 */
export function useFocusTrap(active = true) {
  const ref = useRef(null)
  useEffect(() => {
    if (!active) return undefined
    const el = ref.current
    if (!el) return undefined
    const previous = document.activeElement
    const sel = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    const items = () => Array.from(el.querySelectorAll(sel)).filter((n) => n.offsetParent !== null || n === document.activeElement)
    // Focus the dialog itself unless something inside already asked for focus (autofocus)
    if (!el.contains(document.activeElement)) {
      const first = el.querySelector('[data-autofocus]') || items()[0]
      if (first) first.focus({ preventScroll: true })
    }
    const onKey = (e) => {
      if (e.key !== 'Tab') return
      const list = items()
      if (!list.length) { e.preventDefault(); return }
      const first = list[0]
      const last = list[list.length - 1]
      if (e.shiftKey && (document.activeElement === first || !el.contains(document.activeElement))) { e.preventDefault(); last.focus() }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
    }
    el.addEventListener('keydown', onKey)
    return () => {
      el.removeEventListener('keydown', onKey)
      if (previous && typeof previous.focus === 'function' && document.contains(previous)) previous.focus({ preventScroll: true })
    }
  }, [active])
  return ref
}

/** Adds the `in` class once the element scrolls into view (used by Reveal and staggered grids). */
export function useInView() {
  const ref = useRef(null)
  useEffect(() => {
    const el = ref.current
    if (!el) return undefined
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { el.classList.add('in'); return undefined }
    const io = new IntersectionObserver((entries) => {
      entries.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target) } })
    }, { threshold: 0.06, rootMargin: '0px 0px -4% 0px' })
    io.observe(el)
    // Safety net: if the observer has not fired (rare embedded browsers), show whatever is already on screen.
    const safety = setTimeout(() => { const r = el.getBoundingClientRect(); if (r.top < window.innerHeight && r.bottom > 0) el.classList.add('in') }, 2500)
    return () => { io.disconnect(); clearTimeout(safety) }
  }, [])
  return ref
}

/** Dynamic import that retries once: a flaky connection should not blank a page. */
export const retryImport = (load) => () => load().catch(() => new Promise((resolve) => { setTimeout(resolve, 400) }).then(load))

export const prefersReducedMotion = () => typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches

/**
 * Voice input through the browser's Web Speech API (en-IN, interim results, one utterance).
 * `supported` is false when the API is missing or the page is not a secure context.
 * Stops by itself after ~8s of silence. Callbacks: onInterim(text), onFinal(text), onDenied().
 */
export function useVoice({ onInterim, onFinal, onDenied } = {}) {
  const SR = typeof window !== 'undefined' ? (window.SpeechRecognition || window.webkitSpeechRecognition) : null
  const supported = Boolean(SR) && typeof window !== 'undefined' && window.isSecureContext === true
  const [listening, setListening] = useState(false)
  const rec = useRef(null)
  const timer = useRef(0)
  const cb = useRef({})
  cb.current = { onInterim, onFinal, onDenied }

  const stop = () => {
    clearTimeout(timer.current)
    const r = rec.current
    rec.current = null
    if (r) { try { r.onresult = null; r.onerror = null; r.onend = null; r.abort() } catch { /* already stopped */ } }
    setListening(false)
  }

  const start = () => {
    if (!supported || rec.current) return
    const r = new SR()
    r.lang = 'en-IN'
    r.interimResults = true
    r.continuous = false
    r.maxAlternatives = 1
    const arm = () => { clearTimeout(timer.current); timer.current = setTimeout(stop, 8000) }
    r.onresult = (e) => {
      arm()
      let interim = ''
      let final = ''
      for (let i = e.resultIndex; i < e.results.length; i++) {
        const t = e.results[i][0].transcript
        if (e.results[i].isFinal) final += t
        else interim += t
      }
      if (final.trim()) { const text = final.trim(); stop(); if (cb.current.onFinal) cb.current.onFinal(text) }
      else if (cb.current.onInterim) cb.current.onInterim(interim)
    }
    r.onerror = (e) => {
      if ((e.error === 'not-allowed' || e.error === 'service-not-allowed') && cb.current.onDenied) cb.current.onDenied()
      stop() // no-speech, aborted, network: just stop quietly
    }
    r.onend = () => { clearTimeout(timer.current); rec.current = null; setListening(false) }
    rec.current = r
    setListening(true)
    arm()
    try { r.start() } catch { stop() }
  }

  // eslint-disable-next-line react-hooks/exhaustive-deps
  useEffect(() => stop, [])
  return { supported, listening, start, stop, toggle: () => (rec.current ? stop() : start()) }
}
