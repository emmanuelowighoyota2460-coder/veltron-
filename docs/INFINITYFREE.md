# Deploying to InfinityFree

InfinityFree is free shared Apache hosting with PHP and MySQL. It has **no SSH
and no Composer**, so the release is built locally (or in GitHub Actions) and
uploaded over FTP.

## What the build produces

`php bin/build-release` creates:

```
build/infinityfree/
  htdocs/            <- web root: index.php, router.php, .htaccess, assets, setup.php
  app/ config/ database/ routes/ templates/ bin/
  storage/           <- logs, cache, uploads (writable)
  .env.example
  RELEASE.txt
build/veltron-infinityfree.zip
```

The front controller in `htdocs/index.php` expects `app/`, `config/`, `storage/`
and `.env` one level **above** the web root, which is the account root on
InfinityFree. Application code, the database and `.env` are therefore not
reachable from the browser.

## 1. Create the hosting account

1. Register at InfinityFree and add your domain (or use the free subdomain).
2. In the control panel, set the PHP version to **8.2 or 8.3**.
3. Create a MySQL database. Note the host (`sqlXXX.infinityfree.com`), database
   name (`if0_XXXXXXX_veltron`) and username (`if0_XXXXXXX`).

The free plan does not allow SSH, cron jobs or outbound SMTP. SQLite works but
MySQL is recommended because the account filesystem is not a good place for a
live database.

## 2. Upload

Either run the build locally and upload it with an FTP client, or let GitHub
Actions do it (step 4). Upload the **contents** of `build/infinityfree/` to the
account's FTP root, so the layout above is reproduced exactly. Do not upload the
`build/` directory itself.

Set permissions `755` on directories and `644` on files; `storage/` must be
writable by PHP (InfinityFree usually handles this automatically).

## 3. Configure and install

Create `.env` **at the account root** (next to `app/`, never inside `htdocs/`)
by copying `.env.example`, then set at least:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com
SESSION_SECURE=true
APP_KEY=<paste 32+ random characters>

DB_CONNECTION=mysql
DB_HOST=sqlXXX.infinityfree.com
DB_PORT=3306
DB_NAME=if0_XXXXXXX_veltron
DB_USER=if0_XXXXXXX
DB_PASS=<database password>

MAIL_DRIVER=log                 # free hosting blocks outbound SMTP
INSTALL_TOKEN=<long random value>
```

Generate `APP_KEY` on your own computer, not on the server:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Then open `https://your-domain.com/setup.php`, paste `INSTALL_TOKEN`, and create
the administrator account. The installer applies migrations, seeds baseline data
and writes `storage/installed.lock`.

**After a successful install, delete `htdocs/setup.php` and remove
`INSTALL_TOKEN` from `.env`.** The script refuses to run once the lock exists,
but it should not be left on the server.

Finish by signing in at `/login` and configuring **Admin → Secrets &
credentials**, website settings and the Tudowebs webhook URL.

## 4. Automatic deploys from GitHub

`.github/workflows/infinityfree.yml` runs on every push and pull request:

1. `php tests/run.php`
2. `php bin/build-release`
3. uploads `build/veltron-infinityfree.zip` as an artifact

On a push to `main` it also deploys over FTP. Add three repository secrets
(Settings → Secrets and variables → Actions):

| Secret | Value |
| --- | --- |
| `FTP_SERVER` | FTP host from the InfinityFree panel, e.g. `ftpupload.net` |
| `FTP_USERNAME` | FTP username, e.g. `if0_12345678` |
| `FTP_PASSWORD` | FTP password |

The workflow uses `dangerous-clean-slate: false` and excludes `.env` and
`storage/` data, so a deploy never erases the live configuration or database.
The first deploy still needs the manual steps above (`.env`, `setup.php`, then
delete `setup.php`).

## Free-plan limitations

- **No SSH**: use `htdocs/setup.php` for the first install; console commands such
  as `catalog:sync`, `savings:run` and `key:generate` cannot run on the server.
  Run catalogue sync from **Admin → API management** instead. Savings schedules
  need a manual trigger or the paid plan's cron feature.
- **No outbound SMTP**: keep `MAIL_DRIVER=log`, or use the paid plan. Email
  verification links are written to `storage/logs/mail.log` until a working
  transport exists.
- **EPHP request limits**: InfinityFree may show an "Ephemeral PHP" interstitial
  for slow first requests; it is normal on the free tier.
- **File limits**: keep uploads small; the release is a few hundred small files.
- Re-deploying never overwrites `.env`; rotate secrets from **Admin → Secrets &
  credentials** where possible.

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| 500 on every page | `.env` missing or `APP_KEY` shorter than 32 characters | Create `.env` above `htdocs`, set `APP_KEY` |
| "Not found" on `setup.php` | `INSTALL_TOKEN` not set | Add it to `.env` |
| Setup refuses to run | `storage/installed.lock` exists | Delete the lock only if you intend to reinstall |
| Database connection error | Wrong MySQL host/name/user | Re-copy the values from the InfinityFree panel |
| CSS/JS missing | Assets uploaded outside `htdocs` | `htdocs/assets/` must exist |
| Login redirects to HTTP | `SESSION_SECURE=true` without HTTPS | Enable the free SSL certificate, or use HTTPS |
