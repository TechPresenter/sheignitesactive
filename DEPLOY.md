# Going live — SHE IGNITES ACTIVE & CO

A step-by-step checklist for putting the store on a **new** live server. To update a store that is already running, use `node tools/release.mjs` as described in [README.md](README.md#release-to-the-live-site). Tick these off in order.
**Admin → System status** shows most of these checks live.

## 1. Server

- PHP 8.1 or newer with `pdo_mysql`, `gd`, `openssl`, `mbstring`, `fileinfo` (`curl` and `exif` are optional).
- MySQL 8 or MariaDB 10.4+.
- Apache with `mod_rewrite`, `mod_headers` and `AllowOverride All` for the site folder.
- An SSL certificate for the domain.

## 2. Files

Upload everything **except** `frontend/node_modules`, `screenshots/`, `tools/` and the reference files in the project root (`*.docx`, the 44 MB reference screenshot, `pic*.jpg`).
The folders `uploads/` and `storage/` must be writable by the web server.

## 3. Configuration

Copy `config/config.sample.php` to `config/config.php` and set:

| Key | Live value |
|---|---|
| `app.env` | `production` |
| `app.debug` | `false` |
| `app.url` | `https://yourdomain.in` (no trailing slash) |
| `app.base_path` | `/` when the store is at the domain root |
| `db.*` | live database name, user and password |
| `session.secure` | `true` |
| `uploads.url` | `/uploads` when the store is at the domain root |

Then build the storefront for the domain root and upload `dist/`:

```powershell
cd frontend; $env:VITE_BASE='/'; npm run build
```

## 4. Database

```powershell
php database/install.php
```

> **Warning:** this deletes and rebuilds every store table. Never run it on a store that already has orders.

This creates the tables and seed catalogue. Do **not** run `database/demo_data.php` on the live server.
If you are moving an existing local database instead, use **Admin → System status → Download database backup** and import that file.

## 5. First sign-in

1. Open `/admin/`, sign in, and change the password in **My profile** straight away.
2. **Settings**: support email, phone, WhatsApp number, support hours.
3. **Integrations**: enter live keys and press each Test button.
   - Cashfree (default) and/or Razorpay. Register the webhook URLs shown on that page.
   - SMTP for order emails. Send a test email.
   - Shiprocket API user. Register the tracking webhook and token.
   - Snapkio API key and phone number ID. Create the WhatsApp templates named in **Automations**.
   - OpenAI key for the assistant, then switch it on in **Features**.
4. **Products**: replace the placeholder images, confirm prices, stock, HSN and GST rate with the accountant.
5. **Reviews → Remove demo reviews**, and `php database/demo_data.php --purge` if demo orders were ever added.
6. **Pages & policies**: have the policy drafts reviewed and set the effective dates.
7. **SEO**: Google Analytics / Tag Manager / Meta Pixel IDs, Search Console verification, then submit `/sitemap.xml`.

## 6. HTTPS redirect

In the root `.htaccess`, uncomment the three "Force HTTPS" lines once the certificate works.

## 7. Background worker (required)

Emails, WhatsApp messages, automations, abandoned-cart detection and unpaid-order clean-up run from the worker. Schedule one of:

```
*/5 * * * * php /home/USER/public_html/cron/run.php
```

or, on hosts without CLI cron, a 5-minute GET to the web cron URL shown in **Admin → System status**.

## 8. Before announcing the store

- Place one prepaid test order and one COD order end to end; check the confirmation email, the GST invoice, the Shiprocket push and the tracking page.
- Cancel one order and check stock returns.
- Check the site on a phone.
- Point an uptime monitor at `/api/health`.
- Download a database backup and copy the `uploads/` folder somewhere safe. Repeat on a schedule.

## What protects the store

- Private folders (`config`, `includes`, `database`, `cron`, `storage`, `frontend`) are blocked from the web.
- Uploaded files can never run as scripts; uploads are checked to be real images.
- Admin forms carry anti-forgery tokens; sign-in is throttled per browser and per IP address.
- Storefront sign-in, order, contact, review and chat endpoints are rate-limited per session and per IP.
- Passwords are stored hashed; integration secrets are masked in the admin and never sent to the browser.
- Payment amounts are verified with the gateway on the server before an order is marked paid.
- Errors go to `storage/logs/app.log`, not to the screen, when debug is off.
