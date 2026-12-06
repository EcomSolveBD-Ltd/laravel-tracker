# Changelog

## v1.0.19

- **Browser tracker keeps failed hits.** A page view / add to cart / checkout hit that cannot reach EcomSolveBD waits in the browser and is sent again (next hit, back online, next page load; up to 3 days). Each hit has its own `client_event_id`, so it is stored once however many times it is sent.

- **No lost orders or statuses while EcomSolveBD is unreachable** (restart, server move, network). A new order or an admin status change that cannot be delivered is kept in `storage/app/ecomsolvebd-outbox` and sent again — every minute by the scheduler (the usual `* * * * * php artisan schedule:run` cron) and after the next successful send. Retries go 30s → 1h, for up to 3 days.
- Never sent twice: an order is applied once (same order number), and for one order only the newest status is kept, so an older status can never arrive after a newer one. EcomSolveBD also ignores a late status older than a change made in its own dashboard.
- A failed send no longer throws inside your order-created event, so your own checkout is never interrupted.
- No code change needed — `composer update ecomsolvebd/laravel-tracker`.

## v1.0.18

- **Order numbers follow your own pattern.** Dashboard / Inbox **Create Order** now gives the next number in the pattern of your latest one — `1132` → `1133`, `SR02` → `SR03`, `INV-0099` → `INV-0100` (before, only plain numbers). Random numbers (e.g. `ORD-9GSKVPPS`) keep the old behaviour.
- Fixed prefix: `ECOMSOLVEBD_ORDER_NUMBER_PREFIX=SR` (only `SR…` numbers count; the first is `ECOMSOLVEBD_ORDER_NUMBER_START`, default `SR01`). Your own checkout can share the same sequence: `EcomSolveBD\LaravelTracker\OrderNumberSequence::next()`.
- **Edit order ID** from EcomSolveBD Order details: new signed route `POST /ecomsolvebd/order-renumber` changes the order's number in your store too. A number another order already has answers `409` and nothing changes. No code change needed — `composer update ecomsolvebd/laravel-tracker`.
- Inbox orders (AI / team) for a chat linked to your Laravel store also arrive through `/ecomsolvebd/order-create`.

## v1.0.17

- **Checkout Drop — full checkout form.** `@ecomsolvebdTracker` now also keeps what the shopper typed on your checkout (full delivery address, district, thana / area, postcode, order note and your own extra fields), not only name and phone. "Place order" on Checkout Drop in the EcomSolveBD dashboard opens the order form already filled in. Works with any checkout markup (one "full address" box or separate district / thana fields, `<form>` or not). Passwords, card numbers, security / OTP codes, coupons and hidden inputs are never read; nothing is sent until a phone number or email is typed. No code change needed — `composer update ecomsolvebd/laravel-tracker`.

## v1.0.16

- **Checkout Shield** (fraud check + SMS OTP + repeat-order timer), inert until EcomSolveBD enables it for your store:
  - `@ecomsolvebdCheckoutShield` on the checkout Blade view — phone check on the 11th digit and a Bangla SMS-code dialog on "Place order".
  - Validation rule `new \EcomSolveBD\LaravelTracker\Rules\CheckoutShieldPhone()` (or `app(CheckoutShield::class)->verify($phone)`) before saving the order. Fail-open: 8 s timeout, network error or unexpected answer → the order is allowed.

## v1.0.15

- `/feed/products.xml` no longer fails (HTTP 500, `FeedCatalogProduct::__construct(): Argument #1 ($id) must be of type string, int given`) when the product id column is an integer — the usual auto-increment `id`. The other three feeds were not affected.
- Admin → SaaS status: EcomSolveBD now also accepts the stage names many BD Laravel admins use — `courier` (booked with the courier), `hold` / `on_hold`, `waiting`, `processing`. Before, these were rejected and the SaaS status did not change. Server-side change; no package update is needed for it.

## v1.0.14

- Dashboard **Create Order** → Laravel: when your latest order number is numeric (e.g. `1132`), the new order gets the next one (`1133`) instead of `ESB-L-…`; the reply carries `orderNumber` / `displayOrderNumber`, so EcomSolveBD shows `#1133` and status sync uses it. Non-numeric numbering keeps the ESB key. Opt out: `ECOMSOLVEBD_ORDER_CREATE_SEQUENTIAL=false`.

## v1.0.13

- Every event now carries `device`, `device_model`, `browser`, `os` from the shopper's user-agent (same labels as the WooCommerce tracker), so Device & technology reports and the Device / OS with Version / Device model / Browser filters fill in for Laravel stores.

## v1.0.12

- Collect proxy forwards the shopper as `X-ESB-Client-IP` / `X-ESB-Client-Country`. Before, the API saw the hosting server and every visitor was geolocated to the server country.

## v1.0.11

- `esbBindCheckoutForm` and `data-esb-track`: `first_name_added` now sends the typed name as `{ name }` and `last_name_added` as `{ last_name }`, so Checkout drop-off (abandon recovery) shows the buyer name. Stored only in EcomSolveBD; not forwarded to GA4 / ads.

## v1.0.10

- `@ecomsolvebdTracker`: visitor's first-ever load (no `esb_first_touch` in localStorage yet) now sends `landing_page_view` instead of `page_view`, so Dashboard Total Users / Campaigns LP Views and order journeys count Laravel visits (same as Custom bootstrap and Woo/Shopify trackers). Once per visitor: that hit never also sends `page_view`, later loads send only `page_view`, and the 2s GA-cookie re-hit repeats the same event (server ingest dedupe merges it, no extra row).

## v1.0.9

- SaaS Dashboard **Create Order** → Laravel: HMAC `POST /ecomsolvebd/order-create` (configurable column map; outbound suppress so it does not re-webhook SaaS)
- Docs: Create Order two-way note for Laravel package merchants

## v1.0.8

- `_fbp` / `_fbc` (+ `original_fbp` / `original_fbc`) on every Blade collect hit
- Funnel auto-bind (default ON): `view_item`, `add_to_cart`, `remove_from_cart`, `view_cart`, `begin_checkout` via selectors/path heuristics; manual `window.esbTrack(...)` still overrides
- Checkout helpers: `window.esbBindCheckoutForm('#form')` + `data-esb-track="phone_number_added"` (form/field events stay opt-in)
- Admin → SaaS status: Eloquent observer → HMAC `POST /api/v1/orders/channels/laravel/status` (loop-safe; inbound uses quiet save + suppress flag)
- Product feed variation expand: `feeds.variations.relation` (+ column map); empty relation = parent-only (safe default)
- `OrderPayloadFactory` prefers `order_number` column for `idempotencyKey` / external key parity

## v1.0.7

- First-party tracking (Woo/Shopify parity): Auto -> `POST /ecomsolvebd/collect` store proxy -> DNS verify -> custom subdomain (`collect.ecomsolvebd.com`)
- `GET /ecomsolvebd/attribution-config` proxy
- Blade tracker uses FirstParty endpoint ladder; optional SaaS sync (`GET /api/v1/laravel/tracker-config`)

## v1.0.6

- Product feeds (Woo parity): `GET /feed/products.xml`, `/feed/facebook.xml`, `/feed/tiktok.xml`, `/feed/google.xml`
- Configurable Eloquent product map + optional `ProductFeedProvider`
- Cost fields not emitted; SaaS catalog sync preserves merchant costs

## v1.0.5

- SaaS -> Laravel order status: `POST /ecomsolvebd/order-status` (HMAC)

## Earlier

- Tracking collect, GA4 gtag Blade, signed order webhooks
