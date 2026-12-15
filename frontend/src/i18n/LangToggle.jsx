import Icon from '../components/Icon'
import { useT } from './LanguageProvider'

const OPTIONS = [['en', 'EN', 'English'], ['hi', 'हिं', 'हिन्दी']]

/** Compact EN | हिं segmented toggle. `tone="dark"` sits on the gradient top bar, `"light"` on white. */
export default function LangToggle({ tone = 'dark', className = '' }) {
  const { lang, setLang } = useT()
  const dark = tone === 'dark'
  return (
    <div role="group" aria-label="Language / भाषा" className={`flex shrink-0 items-center gap-1.5 ${className}`}>
      <Icon name="globe" className={`h-4 w-4 ${dark ? 'opacity-90' : 'text-muted'}`} />
      <div className={`flex overflow-hidden rounded-full p-0.5 text-[0.7rem] font-bold leading-none ${dark ? 'bg-white/20' : 'bg-tile ring-1 ring-line'}`}>
        {OPTIONS.map(([code, label, name]) => (
          <button key={code} type="button" lang={code} onClick={() => { if (lang !== code) setLang(code) }} aria-pressed={lang === code} aria-label={name} title={name} className={`rounded-full px-2 py-1 transition-colors duration-200 ${lang === code ? (dark ? 'bg-white text-brand' : 'bg-brand text-white') : dark ? 'text-white hover:bg-white/15' : 'text-ink-soft hover:text-brand'}`}>{label}</button>
        ))}
      </div>
    </div>
  )
}
