# SHE IGNITES ACTIVE & CO — e-commerce platform

Storefront, admin panel and API for the SHE IGNITES activewear brand (Mahima Dubey, Proprietorship, GSTIN 07BMSPD8073K1ZG).
Built by Appsgain Technologies Private Limited.

| Layer | Technology |
|---|---|
| UI | React 19, React Router 7, Tailwind CSS 4 (`@tailwindcss/vite`), inline SVG icon set |
| Build | Vite 8 (`npm run build` → `dist/`), route-level code splitting |
| API | Core PHP (no framework), PDO prepared statements, JSON `{ ok, data }` / `{ ok:false, error }` |
| Admin | Server-rendered PHP pages in `admin/`, sharing the session and database |
| Database | MySQL 8 / MariaDB, InnoDB, `utf8mb4_unicode_ci`, Asia/Kolkata time |
| Email | Built-in SMTP mailer with queue, retries and delivery log |
| Payments | Cashfree Payment Gateway (default), Razorpay |
| Shipping | Shiprocket (serviceability, order push, AWB, pickup, label, tracking webhook) |
| WhatsApp | Snapkio API (template messages, campaigns, contact sync) |
| AI | OpenAI Chat Completions with function calling (store assistant) |

## Local URLs (XAMPP)

- Storefront: <http://localhost/Sheignites/>
- Admin: <http://localhost/Sheignites/admin/> — copy `config/seed-admin.sample.php` to `config/seed-admin.php` to choose the first sign-in (or let the installer make a random password); change the password from **My profile** straight away.

## Install

```powershell
# 1. Database + seed data (drops existing tables)
C:\xampp\php\php.exe database\install.php

# 2. Optional: demo orders so analytics and reports have data (remove with --purge)
C:\xampp\php\php.exe database\demo_data.php

# 3. Storefront build
cd frontend; npm install; npm run build
```

Copy `config/config.sample.php` to `config/config.php` and set the database, `app.url` and `app.base_path`.
Everything else (payments, SMTP, Shiprocket, Snapkio, OpenAI) can be entered in **Admin → Integrations**; values saved there override `config.php`.

### Background worker (required for email, WhatsApp, automations)

Run every 5 minutes:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\Sheignites\cron\run.php
```

It delivers the email and WhatsApp queues, runs delayed automations, flags abandoned carts, cancels unpaid online orders after 2 hours (stock is released) and syncs Shiprocket tracking.

## Folder map

```
api/            JSON API front controller (index.php) and handlers/
admin/          Admin panel (PHP pages, includes/, assets/)
includes/       Shared PHP: db, Settings, Mailer, Pricing, Orders, Invoice, Automation, ChatBot, Seo, Storefront
  payments/     Cashfree, Razorpay
  integrations/ Http client, Shiprocket, Snapkio
config/         config.php (private), config.sample.php
database/       schema.sql, migrations_*.sql, install.php, seed.php, demo_data.php
cron/           run.php background worker
frontend/       React + Vite source          → builds into dist/
dist/           Built storefront (served through index.php, which injects SEO tags and custom code)
uploads/        Product, banner, category and brand images
tools/          screenshots.mjs (headless full-page captures into screenshots/)
index.php       Storefront entry with server-side SEO
sitemap.php, robots.php, unsubscribe.php
```

## What is included

**Storefront** — home page with admin-ordered sections, shop with filters, product page (gallery, variants, size guide, PIN check, reviews), cart drawer, coupons, guest or account checkout, Cashfree / Razorpay / COD, order tracking, GST invoice, account area, wishlist, search with suggestions, policy pages, newsletter, AI assistant widget, WhatsApp button, maintenance mode.

**Admin** — dashboard, analytics, reports (sales, products, categories, GST by rate / HSN / state / invoice register, payments, customers, coupons, shipping) with CSV export; orders with fulfilment, Shiprocket actions, refunds, invoices and packing slips; abandoned carts; customers; reviews moderation; enquiries; products with variants and images; categories; inventory with stock journal and CSV update; coupons; banners; email campaigns; WhatsApp campaigns; automations; SEO; home page customization; feature switches; pages and policies; AI assistant settings and transcripts; custom code; settings; shipping rules; integrations; email log; team and roles; activity log.

**Automations** — welcome, order confirmation, payment reminder, shipped, delivered, review request, cancellation, abandoned cart (two emails + WhatsApp), win-back. Each is editable and can be switched off.

**SEO** — per-page title, description, canonical, Open Graph, Twitter cards, Product / Organization / Breadcrumb JSON-LD, `sitemap.xml`, `robots.txt`, GA4, GTM, Meta Pixel, site verification.

## Before going live

1. Enter support email, phone and WhatsApp in **Settings**.
2. Add live keys in **Integrations** (Cashfree or Razorpay, SMTP, Shiprocket, Snapkio, OpenAI) and use each Test button.
3. Register the webhooks shown on the Integrations page with Cashfree, Razorpay and Shiprocket.
4. Replace placeholder product images; remove demo reviews (**Reviews → Remove demo reviews**) and demo orders (`php database/demo_data.php --purge`).
5. Have the accountant confirm HSN codes and GST rates; have a lawyer review the policy pages (they are the client's working draft).
6. Set `app.env` to `production`, `app.debug` to `false`, `session.secure` to `true`, and rebuild the storefront with `VITE_BASE=/` if it is served from the domain root.
7. Schedule `cron/run.php` every 5 minutes.
8. Change the admin password.

## Notes

- Prices are GST-inclusive. Delhi deliveries are invoiced with CGST + SGST, other states with IGST.
- This XAMPP's Apache PHP has no curl extension; outbound HTTPS uses PHP streams (`includes/integrations/Http.php`) and uses curl automatically where it exists.
- International shipping is built in as a switch but kept off at launch, as the client's policy document asks.

## Deployment

See [DEPLOY.md](DEPLOY.md) for the go-live checklist. **Admin → System status** shows server checks, the cron URL, the error log and a database backup download.

Images are served through `media.php` as resized, cached WebP/JPEG (`/media/{width}/{path}`); originals stay in `uploads/`.
