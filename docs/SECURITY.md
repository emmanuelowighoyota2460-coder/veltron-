# Security

VELTRON DIGITAL handles money and personal data, so security is part of the design
rather than a later add-on. This document lists what is enforced today, how to
operate it safely, and what is outside the application's control.

## Threat model (summary)

| Threat | Mitigation |
| --- | --- |
| Credential stuffing / brute force | Login throttling per IP and per account, generic error messages, optional 2FA |
| Session theft | HttpOnly + SameSite cookies, `Secure` under HTTPS, regeneration on login, idle timeout, server-side session records, device list with revoke |
| CSRF | Per-session token on every state-changing form, validated by middleware |
| XSS | All output escaped through `e()`; CSP without inline scripts; no user HTML rendered raw |
| SQL injection | Prepared statements exclusively; no string interpolation into SQL |
| Provider key leakage | Keys read server-side only, encrypted at rest, masked in UI, never in client bundles or logs |
| Webhook forgery / replay | HMAC-SHA256 over `timestamp.rawBody`, constant-time compare, 5-minute window, event-ID dedupe |
| Double spending / race conditions | Atomic `UPDATE … WHERE available_minor >= :amount` guard, idempotency keys, double-entry ledger |
| Privilege escalation | Role/permission checks on every admin route, per-route middleware, audit logging |
| Data tampering | Append-only ledger, reconciliation command, audit trail |

## Authentication

- Passwords hashed with `password_hash()` (`PASSWORD_DEFAULT`), verified with
  `password_verify()`; never logged or stored in plain text.
- Registration, verification emails and password resets use single-use, expiring
  tokens.
- Login attempts are rate limited (`RATE_LIMIT_LOGIN`, `RATE_LIMIT_WINDOW`). The
  contact form is also limited.
- Sessions are regenerated at login; session fixation is not possible.
- Sessions carry an idle timeout (`SESSION_IDLE_TIMEOUT`) and an absolute lifetime.
- Every session is recorded with device/IP metadata so a customer can revoke others.

### Two-factor authentication

- TOTP (RFC 6238) compatible with Google Authenticator, Authy, 1Password and similar.
- Setup displays the secret and an `otpauth://` URI with copy buttons. There is no
  QR image generator bundled — the secret/URI is the interoperable path.
- Backup codes are generated once, hashed at rest, and consumed individually.
- Optional Telegram verification uses a bot token from the environment.

## Authorisation

- Middleware chain: guest → auth → verified (where required) → admin → permission.
- Permission slugs are seeded and editable per role in **Admin → Roles**.
- Administrators always hold full access; support and finance roles are restricted.
- The bootstrap administrator should be renamed or replaced by named accounts, each
  with 2FA.

## CSRF

- Tokens are stored per session and compared on every `POST`, `PUT`, `PATCH` and
  `DELETE`.
- Forms embed `csrf_field()`; the middleware rejects missing or mismatched tokens
  with 419.
- Webhooks are exempt (they are authenticated by HMAC instead) and are the only
  state-changing endpoints reachable without a session.

## HTTP security headers

`App::boot()` and `public/.htaccess` set:

