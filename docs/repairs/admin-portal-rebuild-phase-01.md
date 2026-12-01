# Admin portal rebuild — phase 01

Date: 2026-12-01

## Scope and architecture inspected

The application is a PHP application with a shared router, PDO database layer, view renderer, session authentication, authorization middleware, and CSRF middleware. Admin routes use the configured private admin path and authenticated admin middleware. Existing controllers and services are the owners of order, catalog, article, banner, settings, and supplier behavior. Storefront controllers read the same database and existing cache/settings/pricing services.

The inspected integration and repair references were `docs/audits/admin-storefront-integration-audit.md`, `docs/security/day-01-critical-security-remediation.md`, `docs/repairs/day-02-admin-storefront-integration.md`, `docs/repairs/day-03-product-image-gallery.md`, `docs/repairs/day-urgent-store-settings-fix.md`, `docs/repairs/step-01-final-stabilization.md`, and `docs/repairs/admin-portal-redesign.md`. The repair notes were checked against routes, controllers, schema, and storefront reads. Existing integration behavior remains in the current services and was exercised by isolated regression tests.

## New admin foundation

- Replaced the shared admin page shell in `app/Views/layouts/admin.php` with a new responsive shell. It has a compact identity header, mobile navigation drawer, collapsible desktop sidebar, focused content canvas, consistent flash messages, and a contextual export dialog.
- Added `assets/css/admin-v2.css` as a cache-busted design layer with light neutral surfaces, restrained orange accents, responsive dashboard layout, compact controls, hover feedback, entry transitions, and a `prefers-reduced-motion` fallback. Existing form, table, badge, and modal components remain available to all modules.
- Kept the established small JavaScript controller for drawer, theme, dialogs, confirmations, and dashboard date buttons. Toast messages now use `textContent`, so user-provided text is not parsed as HTML.
- The signed-in administrator name, email, and role now come from the session/database-backed identity. Removed the hardcoded owner portrait/name fallback from the shared shell.

## Navigation and connected sections

There are exactly nine primary links, grouped as requested:

| Group | Primary destinations |
|---|---|
| Main menu | My Dashboard, My Orders, My Products, My Banners and Promos, My Articles |
| Import / Export | Export Data, Upload Data |
| Settings | My Settings, My Supplier Sync |

Existing WhatsApp order, category/brand/SEO, and article-review routes appear as contextual links within their parent groups. No new order, catalog, or supplier system was created. Existing route URLs, authentication checks, role checks, and CSRF-protected POST actions remain in use.

## Dashboard and data sources

`app/Admin/DashboardController.php` uses aggregate SQL queries and bounded recent/top-product queries. It now reports total, pending, delivered, and cancelled orders; published products; out-of-stock products through the catalog reconciliation panel; and published articles from `posts`. It continues to show recent orders, order status counts, delivered revenue, and verified product sales/engagement.

Revenue is explicitly delivered-order revenue, not profit. The filter supports today, 7 days, 30 days, year-to-date, all time, and a validated custom date range. The SVG line chart fills missing dates with zeroes, provides point tooltips, and shows an honest empty state when the range has no delivered orders. Its all-time rendering is capped to the most recent 366 days while the total stays all-time.

The product schema tracks `stock_status` but has no quantity field or low-stock threshold. No low-stock count is shown or invented. The dashboard retains the existing verified-sales empty state rather than labeling unsold products as best sellers.

## Security and storefront connections

- Admin route protection remains in `app/routes.php` through existing authentication middleware; state-changing forms retain CSRF fields and protected POST routes.
- Dashboard reads share the existing PDO database and do not write catalog, order, or customer data.
- Product, category, brand, banner, article, order, settings, and supplier actions continue to use the existing controllers/services and their previously repaired storefront/cache integration points. No public storefront routes or presentation were changed.
- Export continues to use the existing audited export controller. The dialog describes datasets and formats, not a full backup/restore system.
- Supplier connections and synchronization were not initiated by this work. The visible existing sync controls remain connected to the established secure service and protected routes.

## Files changed

- `app/Views/layouts/admin.php` — replaced the shared shell and grouped navigation.
- `app/Admin/DashboardController.php` — date validation, aggregate metrics, article count, and zero-filled date series.
- `app/Views/admin/dashboard.php` — order/article cards, custom date form, SVG sales chart and empty state.
- `assets/css/admin-v2.css` — responsive admin visual system and reduced-motion behavior.
- `assets/js/admin.js` — safe text rendering for toast messages.
- `tests/AdminDashboardSmokeTest.php` — assert the new authenticated sidebar behavior.
- `tests/AdminPortalPhase1Test.php` — isolated dashboard/date-range/navigation/chart fixture checks.
- `docs/repairs/admin-portal-rebuild-phase-01.md` — this report.

## Verification

All database tests used disposable SQLite databases under the operating-system temp directory. Supplier sync used only checked-in fixtures. No production database, live supplier API, real sync, deployment, or destructive database operation was used.

- `php tests/AdminPortalPhase1Test.php` — passed 8 fixture assertions for real date-filtered revenue, navigation, session identity, SVG chart, empty state, article/order metrics, and stylesheet cache busting.
- `php tests/AdminDashboardSmokeTest.php` — passed 41/41 after updating the assertion tied to the replaced sidebar markup.
- `php tests/SyncTest.php` — passed local 991-product fixture import, idempotency, override preservation, truncated-feed guard, and malformed-row checks.
- `php tests/ProductGalleryTest.php` — passed.
- `php tests/Day02RepairTest.php` — passed.
- `php tests/StoreSettingsTest.php` — passed isolated settings, checkout, pricing, rollback, and cache assertions. Its injected transaction rollback case prints one expected PDO diagnostic.
- `php tests/OrderDeletionTest.php` — passed. Expected simulated rollback and missing-supplier-credential diagnostics were sanitized.
- `php tests/CriticalSecurityRemediationTest.php` — passed credential fail-closed, endpoint, TLS, and redirect checks.
- PHP syntax checks passed for the changed PHP views/controllers/tests. `git diff --check` passed; Git only reported configured LF/CRLF normalization notices.
- Supplier sync rewrote tracked sitemap outputs during its fixture test. Those exact generated files were restored. Image files produced by gallery tests were also removed after confirming their test-run provenance.

No browser automation or real mobile-device visual test is configured here. The responsive behavior is implemented through the mobile drawer and responsive CSS; browser rendering on target devices remains a manual staging check.

## Remaining work for prompt 2

This phase establishes the shared shell, navigation, and dashboard foundation. Prompt 2 can complete module-by-module workflow review and integration improvements across products/gallery/inventory, orders/customers, banners, articles, import/export, settings, and supplier sync. The current schema does not support numeric low-stock calculations; that would need an agreed inventory quantity/threshold model before such a metric could be added.
