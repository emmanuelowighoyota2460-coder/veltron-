# VELTRON DIGITAL

**Your Digital World. One Powerful Platform.**

A production-oriented PHP 8 marketplace and financial platform: a digital-services
storefront powered by the Tudowebs API, an internal customer wallet with a
double-entry ledger, subscriptions, savings goals, referrals, analytics and a full
administrative back office.

No framework, no Composer, no build step. Upload, run two commands, done.

---

## Contents

- [What is included](#what-is-included)
- [What is native vs provider-supplied](#what-is-native-vs-provider-supplied)
- [Requirements](#requirements)
- [Quick start](#quick-start)
- [Project layout](#project-layout)
- [Configuration](#configuration)
- [Console commands](#console-commands)
- [Scheduled tasks](#scheduled-tasks)
- [Testing](#testing)
- [Documentation](#documentation)
- [Security posture](#security-posture)

---

## What is included

| Area | Detail |
| --- | --- |
| Public site | Home, About, Services, Pricing, Subscription plans, FAQ, Help centre, Contact, Terms, Privacy, sitemap.xml, robots.txt |
| Authentication | Registration, email verification, login, password recovery, optional TOTP 2FA with backup codes, Telegram verification, session/device management |
| Customer dashboard | Overview, wallet, add funds, withdrawals, transactions, marketplace, service pages, orders, portfolio, savings goals, market information, analytics, subscriptions, referrals, notifications, support tickets, settings, security |
| Administration | Overview, users, KYC review, wallets, deposits, withdrawals, transactions, services and pricing, orders, subscription plans, referrals, portfolio and savings oversight, analytics, broadcasts, support inbox, audit/API logs, webhooks, settings, roles and permissions, system health, API management |
| Money | Integer minor units throughout, double-entry ledger, idempotent credits/debits, atomic balance guards, reconciliation command, CSV and PDF exports |
| Integrations | Tudowebs API (catalogue, plan, order submission), HMAC-SHA256 webhooks, CoinGecko market data, Paystack / Flutterwave / manual bank adapters, SMTP or log mail |
| UI | Server-rendered templates, Bootstrap 5 + Bootstrap Icons via CDN, Chart.js, custom design system, light and dark themes, responsive |

## What is native vs provider-supplied

The platform is deliberately explicit about the origin of every number:

- **Native** — accounts, wallet, ledger, orders record, subscriptions, savings,
  referrals, notifications, support, analytics, exports, audit logs.
- **Tudowebs** — service catalogue, plan entitlements, provider pricing and the
  execution of each digital order. These are read live (`GET /v1/catalog`,
  `GET /v1/plan`) and cached locally; nothing is hard-coded.
- **Third party** — market prices (CoinGecko), payment gateways, mail transport.
- **Awaiting configuration** — deposits, withdrawals and any outbound order are
  disabled until the relevant credentials are present. The UI says so plainly and
  never simulates a successful payment or purchase.

## Requirements

- PHP **8.1+** with `pdo_sqlite` or `pdo_mysql`, `curl`, `openssl`, `mbstring`, `json`
- MySQL 5.7+/MariaDB 10.3+ for production (SQLite works for development and small deployments)
- Apache with `mod_rewrite` and `mod_headers` (an nginx snippet is in the deployment guide)
- HTTPS in production — required for secure cookies, 2FA and payment callbacks

No Composer, Node or build tooling is needed. The application ships its own PSR-4
autoloader and a dependency-injection container.

## Quick start

```bash
# 1. Configure
cp .env.example .env
php bin/console key:generate          # writes APP_KEY

# 2. Create the database, schema and baseline data
php bin/console install               # migrate + seed (idempotent)

# 3. Create your administrator
php bin/console admin:create --email=you@example.com --password='a-strong-password' --name="Your Name"

# 4. Pull the live catalogue (requires TUDOWEBS_API_KEY)
php bin/console catalog:sync

# 5. Run it
php -S 0.0.0.0:3000 -t public public/router.php
```

Open `http://localhost:3000`. Sign in at `/login`; the administrator lands on `/admin`.

The built-in server needs `public/router.php` so clean URLs and `/sitemap.xml`
resolve. On Apache, `public/.htaccess` handles this and `router.php` is unused.

## Project layout

```
app/
  Core/          App kernel, router, request/response, DB, view, auth, CSRF, crypto, sessions
  Controllers/   Public, auth, dashboard, wallet, marketplace, admin, API, webhooks
  Services/      Ledger, wallet, orders, catalogue, payments, subscriptions, savings, referrals, analytics…
  Middleware/    Guest, auth, admin, permission, CSRF, maintenance
  Helpers/       View helpers (escaping, money formatting, badges, asset URLs)
config/          app, database, mail, services, security
database/        migrations, seeder, sandbox fixtures
routes/web.php   All HTTP routes
templates/       layouts, partials, pages (public, auth, dashboard, admin, errors)
public/          Document root: index.php, .htaccess, assets (css, js, img)
storage/         logs, cache, uploads, SQLite database
tests/run.php    Automated test suite
docs/            Installation, deployment, security, testing, API
```

## Configuration

Secrets are read server-side only. They can live in `.env` or be entered in
**Admin → Secrets & credentials**, where they are encrypted with `APP_KEY`; the
environment always takes precedence. The full annotated list
is in [`.env.example`](.env.example); the essentials:

| Key | Purpose |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | `production`/`local`; debug must be `false` in production |
| `APP_URL` | Public origin, used for links, emails and callbacks |
| `APP_KEY` | 32+ random characters; encrypts stored provider keys |
| `DB_CONNECTION`, `DB_DATABASE` | `sqlite` (path) or `mysql` (host/name/user/pass) |
| `SESSION_SECURE` | `true` behind HTTPS |
| `TUDOWEBS_API_KEY`, `TUDOWEBS_WEBHOOK_SECRET` | Provider credentials — never exposed to the browser |
| `PAYMENTS_ENABLED`, gateway keys | Deposits/withdrawals stay off until these are set |
| `MAIL_DRIVER` | `log` for development, `smtp` for production |

Operational values that change at runtime (announcement, support address, limits,
payment toggles, referral percentages, margins) live in **Admin → Website settings**
and are audit logged. API keys, webhook secrets, gateway credentials and the SMTP
password have their own page, **Admin → Secrets & credentials**; `APP_KEY` itself
stays in `.env` because it is what encrypts the rest.

## Console commands

```bash
php bin/console install                      # migrate + seed
php bin/console migrate                      # apply pending migrations
php bin/console migrate:fresh --force        # drop and rebuild (destructive)
php bin/console db:seed                      # plans, permissions, categories, settings, ledger accounts
php bin/console admin:create --email= --password= --name=
php bin/console catalog:sync                 # refresh services and plan from the provider
php bin/console savings:run                  # post interest and maturity for savings goals
php bin/console ledger:verify                # reconcile wallets against the ledger
php bin/console key:generate                 # rotate APP_KEY (re-encrypt secrets afterwards)
php bin/console                              # list everything

php bin/build-release                        # shared-hosting package + zip for FTP deploys
```

## Scheduled tasks

| Frequency | Command | Why |
| --- | --- | --- |
| Daily | `php bin/console savings:run` | Interest accrual and matured goals |
| Daily | `php bin/console ledger:verify` | Detect any drift between wallets and the ledger |
| Hourly (optional) | `php bin/console catalog:sync` | Fallback if the `pricing.changed` webhook is missed |
| Nightly | Back up `storage/` and the database | Recovery |

Log retention, cron examples and monitoring are covered in
[`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md).

## Testing

```bash
php tests/run.php
```

Runs the suite on a throw-away SQLite database: migrations and seeding, ledger
balancing, idempotent credits, overdraft rejection, pricing math, order failure
paths, the full webhook signature lifecycle, and secret storage (encryption at
rest, database-to-config fallback, environment precedence, clearing). See
[`docs/TESTING.md`](docs/TESTING.md) for what is and is not covered.

## Documentation

- [`docs/INSTALL.md`](docs/INSTALL.md) — requirements, first install, troubleshooting
- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — Apache/nginx, HTTPS, cron, backups, go-live checklist
- [`docs/SECURITY.md`](docs/SECURITY.md) — controls, threat model, hardening, disclosure
- [`docs/TESTING.md`](docs/TESTING.md) — automated tests and manual QA matrix
- [`docs/API.md`](docs/API.md) — Tudowebs integration contract, pricing, webhooks
- [`docs/INFINITYFREE.md`](docs/INFINITYFREE.md) — free shared-hosting build, FTP deploy workflow, no-SSH setup

## Security posture

- Server-side API keys, encrypted at rest with `APP_KEY`; request logs never store secrets
- CSRF tokens on every state-changing form, prepared statements everywhere, output escaped by `e()`
- Content-Security-Policy with no inline scripts; same-origin assets plus one CDN
- Password hashing with `PASSWORD_DEFAULT`, login throttling, session regeneration, device list
- Optional TOTP 2FA with single-use backup codes
- HMAC-SHA256 webhook verification over the raw body plus a 5-minute timestamp window
- Append-only double-entry ledger; wallet balances cannot go negative under concurrency
- Audit trail for privileged actions

Report vulnerabilities privately rather than opening a public issue. Details in
[`docs/SECURITY.md`](docs/SECURITY.md).
