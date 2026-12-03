# Sandbox API and operations dashboard

The application supports one explicitly configured synthetic merchant per instance. Authentication fails closed without a token of at least 32 characters. Configure `PAYMENTHUB_API_TOKEN` using a random local value (e.g. `openssl rand -hex 32`), and `PAYMENTHUB_MERCHANT=demo`. Never commit the value. Restart containers after environment changes.

The API accepts JSON only, requires a Bearer token and is throttled. Merchant identity comes exclusively from server configuration; never from the request body. The local dashboard uses a CSRF-protected password form, regenerates session IDs, and invalidates sessions on token rotation. It is read-only. These controls are for a loopback sandbox, not public production authentication, user management or multi-tenant authorization.

## Create or replay synthetic payment

```sh
curl -X POST http://127.0.0.1:8000/api/v1/payments \
  -H "Authorization: Bearer $PAYMENTHUB_API_TOKEN" \
  -H 'Idempotency-Key: request-0001' \
  -H 'Content-Type: application/json' \
  -d '{"amount_minor":12500,"currency":"ARS","reference":"order-001","provider":"atlas","scenario":"approved"}'
```

202 returns the payment and its current state, including its UUID. The key is lowercase ASCII (8–128 characters). Amount is a positive integer in minor units. Supported currencies: ARS, USD, EUR; providers: atlas, nova; scenarios: approved, declined, unknown. Identical replays return the existing payment. Different content/provider/scenario for the same key returns 409. Unknown fields are rejected; never provide real payment credentials.

## Process and inspect

```sh
docker compose exec app php artisan paymenthub:process --limit=100
curl -H "Authorization: Bearer $PAYMENTHUB_API_TOKEN" http://127.0.0.1:8000/api/v1/payments/REPLACE_WITH_UUID
```

GET returns 200 with a merchant-scoped representation or 404. Unauthenticated requests return 401, validation failures 422, conflicts 409, oversize bodies 413 and throttling 429. The CLI worker must be invoked explicitly in this phase.

## Dashboard

Open http://127.0.0.1:8000/ and enter the configured local token. View current payment counts, up to 25 recent payments and 10 reconciliation snapshots. No real financial or account data is accepted.

## Webhooks

POST /api/webhooks/{provider}, where provider is atlas or nova. Configure a distinct local secret per provider (32+ characters). Supply Unix seconds in X-PaymentHub-Timestamp and lowercase hex HMAC-SHA256 of timestamp + "." + exact JSON bytes in X-PaymentHub-Signature. Valid JSON has exactly event_id, provider_reference, outcome. Timestamp tolerance is 300 seconds; use fresh timestamps on legitimate retries. Accepted receipts: 202, duplicates: 200, conflicting event identity: 409. A separate worker applies the inbox event.

## Reproducible local demonstration

On an empty disposable database with the configured `demo` merchant and local/testing environment, run `php artisan paymenthub:demo --confirm` (or prefix with `docker compose exec app`). It creates 16 synthetic payments and a reconciliation snapshot. Do not run against existing business data. CI launches Chromium at desktop and mobile sizes, verifies authentication, layout overflow and logout, and archives screenshots and a JSON report. Browser results are pending until CI passes.
