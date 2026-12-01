# Testing

## Automated suite

```bash
php tests/run.php
```

The suite boots the real application kernel, creates a temporary SQLite database,
runs every migration and the seeder, and deletes the database afterwards. It never
touches your development data and never calls the Tudowebs API.

Expected output ends with:

```
----------------------------------------------------
17 passed, 0 failed
```

Exit code `0` means success; `1` means at least one assertion failed (the failing
messages are printed and repeated on stderr).

### What is covered

| Group | Assertions |
| --- | --- |
| Schema | Every migration applies to an empty database; expected tables exist; the seeder installs plans, permissions and the ledger chart of accounts |
| Ledger | A credit posts a balanced transaction and updates the cached balance; the ledger reconciles; each transaction has exactly two entries |
| Idempotency | Replaying the same idempotency key reports `duplicate` and does not change the balance or create a second transaction |
| Debits | A debit reduces the balance; overdrafting throws `InsufficientFundsException` and leaves the balance untouched; unbalanced ledger input is rejected |
| Pricing | `cost − discount + margin + fixed fee`; unpriced services are not sellable; slugs are URL safe |
| Orders | Purchasing an unknown service fails with `service_not_found`, creates no order and moves no money (no provider call) |
| Webhooks | Valid signature accepted; `wallet.credited` is noted but never applied to customer wallets; replays deduplicated; forged signature 401; stale timestamp 401; missing secret 503; unknown provider order acknowledged as `no_local_order` |

### What is not covered (and must be checked manually)

- Live Tudowebs calls (`/v1/catalog`, `/v1/plan`, order submission) — require a real
  key and would spend money
- Payment gateway redirects and callbacks
- SMTP delivery
- Browser behaviour: theme toggle, charts, sidebar, copy buttons, modals
- Email verification and password-reset links end to end
- TOTP enrolment with a real authenticator app
- CSV/PDF export contents
- Concurrency beyond the single-process SQLite test

Treat the suite as a regression net for money and signature logic, not as proof the
whole product works.

## Manual QA matrix

Run against a staging install with `APP_ENV=local` or `staging`.

### Public

- [ ] `/` loads with branding, hero, services preview and testimonials
- [ ] `/services` lists live catalogue services; opening one shows pricing and actions
- [ ] `/pricing` and `/plans` show provider plan and subscription tiers
- [ ] `/faq`, `/help`, `/about`, `/contact`, `/terms`, `/privacy` render
- [ ] Contact form validates and stores a message (Admin → Support shows it)
- [ ] `/sitemap.xml` and `/robots.txt` return valid content
- [ ] `/healthz` returns `{"status":"ok"}`
- [ ] Unknown URL returns the branded 404 page
- [ ] Theme toggle persists across pages and respects the OS preference
- [ ] Layouts hold at 360 px, 768 px and 1440 px

### Authentication

- [ ] Register → verification email (or `storage/logs/mail.log`) → verify → sign in
- [ ] Duplicate email rejected with a clear message
- [ ] Weak password rejected; password confirmation mismatch rejected
- [ ] Forgot password → reset link → new password works; old one stops working
- [ ] Expired/used reset token rejected
- [ ] Login throttling triggers after the configured number of attempts
- [ ] 2FA: enrol with an authenticator, sign out, sign in with a code
- [ ] 2FA: backup code works once and is then rejected
- [ ] Sessions page lists the current device; revoking another session signs it out
- [ ] Signed-out access to `/dashboard` and `/admin` redirects to `/login`

### Customer dashboard

- [ ] Overview cards match the wallet and order data
- [ ] Wallet shows balance, available and pending; transactions paginate
- [ ] Add funds explains the gateway state honestly (no fake success)
- [ ] Withdrawal form validates amount and destination; disabled state is clear
- [ ] Marketplace filters and search; service page renders actions and fields
- [ ] Order flow with insufficient balance returns a clear error, no order
- [ ] Portfolio create/edit/delete; savings goal create, contribute, close
- [ ] Market page shows data with attribution and a stale-cache notice if offline
- [ ] Analytics renders charts; CSV downloads open correctly; PDF renders
- [ ] Subscriptions show current plan and features; upgrade path is explicit
- [ ] Referral link copies and records a signup
- [ ] Notifications mark as read, individually and all at once
- [ ] Support: open a ticket, reply, close; the admin sees the same thread
- [ ] Settings: profile and password updates; security page reflects 2FA state

### Administration

- [ ] Overview totals reconcile with the database
- [ ] Users: search, filter, open profile, change status, review KYC
- [ ] Wallets: manual adjustment requires a reason and is audit logged
- [ ] Deposits: confirm credits the wallet exactly once; reject leaves it unchanged
- [ ] Withdrawals: approve debits once; reject returns funds
- [ ] Services: toggle availability; pricing change persists and is reflected publicly
- [ ] Orders: list, filter, open detail; provider error shown
- [ ] Plans, referrals, portfolio, savings pages load with real rows
- [ ] Analytics date range changes the series and totals
- [ ] Broadcast sends to the selected audience only
- [ ] Support inbox opens tickets and replies
- [ ] Logs show audit entries for the actions above
- [ ] Webhooks lists events with signature status
- [ ] Settings save and persist; toggling payments off blocks deposit UI
- [ ] Roles: unchecking a permission removes access on the next request
- [ ] Health: all checks pass; environment panel shows version and driver
- [ ] API: test connection, sync catalogue, error log

### Financial correctness

- [ ] `php bin/console ledger:verify` reports balanced after every scenario
- [ ] A repeated deposit confirmation does not double credit
- [ ] A repeated order submission with the same key creates one order
- [ ] A failed provider order returns held funds to available balance
- [ ] Prices shown publicly equal `cost − discount + margin + fee`

## Webhook testing

Generate a valid signature locally:

```bash
SECRET='your-webhook-secret'
TS=$(date +%s)
BODY='{"id":"evt_manual_1","event":"wallet.credited","data":{"amount_usd":"10.00","currency":"USD","reference":"PRV-TEST"}}'
SIG=$(printf '%s' "$TS.$BODY" | openssl dgst -sha256 -hmac "$SECRET" -r | cut -d' ' -f1)

curl -i -X POST https://your-domain.com/webhooks/tudowebs \
  -H "Content-Type: application/json" \
  -H "X-Webhook-Signature: $SIG" \
  -H "X-Webhook-Timestamp: $TS" \
  --data "$BODY"
```

Expected: `200` with `{"received":true,"outcome":"noted"}`. Repeat the same command:
`200` with `"duplicate":true` and no second row in **Admin → Webhooks**. Change one
character of the body: `401 invalid_signature`.

## Regression routine

Before each release:

```bash
php tests/run.php
for f in $(find app templates -name '*.php'); do php -l "$f" >/dev/null || echo "SYNTAX: $f"; done
php bin/console ledger:verify
```

Then walk the manual matrix on staging, with particular attention to money flows and
anything you changed.
