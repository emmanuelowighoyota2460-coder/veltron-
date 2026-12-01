# Tudowebs API integration

VELTRON DIGITAL resells digital services executed by Tudowebs. The platform never
works from a hard-coded service list and never invents endpoints: it reads the
provider catalogue and only calls the paths the catalogue returns.

Reference: <https://tudowebs.com/docs>

## Contract at a glance

| Item | Value |
| --- | --- |
| Base URL | `TUDOWEBS_BASE_URL`, default `https://tudowebs.com/api/v1` |
| Auth | `Authorization: Bearer <api key>` — server-side only |
| Read endpoints | `GET /v1/catalog`, `GET /v1/plan` |
| Order endpoint | The `path` supplied by the catalogue action (never guessed) |
| Idempotency | `Idempotency-Key: <order UUID>` on every write |
| Webhooks | `POST /webhooks/tudowebs`, HMAC-SHA256 signed |
| Timeout | `TUDOWEBS_TIMEOUT` (default 30 s) |

## Credentials

The key is resolved in this order:

1. `TUDOWEBS_API_KEY` in the environment (`Env::secret`) — wins when present.
2. The encrypted value stored from **Admin → API management** or **Admin → Secrets &
   credentials**, encrypted with `APP_KEY`.

The browser never sees either. There is no client-side SDK, no key in HTML, and no
proxy endpoint that would expose one.

`canWrite()` is true only for a live key with write scopes. In sandbox mode writes
are refused before any network call.

### Sandbox

```ini
APP_ENV=local
TUDOWEBS_SANDBOX=true
```

Reads are served from `database/fixtures/catalog.json` and `database/fixtures/plan.json`;
writes return a clear "sandbox is read-only" error. Sandbox cannot be enabled in
production — the config requires `APP_ENV=local`.

## Catalogue synchronisation

`php bin/console catalog:sync`, **Admin → API management → Synchronise catalogue**,
or a `pricing.changed` / `catalog.updated` webhook.

What is stored:

- Services: name, provider slug, category, description, availability, plan membership
  (`in_plan`), scope availability (`key_has_scope`), provider cost in minor units
- Actions: the provider `path`, HTTP method, input schema and `required` fields
  per service
- Plan: name, slug, version, entitlements, grace period, expiry, auto-renew, scopes
- Sync history in `api_syncs`, every HTTP call in `api_logs`

Consequences:

- A service is publicly listed only when `is_enabled`, `in_plan`, `available` and
  `key_has_scope` are all true.
- Services outside the plan remain visible in admin with a "not in plan" badge and
  cannot be ordered (`not_in_plan`).
- A failed sync leaves the previous catalogue intact; it never blanks the storefront.

## Plan entitlements

`GET /v1/plan` drives subscriptions and gating. The response records plan name,
version, website allowance, custom-domain capability, grace state and scope list.
Admin shows grace status and expiry; when the plan changes, a sync refreshes limits.
The platform does not fabricate plan features — user-facing plan copy comes from the
provider record, with local presentation labels mapped by feature key.

## Pricing

Customer price for a service is calculated in integer minor units:

```
discounted_cost = round(cost × (1 − discount_pct / 100))
customer_price  = round(discounted_cost × (1 + margin_pct / 100)) + fixed_fee_minor
```

- `cost_usd_minor` — provider cost from the catalogue
- `discount_pct` — negotiated/plan discount recorded per service
- `margin_pct` — platform margin, editable in Admin → Pricing
- `fixed_fee_minor` — optional per-order fee

Services with zero cost are treated as unconfigured and are not sellable. Prices are
authoritative on the server; the browser submits only the service and inputs.

## Order lifecycle

`OrderService::purchase(user, serviceSlug, actionName, input, idempotencyKey)`

1. Validate the service: exists → enabled → in plan → action exists → required
   fields present → email verified → current price available.
2. Create the order (`pending`) with the calculated amount and provider cost.
3. Hold funds: an idempotent wallet debit to `platform:escrow`
   (`order:hold:<uuid>`). Insufficient funds fail the order with
   `insufficient_balance` and create no provider call.
4. Mark `processing` and `POST` to the catalogue action path with
   `Idempotency-Key: <order uuid>`. If the action requires `expected_price_usd`, the
   provider cost is sent so a price change is detected.
5. Interpret the response:
   - Success → store the provider order ID, map provider status (`completed`,
     `processing`, `failed`…) and, on terminal completion, move escrow to revenue.
   - `price_changed` → refund the hold, store the new provider price, charge nothing.
   - Any other provider error → refund the hold, store `error_code` and message,
     mark the order failed.
   - Network failure/timeout → refund the hold and report `provider_error`.
6. Append an order history row for every state transition.

Repeating the same `idempotency_key` returns the existing order instead of charging
again. Repeating a provider call is safe because the provider receives the same key.

### Application error codes

