# Changelog

All notable changes to HostFlow are documented here. Format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.5.0] — 2026-12-01

### Added
- **Multi-page marketing website** — the public site is now a CMS (`site_pages`, `site_blocks`, `site_menus`, `site_inquiries`) editable from Admin → Website. Seeded pages: Home, Web hosting, Node.js, VPS, Domains, About, Contact.
- **Three-host routing** — `globalspaceweb.co.zw` (website), `admin.globalspaceweb.co.zw` (staff, login first), `clientzone.globalspaceweb.co.zw` (clients, login first). Local `127.0.0.1` stays unified so all three can be previewed on one port.
- **Admin Website editor** — create/edit pages and every section (hero, rich text, features, live hosting plans, steps, FAQ, CTA, contact form), menus, tagline/footer, and contact enquiries.
- **Harmonized plans** — landing-page plan blocks read `hosting_plans` (the same rows billing uses). WHM is only used to provision accounts.

### Changed
- Guest storefront `/` no longer redirects signed-in users away from the marketing site.
- After guest checkout, customers are sent to the client zone host when hostnames are split (shared session cookie on `.globalspaceweb.co.zw`).

## [1.4.0] — 2026-11-30

### Added
- **WhatsApp admin mode (PIN-protected)** — staff can run the operation from WhatsApp: send `admin`, enter the PIN (Settings → Notifications, stored as a password hash, 5-attempt lockout), and get a menu with dashboard stats, customer search (invoices/services), unpaid invoices, recent services with suspend/unsuspend (via ProvisioningService), open support tickets with reply (notifies the customer), and recent payments. `exit`/`lock`/`client` leaves admin mode.
- **Staff WhatsApp numbers** — `users.phone` column (migration `2026_11_30_000012`); staff accounts have a WhatsApp number field in Staff → Administrators. Unrecognized staff numbers get an "Admin login" button.
- **Client bot additions** — "My tickets" (track open requests) and "Reset password" (emails a portal reset link) in the client menu.

## [1.3.0] — 2026-11-28

### Added
- **WhatsApp chatbot** — clients can manage their account by chatting with your business number on WhatsApp (Meta Cloud API): view services/domains/invoices, renew services & domains (generates the renewal invoice + payment link), register a domain end-to-end (availability check → years → confirm → order → invoice → payment link), open support tickets, request a human, and register a new account from an unknown number.
- **Webhook** — `GET/POST /webhooks/whatsapp` with verify-token handshake and optional `X-Hub-Signature-256` verification (app secret).
- **Staff WhatsApp inbox** — Manage → WhatsApp lists all conversations with the full message log and lets staff reply directly (logged as "Staff"; the bot keeps handling new messages).
- **Settings → Notifications** — chatbot on/off toggle, webhook verify token and app secret fields.
- Migration `2026_11_28_000011` — `whatsapp_sessions` (conversation state) and `whatsapp_messages` (full log).
- `docs/WHATSAPP_BOT.md` — Meta app setup, webhook configuration and operations guide.

## [1.2.2] — 2026-11-28

### Added
- **Nivacity registrar API (pre-wired)** — domain selling is now API-ready. New registrar abstraction (`DomainRegistrarInterface`, `RegistrarRegistry`) with a `ManualRegistrar` fallback (current workflow unchanged) and a `NivacityRegistrar` client whose endpoints/auth/response parsing are isolated in one file pending Nivacity's API docs (`docs/NIVACITY.md` has the go-live checklist).
- **Settings → Domain registrar (Nivacity)** — mode selector (manual/API), API base URL, encrypted API key/secret, and registrant contact fields.
- **API mode flow** — availability check blocks taken domains at order time (live check on the client order form); paid registrations and renewals run through new `domain.register` / `domain.renew` job-queue handlers with retries and staff alerts on final failure; admin domain page gains **Register via API** and **Sync from registrar** buttons.
- Migration `2026_11_28_000010` — `domains.registration_years` so the registrar API knows how many years to register.

## [1.2.1] — 2026-11-28

### Added
- **Server capability scan** — Integrations → Capabilities probes the WHM server for PHP versions (MultiPHP), Python/Node.js/Ruby selectors, Composer and nginx via WHM API 1 (`php_get_installed_versions`, `servicestatus`) + cPanel UAPI (version 3), and maps the results to which products (web, Node.js, Laravel, Python apps, VPS, email) the server can actually deliver. EasyApache package names (`ea-php81`) are shown as dotted versions. UAPI probes run as a real cPanel user when the WHM login is `root`.

## [1.2.0] — 2026-11-28

### Added
- **Node.js hosting** — new plan/service type provisioned through cPanel (Node.js Selector), with storefront, client portal and admin sections.
- **VPS hosting** — new plan/service type with manual provisioning: admin enters IP/credentials (encrypted at rest), client sees SSH connection details; suspend/terminate alert staff to act at the provider.
- **Micro Hosting lineup** — seeded packages: Micro Static ($1.50), Micro Node ($2.50), Micro PHP ($2.00), plus Starter/Business/Pro web plans and VPS Nano→Pro.
- **VibeCoder (AI assistant)** — client chat with free Groq open models (rate-limited per day) and BYOK for OpenAI, DeepSeek, Kimi, OpenRouter and Anthropic Claude; usage metering and admin AI usage dashboard.
- **Migrate-out guide** — client portal page with step-by-step instructions for moving to Vercel/Netlify/Supabase.

### Changed
- Plan form supports Node.js and VPS types plus marketing taglines ("Micro", "Popular", "Developer").
- Storefront and client order form show all four product types.

## [1.1.0] — 2026-11-28

### Added
- **Background worker** — `bin/worker.php` job queue + scheduler (Fly.io, VPS, Docker, or cron `--once`). Dockerfile + `fly.toml` included; see `docs/WORKER.md`.
- **Managed backups** — database dumps and per-service data exports recorded in the `backups` table, with retention, S3-compatible remote copy, admin manager (`/backups`) and client portal page (`/client/backups`).
- **Job queue admin** — `/queue` shows queued/processing/failed jobs with retry; automation can be triggered on demand.
- **WhatsApp notifications** — Meta WhatsApp Cloud API channel wired into the notification queue (Settings → Notifications).
- **CI/CD deploy hook** — `POST /deploy/hook` runs migrations automatically after GitHub Actions deploys (token-protected, throttled).
- **Security hardening** — IP rate limiting on registration, guest checkout, password reset and deploy hook; generic client-facing error messages; stored-XSS fix on domain registrar; PII stripped from order logs.
- **UI refresh** — Digital Auto Shop design language: Inter/Sora fonts, blue palette, dark/light theme toggle, refined cards, tables and forms.

### Changed
- Automation can now run via the worker instead of cPanel cron (cron remains as fallback).
- Notification queue supports multiple channels (email + WhatsApp).

### Security
- Rate limiting on unauthenticated endpoints.
- Deploy hook requires `DEPLOY_HOOK_TOKEN` (min 24 chars) in `.env`.
