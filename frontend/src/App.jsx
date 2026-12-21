import { lazy } from 'react'
import { BrowserRouter, Route, Routes } from 'react-router'
import Layout from './components/Layout'
import { ErrorBoundary } from './components/ui'
import { BASE } from './lib/api'
import { retryImport } from './lib/hooks'
import { isStudio } from './lib/storeStyle'
import { Framed } from './builder/PageBlocks'
import { StoreProvider } from './context/StoreContext'
import { ToastProvider } from './context/ToastContext'
import { AuthProvider } from './context/AuthContext'
import { WishlistProvider } from './context/WishlistContext'
import { CartProvider } from './context/CartContext'
import { LanguageProvider } from './i18n/LanguageProvider'

// Route-level code splitting
const Home = lazy(retryImport(() => (isStudio ? import('./studio/StudioHome') : import('./nykaa/NkHome'))))
const Shop = lazy(retryImport(() => import('./pages/Shop')))
const Product = lazy(retryImport(() => import('./pages/Product')))
const Cart = lazy(retryImport(() => import('./pages/Cart')))
const Checkout = lazy(retryImport(() => import('./pages/Checkout')))
const Order = lazy(retryImport(() => import('./pages/Order')))
const Track = lazy(retryImport(() => import('./pages/Track')))
const Account = lazy(retryImport(() => import('./pages/Account')))
const Wishlist = lazy(retryImport(() => import('./pages/Wishlist')))
const About = lazy(retryImport(() => import('./pages/About')))
const Contact = lazy(retryImport(() => import('./pages/Contact')))
const Policy = lazy(retryImport(() => import('./pages/Policy')))
const Blog = lazy(retryImport(() => import('./pages/Blog')))
const BlogPost = lazy(retryImport(() => import('./pages/BlogPost')))
const Faqs = lazy(retryImport(() => import('./pages/Faqs')))
const Reels = lazy(retryImport(() => import('./pages/Reels')))
const SizeGuide = lazy(retryImport(() => import('./pages/SizeGuide')))
const Sitemap = lazy(retryImport(() => import('./pages/Sitemap')))
const NotFound = lazy(retryImport(() => import('./pages/NotFound')))

export default function App() {
  return (
    <BrowserRouter basename={BASE || undefined}>
      <ErrorBoundary>
      <LanguageProvider>
      <ToastProvider>
        <StoreProvider>
          <AuthProvider>
            <WishlistProvider>
              <CartProvider>
                <Routes>
                  <Route element={<Layout />}>
                    <Route index element={<Home />} />
                    <Route path="shop" element={<Shop />} />
                    <Route path="shop/:category" element={<Shop />} />
                    <Route path="product/:slug" element={<Product />} />
                    <Route path="cart" element={<Framed page="cart"><Cart /></Framed>} />
                    <Route path="checkout" element={<Framed page="checkout"><Checkout /></Framed>} />
                    <Route path="order/:orderNo" element={<Framed page="order"><Order /></Framed>} />
                    <Route path="track" element={<Track />} />
                    <Route path="account" element={<Framed page="account"><Account /></Framed>} />
                    <Route path="account/:view" element={<Framed page="account"><Account /></Framed>} />
                    <Route path="wishlist" element={<Framed page="wishlist"><Wishlist /></Framed>} />
                    <Route path="about" element={<About />} />
                    <Route path="contact" element={<Contact />} />
                    <Route path="pages/:slug" element={<Framed page="policy"><Policy /></Framed>} />
                    <Route path="blog" element={<Blog />} />
                    <Route path="blog/:slug" element={<Framed page="post"><BlogPost /></Framed>} />
                    <Route path="faqs" element={<Faqs />} />
                    <Route path="size-guide" element={<SizeGuide />} />
                    <Route path="reels" element={<Framed page="reels"><Reels /></Framed>} />
                    <Route path="sitemap" element={<Framed page="sitemap"><Sitemap /></Framed>} />
                    <Route path="*" element={<Framed page="notfound"><NotFound /></Framed>} />
                  </Route>
                </Routes>
              </CartProvider>
            </WishlistProvider>
          </AuthProvider>
        </StoreProvider>
      </ToastProvider>
      </LanguageProvider>
      </ErrorBoundary>
    </BrowserRouter>
  )
}