| Code | Meaning | Funds |
| --- | --- | --- |
| `service_not_found` | Unknown slug | None moved |
| `service_disabled` | Switched off in admin | None moved |
| `not_in_plan` | Provider plan excludes it | None moved |
| `service_unavailable` | Provider marks unavailable | None moved |
| `no_action` | No order action in catalogue | None moved |
| `missing_scope` | API key lacks the scope | None moved |
| `email_unverified` | Customer must verify first | None moved |
| `pricing_unavailable` | Cost is zero/unconfigured | None moved |
| `insufficient_balance` | Wallet cannot cover price | None moved |
| `price_changed` | Provider cost moved before submit | Hold returned |
| `provider_failed` | Provider rejected the order | Hold returned |
| `provider_error` | Transport/timeout failure | Hold returned |
| `duplicate_reference` | Duplicate request detected | None moved |

Provider error codes are preserved verbatim in `orders.error_code` and surfaced in
the order detail page and admin order view.

## Webhooks

Endpoint to register with the provider:

```
https://your-domain.com/webhooks/tudowebs
```

### Verification

```
signature = HMAC_SHA256(secret, timestamp + "." + rawBody)
```

| Header | Meaning |
| --- | --- |
| `X-Webhook-Signature` | Hex digest; a `sha256=` prefix is accepted |
| `X-Webhook-Timestamp` | Unix seconds; must be within 300 s of server time |

The signature is checked against the **raw bytes** before JSON parsing, with a
constant-time comparison. Requirements:

- `TUDOWEBS_WEBHOOK_SECRET` must be set, otherwise every call returns `503`
- Missing/invalid signature or stale timestamp → `401`
- Malformed JSON, missing `id` or `event` → `400`
- Duplicate `event.id` → `200` with `"duplicate": true`, no reprocessing
- Handler exception → `500` with the error stored for inspection

### Events handled

| Event | Action |
| --- | --- |
| `wallet.credited` | Noted for operators. This is the **provider's** wallet — customer balances are never touched |
| `pricing.changed`, `catalog.updated` | Trigger a catalogue sync |
| Order events (`sms.*`, `email.*`, `esim.*`, `virtual_card.*`, `marketplace.*`, `buy_account.*`, `account_verification.*`, `proxy.*`, `domain.*`, `photo_editor.*`, `swap_person.*`, `buy_crypto.*`, `mailbox.*`, `website.*`) | Look up the local order by provider order ID and apply the status |
| Order event with no matching local order | Acknowledged as `no_local_order` (provider may deliver before commit) |

Every delivery is stored in `webhook_events` with signature validity, status,
error and timestamps. Admin → Webhooks shows the log and flags a missing secret.

## Logging and observability

`api_logs` records method, endpoint, status code, duration, request ID, error code
and message for every outbound call. Admin → API shows the latest errors and a
24-hour error count; the full log is paginated at `/admin/api/logs`. Secrets,
authorization headers and full payloads are never logged.

## Verifying the integration

```bash
# Credentials and plan (server-side)
php bin/console catalog:sync
php -r 'require "app/bootstrap.php"; $c=(new App\Core\Container)->get(App\Services\TudowebsClient::class); var_dump($c->baseUrl(), $c->configured(), $c->canWrite(), $c->sandbox());'

# Signed webhook (see docs/TESTING.md for the full script)
curl -i -X POST https://your-domain.com/webhooks/tudowebs \
  -H "X-Webhook-Timestamp: $(date +%s)" \
  -H "X-Webhook-Signature: <computed>" --data '<json>'
```

## Rules for extending the integration

1. Do not add endpoints that the provider documentation does not publish, and do not
   call a path the catalogue did not return.
2. Keep all calls server-side; no browser code may hold a key.
3. Never mark an order paid or completed without a provider confirmation or a
   verified webhook.
4. Never treat `wallet.credited` as customer money — it concerns the provider account.
5. Any new monetary movement must post a balanced ledger transaction with an
   idempotency key.
6. Log failures with the provider's code; surface them to operators, not raw
   provider payloads to customers.

## Troubleshooting

| Symptom | Likely cause | Action |
| --- | --- | --- |
| Sync returns 401 | Key missing, revoked or wrong environment | Re-enter the key in Admin → API or fix `.env` |
| Sync returns 403 / plan errors | Plan expired or endpoint not entitled | Check grace state in Admin → API; renew the plan |
| Services missing from the storefront | `in_plan = 0`, `key_has_scope = 0` or locally disabled | Review the service list in Admin → API and Admin → Services |
| Orders fail with `price_changed` | Provider price moved | Sync the catalogue; the customer was not charged |
| Orders fail with `provider_failed` | Provider rejected the input | Read the stored provider message and code |
| Webhooks 503 | No signing secret | Set `TUDOWEBS_WEBHOOK_SECRET` |
| Webhooks 401 | Secret mismatch or clock drift | Re-copy the secret; enable NTP |
| Repeated webhook deliveries | Your endpoint returned non-2xx | Fix the cause; duplicates are safe once processed |
