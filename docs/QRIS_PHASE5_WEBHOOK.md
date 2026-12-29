# KasKita V2 Phase 5 — Midtrans QRIS webhook

Sandbox only. Existing Phase 4 Recovery functionality is preserved. No schema
change, seed, production API, or real funds. Keep manual refresh as fallback.
The payment method enum and user-specific .env are intentionally not overwritten.

## Architecture

Midtrans -> HTTPS temporary tunnel -> loopback Node relay port 8765 ->
POST /webhooks/midtrans/qris on Laravel port 8001 -> verified signature ->
authenticated GET Status -> existing CashService/QrisService atomic mutation.

1. Explicit feature opt-in and Sandbox DB/environment gate. Require configured
   merchant ID and separate Signature Secret Key. POST JSON only, 16 KiB cap,
   endpoint-specific CSRF/session exclusion, 60/minute throttle.
2. SHA512(order_id + status_code + gross_amount + SignatureSecretKey), using
   original string values and constant-time comparison. No secret in response.
3. Unknown/non-KasKita order ignored; never create an attempt via webhook.
4. Retrieve the latest status through the fixed Sandbox host with Server Key.
   Body transaction status is not trusted. Missing order, unavailable status, or
   a final event while API still says pending produces HTTP 503 for retry.
5. Existing service validates identity, merchant, amount, transaction ID,
   currency, fraud state and settlement time. The same locked and unique bill
   path is used from webhook and member refresh. Duplicate notices cannot credit
   twice. Conflict becomes needs_review; historical payment is not erased.
6. Only generic outcome codes are exposed. No raw webhook body, signature or
   provider response persisted. Audit remains in the same DB transaction.
7. Relay forwards only exact POST /webhooks/midtrans/qris, discards inbound
   cookies/auth/forwarded headers and upstream body/headers; no arbitrary proxy.
   It requires a KasKita success marker before accepting upstream HTTP 200.

## Local temporary tunnel

Run three terminals: Laravel on 127.0.0.1:8001, Node relay on 127.0.0.1:8765,
and cloudflared ONLY to port 8765. Set APP_DEBUG=false during the trial.
The URL is public and temporary: synthetic data and Sandbox only. Never tunnel
the entire dashboard or use the tunnel for financial production.
See BACA_DULU.txt for full Windows steps, test procedure and teardown.

## QA

14 QrisWebhookTest cases: valid/replayed signature; invalid signature and
wrong key; disabled webhook; missing config; non-Sandbox; malformed/oversized
request and wrong method; unknown order; untrusted notification state; delayed
authoritative state; provider error; amount mismatch; merchant mismatch;
verified expiry; delayed old event after settlement. Existing 31 QRIS tests
remain in the suite. Node relay test was executed successfully during packaging.
Laravel tests use isolated SQLite in-memory and fake HTTP; execute locally.
Manual UAT via Midtrans simulator is still required.

## Design limits

Synchronous verification; no queue, background poller, refund automation or
permanent hosting. The user can refresh browser for latest DB values; no need
to click the Check Status button when webhook arrives correctly. If delivery
fails, manual refresh is still supported and Phase 6 may add reconciliation.
Cloudflare Quick Tunnel is for a temporary Sandbox demo, not guaranteed uptime.
The webhook config is independent from QRIS create/manual refresh.

## Official references

- https://docs.midtrans.com/docs/https-notification-webhooks
- https://docs.midtrans.com/docs/access-keys
- https://laravel.com/docs/13.x/csrf
- https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/
