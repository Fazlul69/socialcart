# SocialCart

Order, courier and stock management for Facebook Page, Group and Marketplace sellers (F-commerce).
This repository holds **Phase 1 (Core Order & Courier MVP)** of the SocialCart SRS.

## What Phase 1 includes

| SRS item | What's built |
| --- | --- |
| Multi-tenant shops, FR-7 | Sign-up creates a shop on the `free_unlimited` plan. Plan limits (orders/month, pages, seats, SMS) exist in the `plans` table but are all `null` (unlimited). `PlanGate` is already called on order creation, checkout and staff invites, so paid tiers need only new plan rows. |
| Roles (section 2) | Owner, Page moderator / sales agent, Packing & dispatch staff. Moderators never see cost prices, courier keys or COD totals. Packers only see the fulfilment side. |
| FR-1.1 Paste-to-Order | Paste a Messenger / Marketplace / Group text: name, 11-digit phone (+880, dashes, Bangla digits), address, notes, quantity and inside/outside city are filled in. Labelled ("Name:", "নাম:") and unlabelled chat dumps both work. |
| FR-2 Checkout links | `/s/{shop}/{product}`: server-rendered, no JS framework, ~6 KB of HTML/CSS. Variant, quantity, name, phone, address, zone, COD or bKash/Nagad advance with TrxID. Buyers get a tracking page at `/s/{shop}/track/{token}`. Rate-limited and honeypot-protected. |
| FR-3.1 Lifecycle | New → Confirmed → Packed → Dispatched → Delivered, plus Hold / Cancelled / Returned, with an audit log. |
| FR-3.2 Courier booking | Steadfast and Pathao, single or bulk, from the order list. Runs on the queue. Steadfast bulk = one API call per 500 parcels; Pathao = one job per parcel so workers run them in parallel. Failed parcels are flagged with the courier's error. |
| FR-3.3 Labels | 3×2 in and 4×6 in thermal stickers and A4 packing slips with a Code 128 barcode of the tracking code. Batch print from the browser. |
| FR-3.4 Status sync | Per-account webhook URL + secret for Steadfast (Bearer token) and Pathao (X-PATHAO-Signature + integration handshake). A 30-minute poll catches missed webhooks. |
| FR-4.1 Return-risk | Delivered vs returned counts for a phone number, pooled across all shops, shown while typing the number. Only counts are shared between shops, never names or addresses. |
| FR-6.1 Stock | Variant-level stock (SKU, size, colour). Deducted on Confirm with row locks (no overselling), restored on Cancel / Return. |
| Security NFRs | Every tenant-owned table is scoped by a global scope; route-model binding runs after the tenant is set. Courier credentials and webhook secrets are encrypted at rest with Laravel's AES-256 encrypter. |

Not in Phase 1 (per the plan): Meta Graph API inbox and comment-to-DM (Phase 2), RedX and Paperfly, COD settlement ledger, profit dashboard, ratings and public seller profiles (Phase 3).

## Stack

Laravel 13 · PHP 8.3 · MySQL 8 (SQLite works for local dev) · Redis queues · Inertia 3 + Vue 3 · Tailwind 4.

## Run it locally

```bash
composer install
npm install && npm run build      # or `npm run dev`
cp .env.example .env && php artisan key:generate
php artisan migrate --seed        # local env seeds a demo shop
php artisan serve
php artisan queue:work            # courier bookings and webhooks
php artisan schedule:work         # status polling
```

Demo logins (local only, password `password`): `owner@demo.test`, `moderator@demo.test`, `packer@demo.test`.
Demo checkout link: `http://localhost:8000/s/demo-fashion/cotton-panjabi`.

## Production notes

- Set `DB_CONNECTION=mysql`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`.
- Run `php artisan queue:work redis` under Supervisor with several processes (bulk Pathao booking is parallel across workers), and a cron entry for `php artisan schedule:run`.
- `APP_KEY` encrypts courier credentials. Back it up; rotating it without `APP_PREVIOUS_KEYS` makes stored keys unreadable.

## Courier setup (for sellers)

1. **Settings → Couriers → Connect**. Steadfast needs the API key and secret key. Pathao needs client ID, client secret, merchant login, password and store ID.
2. Copy the webhook URL and token shown for the account into the courier's merchant panel.

The Pathao token call uses the documented password grant on `/aladdin/api/v1/issue-token`. Test with the sandbox toggle before going live.

## Tests

```bash
php artisan test
```

Covers the parser, phone normalisation, tenant isolation, role permissions, stock moves, both courier drivers (with faked HTTP), webhooks, checkout and labels.
