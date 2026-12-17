# Mesa y Masa on PartnerCo – Checkout.com integration demo

A small, working demo for the Partner Integration case study: a PartnerCo storefront with
Checkout.com's embedded payment form (Flow), a reusable PartnerCo connector, per-merchant
settings, and a stand-in for Mesa y Masa's in-house order system.

**Live (sandbox):** https://mesaymasa-demo.darcan.net · about 540 lines of PHP 8.3, no framework, no dependencies.

## Who owns what

![Who owns what](docs/architecture.png)

| Label | Files | What it shows |
|---|---|---|
| **Reusable** (PartnerCo, one build for every merchant) | `src/PartnerCo/Connector.php`, `src/PartnerCo/CheckoutClient.php` | Payment sessions, real-status checks, webhook verification, capture and refund with idempotency keys |
| **Configurable** (per merchant) | `config/merchants/mesa-y-masa.php` | When to take the money, markets ES / PT / FR, language, 3DS, brand colour |
| **Payment-data outcome** | `public/orders.php`, `src/OrderStore.php` | Order status driven by Checkout.com, amounts charged and refunded, approval rate, decline reasons, event timeline |

## Payment flow

![Payment flow](docs/payment-flow.png)

**One rule drives the design:** a browser message or a webhook only means "something happened".
The order is always updated from Checkout.com's own answer (`GET /payments/{id}`). That handles
duplicate events, events arriving out of order, and local totals that lag behind.

## What it demonstrates

1. **Card payment with 3DS, approved now, money taken on dispatch** (`capture: false`).
2. **Split shipment:** partial `NonFinal` capture, then `Final` for the rest.
3. **Refunds:** one item, or everything left.
4. **Decline and retry on the same order:** no duplicate orders; decline code recorded (e.g. 20051).
5. **Webhooks:** HMAC-SHA256 `Cko-Signature` over the raw body, duplicates ignored by event ID,
   unknown orders still acknowledged so Checkout.com stops retrying.

## Files

| File | Purpose |
|---|---|
| `public/index.php` | Shop: products and markets from the merchant settings |
| `public/checkout.php` | Storefront page; creates the payment session server-side and mounts Flow with the public key |
| `public/confirm.php` | Browser return: checks the real status with Checkout.com; declined → back to the same order's checkout |
| `public/webhook.php` | Receives Checkout.com events (raw body + signature) |
| `public/orders.php` | Order system view: ship, refund, retry, approval rate, timeline |
| `src/PartnerCo/Connector.php` | The reusable connector: `startCheckout`, `refresh`, `handleWebhook`, `capture`, `refund` |
| `src/PartnerCo/CheckoutClient.php` | Thin API client: Bearer auth, `Cko-Idempotency-Key` |
| `src/OrderStore.php` | SQLite orders and events (unique event ID = duplicate protection) |
| `config/merchants/mesa-y-masa.php` | Merchant settings |
| `tools/selftest.php` | Offline checks of the webhook rules |

## Run it

1. Copy `.env.example` to `.env` and fill in **sandbox** keys (secret key, public key, processing channel, prefix).
2. Create a webhook (Dashboard → Developers → Webhooks, or `POST /workflows`) pointing at `https://<your-host>/webhook.php`, and put its signature key in `CKO_WEBHOOK_SECRET`.
3. Serve `public/` over HTTPS with PHP 8.3 (pdo_sqlite, curl), and set `APP_BASE_URL` in `.env` to that address.
4. `php tools/selftest.php` runs the offline checks.

Test cards: `4242 4242 4242 4242` approves, `4544 2491 6767 3670` declines (20051). Any future expiry and CVV; 3DS password `Checkout1!`.

## Deliberately left out (what production would add)

- A queue behind the webhook endpoint (answer in under 10 seconds, process in the background).
- Daily reconciliation against Checkout.com reports, to catch any missed event.
- An alert before an approval expires (about 7 days for Mastercard and Cartes Bancaires).
- Per-market dashboard (approval rate by country, scheme, 3DS result).
- Phase 2: Cartes Bancaires brand choice for France. Phase 3: MB WAY and Multibanco for Portugal.
- Secrets manager for live keys, structured logs with the order ID, monitoring of webhook failures.

No secrets are in this repository: keys live in `.env`, which is git-ignored.
