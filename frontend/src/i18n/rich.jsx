import { createElement, Fragment, isValidElement } from 'react'
import { t } from './index'

/**
 * Translate a phrase whose placeholders may hold React elements as well as text.
 * Returns a plain string when every value is text; otherwise a fragment with the values in place.
 */
export function tx(key, vars = {}) {
  const rich = Object.values(vars).some((v) => isValidElement(v) || Array.isArray(v) || (v !== null && typeof v === 'object'))
  if (!rich) return t(key, Object.fromEntries(Object.entries(vars).map(([k, v]) => [k, v === false || v === true ? '' : v])))
  const parts = t(key).split(/(\{\w+\})/g).map((part) => {
    const m = /^\{(\w+)\}$/.exec(part)
    if (!m) return part
    const v = vars[m[1]]
    return v === undefined || v === null || v === false || v === true ? '' : v
  })
  return createElement(Fragment, null, ...parts)
}
