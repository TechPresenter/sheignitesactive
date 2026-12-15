import { ProductGrid } from '../components/ProductCard'
import { EmptyState, PageHeader, PillButton } from '../components/ui'
import { useTitle } from '../lib/hooks'
import { useWishlist } from '../context/WishlistContext'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'
import { tx } from '../i18n/rich'

export default function Wishlist() {
  useTitle(t('Wishlist'))
  const { items } = useWishlist()
  const { feature } = useStore()
  const on = feature('wishlist')
  return (
    <>
      <PageHeader title={<>{t('My wishlist')} {items.length > 0 && <span className="text-base font-normal text-muted">{tx('({0} item{1})', { 0: items.length, 1: items.length === 1 ? '' : 's' })}</span>}</>} text={items.length ? t('Saved on this device. Add to bag when you are ready.') : undefined} crumbs={[{ label: t('Home'), to: '/' }, { label: t('Wishlist') }]} />
      <div className="container-x pb-12 pt-4">
        {!on || items.length === 0 ? (
          <EmptyState icon="heart" title={t('Your wishlist is empty')} text={t('Tap the heart on any style to keep it here for later.')}>
            <PillButton to="/shop">{t('Discover styles')}</PillButton>
          </EmptyState>
        ) : (
          <ProductGrid products={items.map((p) => ({ in_stock: true, ...p }))} />
        )}
      </div>
    </>
  )
}
