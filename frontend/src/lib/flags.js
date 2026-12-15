// Real flag images (emoji flags do not render on Windows). `?no-inline` makes Vite emit every SVG as
// its own file (never a data URI), so the browser only downloads the flags that are actually shown.
const files = import.meta.glob('/node_modules/flag-icons/flags/4x3/*.svg', { query: '?no-inline', import: 'default', eager: true })
const byIso = Object.fromEntries(Object.entries(files).map(([path, url]) => [path.slice(path.lastIndexOf('/') + 1, -4), url]))
export const flagUrl = (iso) => byIso[String(iso || '').toLowerCase()] || ''
