# Deployment

Targets: a VPS with Apache or nginx, a cPanel/shared-hosting account, or any PHP
8.1+ host where you can set environment variables and run a cron job. No Node,
Composer or container runtime is required.

## Before you begin

- Domain with HTTPS (Let's Encrypt is fine)
- MySQL database and user (or SQLite for a small install)
- Tudowebs API key and webhook secret
- SMTP credentials
- A backup destination outside the web root

Follow [INSTALL.md](INSTALL.md) first; this guide covers running it safely.
Shared hosting without SSH or cron (InfinityFree) has a dedicated build and FTP
workflow: see [INFINITYFREE.md](INFINITYFREE.md).

## Apache

### Option A — document root at `public/` (recommended)

```apache
<VirtualHost *:443>
    ServerName your-domain.com
    DocumentRoot /var/www/veltron/public

    <Directory /var/www/veltron/public>
        AllowOverride All
        Require all granted
        Options -Indexes
    </Directory>

    ErrorLog  /var/log/apache2/veltron-error.log
    CustomLog /var/log/apache2/veltron-access.log combined

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/your-domain.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/your-domain.com/privkey.pem
</VirtualHost>
```

`public/.htaccess` routes clean URLs, sets security headers and denies dotfiles.

### Option B — project folder under the web root

The bundled root `.htaccess` blocks `app/`, `config/`, `database/`, `routes/`,
`storage/`, `templates/`, `tests/`, `bin/`, `docs/`, then rewrites into `public/`.
Verify with:

```bash
curl -I https://your-domain.com/.env              # 403
curl -I https://your-domain.com/app/Core/App.php  # 403
curl -I https://your-domain.com/storage/logs/     # 403
```

Any `200` on those means the rules are not active — fix `AllowOverride` before
going live.

## nginx + PHP-FPM

```nginx
server {
    listen 443 ssl http2;
    server_name your-domain.com;
    root /var/www/veltron/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/your-domain.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/your-domain.com/privkey.pem;

    add_header X-Content-Type-Options nosniff always;
    add_header X-Frame-Options SAMEORIGIN always;
    add_header Referrer-Policy strict-origin-when-cross-origin always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known) { deny all; }
    location ~* \.(css|js|svg|png|jpg|jpeg|webp|woff2?)$ {
        expires 30d;
        access_log off;
    }
}
```

## Database

### MySQL / MariaDB

```sql
CREATE DATABASE veltron CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'veltron'@'localhost' IDENTIFIED BY 'a-strong-password';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP
  ON veltron.* TO 'veltron'@'localhost';
FLUSH PRIVILEGES;
```

Then set `DB_CONNECTION=mysql` and the `DB_*` values, and run
`php bin/console install`.

### SQLite

```ini
DB_CONNECTION=sqlite
DB_DATABASE=storage/database.sqlite
```

Run `php bin/console install` once. Ensure the web-server user owns the file and
`storage/` (WAL mode writes `-wal`/`-shm` files next to it). SQLite is fine for
low traffic; use MySQL when you expect concurrent writes at scale.

## Scheduled tasks

```cron
# Savings interest and maturity — daily 01:00
0 1 * * * cd /var/www/veltron && /usr/bin/php bin/console savings:run >> storage/logs/cron.log 2>&1

# Ledger reconciliation — daily 02:00
0 2 * * * cd /var/www/veltron && /usr/bin/php bin/console ledger:verify >> storage/logs/cron.log 2>&1

# Catalogue fallback sync — hourly if webhooks are unreliable
30 * * * * cd /var/www/veltron && /usr/bin/php bin/console catalog:sync >> storage/logs/cron.log 2>&1

# Nightly backup — 03:00 (adjust credentials and destination)
0 3 * * * mysqldump --single-transaction --routines veltron | gzip > /backups/veltron-$(date +\%F).sql.gz
```

On shared hosting without SSH, use the panel's cron UI with the same commands.

### Backups

Database and files both matter:

```bash
mysqldump --single-transaction --routines veltron | gzip > /backups/veltron-$(date +%F).sql.gz
tar -czf /backups/veltron-storage-$(date +%F).tar.gz -C /var/www/veltron storage
```

Keep at least 14 daily and 4 weekly copies off-site. Encrypt at rest. Test a restore
quarterly: restore to a staging database, run `php bin/console ledger:verify`, and
sign in.

## Post-deployment hardening

1. `APP_ENV=production`, `APP_DEBUG=false` — never ship debug output to customers.
2. `SESSION_SECURE=true` and HTTPS enforced (`Strict-Transport-Security` at the proxy).
3. PHP hardening in `php.ini`:
   ```ini
   expose_php = Off
   display_errors = Off
   log_errors = On
   session.cookie_httponly = 1
   session.use_strict_mode = 1
   ```
4. Disable directory listing and restrict `storage/` at the server level even
   though `.htaccess` already blocks it.
5. Protect `bin/` and `tests/` from HTTP entirely (they are CLI-only, but defence
   in depth).
6. Rotate `TUDOWEBS_API_KEY`, gateway keys and `APP_KEY` on any suspicion of
   exposure. After rotating `APP_KEY`, re-save any provider key stored in the
   database (Admin → API management); environment keys are unaffected.
7. Watch `storage/logs/app-*.log` and **Admin → System health**; alert on failed
   webhooks, API error rate and ledger discrepancies.

## Go-live checklist

- [ ] HTTPS active, HTTP redirects to HTTPS
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` correct
- [ ] `APP_KEY` generated and backed up securely
- [ ] Database migrated; `php bin/console ledger:verify` reports balanced
- [ ] Admin account created with a unique strong password and 2FA enabled
- [ ] Test customer can register, verify email, sign in and reach the dashboard
- [ ] Password reset email received (SMTP verified, not `log`)
- [ ] Catalogue synced; prices reviewed in Admin → Pricing
- [ ] Webhook registered, secret set, test event received and verified
- [ ] Payments **disabled** until gateways and compliance are confirmed
- [ ] Cron jobs scheduled and observed running
- [ ] Backups taken and a restore rehearsed
- [ ] `.env`, `storage/` and `bin/` unreachable over HTTP
- [ ] Log retention and monitoring in place

## Scaling notes

The application is stateless apart from the database and `storage/`, so you can run
several PHP-FPM workers or app servers behind a load balancer. Requirements:

- Share one MySQL primary across nodes; keep sessions in the database (default).
- Share `storage/` (NFS or object storage) for uploads and logs, or centralise logs.
- Run cron on exactly one node.
- Put a CDN in front of `public/assets/`.
- Watch the `api_logs` table and prune it periodically:
  ```sql
  DELETE FROM api_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
  ```

## Rollback

1. Restore the previous release directory.
2. Restore the matching database snapshot (migrations are forward-only; restoring
   code without its schema can break).
3. Clear `storage/cache/*`.
4. Run `php bin/console ledger:verify` and check **Admin → System health**.
