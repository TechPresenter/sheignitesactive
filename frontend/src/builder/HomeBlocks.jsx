import PageBlocks from './PageBlocks'
import Section from './sections'
import { useDoc } from './store'
import { t } from '../i18n'

/** Home page body. Sections, their order, text and look come from the visual designer. */
export default function HomeBlocks({ native }) {
  const doc = useDoc('home')
  const hero = doc.sections.some((s) => s.type === 'hero' && !s.hidden && (s.content.slides || []).length)
  return (
    <>
      {!hero && <h1 className="sr-only">{t('SHE IGNITES ACTIVE & CO — activewear for women')}</h1>}
      <PageBlocks page="home" lib={Section} native={native} />
    </>
  )
}
