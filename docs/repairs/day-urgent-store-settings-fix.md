# Urgent Store Settings Repair

Date: 2026-12-01

## Root cause

The settings form did write many posted values to the same `settings` table used by the application, but it wrote them as separate autocommit operations with no server-side validation. A later write failure could leave a partially saved form; values were counted as updated without checking whether they changed. The page cache flush ignored unlink failures. The settings reader also held a static per-process cache, while `PricingService` kept a separate config cache.

The visible delivery mismatch was in the consumers: the final checkout/order calculation already used `DeliveryCalculator` and read `delivery_free_threshold`, `delivery_multan_charge`, and `delivery_standard_charge`, while the cart summary, checkout initial total and JavaScript, product shipping estimate, and WhatsApp-order estimate used literal values (`5000`, `100`, `250`). Customers could therefore see an estimate different from the final amount. The admin WhatsApp order path had a second, different calculation and did not apply the returning-customer free-delivery rule.

Other confirmed disconnects included: the admin field `announcement_marquee` was saved while the shared layout read `announcement_text`/`announcement_strip`; several contact and branding fields were saved but storefront links and metadata were hardcoded or read legacy keys; advance-payment settings were not applied to customer copy or dispatch workflow; `pricing_tier1_ending` and `pricing_tier2_ending` were read but ignored by the pricing formula; and supplier sync used legacy `markup_*` settings rather than the admin pricing formula. These have been aligned or are explicitly marked unsupported below.

No evidence showed separate admin/storefront database connections: both use `Database::getInstance()` and the same configured SQLite/MySQL connection. Both declared schemas use the same `settings(key,value,description,group_name,updated_at)` key/value structure; no settings schema migration was needed. DB-backed values remain authoritative when present; environment config is only the fallback for delivery rules when a setting row is absent.

## Settings inventory and dependency map

All admin settings are submitted to `SettingsController::update()` as POST fields and stored by key in `settings`. The controller accepts submitted subsets, so non-submitted sections are preserved. Values are read through `SettingsService`, with `mta_setting()` retained as the application compatibility wrapper.

| Admin field | Saved key and type | Runtime consumer | Effect |
| --- | --- | --- | --- |
| `pricing_threshold` | integer PKR, positive | `PricingService::getConfig()` / `sellPrice()`; synced to legacy alias `pricing_tier_threshold` | Chooses pricing tier; changing it recalculates current catalog sell prices |
| `pricing_tier1_add`, `pricing_tier1_mode`, `pricing_tier1_ending` | non-negative integer, enum `nearest/up/down`, integer 0–99 | `PricingService` | Tier 1 supplier-price markup, rounding and final digits |
| `pricing_tier2_add`, `pricing_tier2_mode`, `pricing_tier2_ending` | same types | `PricingService` | Tier 2 supplier-price markup, rounding and final digits |
| `delivery_free_threshold` | non-negative decimal PKR; `0` disables the subtotal rule | `DeliveryCalculator`; cart, checkout, product estimator, WhatsApp orders; shipping/FAQ/home copy and product shipping metadata | Free delivery at or above the same subtotal threshold used by the server order calculation |
| `delivery_multan_charge`, `delivery_standard_charge` | non-negative decimal PKR, including `0` | `DeliveryCalculator`; checkout/place-order and admin WhatsApp order; cart/checkout/product estimate; shipping copy | City-specific amount added to the order total |
| `advance_payment_required` | boolean string `0/1` | Advance notice, FAQ/legal copy, `OrderController::verifyAdvance()` and dispatch status update | When enabled, advance must be recorded and verified at or above the configured minimum before an order can be marked dispatched |
| `advance_minimum_amount` | non-negative decimal PKR | Same advance consumers | Minimum accepted verified advance. A zero minimum still requires a positive verified advance when the required flag is on. The checkout remains COD and does not collect online advance payment. |
| `site_name` | text | Shared document title fallback, Open Graph site name, shared footer/header labels and homepage organization data | Store branding in shared shell/metadata |
| `store_address` | text | Shared footer/contact page and organization structured data | Store address display |
| `store_phone` | text phone number | Shared footer, contact/product inquiry display, phone structured data | Display/tel link; writes legacy `phone_display` alias too |
| `store_whatsapp` | 7–15 digit phone | `mta_whatsapp_url()` used by storefront inquiry/order buttons | WhatsApp destination; writes legacy `whatsapp_number` alias too |
| `social_facebook`, `social_instagram` | HTTPS URL or empty | Shared footer, contact page, homepage structured data | Social links |
| `announcement_marquee` | text | Shared moving announcement | Writes `announcement_text` and `announcement_strip` aliases too |
| `show_wa_on_product_cards` | boolean `0/1` | Reusable product card | Controls WhatsApp action visibility |
| `adsense_client_id` | empty or `ca-pub-` numeric ID | Shared AdSense script and ad-slot component | Writes legacy `adsense_publisher_id` alias; slots also require `adsense_enabled=1` |
| `adsense_enabled` | boolean `0/1` | Ad-slot component | Enables placements; consent mode remains in place |
| `google_analytics_id` | empty, GA4 `G-…`, or GTM `GTM-…` | Shared layout analytics tag under existing Consent Mode v2 | Loads matching GA4 or GTM script; writes legacy `ga4_measurement_id` alias |
| `smtp_host`, `smtp_port`, `smtp_user`, `smtp_secure` | text, port 1–65535, `ssl/tls` | No mail transport exists in this checkout | Stored configuration only; it does not send email |

