import { useLocation } from 'react-router'
import CategoryIcon from '../components/CategoryIcon'
import Icon from '../components/Icon'
import { BlockStyle, blockProps, useAllowed, useFonts } from './Block'
import { pageCss } from './css'
import { Go, media, rows, v } from './lib'
import { useDoc, usePart } from './store'

/** Points of the main menu with a ready label, and whether each one is the page that is open. */
export function useMenu() {
  const s = usePart('menu', 'main_menu')
  const { pathname, search } = useLocation()
  return rows(s && s.content, 'items').filter((x) => x.label && x.link).map((x) => ({ ...x, name: v(x, 'label'), tag: v(x, 'badge'), on: isOpen(x.link, pathname, search) }))
}
export const useExtraLinks = () => rows((usePart('menu', 'phone_extra') || {}).content, 'items').filter((x) => x.label && x.link)

export function isOpen(link, path, query) {
  if (!link || !link.startsWith('/')) return false
  const [to, q = ''] = link.split('#')[0].split('?')
  if (to === '/') return path === '/' && !link.includes('#')
  if (q) return path === to && q.split('&').every((x) => query.includes(x))
  if (to === '/shop') return (path.startsWith('/shop') && !/(new|best|sale)=1/.test(query)) || path.startsWith('/product')
  return path === to || path.startsWith(to + '/')
}

/** Panel with links chosen in the designer, next to an optional picture. */
export function LinksPanel({ item }) {
  const list = rows(item, 'links').filter((x) => x.label)
  return (
    <div className={item.image ? 'grid grid-cols-[1fr_11rem]' : ''}>
      <ul className={`p-2.5 ${list.length > 7 ? 'grid grid-cols-2 gap-x-1' : ''}`}>
        {list.map((x, i) => <li key={i}><Go to={x.link} className="group flex items-center justify-between gap-3 rounded-xl px-3 py-2 text-sm font-medium text-ink transition-colors hover:bg-tile hover:text-brand">{v(x, 'label')}<Icon name="arrow-right" className="nudge h-3.5 w-3.5 text-muted" /></Go></li>)}
      </ul>
      {item.image && <Go to={item.link} className="block min-h-40 bg-tile"><img src={media(item.image, 480)} alt="" loading="lazy" className="h-full w-full object-cover" /></Go>}
    </div>
  )
}

/** Links of a menu point inside the phone menu. */
export function drawerLinks(item, categories) {
  if (item.panel === 'categories') return categories.map((c) => ({ to: '/shop/' + c.slug, label: c.name, icon: <CategoryIcon category={c} className="h-7 w-7" /> }))
  return item.panel === 'links' ? rows(item, 'links').filter((x) => x.label).map((x) => ({ to: x.link, label: v(x, 'label') })) : []
}

/** Order, visibility and look of the header rows. */
export function useHeader() {
  const doc = useDoc('header')
  useFonts(doc.settings)
  const find = (type) => doc.sections.find((s) => s.type === type)
  const off = { id: '', type: '', hidden: true, content: {} }
  const strip = find('strip') || off
  const bar = find('bar') || off
  const band = find('band') || off
  const tabs = find('tabs') || off
  const shown = { strip: useAllowed(strip), bar: true, band: useAllowed(band), tabs: useAllowed(tabs) }
  return {
    order: doc.sections.map((s) => s.type).filter((k) => shown[k]),
    strip: strip.content || {}, bar: bar.content || {}, band: band.content || {}, tabs: tabs.content || {},
    attrs: (type) => { const s = find(type); return s ? { 'data-header': '', ...blockProps(s) } : { 'data-header': '' } },
    style: (
      <>
        <style>{pageCss(doc.settings, '[data-header]:not(x)')}</style>
        {doc.sections.filter((s) => shown[s.type]).map((s) => <BlockStyle key={s.id} s={s} />)}
      </>
    ),
  }
}
