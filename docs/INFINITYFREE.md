# Deploying to InfinityFree

InfinityFree is free shared Apache hosting with PHP and MySQL. It has **no SSH,
no Composer and no cron**, and — importantly for this project — **it deletes
anything uploaded outside `htdocs`** and confines PHP file writes to it. The
release is therefore a single flat web root, built locally (or in GitHub
Actions) and uploaded over FTP.

## What the build produces

`php bin/build-release` creates:

```
build/infinityfree/
  RELEASE.txt                     <- read this, it is not uploaded
  htdocs/                         <- upload the CONTENTS of this folder
    index.php  router.php  .htaccess  setup.php
    assets/
    app/ config/ database/ routes/ templates/ bin/
    storage/  (logs, cache, uploads — writable)
    .env.example
build/veltron-infinityfree.zip
```

Everything lives **inside** `htdocs` because InfinityFree removes files anywhere
else on the account. The generated `htdocs/.htaccess` is what keeps
`app/`, `config/`, `database/`, `routes/`, `storage/`, `templates/`, `bin/` and
dotfiles (`.env`) unreachable from the browser:

```
https://your-domain/.env                 -> 403
https://your-domain/app/Core/App.php     -> 403
https://your-domain/storage/logs/        -> 403
https://your-domain/assets/css/app.css   -> 200
```

If any of the first three answers `200`, stop and fix `mod_rewrite` /
`AllowOverride` before going live.

## 1. Create the hosting account

1. Register at InfinityFree and add your domain (or use the free subdomain).
2. Open the control panel once — FTP access stays disabled until the account has
   been opened in the panel at least once.
3. Set the PHP version to **8.2 or 8.3**.
4. Create a MySQL database. Note the host (`sqlXXX.infinityfree.com`), database
   name (`if0_XXXXXXX_veltron`) and username (`if0_XXXXXXX`).

Free-plan limits that matter here: PHP/HTML/JS files **1 MB**, `.htaccess`
**10 kB**, everything else **10 MB** (larger files are silently deleted),
no SSH, no cron and no outbound SMTP. `bin/build-release` fails the build if any
file exceeds those limits.

## 2. Repository secrets and variables for the workflow

The workflow needs exactly **three** repository secrets — Settings → Secrets and
variables → Actions → *New repository secret* (or set the same names as
environment secrets on an `infinityfree` environment if you want approvals):

| Secret | Example | Where it comes from |
| --- | --- | --- |
| `FTP_SERVER` | `ftpupload.net` | Client area → your account → **FTP Details**. Bare hostname only: no `ftp://`, no trailing slash, no path. `ftp.epizy.com` works as an alternative hostname. |
| `FTP_USERNAME` | `if0_12345678` | Same **FTP Details** table. |
| `FTP_PASSWORD` | *(random)* | Same table. This is the **hosting account password**, not your InfinityFree client-area login. Click *show* to reveal it. |

It also needs **one repository variable** — Settings → Secrets and variables →
Actions → **Variables** tab → *New repository variable* (a variable, not a
secret: the URL is public and appears in the log):

| Variable | Example | Used by |
| --- | --- | --- |
| `SITE_URL` | `https://your-domain.infinityfreeapp.com` | The **Post-deploy smoke check** step, which runs after the upload and fails the job if `/.env`, `/app/`, `/config/`, `/routes/`, `/templates/`, `/bin/` or `/storage/` answer with a `2xx` status. Include the scheme, no trailing slash, no path. |

If `SITE_URL` is missing the deploy job fails with an instruction to add it
rather than skipping the check silently. Use the domain as the host actually
serves it (the free subdomain is fine); a redirect from `http://` to `https://`
is reported as a warning, but point it straight at the final origin.

The workflow connects with **explicit TLS on port 21** (`protocol: ftps`), which
is the only encrypted mode InfinityFree supports.

## 3. First deploy

1. Add the three secrets above.
2. Push to `main`, or run **Actions → InfinityFree release → Run workflow**
   (manual runs deploy too, from `main`).
3. The `deploy` job waits for `test-and-build` (suite + build), then uploads the
   contents of `htdocs/` to `./htdocs/` on the account. It never uses
   `dangerous-clean-slate`, so a re-deploy never deletes `.env`, the database or
   logs — and it excludes them explicitly.
4. It then fetches `SITE_URL/.env`, `/app/`, `/config/`, `/routes/`, `/templates/`,
   `/bin/` and `/storage/` and **fails the run** if any of them returns a `2xx`
   status (or if `/.env` returns a body that contains `APP_KEY`). A site that is
   not up yet is only a warning at the root URL, so the same step works on the
   very first deploy, before `setup.php` has been run. Expect `403` on all seven
   paths.
5. Create `htdocs/.env` **once** (File Manager or an FTP client) by copying
   `.env.example`, then set at least:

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

6. Open `https://your-domain/setup.php`, paste `INSTALL_TOKEN`, and create the
   administrator. It applies migrations, seeds baseline data and writes
   `htdocs/storage/installed.lock`.
7. **Remove `INSTALL_TOKEN` from `.env`** (then `setup.php` answers `404`) and
   delete `setup.php` from `htdocs`.

Later pushes re-upload `setup.php`; it stays inert — `404` without
`INSTALL_TOKEN`, `403` once `storage/installed.lock` exists. Re-delete it, or
leave `INSTALL_TOKEN` unset.