The `smtp_pass` key is accepted by the controller but has no field in the current settings form and no SMTP consumer. It remains unsupported. `pricing_margin_mode` is a hidden database setting still read by `PricingService` (`none` or tiered); it is not exposed in the settings form. Legacy `markup_percent`, `markup_fixed`, and `markup_round_to` rows are no longer used for imports; supplier sync now uses the visible master pricing formula. There is no configurable minimum order amount, stock-alert threshold, tax rate, or discount rule in the admin settings UI. Order discount columns are order snapshots, not a configured discount feature.

### Dependency flow after repair

```text
Admin settings POST
  -> SettingsController validation
  -> SettingsService writes submitted keys in one DB transaction
       -> pricing changed: refresh PricingService and reprice current catalog in that transaction
  -> commit
  -> clear request/process settings cache
  -> strictly invalidate shared page cache
  -> mta_setting() / SettingsService is the common DB-backed reader
       -> DeliveryCalculator -> checkout, order creation, WhatsApp order, estimates
       -> PricingService -> repricing and supplier sync
       -> shared layout / views -> branding, contact, announcement, integrations, policy copy
```

## Changes made

- Added `app/Services/SettingsService.php` as the single settings reader/writer. `mta_setting()` delegates to it; admin settings page loads through it. Existing consumers keep the compatibility helper.
- `app/Admin/SettingsController.php` validates submitted types/ranges, preserves zero and decimals, writes only submitted keys in a transaction, maintains legacy key aliases, refreshes settings/pricing caches, and reports DB/cache failures without claiming the setting is active. Pricing reprice occurs before commit so a reprice failure rolls back the settings change too.
- `app/Core/Cache.php` adds `flushStrict()` so settings saves and the manual cache-clear action report incomplete invalidation. Settings updates invalidate all page cache because global layout content and settings-dependent pages can be cached across routes.
- `app/Services/DeliveryCalculator.php` exposes one delivery policy read. Cart and checkout previews/JavaScript, product estimate, shipping information, SEO shipping data and WhatsApp order preview/server creation now use the same configured values. Checkout place-order still recalculates server-side using the same subtotal and current DB values.
- `app/Services/PricingService.php` now uses the configured tier ending and can reprice inside the settings transaction. Manual price overrides still use the Day 02 `99` snap rule and are not replaced by supplier pricing. `app/Services/SupplierSyncService.php` now prices supplier records through `PricingService` instead of the hidden legacy markup formula.
- Advance policy now controls storefront notices and legal copy. When enabled, admin verification enforces the minimum and dispatch status cannot be set until a sufficient advance is verified. Historical order rows and item snapshots are not recalculated.
- Shared layout/contact and settings-key aliases were aligned for announcement, store phone/WhatsApp, branding, analytics, and AdSense. The settings UI now exposes the existing AdSense placements toggle and accepts decimal delivery values.