- `Content-Security-Policy`: `default-src 'self'`, `script-src 'self'` plus
  `cdn.jsdelivr.net`, `style-src 'self' 'unsafe-inline'` (the design system uses
  inline `style` attributes), `img-src 'self' data: https:`, `frame-ancestors 'self'`.
  No inline `<script>` is permitted; all behaviour is in `public/assets/js/app.js`.
  Bootstrap, Bootstrap Icons and Chart.js are served locally from
  `public/assets/vendor/`, so the CDN entry is not normally exercised.
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: geolocation=(), microphone=(), camera=()`
- HSTS at the proxy layer (see [DEPLOYMENT.md](DEPLOYMENT.md)).

Because inline scripts are blocked, all behaviour lives in `public/assets/js/app.js`
and is driven by data attributes.

## Secrets

| Secret | Where it lives |
| --- | --- |
| `APP_KEY` | `.env` only; encrypts stored provider keys |
| `TUDOWEBS_API_KEY` | `.env`, or **Admin → Secrets & credentials** (env wins) |
| `TUDOWEBS_WEBHOOK_SECRET` | `.env`, or **Admin → Secrets & credentials** (env wins) |
| `MARKET_DATA_API_KEY`, `TELEGRAM_BOT_TOKEN` | `.env`, or **Admin → Secrets & credentials** (env wins) |
| Paystack / Flutterwave keys and webhook secrets | `.env`, or **Admin → Secrets & credentials** (env wins) |
| SMTP password (`MAIL_PASSWORD`) | `.env`, or **Admin → Secrets & credentials** (env wins) |
| Customer passwords | Hashed in the database |
| 2FA secrets | Encrypted; backup codes hashed |

Rules:

1. Never commit `.env`. It is git-ignored; keep a copy in a password manager.
2. Never paste keys into chat, tickets or screenshots.
3. Rotate any key that has been exposed. After rotating `APP_KEY`, re-save keys
   stored in the database — previously encrypted values become unreadable.
4. The admin panel never renders a stored secret in full; it shows configuration
   state only.
5. A secret entered on **Admin → Secrets & credentials** is encrypted with
   `APP_KEY` and stored in `system_settings` (`is_secret = 1`). The matching
   environment variable always takes precedence; while it is set the field is
   locked in the admin panel. Saving and removing a secret is audit logged by
   name only — values never appear in logs, responses or HTML.

## Financial integrity

- All amounts are integers in minor units; floating point is never used for money.
- Every movement posts a balanced debit/credit pair; unbalanced transactions throw.
- Wallet balances are a cache derived from the ledger and reconciled by
  `php bin/console ledger:verify`.
- Debits use a conditional update so concurrent requests cannot overdraw.
- Idempotency keys make credits, debits and provider order submission replay-safe.
- Provider order submission re-checks price before charging; a changed price aborts
  the order and returns funds instead of silently overcharging.
- Deposits and withdrawals are disabled unless gateways are configured and enabled
  in settings. There is no simulated success path.

## Webhooks

- Endpoint: `POST /webhooks/tudowebs`
- Signature: `HMAC_SHA256(secret, timestamp + "." + rawBody)`, header
  `X-Webhook-Signature` (optional `sha256=` prefix)
- Timestamp: `X-Webhook-Timestamp`, must be within 300 seconds
- Duplicate `event.id` values are acknowledged but not reprocessed
- Failures are stored with the error and can be inspected in **Admin → Webhooks**
- If no secret is configured, every webhook is refused with `503`

## Audit logging

Privileged and security-relevant actions are written to `audit_logs` with actor,
IP address, entity and metadata: logins, status changes, KYC decisions, wallet
adjustments, deposit/withdrawal decisions, settings changes, role changes and API
key changes. **Admin → Logs** exposes the trail; it is append-only from the UI.

## Data protection

- Collect only what the product needs (name, email, optional phone/country).
- Customers can update profile data, export transactions and close their account
  from settings.
- Delete inactive personal data according to your retention policy; keep financial
  records for the period your regulator requires.
- Backups are encrypted at rest and restored only to trusted environments.

## What is outside the application

- TLS termination, WAF, DDoS protection and OS patching
- Gateway-side fraud rules and chargeback handling
- Email deliverability (SPF/DKIM/DMARC)
- Regulatory licensing for the jurisdictions you serve

## Operator checklist

- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] HTTPS enforced, `SESSION_SECURE=true`
- [ ] All admin accounts have 2FA and unique passwords
- [ ] `.env` permissions `600`, not web-readable
- [ ] Provider and gateway secrets rotated since installation
- [ ] Webhook secret set; test event verified
- [ ] `ledger:verify` scheduled and alerting
- [ ] Backups encrypted, off-site, restore tested
- [ ] Logs reviewed weekly for failed logins, webhook failures and API errors

## Reporting a vulnerability

Email the operator address published on your installation (Admin → Settings →
Support email) with steps to reproduce. Do not open a public issue. Expect an
acknowledgement within 72 hours. Please do not test against live customer accounts
or run destructive tests.
