import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import App from './App'
import './index.css'
import { getLang, loadLang } from './i18n'
import { designReady } from './builder/store'

// A tab left open across a deploy asks for route chunks that no longer exist. Reload once to pick
// up the new build; the sessionStorage flag stops a reload loop if the chunk is really gone.
const CHUNK_ERROR = /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module/i
function reloadOnce() {
  try {
    const last = Number(sessionStorage.getItem('si_chunk_reload') || 0)
    if (Date.now() - last < 60000) return false
    sessionStorage.setItem('si_chunk_reload', String(Date.now()))
  } catch { return false }
  window.location.reload()
  return true
}
window.addEventListener('vite:preloadError', (e) => { if (reloadOnce()) e.preventDefault() })
window.addEventListener('unhandledrejection', (e) => { if (e.reason && CHUNK_ERROR.test(String(e.reason.message || e.reason))) reloadOnce() })
window.addEventListener('error', (e) => { if (CHUNK_ERROR.test(String(e.message || ''))) reloadOnce() })

// a Hindi session waits for its dictionary so the first paint is already in Hindi
Promise.all([loadLang(getLang()), designReady]).then(() => {
  createRoot(document.getElementById('root')).render(
    <StrictMode>
      <App />
    </StrictMode>,
  )
})
