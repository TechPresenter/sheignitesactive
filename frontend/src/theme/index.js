// Light / dark theme: `data-theme` on <html>, saved in localStorage (`si_theme`).
// index.html sets the attribute before first paint; this module keeps React in sync.
import { useSyncExternalStore } from 'react'

const KEY = 'si_theme'
const listeners = new Set()

export const getTheme = () => (typeof document !== 'undefined' && document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light')

export function setTheme(next) {
  const theme = next === 'dark' ? 'dark' : 'light'
  document.documentElement.setAttribute('data-theme', theme)
  try { localStorage.setItem(KEY, theme) } catch { /* storage blocked */ }
  listeners.forEach((fn) => fn())
}

const subscribe = (fn) => { listeners.add(fn); return () => listeners.delete(fn) }

/** `const [theme, setTheme] = useTheme()` */
export function useTheme() {
  return [useSyncExternalStore(subscribe, getTheme, () => 'light'), setTheme]
}
