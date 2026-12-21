// Return and exchange requests: shrink photos on the phone, then send everything as one form.
import { API, ApiError } from './api'
import { getLang, t } from '../i18n'

const MAX_SIDE = 1600

/** Smaller JPEG of a chosen photo. Falls back to the original when the browser cannot read it; the server checks it either way. */
export async function shrinkPhoto(file) {
  try {
    const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' })
    const k = Math.min(1, MAX_SIDE / Math.max(bmp.width, bmp.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(bmp.width * k)
    canvas.height = Math.round(bmp.height * k)
    const ctx = canvas.getContext('2d')
    ctx.fillStyle = '#fff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(bmp, 0, 0, canvas.width, canvas.height)
    const blob = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.85) })
    return blob || file
  } catch {
    return file
  }
}

/** `access` = { email, phone } for guests, the same proof the order page uses. */
export async function sendReturn(orderNo, data, photos, access = {}) {
  const form = new FormData()
  form.append('data', JSON.stringify(data))
  Object.entries(access).forEach(([k, v]) => v && form.append(k, v))
  const blobs = await Promise.all(photos.map(shrinkPhoto))
  blobs.forEach((b, i) => form.append('photos[]', b, `photo-${i + 1}.jpg`))
  let res
  try {
    res = await fetch(`${API}/orders/${orderNo}/returns`, { method: 'POST', credentials: 'include', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-Lang': getLang() }, body: form })
  } catch {
    throw new ApiError(t('Network problem. Please check your connection and try again.'))
  }
  const json = await res.json().catch(() => null)
  if (!json || json.ok !== true) throw new ApiError((json && json.error) || t('Something went wrong.'), res.status, json && json.errors)
  return json.data
}
