import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'

const KEY = 'si_wishlist_v1'
const WishlistContext = createContext(null)
export const useWishlist = () => useContext(WishlistContext)

function load() {
  try { const v = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(v) ? v : [] } catch { return [] }
}

export function WishlistProvider({ children }) {
  const [items, setItems] = useState(load)

  useEffect(() => { try { localStorage.setItem(KEY, JSON.stringify(items)) } catch { /* storage full */ } }, [items])

  const has = useCallback((id) => items.some((p) => p.id === id), [items])
  const toggle = useCallback((p) => {
    const added = !items.some((x) => x.id === p.id)
    setItems((list) => {
      if (list.some((x) => x.id === p.id)) return list.filter((x) => x.id !== p.id)
      const { id, name, slug, price, mrp, image, image2, discount_pct, category, colors, in_stock, rating, review_count } = p
      return [{ id, name, slug, price, mrp, image, image2, discount_pct, category, colors, in_stock, rating, review_count }, ...list].slice(0, 60)
    })
    return added
  }, [items])
  const remove = useCallback((id) => setItems((list) => list.filter((x) => x.id !== id)), [])

  const value = useMemo(() => ({ items, has, toggle, remove, count: items.length }), [items, has, toggle, remove])
  return <WishlistContext.Provider value={value}>{children}</WishlistContext.Provider>
}
