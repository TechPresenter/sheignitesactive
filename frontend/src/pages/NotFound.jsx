import { Link } from 'react-router'
import Logo from '../components/Logo'
import CategoryIcon from '../components/CategoryIcon'
import { PillButton } from '../components/ui'
import { useTitle } from '../lib/hooks'
import { useStore } from '../context/StoreContext'
import { t } from '../i18n'

export default function NotFound() {
  useTitle(t('Page not found'))
  const { categories } = useStore()
  return (
    <div className="container-x py-12 text-center md:py-16">
      <div className="mx-auto max-w-lg animate-fade-up">
        <Logo size="footer" className="mx-auto mb-6 w-fit" />
        <p className="bg-gradient-to-r from-brand to-warm bg-clip-text text-[6.5rem] font-extrabold leading-none tracking-tight text-transparent md:text-[9rem]">404</p>
        <h1 className="mt-2 text-2xl font-bold">{t('This page skipped leg day')}</h1>
        <p className="mx-auto mt-2 max-w-md text-sm text-muted">{t('The page you are looking for has moved or never existed. Let us get you back on track.')}</p>
        <div className="mt-6 flex flex-wrap justify-center gap-3">
          <PillButton to="/">{t('Back to home')}</PillButton>
          <PillButton to="/shop" variant="outline">{t('Shop all products')}</PillButton>
        </div>
      </div>
      {categories.length > 0 && (
        <div className="mx-auto mt-10 max-w-2xl">
          <p className="text-sm font-semibold text-ink">{t('Or jump into a category')}</p>
          <div className="mt-3 flex flex-wrap justify-center gap-2">
            {categories.map((c) => <Link key={c.slug} to={`/shop/${c.slug}`} className="chip"><CategoryIcon category={c} className="h-6 w-6" />{c.name}</Link>)}
          </div>
        </div>
      )}
    </div>
  )
}
