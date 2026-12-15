import { createContext, Fragment, useCallback, useContext, useMemo, useState } from 'react'
import { applyLang, getLang, loadLang, t } from './index'

const LanguageContext = createContext({ lang: 'en', setLang: () => {}, t })

/** `const { t, lang, setLang } = useT()` */
export const useT = () => useContext(LanguageContext)

/**
 * Holds the language. Children are re-keyed when it changes, so the whole tree re-renders
 * in place with the new strings and refetches its API data, without a page reload.
 */
export function LanguageProvider({ children }) {
  const [lang, setState] = useState(getLang)
  // the dictionary is fetched first, so the switch never flashes English
  const setLang = useCallback((next) => { loadLang(next).then(() => setState(applyLang(next))) }, [])
  const value = useMemo(() => ({ lang, setLang, t }), [lang, setLang])
  return <LanguageContext.Provider value={value}><Fragment key={lang}>{children}</Fragment></LanguageContext.Provider>
}
