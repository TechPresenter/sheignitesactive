# SHE IGNITES storefront (React 19 + React Router 7 + Tailwind CSS 4 + Vite 8)

```
npm install
npm run dev      # http://localhost:5173/Sheignites/  (proxies /Sheignites/api and /uploads to Apache on :80)
npm run build    # outputs ../dist, served by Apache at /Sheignites/
npm run lint
```

Deploying on a root domain: `VITE_BASE=/ npm run build` (PowerShell: `$env:VITE_BASE='/'; npm run build`).

- `src/lib/api.js` – fetch wrapper for the PHP JSON API (`{ ok, data }` / `{ ok:false, error, errors }`)
- `src/context/*` – store settings and feature flags, auth, cart (localStorage + server quote), wishlist, toasts
- `src/components/Icon.jsx` – the inline SVG icon set
- `src/pages/*` – one lazy-loaded chunk per route
- `index.html` keeps the `<!--SEO-->`, `<!--HEAD_CODE-->` and `<!--BODY_CODE-->` markers the server fills in per route