Finish by signing in at `/login` and configuring **Admin → Secrets &
credentials**, website settings and the Tudowebs webhook URL.

## 4. What to verify on the first live deploy

Check these on the real domain, in this order:

| # | URL / action | Expected |
| --- | --- | --- |
| 1 | `https://your-domain/` | `200`, landing page renders with styling and no PHP error text |
| 2 | `/assets/css/app.css` | `200`, content-type `text/css` (asset URLs carry a `?v=` hash) |
| 3 | `/login` | `200`; sign in with the administrator created in step 6 |
| 4 | after sign-in | redirect to `/admin`; dashboard stats render |
| 5 | `/setup.php` | `404` after `INSTALL_TOKEN` is removed (`403` if the lock exists) |
| 6 | `/.env`, `/app/`, `/config/`, `/routes/`, `/templates/`, `/bin/`, `/storage/` (and e.g. `/app/Core/App.php`) | `403` each |
| 7 | `/plans` | `200` with plan cards; prices match Admin → Pricing |
| 8 | Admin → Secrets & credentials | the page lists all 10 secrets; **Save** one test value, confirm the badge turns *Stored*, then **Remove stored value** |
| 9 | Admin → System health | database reports connected; integrations show the keys you set |
| 10 | `htdocs/storage/logs/` | `php-error.log` exists and is empty apart from expected entries |
| 11 | deposits/withdrawals | still disabled until payment gateways are configured |
| 12 | a second push to `main` | deploy job succeeds and the live `.env`/database survive |
| 13 | the deploy log's **Post-deploy smoke check** step | all seven paths logged as `(blocked)`; the job fails by itself if one is reachable |

Also confirm in the panel that the account's PHP version is 8.3 and that the
MySQL database is the one referenced by `.env`.

## 5. Free-plan limitations

- **No SSH**: use `htdocs/setup.php` for the first install; console commands such
  as `catalog:sync`, `savings:run` and `key:generate` cannot run on the server.
  Run catalogue sync from **Admin → API management** instead. Savings schedules
  need a manual trigger or the paid plan's cron feature.
- **No outbound SMTP**: keep `MAIL_DRIVER=log`, or use the paid plan. Email
  verification links are written to `storage/logs/mail.log` until a working
  transport exists.
- **EPHP request limits**: InfinityFree may show an "Ephemeral PHP" interstitial
  for slow first requests; it is normal on the free tier.
- **File limits**: PHP/HTML/JS 1 MB, `.htaccess` 10 kB, other files 10 MB.
- **Nothing above `htdocs`**: unlimited storage, backups and `.env` must live
  inside `htdocs`; the host deletes uploads elsewhere.
- Re-deploying never overwrites `.env`; rotate secrets from **Admin → Secrets &
  credentials** where possible.

## 6. Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| Deploy fails: "Missing repository secrets" | Secrets not added, or added as *variables* | Add `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` as **secrets** |
| Deploy fails: "SITE_URL is not set" | The smoke check has no target to test | Add `SITE_URL` as a repository **variable** under Settings → Secrets and variables → Actions → Variables |
| Deploy fails: "… is reachable (HTTP 200)" on `/app/`, `/config/`, `/routes/`, `/templates/`, `/bin/` or `/storage/` | `.htaccess` did not upload, or `AllowOverride`/`mod_rewrite` is off on the account | Re-run the workflow so `htdocs/.htaccess` is uploaded; if it persists, contact InfinityFree support — the release must not stay live |
| Deploy fails: "/.env answered … but the body still contains APP_KEY" | A rewrite or PHP handler serves `.env` as text | Same fix as above; rotate `APP_KEY` and any gateway keys afterwards, they have been public |
| Smoke check "could not be fetched" | Domain or DNS not live yet, or the free SSL certificate is mid-issue | Open `SITE_URL` in a browser, then re-run the workflow |
| Deploy fails: "FTP_SERVER must be a bare hostname" | Value starts with `ftp://` or contains a path | Use `ftpupload.net` |
| FTP login rejected | Using the client-area password, or the account was never opened in the panel | Use the hosting account password from **FTP Details**; open the control panel once |
| TLS handshake fails | Network or certificate mismatch on the host | Retry; only if the certificate is the problem set `security: loose`. Plain `protocol: ftp` is a last resort — it sends the password unencrypted |
| Files upload then vanish | Uploaded outside `htdocs`, or over a size limit | Upload into `htdocs`; keep PHP/HTML/JS under 1 MB |
| 500 on every page | `.env` missing or `APP_KEY` shorter than 32 characters | Create `htdocs/.env`, set `APP_KEY` |
| "Not found" on `setup.php` | `INSTALL_TOKEN` missing | Add it to `htdocs/.env` |
| Setup refuses to run | `storage/installed.lock` exists | Delete the lock only if you intend to reinstall |
| `/.env` returns 200 | `.htaccess` did not upload or `mod_rewrite` is off | Re-upload `htdocs/.htaccess`; contact support if rewrites are disabled |
| Database connection error | Wrong MySQL host/name/user | Re-copy the values from the InfinityFree panel |
| CSS/JS missing | Assets uploaded outside `htdocs` | `htdocs/assets/` must exist |
| Login redirects to HTTP | `SESSION_SECURE=true` without HTTPS | Enable the free SSL certificate, or use HTTPS |
| Deploy "succeeds" but the site is unchanged | Sync state is stale | Re-run with `log-level: verbose` and check the action log; the state file is `.ftp-deploy-sync-state.json` on the server |