## Database and cache behavior

No database schema or runtime migration changed. Writes use parameterized SQL against the existing settings table; missing settings are inserted without overwriting unrelated rows. Price recalculation updates current `products.sell_price` rows only and continues to respect `price_override`. It does not update `orders` or `order_items`.

Previously, settings were written one at a time and the full page cache silently ignored unlink failures. Now the submitted setting subset and any required catalog repricing commit together. After commit, request-scoped settings data is forgotten and the pricing config is refreshed. The global page cache is then cleared with an explicit success/failure result. If cache clearing fails, the UI says settings saved but cached pages could not be cleared, logs a fixed non-sensitive message, and tells the admin to retry. Checkout/order calculations read the current DB values and are not based on the page cache.

## Automated verification

All database tests used unique SQLite files under the OS temp directory. Supplier tests used only the checked-in local fixture; no live supplier API, production DB, import/purge action, deployment, or order mutation was used.

- `MTA_DB_DRIVER=sqlite`, a unique `MTA_SQLITE_PATH` under the OS temp directory, then `php tests/StoreSettingsTest.php` — passed. Covers the controller save flow, exact DB persistence, service reload, admin form reload, decimal delivery values, preserved zero values/booleans, below/at/above threshold boundaries, cart rate display, checkout HTML total, pricing change/reprice, manual price override, historical order snapshot preservation, required/optional advance dispatch gates, partial section preservation, invalid value rejection, a triggered DB write failure with transaction rollback, and strict cache invalidation failure reporting. The test intentionally logs one fixed transaction-failure line while exercising its SQLite abort trigger; the test passes after verifying rollback.
- `MTA_DB_DRIVER=sqlite`, a separate unique `MTA_SQLITE_PATH`, then `php tests/Day02RepairTest.php` — passed all isolated regression checks.
- `MTA_DB_DRIVER=sqlite`, another unique `MTA_SQLITE_PATH`, then `php tests/SyncTest.php` — passed all 991 local fixture products, idempotency, manual override preservation, truncation abort and invalid-row handling.
- `php -l` passed on all changed PHP files and views; `git diff --check` passed. Git's configured LF-to-CRLF notices remain formatting notices, not whitespace errors.
- Sync tests regenerate sitemap and telemetry files; those tracked generated files were restored after testing. Existing Day 03 edits/artifacts were preserved. Day 02's image derivative test generated untracked image fixtures under `assets/images/products` and `app/storage/images`; these test artifacts are retained to avoid deleting any pre-existing user artifact.

## Manual staging check

1. Record the current delivery values from **Admin → Store Settings** so they can be restored from the same form.
2. In staging, set free-delivery threshold to `1800.00`, Multan delivery to `17.50`, and nationwide delivery to `29.25`. Save and reopen Store Settings; confirm all three exact values remain displayed.
3. Add available products to make a cart subtotal below Rs. 1,800. On checkout, verify Multan shows Rs. 17.50 and a nationwide city shows Rs. 29.25, with the same amount added to the total. At Rs. 1,800.00 or above, verify delivery displays free. Use a staging order if verifying the final persisted order total.
4. Restore the three recorded original values through Store Settings and save. No database editing is needed.
5. If changing pricing tiers, first note the current formula values. Save a temporary tier change in staging, verify an un-overridden catalog product is repriced, and verify a product with a manual override remains overridden; then restore the original formula in Store Settings.

## Deployment and rollback

Back up the production database and current release, deploy the application files as one release, and verify the PHP runtime uses the intended DB connection and writable page-cache directory. No migration or manual SQL is required. Run the staging checklist before taking customer orders on the new release. Existing database settings retain their values; the admin page maps legacy contact/announcement/integration keys into the visible fields and saves matching aliases on edit.

Rollback by reverting the application files as a unit. No schema rollback is needed. If settings were changed after deployment, restore the recorded prior values through the admin form before or after code rollback as appropriate. Do not roll back by restoring historical order totals or by deleting customer/order data.
