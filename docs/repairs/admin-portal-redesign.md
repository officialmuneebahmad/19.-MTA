# Admin Portal Redesign

Date: 2026-12-01

## Navigation and feature mapping

The shared admin shell now has the nine requested primary destinations:

| Primary section | Existing screens grouped under it |
|---|---|
| My Dashboard | Dashboard, delivered revenue and operational overview |
| My Orders | Orders, detail, order status/payment actions, invoice/print, WhatsApp order creation |
| My Products | Product catalog, create/import shortcut, categories and supplier category mapping, brands/logos, product gallery, SEO and sitemap tools |
| My Banners and Promos | Existing homepage banner management |
| My Articles | Existing buying guides and article review queue |
| Export Data | Existing audited CSV/JSON dataset export |
| Upload Data | Existing CSV product import and supplier-page product draft import |
| My Settings | Existing authoritative settings page and settings operations |
| My Supplier Sync | Connection test, sync controls, history and telemetry |

The auxiliary links are contextual sub-navigation, not additional primary sections. Admin route URLs were retained. Authentication, role checks, CSRF middleware, existing form tokens, and business controllers were not changed.

## UI changes

- Replaced the long flat sidebar with the requested three labeled groups and nine primary links.
- Added contextual links for categories/mapping, brands, SEO/sitemaps, WhatsApp orders, and the existing article review queue.
- Added a signed-in user identity display in the top bar and refined shared spacing, card, table, form, and navigation styles. Existing responsive drawer and theme behavior remain in use.
- Added database aggregate cards for total orders, pending and delivered orders, total and published products, and out-of-stock products.
- Added a compact delivered-revenue trend from grouped daily SQL aggregates and expanded the filter options to include this year. Revenue is explicitly distinguished from profit. Queries are aggregates and do not load all order/product records.
- The schema does not include numeric inventory quantities or a low-stock threshold, so no low-stock count is fabricated.
- Clarified that Upload Data is product import, not backup restore, and that current exports are per-dataset CSV/JSON, not a complete ZIP backup.

## Existing behavior and limitations

This UI work reuses the existing order deletion implementation: it permanently deletes an order and its order item rows in a transaction, preserving the deletion audit event. It does not archive orders. This is the current code behavior, and the order deletion regression test passed.

The requested complete versioned ZIP backup and compatible dry-run/restore flow are not implemented in the existing application and were not added in this UI redesign. Current export selection covers products, orders, customers, or inquiries in CSV/JSON; it does not package the full data model, images, secrets policy manifest, or a restore archive. Upload Data accepts product CSV or a source URL only. The new explanatory notices make these boundaries explicit. A future backup/restore implementation needs a separately designed allowlist, archive validation, private storage/download authorization, conflict preview, and transactional restore plan.

Other feature gaps inherited from existing sections include no explicit product preview workflow and no separately tracked numeric low-stock threshold; this redesign did not add those backend operations. Existing product gallery, supplier price override protections, published content, settings, and storefront behavior remain connected through their current controllers.

## Files changed

- `app/Views/layouts/admin.php` — primary navigation and signed-in top bar identity.
- `assets/css/admin.css` — shell refinements, contextual sub-navigation, dashboard cards and chart styling.
- `app/Admin/DashboardController.php` — aggregate counts and date-filtered delivered revenue series.
- `app/Views/admin/dashboard.php` — summary cards, revenue labels/ranges and chart.
- `app/Views/admin/import/index.php` — clear product-import scope notice.
- `app/Views/admin/export/index.php` — clear export scope notice.

No database schema or migration changes were made.

## Tests and results

- PHP syntax checks passed for all five changed PHP files.
- `git diff --check` passed (Git emitted only line-ending normalization warnings for four edited files).
- `tests/OrderDeletionTest.php` passed: single/bulk permanent deletion, authorization, CSRF, retained audit records, rollback on simulated failure, and repeated deletion.
- `tests/SyncTest.php` passed all local-fixture supplier checks: initial 991 product import, idempotency, price override preservation, truncated-feed protection, and malformed-row handling.
- `tests/StoreSettingsTest.php` reported its isolated settings, checkout, pricing, rollback and cache checks passed, but the process also emitted a duplicate product slug exception because tests were pointed at the shared local database. Treat the assertions as not cleanly isolated.
- `tests/Day02RepairTest.php` did not pass: the shared local database contained an existing `test-audio` category (then, on another run, existing supplier ID `00001`). This is a fixture collision, not a valid clean regression result.
- `tests/AdminDashboardSmokeTest.php`: 38 passed, 3 failed. Its strict fixtures expect the untouched 991-product catalog and zero delivered sales. The shared SQLite file had accumulated three extra products and delivered-order records from earlier test runs, causing the catalog count/product-performance/empty-state assertions to fail. The controller returned HTTP 200 and the remaining dashboard checks passed.
- An attempt to redirect the suite to a fresh SQLite file was unsuccessful because a second nonstandard environment variable was used; test commands themselves fell back to the shared configured database. No production database or supplier API was used. The shared local database was not manually edited or deleted during this redesign.

## Deployment and rollback

Deploy the changed application files as a unit, then sign in and check all nine menu links, the mobile drawer, dashboard values, existing order/product/settings/export/import pages, and supplier sync. No migration is required. The ZIP backup/restore gap remains and must not be represented to administrators as available.

To roll back, restore the six changed files listed above from the prior application revision. No data rollback is needed because this change adds no schema or data writes beyond the dashboard’s read-only queries.
