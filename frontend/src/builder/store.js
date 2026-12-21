// Page designs published in the admin's visual designer (window.__SI_DESIGN__, printed by index.php).
// Inside the designer's preview frame the parent window sends drafts with postMessage instead.
import { useSyncExternalStore } from 'react'
import { BASE } from '../lib/api'

const params = new URLSearchParams(window.location.search)
/** True only inside the designer's own preview frame. */
export const EDIT = params.has('si_edit') && window.parent !== window
const EMPTY = { settings: {}, sections: [] }

let state = window.__SI_DESIGN__ && window.__SI_DESIGN__.docs ? window.__SI_DESIGN__ : null
let labels = {}
let selected = { id: '', doc: '' }
const listeners = new Set()
const emit = () => listeners.forEach((fn) => fn())

/** The development server has no index.php, so it asks the API once. */
export const designReady = state ? Promise.resolve() : fetch(BASE + '/api/layout').then((r) => r.json()).then((r) => { state = (r && r.data) || { docs: {}, fonts: {} } }).catch(() => { state = { docs: {}, fonts: {} } })

export const getDoc = (key) => (state && state.docs && state.docs[key]) || EMPTY
export const getFonts = () => (state && state.fonts) || {}
export const labelOf = (type) => labels[type] || type
const subscribe = (fn) => { listeners.add(fn); return () => listeners.delete(fn) }

export function useDoc(key) {
  return useSyncExternalStore(subscribe, () => getDoc(key))
}
/** Content of a section of a whole-store document; null when it is switched off. */
export function usePart(doc, type) {
  const d = useDoc(doc)
  return d.sections.find((s) => s.type === type && !s.hidden) || null
}

/** Designer preview: the section that is being edited. */
export const useSelected = () => useSyncExternalStore(subscribe, () => selected)

export const tell = (message) => { if (EDIT) window.parent.postMessage({ si: true, ...message }, window.location.origin) }

if (EDIT) {
  document.documentElement.classList.add('si-edit')
  window.addEventListener('message', (e) => {
    if (e.origin !== window.location.origin || e.source !== window.parent || !e.data || !e.data.si) return
    if (e.data.kind === 'docs') {
      if (e.data.labels) labels = e.data.labels
      state = { ...state, docs: { ...(state && state.docs), ...e.data.docs } }
      emit()
    } else if (e.data.kind === 'select') {
      selected = { id: e.data.id || '', doc: e.data.doc || '' }
      emit()
      window.dispatchEvent(new CustomEvent('si:select', { detail: e.data }))
    }
  })
}
