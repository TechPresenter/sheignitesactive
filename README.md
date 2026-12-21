# SHE IGNITES ACTIVE & CO: online store

The online store of SHE IGNITES ACTIVE & CO, an activewear brand from New Delhi: a React storefront, a PHP JSON API and a full admin panel. It runs on ordinary shared hosting with Apache, PHP and MySQL.

**Live store:** <https://sheignitesactive.com>
**Built by:** Appsgain Technologies Private Limited

![Storefront home page](docs/images/store-home.jpg)

## Contents

- [What it does](#what-it-does)
- [Technology](#technology)
- [Run it on your computer](#run-it-on-your-computer)
- [Configuration](#configuration)
- [Project structure](#project-structure)
- [How the parts work together](#how-the-parts-work-together)
- [Visual Designer](#visual-designer)
- [Orders, returns, refunds and GST](#orders-returns-refunds-and-gst)
- [Website traffic and privacy](#website-traffic-and-privacy)
- [Integrations](#integrations)
- [Security](#security)
- [Database and upgrades](#database-and-upgrades)
- [Development and checks](#development-and-checks)
- [Release to the live site](#release-to-the-live-site)
- [Before taking real orders](#before-taking-real-orders)
- [Troubleshooting](#troubleshooting)

## What it does

### Storefront

- **Shopping:** home page built from sections, shop with filters, search with suggestions and voice input, product pages with gallery, colours, sizes and size guide, wishlist, shoppable reels.
- **Checkout:** guest or account checkout, coupons, PIN code check, Cashfree, Razorpay or cash on delivery, optional express delivery.
- **After the order:** tracking, GST invoice as PDF, cancellation, and return or exchange requests with photos.
- **Account:** sign-in with password or a code by email, orders, addresses, preferences, profile photo.
- **Languages and look:** English and Hindi, light and dark mode, laid out for phone, tablet and computer.
- **Content:** blog, FAQs, policies, size guide, sitemap, AI assistant, WhatsApp button.

### Admin panel

| Group | Pages |
|---|---|
| Overview | Dashboard, Analytics, Website traffic, Reports (sales, GST, payments, customers and more, with CSV export) |
| Sales | Orders, Abandoned carts, Returns, Refunds, Customers, Reviews, Enquiries |
| Catalogue | Products, Categories, Inventory with stock journal and CSV update |
| Marketing | Coupons, Banners, Reels, Email campaigns, WhatsApp, Automations, SEO |
| Storefront | Designer, Customize, Product design, Features, Pages & policies, Blog, FAQs, AI assistant, Custom code |
| Configuration | Settings, Shipping, Integrations, Email log, System status, Security, Team, Activity log |

Three roles: **owner** (everything), **manager** (daily business) and **staff** (orders, returns, refunds, customers, reviews, enquiries and stock).

| Phone, in Hindi | Website traffic (sample data) |
|---|---|
| <img src="docs/images/store-phone.jpg" alt="Storefront on a phone in Hindi" width="240"> | <img src="docs/images/admin-traffic.jpg" alt="Website traffic report filled with sample data" width="560"> |

## Technology

| Layer | Technology |
|---|---|
| Storefront and Designer | React 19, React Router 7, Tailwind CSS 4, own SVG icon set |
| Build | Vite 8, two entry pages (`index.html` for the store, `designer.html` for the Designer) |
| API | PHP without a framework, PDO prepared statements, JSON replies |
| Admin | PHP pages rendered on the server, sharing the database and settings with the API |
| Database | MySQL 8 or MariaDB 10.4+, InnoDB, `utf8mb4` |
| Email | Own SMTP mailer with queue, retries and log |
| PDF and QR codes | Own PHP classes, no packages to install |

The PHP side has no Composer dependencies. Node.js is needed only to build the storefront, never on the server.

## Run it on your computer

### You need

- Apache with `mod_rewrite` and `mod_headers` (XAMPP is fine)
- PHP 8.1 or newer with `pdo_mysql`, `gd`, `openssl`, `mbstring` and `fileinfo`
- MySQL 8 or MariaDB 10.4+
- Node.js 20.19+ or 22.12+ with npm

### Steps

The commands are for Windows PowerShell with XAMPP. Start Apache and MySQL first.

1. Get the code into the web folder:

   ```powershell
   git clone https://github.com/TechPresenter/sheignitesactive.git C:\xampp\htdocs\Sheignites
   ```

   ```powershell
   cd C:\xampp\htdocs\Sheignites
   ```

2. Make your own configuration files, then edit both. In `config.php` set the database; in `seed-admin.php` set the email for the first admin.

   ```powershell
   Copy-Item config\config.sample.php config\config.php
   ```

   ```powershell
   Copy-Item config\seed-admin.sample.php config\seed-admin.php
   ```

3. Create the database and the starting catalogue:

   ```powershell
   C:\xampp\php\php.exe database\install.php
   ```

   > **Warning:** this deletes and rebuilds every store table in the configured database. Use it only for a new install.

   If you left the admin password empty, a random one is shown once in this step.

4. Build the storefront:

   ```powershell
   npm install --prefix frontend
   ```

   ```powershell
   npm run build --prefix frontend
   ```

5. Open the store at <http://localhost/Sheignites/> and the admin at <http://localhost/Sheignites/admin/>. Change the admin password in **My profile**.

Optional sample orders, so reports have something to show:

```powershell
C:\xampp\php\php.exe database\demo_data.php
```

Remove them with the same command and `--purge`. Never run it on the live server.

## Configuration

Settings live in two places:

1. **`config/config.php`** holds what the server needs to start: address, database, sessions and upload folder. It is never committed.
2. **The admin panel** holds everything else, including payment, SMTP, Shiprocket, Snapkio and OpenAI keys. Values saved there win over `config.php`.

| Key in `config.php` | On your computer | On the live server |
|---|---|---|
| `app.env` | `local` | `production` |
| `app.debug` | `true` | `false` |
| `app.url` | `http://localhost/Sheignites` | `https://sheignitesactive.com` |
| `app.base_path` | `/Sheignites/` | `/` |
| `session.secure` | `false` | `true` |
| `uploads.url` | `/Sheignites/uploads` | `/uploads` |

The storefront build must match `app.base_path`. The default build is for `/Sheignites/`. For a site at the domain root, set `VITE_BASE` to `/` before building; the release tool does this for you.

### Background worker

Emails, WhatsApp messages, automations, abandoned carts, unpaid orders and delivery tracking need a worker every 5 minutes:

```
*/5 * * * * php /path/to/site/cron/run.php
```

On hosts without cron, use the web address shown in **Admin → System status**. To run it once by hand:

```powershell
C:\xampp\php\php.exe cron\run.php
```

## Project structure

```
index.php            Storefront entry: adds SEO tags and custom code to the built page
media.php            Resized, cached images (/media/{width}/{path})
sitemap.php, robots.php, unsubscribe.php
.htaccess            Routes, blocked folders, security headers

api/                 JSON API: index.php holds the route table, handlers/ the code
admin/               Admin pages; includes/ for layout and sign-in, assets/ for CSS and JS
includes/            Shared PHP classes
  Pricing.php          Prices, coupons, delivery and tax
  Orders.php           Order life cycle and stock
  Returns.php          Returns and exchanges
  Refunds.php          Refund queue and gateway refunds
  CreditNote.php       GST credit notes
  Invoice.php, Pdf.php Invoices and PDF output
  Builder.php          Storage behind the visual Designer
  Traffic.php          Website visit counting
  Upgrade.php          Brings a live database up to date
  Security.php         Limits, lockouts and upload checks
  payments/            Cashfree, Razorpay
  integrations/        Shiprocket, Snapkio, HTTP client
cron/run.php         Background worker
config/              Sample configuration; the real files stay private
database/            Schema, migrations, installer, starting content
frontend/            React source
  src/pages/           One file per storefront page
  src/studio/          Home page sections in use
  src/builder/         Shows designed sections on the storefront
  src/designer/        The Designer itself
  src/context/         Store settings, sign-in, cart, wishlist
  src/i18n/            Hindi and English texts
tools/               Release, screenshot and test tools
uploads/             Pictures and videos
storage/             Private: sessions, logs, encryption key, return photos
dist/                Built storefront (not in git)
```

## How the parts work together

```
Browser ── page ──────► index.php ──► dist/index.html + SEO tags
        ── /api/* ────► api/index.php ──► handlers/ ──► includes/ ──► database
        ── /admin/* ──► admin/*.php ────► includes/ ──► database
                                              │
Worker  ── every 5 minutes ► cron/run.php ────┴──► SMTP, WhatsApp, Shiprocket
```

Every API reply has the same shape:

```json
{ "ok": true, "data": {} }
```

```json
{ "ok": false, "error": "Please check your delivery details.", "errors": { "phone": "Phone is required." } }
```

Main API groups, all listed in [`api/index.php`](api/index.php):

| Group | Examples |
|---|---|
| Catalogue | `GET /api/products`, `GET /api/products/{slug}`, `GET /api/search/suggest` |
| Layout and content | `GET /api/home`, `GET /api/layout`, `GET /api/pages/{slug}`, `GET /api/blog` |
| Cart and checkout | `POST /api/cart/quote`, `GET /api/pincode/{pin}`, `POST /api/orders` |
| Orders | `GET /api/orders/{no}`, `POST /api/orders/{no}/cancel`, `POST /api/orders/{no}/returns` |
| Account | `POST /api/auth/login`, `POST /api/auth/otp/request`, `GET /api/account/orders` |
| Payments | `POST /api/payments/{gateway}/verify`, `POST /api/payments/{gateway}/webhook` |
| Health | `GET /api/health` for uptime monitors |

The server always works out prices again. Amounts sent by the browser are never trusted.

## Visual Designer

**Admin → Designer** edits the store on a live preview.

![Visual Designer](docs/images/admin-designer.jpg)

- **What it covers:** pages, header, footer, menus, product cards, popups, offers and emails.
- **What can change:** colours, fonts, texts, pictures, spacing, order and visibility, with separate choices for phones and for Hindi.
- **Sections:** the store's own sections plus text, banner, products, cards, gallery, video, questions, countdown, newsletter and more.
- **Save and Publish are separate:** visitors see a change only after **Publish**. The history brings back older versions.
- **Two people editing:** the second save is stopped with a message instead of overwriting the first.

Section types are described once in [`includes/builder_types.php`](includes/builder_types.php). The Designer builds its forms from that list, so a new section needs an entry there and a component in `frontend/src/builder/`.

## Orders, returns, refunds and GST

```
Order ──► delivered ──► return or exchange request ──► approved ──► picked up
      ──► received ──► checked ──► refund + credit note, or replacement sent
```

- **Prices include GST.** Delhi deliveries are invoiced with CGST and SGST, other states with IGST.
- **Returns:** customers ask from the order page within the allowed days and can add photos. The photos stay in private storage.
- **Refunds:** a cancelled paid order opens a pending refund. Nothing is paid until someone in the admin sends it through the gateway or records a UPI or bank transfer.
- **Credit notes:** issued once for each refund against an invoice, in their own number series. The figures are stored, so later changes never alter an old note.
- **Policies:** each saved version of a policy page is kept with its effective date.
- **International delivery** exists as a switch and is off.

> HSN codes and GST rates in the starting data must be confirmed by an accountant before use.

## Website traffic and privacy

**Admin → Website traffic** is the store's own visit counter: live visitors, sources, campaigns, pages, products, devices and where people leave, with comparison and CSV export.

- No network addresses, names, emails or phone numbers are stored in it.
- The key used to recognise a visitor changes every day and the old one is deleted.
- Only a visitor who chooses **Accept all** can be recognised on another day or have an order linked to a visit.
- Old data is removed after the period chosen in its settings.

Google Tag Manager, Google Analytics 4, Microsoft Clarity and Meta Pixel can be added separately under **SEO**.

## Integrations

| Service | Used for |
|---|---|
| Cashfree, Razorpay | Online payments and refunds |
| Shiprocket | Delivery check, shipments, labels, tracking, return pickups |
| Snapkio | WhatsApp messages and campaigns |
| SMTP | All emails |
| OpenAI | Store assistant |

Enter keys in **Admin → Integrations** and press each **Test** button. Then register the webhook addresses shown on that page with Cashfree, Razorpay and Shiprocket. Keys are masked in the admin and never sent to the browser.

## Security

- Passwords are hashed. Admins can use two-step sign-in with an authenticator app, and the owner can make it compulsory.
- Repeated wrong sign-ins lock the login for a while. Idle sessions end by themselves.
- Admin forms carry anti-forgery tokens. API requests are limited per visitor.
- Uploads are checked to be real pictures or videos and can never run as code.
- `config`, `includes`, `database`, `storage` and other private folders are blocked from the web.
- A payment is marked paid only after the server has confirmed it with the gateway.

**Never commit:** `config/config.php`, `config/seed-admin.php`, anything in `storage/`, database exports or customer uploads. `.gitignore` covers them.
`storage/app.key` encrypts the two-step sign-in secrets. Keep it when moving servers, or those admins are locked out.

To report a security problem, contact the store owner privately instead of opening a public issue.

## Database and upgrades

- `database/schema.sql` and `database/migrations_NNN.sql` describe the tables. The installer runs them in order.
- On a live site, [`includes/Upgrade.php`](includes/Upgrade.php) updates the database the first time an admin opens a page after new files arrive. It can safely run again.
- Until then the storefront keeps working without the new features.
- A policy page is replaced by a newer supplied text only if nobody has edited it. The older text stays in its history.

## Development and checks

Start Vite with live reload. It passes API calls to Apache, so keep that running:

```powershell
npm run dev --prefix frontend
```

Then open <http://localhost:5173/Sheignites/>.

| Command | What it does |
|---|---|
| `npm run lint --prefix frontend` | Checks the JavaScript |
| `npm run build --prefix frontend` | Builds into `dist/` |
| `php tools/integration-test.php` | Tests payments, WhatsApp and email against stand-in servers. Runs only on a local install and restores the data afterwards |
| `node tools/screenshots.mjs store` | Takes pictures of the storefront with Edge or Chrome |
| `node tools/screenshots.mjs admin` | Takes pictures of the admin |
| `node tools/release.mjs` | Builds the update package for the live site |

Texts: write the English text in the component and add its Hindi translation to `frontend/src/i18n/hi.js`.

## Release to the live site

A first install on a new server is described in [DEPLOY.md](DEPLOY.md). To update the running store:

1. Back up the database.
2. Build the package. It is written to `deploy/site-update.zip`:

   ```powershell
   node tools/release.mjs
   ```

3. Upload the zip to the site's folder and extract it over the existing files.
4. Remove the zip from the public folder straight away.
5. Sign in to the admin once. This updates the database.
6. Check the home page, a product, the checkout total and **Admin → System status**.

The package never contains `config/config.php`, the root `.htaccess`, `storage/` or `uploads/`, so the live settings and pictures stay as they are.

## Before taking real orders

- [ ] Accountant has confirmed GSTIN, HSN codes and GST rates
- [ ] Lawyer has read the policy pages
- [ ] Live payment keys are entered and one real payment and refund are tested
- [ ] SMTP, Shiprocket and WhatsApp tests pass
- [ ] Support phone, email, return address and social links are filled in
- [ ] Placeholder product pictures and demo reviews are replaced or removed
- [ ] Admin password is changed and two-step sign-in is on
- [ ] The background worker runs every 5 minutes
- [ ] Database and `uploads/` are backed up on a schedule

## Troubleshooting

| Problem | What to check |
|---|---|
| Blank page or missing styles | The build and `app.base_path` do not match. Build again with the right `VITE_BASE` |
| Every page except the home page gives 404 | `mod_rewrite` is off, or Apache's `AllowOverride` is not `All` |
| "Something went wrong" | `storage/logs/app.log`, or the error log in **System status** |
| No emails arrive | **Email log**, the SMTP test in **Integrations**, and whether the worker runs |
| Pictures cannot be uploaded | `uploads/` and `storage/` must be writable; compare the size limit in **Security** with PHP's |
| New admin pages are empty after an update | Open any admin page while signed in, so the database upgrade runs |

## Ownership

Private project of SHE IGNITES ACTIVE & CO. No open-source licence is granted. The brand name, logo, pictures and texts may not be reused.
