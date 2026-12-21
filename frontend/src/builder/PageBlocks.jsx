import { lazy, Suspense } from 'react'
import { retryImport } from '../lib/hooks'
import Block, { useFonts } from './Block'
import { pageCss } from './css'
import { useDoc } from './store'

const Section = lazy(retryImport(() => import('./sections')))

/** Background, colours and fonts of one page. */
export function PageStyle({ settings }) {
  useFonts(settings)
  const css = pageCss(settings)
  return css ? <style>{css}</style> : null
}

/**
 * Draws a page from its design: `native` holds the parts the page brings itself (type → function of its content),
 * every other section comes from the shared library.
 */
export default function PageBlocks({ page, native = {}, lib: Lib = Section }) {
  const doc = useDoc(page)
  return (
    <>
      <PageStyle settings={doc.settings} />
      {doc.sections.filter((s) => !s.hidden).map((s) => (
        <Block key={s.id} s={s}>{native[s.type] ? native[s.type](s.content || {}, s) : <Suspense fallback={null}><Lib s={s} /></Suspense>}</Block>
      ))}
    </>
  )
}

/** A page whose content stays as it is: sections can be added around it and its look can change. */
export const Framed = ({ page, children }) => <PageBlocks page={page} native={{ page_main: () => children }} />
