// Tiny fetch wrapper for the PHP JSON API. Responses are { ok, data } or { ok:false, error, errors }.
import { getLang, t } from '../i18n'

export const BASE = import.meta.env.BASE_URL.replace(/\/$/, '')
export const API = import.meta.env.BASE_URL + 'api'

export class ApiError extends Error {
  constructor(message, status = 0, errors = {}) {
    super(message)
    this.status = status
    this.errors = errors || {}
  }
}

async function request(method, path, body, { signal } = {}) {
  const init = {
    method,
    credentials: 'include',
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-Lang': getLang() },
    signal,
  }
  if (body !== undefined) {
    init.headers['Content-Type'] = 'application/json'
    init.body = JSON.stringify(body)
  }
  let res
  try {
    res = await fetch(API + path, init)
  } catch (e) {
    if (e.name === 'AbortError') throw e
    throw new ApiError(t('Network problem. Please check your connection and try again.'))
  }
  let json = null
  try {
    json = await res.json()
  } catch {
    throw new ApiError(t('Unexpected response from the server. Please try again.'), res.status)
  }
  if (!json || json.ok !== true) {
    throw new ApiError((json && json.error) || t('Something went wrong.'), res.status, json && json.errors)
  }
  return json.data
}

export const api = {
  get: (path, opts) => request('GET', path, undefined, opts),
  post: (path, body = {}, opts) => request('POST', path, body, opts),
  put: (path, body = {}, opts) => request('PUT', path, body, opts),
  del: (path, opts) => request('DELETE', path, undefined, opts),
}

/** Build a query string, skipping empty values. */
export function qs(params) {
  const sp = new URLSearchParams()
  Object.entries(params || {}).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '' && v !== false) sp.set(k, v === true ? '1' : String(v))
  })
  const s = sp.toString()
  return s ? '?' + s : ''
}
