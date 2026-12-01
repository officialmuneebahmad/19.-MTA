# Admin portal rebuild — phase 02

Date: 2026-12-01

## Rebuilt management modules

- **Products:** Search by title, SKU, and supplier product ID; filter by category, brand, availability, content state, publication, and source; sort and paginate; reversible bulk publication; supplier and selling prices are shown separately. The existing editor still owns product descriptions, categories, brands, availability, visibility, SEO, manual price override, and the full gallery workflow (HTTPS URLs, validated JPEG/PNG/WebP uploads, primary selection, ordering, alt text, replace/remove, derivative invalidation). Product publication and edits refresh category counts and generated sitemaps.
- **Orders:** Replaced the listing with searchable, filterable, sortable, paginated customer order rows and explicit details, invoice, WhatsApp, status, and delete actions. Status inputs are validated against supported states. Existing transactional deletion and audit logging are retained; confirmation text explains that order item snapshots are removed and an audit record remains.
- **Categories and brands:** Editable category hierarchy, SEO copy, active status, counts, public links, and delete protection for product, child, and supplier-map references. Supplier remapping updates only products without a manual `category_id` override. Brand create/edit, public visibility, featured ordering, SEO, logo handling, linked-product counts, and safe deletion for unused brands are available. Referenced brands can be deactivated but not deleted. Category/brand URL and visibility changes refresh generated sitemaps; old slugs receive permanent redirects.
- **Banners:** New visual slide cards with image preview, desktop/mobile image selection, title, destination, button text, alt text, active state, sort order, and supported schedule fields. Existing image validation and homepage cache invalidation remain the backend owners.
- **Articles:** Search and publication filters; draft, published, and archived editing; title/slug/excerpt, content, author, publication date, featured image and alt text, SEO metadata, and sandboxed preview. Article HTML is sanitized on write and public render. Drafts are private; changed and deleted guide URLs use the existing redirects table and Router lookup. Generated sitemaps and public caches are refreshed after article mutations.
- **Settings:** Existing supported settings remain connected to `SettingsController`, `SettingsService`, `PricingService`, delivery calculation, cart, and checkout. The screen now has section navigation for pricing, delivery, business details, advance payments, and integrations, and the pricing threshold labels follow the saved setting. The repricing prompt no longer claims a fixed catalog count.
- **Supplier sync:** Manual and scheduled sync share the existing `MTA_STORAGE/sync.lock` lock. The legacy purge routes now return a message without deleting data or making an API request. The page distinguishes the latest attempt from the last successful run, shows actual feed/import/update/unchanged/invalid/deactivated counts and duration, reports whether protected credentials are configured without exposing them, and includes expandable safe explanations for up to 20 malformed feed rows. Opening the page does not start a sync.

## Backend and data changes

- Added nullable `posts.featured_image_alt` to the SQLite/MySQL schema and additive startup migration for existing databases.
- Added bounded malformed-row details in `sync_runs.log_details` (row number, optional supplier ID, and missing-field reason only).
- No stock quantity or low-stock threshold was added. The current catalog has supplier `stock_status`, not a verified physical quantity model. Storefront purchase/availability behavior continues to use the established stock rules.
- Supplier product matching continues to use `ProductId`/`supplier_id`. Stable supplier brand IDs are associated with existing brand records where available.

## Supplier feed capabilities verified from local fixtures and service code

Verified fields: `ProductId`, `ProductCode`, `ProductTitle`, `ProductPrice`, `ProductStatusId`, `ProductImage`, `ProductLink`, `ProductDetail`, brand ID/title, category ID/title, and subcategory ID/title. `ProductStatusId` represents in-stock, out-of-stock, or coming-soon status; it is not a numeric quantity. The inspected feed has one `ProductImage` field, not a gallery or quantity feed.

Supplier price, title, SKU, supplier description, source link, category/brand mapping, availability, and the supplier image can be refreshed under existing sync rules. Manual selling-price overrides, manual title/category/brand/stock/image overrides, admin `description_html`, admin gallery rows, publication choices on unchanged products, custom SEO fields, and order history are preserved by the existing service paths. Missing feed products are deactivated, never deleted. Truncated feeds are rejected by the existing 50% guard. Row-level error samples cover invalid rows missing ID/title; intentional authenticity filtering is not represented as a malformed-row failure.

The endpoint in protected configuration is `https://api.computerzone.pk/products`. No live API request or real sync was made during this phase. The connection state is therefore only reported as configured/not configured and untested until an administrator explicitly runs the existing connection test.

## Admin-to-storefront integration matrix

| Admin action | Public or checkout path verified |
|---|---|
| Edit product title and manual price | Product update, cache invalidation, and public product controller in `AdminModulesTest`; manual price snapping is applied |
| Change stock availability | Product record uses `stock_status`; Day 02 and checkout regression suites cover established stock rules |
| Publish/unpublish products | Bulk publication persists to the product table; existing public product query requires active and published |
| Change supplier category mapping | Supplier products update unless manually overridden; public category controller renders mapped product |
| Change brand information/visibility | Brand record and existing public brand controller share the same table; cache invalidation is retained |
| Create/delete banner | Homepage controller displays the active scheduled slide; deletion invalidates homepage cache |
| Publish article or keep draft private | Public guide controller returns published article and 404 for draft; featured-image alt is rendered |
| Change delivery/pricing settings | `StoreSettingsTest` exercises persisted reads, repricing, delivery service, cart, and checkout |
| Supplier sync | `SyncTest` uses local fixtures for matching, idempotency, overrides, malformed rows, and truncated-feed protection |

## Order deletion status

The existing repaired implementation was retained. It uses a transaction, removes order items and the order row, writes an audit event, rejects unauthorized/invalid-CSRF requests, handles missing/repeated IDs, and rolls back on an injected database failure. It was tested only on disposable SQLite data; no production records were used.

## Security and limits

Admin mutation routes retain authenticated admin and CSRF middleware. Article HTML uses an allowlist sanitizer, preview runs in an empty sandbox, and links/images are restricted to HTTPS or site-relative paths. Supplier credentials remain in protected configuration; sync errors are generic/redacted. Banner and gallery uploads retain MIME, size, dimension, and processing checks. Brand SVG sanitization and raster processing remain in the existing controller.

There is no order status-history table, payment-status field, supplier numeric inventory, supplier gallery, or row-level detail for every skipped authenticity match in the inspected schema/service. These are not presented as available controls or statistics. Automated browser/mobile rendering was not run.

## Verification

All tests used separate disposable SQLite databases and local fixtures. `AdminDashboardSmokeTest` was run after `SyncTest` against the same disposable catalog because its reconciliation assertions require the 991-product fixture.

Passed: `AdminModulesTest` (including public product/category/home/article reads, draft privacy, cache invalidation, category/brand delete protection, and inert purge routes), `ProductGalleryTest`, `Day02RepairTest`, `StoreSettingsTest`, `OrderDeletionTest`, `CriticalSecurityRemediationTest`, `AdminPortalPhase1Test`, `SyncTest`, and `AdminDashboardSmokeTest` (41/41). Expected simulated rollback and missing-credential diagnostics appeared in tests. PHP syntax checks and `git diff --check` are included in the final pass.

## Remaining work for prompt 3

Run the final cross-module stabilization and review against Prompt 3. Manual visual checks on target browsers/devices remain useful. If the business wants quantity-based inventory, define separate supplier availability, store-owned quantity, customer-facing availability, and threshold rules before adding that model.
