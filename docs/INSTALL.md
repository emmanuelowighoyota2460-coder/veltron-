# Installation

This guide takes a fresh server or shared-hosting account to a working VELTRON
DIGITAL installation. Allow about 15 minutes.

## 1. Requirements

| Component | Minimum | Notes |
| --- | --- | --- |
| PHP | 8.1 | 8.2/8.3 recommended |
| Extensions | `pdo_sqlite` or `pdo_mysql`, `curl`, `openssl`, `mbstring`, `json` | `curl` is used for provider and market calls |
| Database | SQLite 3, MySQL 5.7+ or MariaDB 10.3+ | SQLite is fine for development and small installs |
| Web server | Apache with `mod_rewrite`, `mod_headers` | nginx instructions in [DEPLOYMENT.md](DEPLOYMENT.md) |
| TLS | Required for production | Secure cookies, 2FA and payment callbacks |

Verify quickly:

```bash
php -v
php -m | grep -E 'pdo_sqlite|pdo_mysql|curl|openssl|mbstring'
```

No Composer, Node or asset build step is needed.

## 2. Upload the files

Place the project outside the web root if possible, with only `public/` exposed:

```
/var/www/veltron/            <- project root (not served)
    app/ config/ database/ routes/ storage/ templates/ tests/ bin/ docs/
/var/www/veltron/public/     <- document root
    index.php .htaccess assets/
```

If your host cannot move the document root, upload the whole folder under the web
root — the included root `.htaccess` blocks `app/`, `config/`, `database/`,
`routes/`, `storage/`, `templates/`, `tests/`, `bin/` and `docs/`, then rewrites
requests into `public/`. Test this: `https://your-domain.com/app/Core/App.php`
must return 403, never source code.

## 3. Permissions

```bash
chmod -R 775 storage
# If PHP-FPM runs as www-data and you upload as another user:
chown -R www-data:www-data storage
```

`storage/` must be writable for logs, cache, uploads and (with SQLite) the database
file. Everything else can stay read-only.

## 4. Configure the environment

```bash
cp .env.example .env
php bin/console key:generate
```

`key:generate` writes a random `APP_KEY`. Without it, encrypted secrets (stored
provider keys) cannot be decrypted.

Edit `.env`:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com
APP_TIMEZONE=Africa/Lagos
APP_CURRENCY=USD

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=veltron
DB_USER=veltron
DB_PASS=...

SESSION_SECURE=true

MAIL_DRIVER=smtp
MAIL_HOST=smtp.your-provider.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=no-reply@your-domain.com

TUDOWEBS_BASE_URL=https://tudowebs.com/api/v1
TUDOWEBS_API_KEY=gg_live_...
TUDOWEBS_WEBHOOK_SECRET=...

PAYMENTS_ENABLED=false
```

Leave `PAYMENTS_ENABLED=false` until a gateway is fully configured and tested. The
wallet, catalogue and dashboard work without it; deposits and withdrawals show as
awaiting configuration rather than pretending to succeed.

For SQLite instead of MySQL:

```ini
DB_CONNECTION=sqlite
DB_DATABASE=storage/database.sqlite
```

## 5. Create the schema

```bash
php bin/console install
```

This runs every migration and seeds plans, permissions, service categories,
default settings and the ledger chart of accounts. It is idempotent — running it
again applies only what is missing. Output looks like:

```
Applied: 2026_01_01_000001_core_schema.php
...
Seeded plans, permissions, categories, settings and ledger accounts.
```

## 6. Create the administrator

```bash
php bin/console admin:create --email=you@example.com --password='use-a-long-unique-password' --name="Your Name"
```

The account is created active with the `admin` role and full permissions. Sign in
at `/login`; you are redirected to `/admin`.

Prefer to create it through the UI? Temporarily set `REGISTRATION_ENABLED=true`,
register normally, then promote the account by SQL:

```sql
UPDATE users SET role = 'admin', status = 'active', email_verified_at = NOW() WHERE email = 'you@example.com';
```

## 7. Import the catalogue

```bash
php bin/console catalog:sync
```

With a live `TUDOWEBS_API_KEY`, this reads `GET /v1/catalog` and `GET /v1/plan` and
stores services, actions, provider costs and plan entitlements. Without a key it
fails loudly — it never invents services. Check **Admin → API management** for the
result and the number of services in your plan.

## 8. Register the webhook endpoint

In the provider dashboard, add:

```
https://your-domain.com/webhooks/tudowebs
```

Use the same secret you set as `TUDOWEBS_WEBHOOK_SECRET`. Until then, incoming
webhooks return 503 and **Admin → Webhooks** shows a warning.

## 9. Smoke test

- `/` renders with your branding
- `/login`, `/register`, `/forgot-password` work
- Registering sends (or logs) a verification email
- `/dashboard` loads after login; `/admin` loads for the administrator
- `/healthz` returns JSON with `"status":"ok"`
- **Admin → System health** shows all checks passing
- **Admin → API management → Test connection** succeeds

## Local development

```bash
php -S 0.0.0.0:3000 -t public public/router.php
```

Use `.env` overrides for local work:

```ini
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:3000
SESSION_SECURE=false
MAIL_DRIVER=log
TUDOWEBS_SANDBOX=true
```

Sandbox mode serves `database/fixtures/catalog.json` and `plan.json` for reads and
blocks every write, so you can build and browse without a live key. Emails are
written to `storage/logs/mail.log`.

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| Blank page or 500 | `APP_DEBUG=false` hides details | Check `storage/logs/app-*.log` and `storage/logs/php-error.log` |
| “APP_KEY is not set” | Key not generated | `php bin/console key:generate` |
| 500 on every page after upload | `storage/` not writable | `chmod -R 775 storage`, correct owner |
| 404 on every route except `/` | Rewrite rules missing | Enable `mod_rewrite`, confirm `AllowOverride All`, or point the docroot at `public/` |
| CSS/JS 404 | Assets not uploaded or wrong docroot | Confirm `public/assets/` exists and is served |
| “no such table” during use | Migrations not applied | `php bin/console migrate` |
| Catalogue sync fails | Missing/invalid API key or plan | **Admin → API management** shows the provider error code; verify the key and plan |
| Login loops back | `SESSION_SECURE=true` over plain HTTP | Set `SESSION_SECURE=false` locally, or serve HTTPS |
| Emails never arrive | `MAIL_DRIVER=log` | Switch to `smtp` and re-test; check `storage/logs/mail.log` |
| Webhooks all 503 | No signing secret | Set `TUDOWEBS_WEBHOOK_SECRET` |
| Webhooks all 401 | Wrong secret or clock drift | Copy the exact secret; sync server time (NTP) |

Still stuck? Collect `APP_ENV`, PHP version, the relevant log lines (never keys or
passwords) and the failing URL.
