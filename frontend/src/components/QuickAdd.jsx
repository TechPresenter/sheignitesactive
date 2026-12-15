import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { api } from '../lib/api'
import Icon from './Icon'
import { Button, Modal, Price } from './ui'
import VariantPicker, { initialVariant, useVariant } from './VariantPicker'
import { useCart } from '../context/CartContext'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import { t } from '../i18n'

/** Quick-add sheet: pick colour and size without leaving the grid. */
/**
 * `onAdded(product, variant)` reports a successful add (reels use it for analytics);
 * `after="checkout"` goes straight to checkout instead of opening the bag.
 */
export default function QuickAdd({ slug, onClose, onAdded, after = 'cart' }) {
  const navigate = useNavigate()
  const [product, setProduct] = useState(null)
  const [error, setError] = useState('')
  const [choice, setChoice] = useState({ color: null, size: null })
  const [sizeError, setSizeError] = useState('')
  const [added, setAdded] = useState(false)
  const cart = useCart()
  const { user } = useAuth()
  const { success } = useToast()
  const { variant, needsChoice } = useVariant(product, choice)

  useEffect(() => {
    let alive = true
    api.get('/products/' + slug).then((p) => { if (alive) { setProduct(p); setChoice(initialVariant(p, user && user.preferences)) } }).catch((e) => alive && setError(e.message))
    return () => { alive = false }
  }, [slug])

  const add = () => {
    if (added) return
    if ((product.variants || []).length && needsChoice) { setSizeError(t('Please select a size.')); return }
    cart.add(product, variant, 1)
    if (onAdded) onAdded(product, variant)
    setAdded(true)
    success(t('Added to your bag'))
    // brief check state, then hand over to the bag
    setTimeout(() => { onClose(); if (after === 'checkout') navigate('/checkout'); else cart.openCart() }, 550)
  }

  return (
    <Modal open onClose={onClose} title={t('Select size')}>
      {error && <p className="text-sm font-semibold text-danger">{error}</p>}
      {!product && !error && (
        <div aria-hidden="true">
          <div className="flex gap-4"><div className="skeleton h-28 w-[5.5rem] rounded-xl" /><div className="flex-1"><div className="skeleton h-4 w-4/5 rounded-full" /><div className="skeleton mt-2 h-4 w-1/2 rounded-full" /></div></div>
          <div className="skeleton mt-6 h-10 w-full rounded-full" />
        </div>
      )}
      {product && (
        <div>
          <div className="flex gap-4">
            <img src={product.image} alt="" className="h-28 w-[5.5rem] shrink-0 rounded-xl bg-tile object-cover object-top" />
            <div className="min-w-0">
              <p className="text-xs text-muted">{product.category}</p>
              <p className="mt-0.5 line-clamp-2 text-sm font-semibold leading-snug text-ink">{product.name}</p>
              <Price price={variant ? variant.price : product.price} mrp={product.mrp} className="mt-1.5" />
              <Link to={`/product/${product.slug}`} onClick={onClose} className="mt-1.5 block text-xs font-semibold text-brand hover:underline">{t('View full details')}</Link>
            </div>
          </div>
          <div className="mt-5"><VariantPicker product={product} value={choice} onChange={(v) => { setChoice(v); setSizeError('') }} error={sizeError} /></div>
          <Button className={`mt-6 w-full ${added ? '!bg-ok' : ''}`} onClick={add} disabled={!product.in_stock}>
            {added ? <><Icon name="check" className="h-4 w-4" strokeWidth={2.6} />{t('Added')}</> : product.in_stock ? t('Add to bag') : t('Sold out')}
          </Button>
        </div>
      )}
    </Modal>
  )
}
