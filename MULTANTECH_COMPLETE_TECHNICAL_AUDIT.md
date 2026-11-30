# MultanTech.pk — Complete Technical Audit

**Review scope:** repository source, checked-in configuration and schema, deployment files, and public homepage. **Assessment date:** 2026-11-30 (Asia/Karachi). This report was produced without running application code, querying the SQLite database, logging into admin, or triggering any live integration. Paths and claims refer to the checkout under review; live deployment parity is unverified.

## 1. Executive Summary

The repository contains a custom PHP MVC-style ecommerce application. A front controller (`index.php`) loads `app/bootstrap.php`, which initializes configuration, database access, session/security middleware, and a custom router (`app/Core/Router.php`, `app/routes.php`). Server-rendered PHP views provide storefront and admin HTML. Catalog persistence supports PDO SQLite or MySQL/MariaDB; the checked-in `app/config.php` is development-oriented and selects SQLite, while the sample config documents MySQL production values. A local SQLite database file exists but was intentionally not queried.

The highest-priority integration is a server-side Computer Zone product feed at `https://api.computerzone.pk/products`. `SupplierSyncService` fetches JSON with an Authorization header, maps product attributes, computes prices, upserts by supplier ID, records sync runs, and deactivates absent supplier products. A cron script and authenticated admin controls invoke it. Product images are subsequently processed by a local image worker into WebP derivatives.

**Critical security finding:** supplier credentials are embedded as literals in checked-in active/sample configuration, and token fallback literals exist in application code and database bootstrap migration. Values are intentionally omitted. Treat these as exposed, rotate them outside this repository, and move secrets to deployment secret storage. The connection test disables TLS peer/host verification and constructs admin-facing messages from supplier response snippets. `.cpanel.yml` refers to `public_html/`, which is absent from this checkout, so deployment behavior is unverified.

The schema describes 20 core tables (18 in standalone SQL plus runtime-created `whatsapp_inquiries` and migration-added structures). Declared foreign key relationships are absent, even where logical references exist. MySQL schema uses indexes and product title FULLTEXT; SQLite schema has fewer explicit indexes and runtime migrations add columns/tables. The public homepage was accessible and exposes categories, catalog cards, best sellers, new arrivals, brands, guides, COD/delivery messaging, and order tracking.

## 2. Technology Stack

| Area | Finding |
|---|---|
| Languages | PHP, SQL, HTML, CSS, JavaScript; JSON for catalog/settings/queue data. |
| Backend | Custom PHP application, PDO wrapper and hand-built Router/Request/Response/View; no framework manifest found. |
| Frontend | Server-rendered PHP templates, CSS and JavaScript assets; no package manifest found. |
| Database | PDO SQLite or MySQL/MariaDB. Active config selects SQLite; sample config documents MySQL. |
| Web server | Apache `.htaccess`, cPanel deploy recipe, public entry points `index.php` and `router.php`. Host/runtime versions unknown. |
| Dependencies | No `composer.json`, `package.json`, or lockfiles found. Code expects PDO drivers, cURL, GD/WebP, JSON; ZipArchive optional. Versions unknown. |
| Third parties | Computer Zone feed; Google Tag Manager/AdSense; Google Fonts; `api.ipify.org` diagnostic; optional AI rewrite service, provider unverified. |
| Payment | COD/advance-payment workflow; no gateway integration or webhook route found. |

### Configuration keys (names only)
`app.name`, `app.url`, `app.key`, `app.env`, `app.debug`, `app.admin_path`; `db.driver`, `db.host`, `db.port`, `db.database`, `db.username`, `db.password`, `db.sqlite_path`, `db.charset`; `supplier.api_url`, `supplier.auth_header_format`, `supplier.token`, `supplier.timeout`; `pricing.default_percent`, `pricing.default_fixed`, `pricing.round_to`; `delivery.free_threshold`, `delivery.multan_charge`, `delivery.standard_charge`. Runtime settings also include supplier URL/token/auth format and pricing/admin/SEO settings stored in `settings`. No environment-variable loader was evident in inspected bootstrap/config.

## 3. Project Architecture

```mermaid
flowchart LR
 Browser --> Apache[Apache / rewrite]
 Apache --> Entry[index.php / bootstrap.php]
 Entry --> Router[Router + routes.php]
 Router --> Controllers[Storefront or Admin controllers]
 Controllers --> Services[Domain services]
 Services --> PDO[(SQLite or MySQL)]
 Controllers --> Views[PHP templates]
 Views --> Browser
 Cron[CLI cron scripts] --> Services
 Services --> Supplier[Computer Zone feed]
 ImageWorker[Image worker] --> ImageProcessor --> Storage[app/storage/images]
```

This is a monolith with custom MVC separation: routes dispatch controller actions; controllers call services/database methods and render PHP views; cron scripts bootstrap the same application and call services. Supplier API access is backend-only via cURL. Cache and generated sitemaps are filesystem-backed. No queue broker or separate worker framework found.

## 4. Project Folder Structure

- `app/Admin/`: admin controllers for authentication, dashboard, products, orders, importing, sync, settings, SEO, content queue, banners, brands, categories, guides, exports and WhatsApp inquiries.
- `app/Controllers/`: public storefront controllers.
- `app/Core/`: router, request/response, PDO wrapper, cache, session, security, rate limiter and middleware.
- `app/Services/`: supplier sync, pricing, image processing, search, SEO/sitemaps, dashboard, popularity, delivery, AI content, audit/TOTP.
- `app/Views/admin/`, `storefront/`, `layouts/`, `partials/`: PHP templates.
- `app/cron/`: supplier sync, image, queue, content and popularity CLI tasks.
- `app/database/`: MySQL/SQLite schemas and seed files.
- `app/storage/`: SQLite artifact, backups, lock files, logs, cache/rate-limit/sitemap telemetry. Database/backups not read.
- `assets/`, `images/`: static frontend assets and media.
- `tests/`: PHP test scripts (not run per investigation scope).
- `tools/mock_supplier/`: mock feed tooling/fixture.
- Root: entry/router, `.htaccess`, deployment/config docs, XML sitemaps and audit notes.

## 5. Manufacturer API Integration

### A. API connection

| Item | Finding |
|---|---|
| Supplier | Computer Zone, based on configured host and controller text. |
| Endpoint | `https://api.computerzone.pk/products`; no separate detail endpoint called by sync service. |
| Auth | `Authorization` header; `raw` token default or optional `Bearer <token>`. |
| Location | `app/config.php`, sample config, settings `supplier_api_url` / `supplier_token` / `supplier_auth_header_format`; resolved by `SupplierSyncService::resolveToken()` and `sync()`. |
| Calls | Backend cURL only. Expected JSON: `status: success` and `Products` array. |
| Versions | No version negotiation/multiple versions found. |
| TLS | Peer and hostname verification explicitly disabled in feed fetch and connection test; redirects followed. This is a critical transport weakness. |

Feed fields consumed: `ProductId`, `ProductTitle`, `ProductPrice`, `ProductStatusId`, `ProductLink`, `ProductDetail`, `ProductImage`, `ProductCode`, brand ID/title, category ID/title, subcategory ID/title. Official field semantics/rate limits were not independently verified.

### B. Product import sequence

1. `SupplierSyncService::sync()` resolves URL, auth style/token and timeout, then inserts `sync_runs` row.
2. `fetchWithRetry()` performs up to three requests with short exponential delays; HTTP status must be 200.
3. JSON is checked for success status and `Products` array. If feed has under half the active supplier catalog (when catalog exceeds 50), sync aborts to avoid mass deactivation.
4. A DB transaction begins. Each row requires product ID and title; invalid rows increment skipped count.
5. `mta_is_authentic_product_text()` filters copy/replica/imitation text; an existing matching supplier record is unpublished/deactivated.
6. Supplier HTML is sanitized via `Security::sanitizeSupplierHtml()`. Brand is resolved/created by `resolveBrand()`. Category is mapped/created by `resolveCategory()` and `supplier_category_map`.
7. Price uses `PricingService::sellPrice()`; existing `price_override` is retained. Content hash includes title, supplier price/status, mapped brand/category, description, image URL and pricing settings hash.
8. Existing products are found by `supplier_id`; unchanged hash refreshes `last_seen_at` and active flag; changed record updates feed fields. New rows get slug from title plus supplier ID and SKU from product code or generated MTA ID.
9. Active supplier products missing from returned set are deactivated (not deleted). Category counts/popularity update; transaction commits; cache flush and sitemap generation are best-effort. Final counts/status/error are written to `sync_runs`.

Descriptions come from `ProductDetail` into sanitized `supplier_description_html`. Dedicated specification fields are not visibly mapped in the inspected loop. Stock maps status 1 to `in_stock`, all others to `out_of_stock`, despite schema comments distinguishing ComingSoon=3: status inconsistency. No pagination/incremental cursor is implemented; each run expects a full feed. No product-detail call exists. Per-product errors are not retried; transaction-level failure rolls back catalog writes. Error text may include upstream response fragments.

### C. Product images

`ProductImage` is saved as `products.primary_image_url`; supplier sync does not insert into `product_images`, and multi-image feed handling is not evident. `ImageProcessor` and `image_worker.php` select active products lacking `image_400`, download an image, create WebP derivatives at 400/800/1200 px (quality 82) in `app/storage/images`, and save `/storage/images/prod_<id>_<width>.webp` in the product columns. The schema's `product_images` supports multiple URLs/local paths, but importer linkage is unverified. Failures return false without persistent error counters; failed products can be retried in later batches. Explicit byte/dimension ceilings are not evident. `processProduct()` creates synthetic placeholder derivatives for URLs containing `computerzone.pk` or localhost; verify intended deployment semantics. No repair logic for dead source URLs was found.

### D. Synchronization

Manual admin routes are `POST /{adminBase}/sync/trigger` and `/purge-and-sync`; the latter deletes all products before fetching and is destructive. `app/cron/sync.php` describes hourly sync and uses `flock`. `queue_runner.php` consumes `settings.request_sync_now`; admin trigger appears synchronous. `.cpanel.yml` does not configure cron. `sync_runs` records summary/error; no separate API request log, alerting, explicit rate-limit handling or pagination found. Provider rate limits unknown. On fetch/validation failure, product transaction is rolled back and failed run is recorded; post-commit cache/sitemap errors are swallowed.

## 6. Admin Portal

Login path derives from `app.admin_path` (`/mta-control-9872` in checked-in config); login at `/{adminBase}/login`; dashboard at `/{adminBase}`. `AuthController` verifies hashes, supports TOTP setup/verification, failed-login lockout fields, forced password changes, reauthentication, logout-all and session regeneration. `AuthMiddleware` checks logged-in session and forced password change. `users.role` is `owner` or `staff`, but inspected middleware enforces login only; role-specific authorization was not found in route declarations, so role-based access is NOT VERIFIED.

Cookies are HttpOnly, SameSite Strict, Secure when HTTPS detected; idle timeout is 4h and absolute timeout 24h. State-changing admin routes generally apply Auth + CSRF. Admin is server-rendered HTML forms, not a documented JSON API.

| Module | Routes/controller | Data | Purpose/access |
|---|---|---|---|
| Dashboard | `/{adminBase}`, DashboardController | products, orders, sync_runs, daily_hits, users | Overview metrics; authenticated. |
| Products | `/products`, edit, update/delete/quick-override | products, categories, brands | Edit/delete/price override/status; auth + CSRF writes. |
| Import | `/import`, POST `/import/csv`, `/import/url` | products, brands/categories | CSV and URL imports distinct from supplier sync. |
| Supplier sync | `/sync`, POST `/test`, `/trigger`, `/purge-and-sync`, `/seed-backup` | sync_runs, products, settings | Test/run feed, destructive purge alias; auth + CSRF. |
| Categories | `/categories`, `/categories/mappings` | categories, supplier_category_map | Categories and supplier mappings. |
| Brands | `/brands`, bulk-upload/update | brands and files | Brand/logo management. |
| Orders | `/orders`, detail/invoice/update/verify-advance/delete | orders, order_items | Status/shipping/advance verification; no gateway refund integration. |
| WhatsApp | `/whatsapp-orders` | runtime `whatsapp_inquiries`, products | Inquiry listing/create. |
| Export | `/export`, POST download | product/order exports/backups | Data export; customer data exposure depends on access. |
| Banners | `/banners`, POST create/delete | banners | Homepage promotions. |
| Guides | `/guides`, create/edit/delete | posts, authors | Editorial CMS. |
| Content queue | `/queue`, approve/enqueue | ai_queue, products | Queue/review product copy. |
| SEO audit | `/seo-audit`, sitemaps, redirects, log-404 | redirects, log_404, sitemap files | SEO maintenance. |
| Settings | `/settings`, cache-clear, reprice | settings, products | Store/supplier/pricing/display configuration. |
| Auth | login, 2FA, change-password, reauth, logout | users/session | Authentication lifecycle. |

File upload handling exists for logos and CSV/ZIP import. Full per-field validation and role gates require controller-level review; capabilities beyond authenticated session are unknown.

## 7. Database Architecture

Source schemas are `app/database/schema.sql` (MySQL) and `sqlite_schema.sql`; `app/Core/Database.php` has runtime migrations. Standalone schemas declare no FOREIGN KEY constraints; relationships below are logical. MySQL uses InnoDB/utf8mb4, unique keys, query indexes and title FULLTEXT. SQLite defines fewer indexes.

| Table | Purpose / key columns | PK and indexes | Logical references |
|---|---|---|---|
| `categories` | Hierarchy, slug/name, SEO, active/sort/count | id; unique slug; parent, active/sort | parent self; products.category_id; mapping.site_category_id |
| `brands` | Supplier/site brand, logo/SEO/active | id; unique slug; supplier ID, active | products.brand_id |
| `products` | Catalog, supplier IDs/SKU/title/prices/status/images/descriptions/specs/SEO/publish/hash | id; unique slug/supplier_id; category/brand/status/source/price/date; FULLTEXT title | categories, brands, images, order items, daily hits, AI queue |
| `supplier_category_map` | Supplier category/subcategory → site category | id; composite lookup indexes | categories |
| `product_images` | URL/local path/alt/order/primary | id; product/primary indexes | products |
| `orders` | Customer/shipping snapshot, amounts, payment/status/tracking/IP/UA | id; unique order number; phone/status/date | order_items |
| `order_items` | Product snapshot/title/SKU/price/quantity/total | id; order/product indexes | orders, optional products |
| `banners` | Artwork, timing, link, active ordering | id; active/sort | — |
| `pages` | Static/policy CMS and SEO | id; unique slug | — |
| `authors` | Guide author profile | id; unique slug | posts |
| `posts` | Buying guides, content/status/metadata | id; unique slug; status | authors |
| `redirects` | Source/target/status/hit data | id; unique source | — |
| `log_404` | URL/referrer/request telemetry/hits | id; URL prefix and hits | — |
| `settings` | Key/value configuration/group | key PK | Values may include integration secrets |
| `daily_hits` | Product daily views/cart/WhatsApp/order counts | composite date + product PK | products |
| `sync_runs` | Sync status/counts/error/log | id; started index | — |
| `users` | Admin hash/role/TOTP/lockout/login | id; unique email | audit_log |
| `audit_log` | Admin action/entity/details/IP | id; user/action/date | users |
| `ai_queue` | Product rewrite state/input/output/error | id; unique product; status | products |
| `whatsapp_inquiries` | Runtime-created inquiry events, absent from standalone SQL | runtime id/date index | optional products |

MySQL columns and types follow. Each table's first field listed as `id` is unsigned auto-increment INT primary key unless stated; nullable/default details are in the schema source. `settings.key` is VARCHAR primary key; `daily_hits` has composite primary key.

| Table | Declared columns and MySQL types |
|---|---|
| categories | `id` INT UNSIGNED, `parent_id` INT UNSIGNED NULL, `slug` VARCHAR(150), `name` VARCHAR(150), `intro_html` TEXT, `meta_title` VARCHAR(255), `meta_description` VARCHAR(400), `target_keyword` VARCHAR(255), `sort_order` INT, `pinned` TINYINT(1), `is_active` TINYINT(1), `product_count` INT UNSIGNED, `created_at`/`updated_at` DATETIME |
| brands | `id` INT UNSIGNED, `supplier_brand_id` VARCHAR(50), `name`/`slug` VARCHAR(150), `logo_url` VARCHAR(500), `intro_html` TEXT, SEO fields VARCHAR(255/400), `is_active` TINYINT(1), timestamps |
| products | `id` INT UNSIGNED, `source` ENUM, `source_name` VARCHAR(100), `supplier_id` VARCHAR(50), `sku` VARCHAR(100), `slug` VARCHAR(350), `title` VARCHAR(500), category/brand IDs INT UNSIGNED, subcategory VARCHAR(255), prices DECIMAL(12,2), `status` TINYINT, `stock_status` VARCHAR(20), image URLs VARCHAR(500/1000), supplier/public descriptions LONGTEXT, short description TEXT, features/specs/FAQ JSON, SEO VARCHAR(255/400), content state ENUM, flags TINYINT, popularity INT UNSIGNED, supplier link VARCHAR(1000), hash CHAR(32), last_seen/timestamps DATETIME |
| supplier_category_map | IDs INT UNSIGNED, supplier category/subcategory IDs VARCHAR(50), titles VARCHAR(255), site category INT UNSIGNED, auto_rule VARCHAR(255), timestamps |
| product_images | IDs INT UNSIGNED, product_id INT UNSIGNED, url VARCHAR(1000), local_path VARCHAR(500), alt_text VARCHAR(300), sort_order INT, is_primary TINYINT(1), created_at DATETIME |
| orders | IDs INT UNSIGNED, order_number VARCHAR(50), customer name/email/phone VARCHAR, city VARCHAR(100), address/notes TEXT, totals DECIMAL, payment_method VARCHAR(50), status ENUM, courier/tracking VARCHAR, flags/IP/user-agent, timestamps |
| order_items | IDs/order/product INT UNSIGNED, product title VARCHAR(500), SKU VARCHAR(100), prices DECIMAL(12,2), quantity INT UNSIGNED |
| banners | IDs, title/subtitle, desktop/mobile image and link VARCHAR, button/alt, sort INT, date window DATETIME, active flag, timestamps |
| pages | IDs, slug/title VARCHAR, content LONGTEXT, SEO VARCHAR, active, timestamps |
| authors | IDs, name/slug, bio TEXT, avatar/SEO VARCHAR, timestamps |
| posts | IDs, slug/title, author INT UNSIGNED, image VARCHAR, excerpt TEXT, content LONGTEXT, status ENUM, SEO VARCHAR, publish/timestamps |
| redirects | IDs, source/target VARCHAR(500), status SMALLINT, hits INT UNSIGNED, last-hit/created DATETIME |
| log_404 | id INT UNSIGNED, URL/referrer/resolved VARCHAR(500), IP VARCHAR(45), UA VARCHAR(500), hits INT UNSIGNED, last-seen DATETIME |
| settings | key VARCHAR(100) PK, value LONGTEXT, description VARCHAR(255), group VARCHAR(50), updated DATETIME |
| daily_hits | date DATE, product_id INT UNSIGNED, counters INT UNSIGNED |
| sync_runs | IDs/counts INT UNSIGNED, start/finish DATETIME, status ENUM, error TEXT, log LONGTEXT |
| users | IDs INT UNSIGNED, name/email VARCHAR, password_hash VARCHAR(255), role ENUM, TOTP VARCHAR(64), flags/counters, lock/login timestamps/IP, timestamps |
| audit_log | IDs, user INT UNSIGNED, action/entity VARCHAR, details JSON, IP VARCHAR(45), created DATETIME |
| ai_queue | IDs/product INT UNSIGNED, status ENUM, attempts TINYINT, raw/output JSON, error TEXT, timestamps |

Runtime migrations add order advance fields, user 2FA/lockout/reauth fields, brand local/dark logo and featured fields, audit user-agent, and `whatsapp_inquiries`. Production schema parity is unknown.

### ER diagram
```mermaid
erDiagram
 CATEGORIES ||--o{ CATEGORIES : parent
 CATEGORIES ||--o{ PRODUCTS : categorizes
 BRANDS ||--o{ PRODUCTS : brands
 PRODUCTS ||--o{ PRODUCT_IMAGES : has
 PRODUCTS ||--o{ ORDER_ITEMS : snapshot_of
 ORDERS ||--|{ ORDER_ITEMS : contains
 AUTHORS ||--o{ POSTS : writes
 PRODUCTS ||--o{ DAILY_HITS : tracks
 PRODUCTS ||--o| AI_QUEUE : rewrite
 PRODUCTS ||--o{ WHATSAPP_INQUIRIES : inquiry
 CATEGORIES ||--o{ SUPPLIER_CATEGORY_MAP : maps
 USERS ||--o{ AUDIT_LOG : performs
```

These links are conceptual; SQL declares no FKs. `supplier_id` is unique but nullable; SKU is not unique. No variant, payment transaction, inventory ledger, manufacturer, coupon or discount table exists in declared schema. Availability is denormalized in product status fields. `product_images` appears unused by sync. `ai_queue` schema enum includes `draft_ready` while content worker writes `completed`, which can fail under strict MySQL enum handling. MySQL/SQLite definitions and runtime migrations diverge.

## 8. Storefront Architecture

Public routes are server-rendered: homepage, category/brand directories and details, product pages, search, cart, checkout, order summary/invoice/tracking, guides/authors, policy pages, sitemap endpoints and OG images. Search suggestions and beacon tracking are `/api/*` routes. Homepage inspection confirmed category cards, best sellers, new arrivals, brands, guides, COD/delivery text and tracking navigation. Mobile behavior is implemented in templates/assets but was not browser/device tested.

Search/filter/sort/pagination is handled by `SearchService` and category/brand controllers; exact filter options depend on controller parameters. No product comparison route/table was found. Customer registration/login/profile routes and customer table are absent: checkout captures customer details on each order. Cart appears session-based; no account subsystem found.

## 9. Customer and Order Management

Checkout is not a customer account workflow. `orders` holds customer contact/address and totals; `order_items` stores title/SKU/price/quantity snapshots. COD is default payment method; advance amount/verification fields are migration-added. No card gateway, payment transaction model, gateway callbacks, shipping-provider API, or webhook was found. Admin manually maintains courier/tracking fields. Public order summary/invoice/tracking endpoints use order number; unpredictability and customer authorization protections need review.

## 10. API and Route Inventory

All routes are in `app/routes.php`. `{adminBase}` is configurable. Dynamic parameters include `{slug}`, `{id}`, `{order_number}`, `{name}`, `{file}`. Public routes generally do not require authentication; admin reads require `AuthMiddleware`, admin writes require Auth + CSRF (except public checkout/contact use CSRF). Most responses are server-rendered HTML/redirects; search suggestions/beacon are API-like; sitemap and OG image endpoints return XML/image. No OpenAPI document found. Controller code defines detailed parameters and response contracts.

### Public route declarations
- `get('/', HomeController::class::index`
- `get('/best-sellers', HomeController::class::bestSellers`
- `get('/categories', CategoryController::class::index`
- `get('/categories/gaming-accessories', function(): Response {
- `get('/categories/{slug}', CategoryController::class::show`
- `get('/brands', BrandController::class::index`
- `get('/brands/{slug}', BrandController::class::show`
- `get('/products/{slug}', ProductController::class::show`
- `get('/images/og/product/{id}', ProductController::class::ogImage`
- `get('/api/og-image/product/{id}', ProductController::class::ogImage`
- `get('/search', SearchController::class::index`
- `get('/api/search-suggestions', SearchController::class::suggestions`
- `post('/api/beacon', BeaconController::class::track`
- `get('/api/beacon', BeaconController::class::track`
- `get('/cart', CartController::class::index`
- `post('/cart/add', CartController::class::add`
- `post('/cart/update', CartController::class::update`
- `post('/cart/remove', CartController::class::remove`
- `get('/checkout', CheckoutController::class::index`
- `post('/checkout/place-order', CheckoutController::class::placeOrder [middleware]
- `get('/order/summary/{order_number}', OrderController::class::summary`
- `get('/order/invoice/{order_number}', OrderController::class::invoice`
- `get('/track-order', OrderController::class::track`
- `get('/guides', GuideController::class::index`
- `get('/guides/usb-c-cable-buying-guide-charging-speed-data-transfer-and-compatibility-explained', function(): Response {
- `get('/guides/{slug}', GuideController::class::show`
- `get('/author/{slug}', GuideController::class::author`
- `get('/about', PageController::class::about`
- `get('/about-us', function(): Response {
- `get('/contact', PageController::class::contact`
- `get('/contact-us', function(): Response {
- `post('/contact', PageController::class::sendContact [middleware]
- `get('/shipping-and-delivery', PageController::class::shipping`
- `get('/returns-and-refunds', PageController::class::returns`
- `get('/editorial-and-pricing-policy', PageController::class::editorial`
- `get('/faq', PageController::class::faq`
- `get('/privacy-policy', PageController::class::privacy`
- `get('/disclaimer', PageController::class::disclaimer`
- `get('/terms-and-conditions', PageController::class::terms`
- `get('/cookie-policy', PageController::class::cookie`
- `get('/sitemap', PageController::class::sitemap`
- `get('/sitemap.xml', SeoController::class::index`
- `get('/sitemap-products.xml', SeoController::class::products`
- `get('/sitemap-products-1.xml', SeoController::class::products1`
- `get('/sitemap-products-2.xml', SeoController::class::products2`
- `get('/sitemap-products-3.xml', SeoController::class::products3`
- `get('/sitemap-categories.xml', SeoController::class::categories`
- `get('/sitemap-brands.xml', SeoController::class::brands`
- `get('/sitemap-guides.xml', SeoController::class::guides`
- `get('/sitemap-pages.xml', SeoController::class::pages`
- `get('/sitemaps/{name}', SeoController::class::submap`
- `get('/BingSiteAuth.xml', SeoController::class::bingSiteAuth`
- `get('/bingsiteauth.xml', SeoController::class::bingSiteAuth`
- `get('/images/{file}', function(string $file): Response {
- `get("/{$adminBase}/login", AdminAuthController::class::showLogin`
- `post("/{$adminBase}/login", AdminAuthController::class::login [middleware]
- `get("/{$adminBase}/2fa/setup", AdminAuthController::class::show2faSetup`
- `post("/{$adminBase}/2fa/setup", AdminAuthController::class::process2faSetup [middleware]
- `get("/{$adminBase}/2fa/verify", AdminAuthController::class::show2faVerify`
- `post("/{$adminBase}/2fa/verify", AdminAuthController::class::process2faVerify [middleware]
- `post("/{$adminBase}/logout", AdminAuthController::class::logout [middleware]
- `post("/{$adminBase}/logout-all", AdminAuthController::class::logoutAllDevices [middleware]
- `get("/{$adminBase}/change-password", AdminAuthController::class::showChangePassword`
- `post("/{$adminBase}/change-password", AdminAuthController::class::changePassword [middleware]
- `get("/{$adminBase}/reauth", AdminAuthController::class::showReauth`
- `post("/{$adminBase}/reauth", AdminAuthController::class::processReauth [middleware]
- `get("/{$adminBase}", AdminDashboardController::class::index, $adminMw`
- `get("/{$adminBase}/products", AdminProductController::class::index, $adminMw`
- `get("/{$adminBase}/products/{id}/edit", AdminProductController::class::edit, $adminMw`
- `post("/{$adminBase}/products/{id}", AdminProductController::class::update, $adminCsrfMw`
- `post("/{$adminBase}/products/{id}/delete", AdminProductController::class::destroy, $adminCsrfMw`
- `post("/{$adminBase}/products/quick-override", AdminProductController::class::quickOverride, $adminCsrfMw`
- `get("/{$adminBase}/import", AdminImportController::class::index, $adminMw`
- `post("/{$adminBase}/import/csv", AdminImportController::class::importCsv, $adminCsrfMw`
- `post("/{$adminBase}/import/url", AdminImportController::class::importUrl, $adminCsrfMw`
- `get("/{$adminBase}/categories", AdminCategoryController::class::index, $adminMw`
- `post("/{$adminBase}/categories", AdminCategoryController::class::store, $adminCsrfMw`
- `get("/{$adminBase}/categories/mappings", AdminCategoryController::class::mappings, $adminMw`
- `post("/{$adminBase}/categories/mappings", AdminCategoryController::class::updateMapping, $adminCsrfMw`
- `get("/{$adminBase}/brands", AdminBrandController::class::index, $adminMw`
- `post("/{$adminBase}/brands/bulk-upload", AdminBrandController::class::bulkUpload, $adminCsrfMw`
- `post("/{$adminBase}/brands/{id}", AdminBrandController::class::update, $adminCsrfMw`
- `get("/{$adminBase}/orders", AdminOrderController::class::index, $adminMw`
- `get("/{$adminBase}/orders/{id}", AdminOrderController::class::show, $adminMw`
- `get("/{$adminBase}/orders/{id}/invoice", AdminOrderController::class::invoice, $adminMw`
- `post("/{$adminBase}/orders/{id}", AdminOrderController::class::update, $adminCsrfMw`
- `post("/{$adminBase}/orders/{id}/verify-advance", AdminOrderController::class::verifyAdvance, $adminCsrfMw`
- `post("/{$adminBase}/orders/{id}/delete", AdminOrderController::class::destroy, $adminCsrfMw`
- `post("/{$adminBase}/orders/bulk-delete", AdminOrderController::class::bulkDelete, $adminCsrfMw`
- `get("/{$adminBase}/whatsapp-orders", AdminWhatsAppOrderController::class::index, $adminMw`
- `post("/{$adminBase}/whatsapp-orders/create", AdminWhatsAppOrderController::class::create, $adminCsrfMw`
- `get("/{$adminBase}/export", AdminExportController::class::index, $adminMw`
- `post("/{$adminBase}/export/download", AdminExportController::class::download, $adminCsrfMw`
- `get("/{$adminBase}/banners", AdminBannerController::class::index, $adminMw`
- `post("/{$adminBase}/banners", AdminBannerController::class::store, $adminCsrfMw`
- `post("/{$adminBase}/banners/{id}/delete", AdminBannerController::class::delete, $adminCsrfMw`
- `get("/{$adminBase}/guides", AdminGuideController::class::index, $adminMw`
- `get("/{$adminBase}/guides/create", AdminGuideController::class::create, $adminMw`
- `post("/{$adminBase}/guides", AdminGuideController::class::store, $adminCsrfMw`
- `get("/{$adminBase}/guides/{id}/edit", AdminGuideController::class::edit, $adminMw`
- `post("/{$adminBase}/guides/{id}", AdminGuideController::class::update, $adminCsrfMw`
- `post("/{$adminBase}/guides/{id}/delete", AdminGuideController::class::delete, $adminCsrfMw`
- `get("/{$adminBase}/queue", AdminContentQueueController::class::index, $adminMw`
- `post("/{$adminBase}/queue/approve/{id}", AdminContentQueueController::class::approve, $adminCsrfMw`
- `post("/{$adminBase}/queue/bulk-approve", AdminContentQueueController::class::bulkApprove, $adminCsrfMw`
- `post("/{$adminBase}/queue/bulk-enqueue", AdminContentQueueController::class::bulkEnqueue, $adminCsrfMw`
- `get("/{$adminBase}/seo-audit", AdminSeoAuditController::class::index, $adminMw`
- `get("/{$adminBase}/seo-audit/sitemaps", AdminSeoAuditController::class::sitemaps, $adminMw`
- `post("/{$adminBase}/seo-audit/sitemaps/regenerate", AdminSeoAuditController::class::regenerateSitemaps, $adminCsrfMw`
- `get("/{$adminBase}/seo-audit/redirects", AdminSeoAuditController::class::redirects, $adminMw`
- `post("/{$adminBase}/seo-audit/redirects", AdminSeoAuditController::class::storeRedirect, $adminCsrfMw`
- `post("/{$adminBase}/seo-audit/redirects/{id}/delete", AdminSeoAuditController::class::deleteRedirect, $adminCsrfMw`
- `get("/{$adminBase}/seo-audit/log-404", AdminSeoAuditController::class::log404, $adminMw`
- `post("/{$adminBase}/seo-audit/log-404/clear", AdminSeoAuditController::class::clear404, $adminCsrfMw`
- `get("/{$adminBase}/sync", AdminSyncController::class::index, $adminMw`
- `post("/{$adminBase}/sync/test", AdminSyncController::class::test, $adminCsrfMw`
- `post("/{$adminBase}/sync/trigger", AdminSyncController::class::trigger, $adminCsrfMw`
- `post("/{$adminBase}/sync/seed-backup", AdminSyncController::class::seedFallback, $adminCsrfMw`
- `post("/{$adminBase}/sync/purge-and-sync", AdminSyncController::class::purgeAndSync, $adminCsrfMw`
- `get("/{$adminBase}/settings", AdminSettingsController::class::index, $adminMw`
- `post("/{$adminBase}/settings", AdminSettingsController::class::update, $adminCsrfMw`
- `post("/{$adminBase}/settings/cache-clear", AdminSettingsController::class::cacheClear, $adminCsrfMw`
- `post("/{$adminBase}/settings/reprice", AdminSettingsController::class::reprice, $adminCsrfMw`

### Admin route declarations

### Scheduled jobs, workers and webhooks

| File | Purpose | Schedule / trigger |
|---|---|---|
| `app/cron/sync.php` | Supplier sync, lock-protected | Header says hourly; actual schedule unknown. |
| `app/cron/queue_runner.php` | Consumes `request_sync_now` and runs sync | Header says every minute; actual schedule unknown. |
| `app/cron/image_worker.php` | Processes up to 40 images | External cron schedule unknown. |
| `app/cron/content_worker.php` | Processes up to 10 pending content jobs | Schedule unknown. |
| `app/cron/nightly_popularity.php` | Recalculates popularity | Header says nightly; schedule unknown. |

No webhook endpoint found. `.cpanel.yml` documents deployment copy/chmod tasks, not cron provisioning.

## 11. Security Audit

### Confirmed issues

1. **Critical — committed credentials/fallbacks.** `app/config.php`, `app/config.sample.php`, `SupplierSyncService::resolveToken()` and `app/Core/Database.php` contain credential literals/fallback behavior. Values are omitted. Rotate any live-equivalent secret and remove from repository history; this audit does not edit them.
2. **Critical — outbound TLS verification disabled** for supplier feed, connection test and IP diagnostic. Credentials/feed can be intercepted.
3. **High — diagnostic response exposure.** `testConnection()` returns token preview and response snippet; `SyncController::test()` interpolates supplier text and cURL details into admin flash. Error handling may include response fragments.
4. **High — configurable URL/redirect trust.** Supplier URL and admin URL import follow redirects; destination/scheme restrictions are not evident. SSRF exposure depends on settings authorization and server egress.
5. **High — role gates unverified.** Schema defines owner/staff but route middleware checks authentication only. Confirm staff privileges are intentionally identical.
6. **Medium — public order identifier routes.** Summary/invoice take order number; verify unguessability and personal-data authorization. No exploitation attempted.
7. **Medium — obfuscated admin route is not authorization.** Login exists but route secrecy should not be treated as access control.
8. **Medium — CSRF coverage varies.** Admin writes generally use CSRF; cart mutation routes lack explicit CSRF middleware, while checkout placement uses it.
9. **Medium — image download bounds.** Image processing follows redirects without evident byte/dimension ceilings before GD parsing.
10. **Medium — exports and settings are sensitive.** Export may include customer data; retention/download logging not established.

### Positive controls observed

- `password_verify`/`password_hash`; session cookie HttpOnly, SameSite Strict, Secure when HTTPS detected; admin idle/absolute expiration and session regeneration.
- State-changing admin forms generally use CSRF; database wrapper uses prepared statements.
- Supplier HTML sanitizer and global `e()` output escaping helper.
- CSP, frame/content-type/referrer protections and HTTPS HSTS; checkout/contact file-based rate limits.

Exploitability was not tested. Production config, HTTPS proxy detection, server permissions/runtime and secret controls are unknown.

## 12. SEO and Performance

Code includes canonical/hreflang, metadata/OpenGraph in `layouts/main.php`, product schema in `SeoService`, breadcrumb partial, sitemap service/files, robots.txt, redirects/404 telemetry, paginated category/brand/search views, image alt fields, WebP generation, cache service and cache headers. Category filter/sort canonicalization exists; query duplicate handling elsewhere needs review. `.htaccess` contains canonical redirects, compression/cache/security rules. No Core Web Vitals or load testing was performed. Potential bottlenecks: synchronous full-feed import in admin request, sitemap regeneration after sync, search queries and filesystem cache/locks; profile production before changes.

## 13. System Workflow Diagrams

### 1. Supplier feed to storefront
```mermaid
flowchart LR
 API[Computer Zone feed] --> Fetch[Fetch with retries]
 Fetch --> Validate[Validate status and Products]
 Validate --> Map[Map fields, category, brand, price, hash]
 Map --> Upsert[(Products / brands / categories)]
 Upsert --> Missing[Deactivate absent supplier IDs]
 Upsert --> Commit[Transaction commit]
 Commit --> Cache[Flush cache and generate sitemaps]
 Cache --> Storefront[Server-rendered pages]
```
### 2. Product image processing
```mermaid
flowchart LR
 Feed[ProductImage] --> URL[(products.primary_image_url)]
 URL --> Worker[image_worker]
 Worker --> Download[ImageProcessor fetch/decode]
 Download --> Derivatives[WebP 400 / 800 / 1200]
 Derivatives --> Disk[app/storage/images]
 Disk --> DB[(products image derivative columns)]
 DB --> Page[Product/card templates]
```
### 3. Price and stock update
```mermaid
flowchart LR
 Feed[ProductPrice / ProductStatusId] --> Sync[SupplierSyncService]
 Sync --> Pricing[PricingService + optional override]
 Pricing --> DB[(supplier_price, sell_price, status, stock_status)]
 DB --> Catalog[Storefront]
```
### 4. Admin login
```mermaid
flowchart LR
 Login[POST login + CSRF] --> Verify[password verification / lockout]
 Verify --> TOTP{2FA enabled?}
 TOTP -->|yes| OTP[Verify TOTP]
 TOTP -->|no| Session[Regenerate session]
 OTP --> Session
 Session --> Auth[AuthMiddleware]
 Auth --> Dashboard[Admin dashboard]
```
### 5. Admin product edit
```mermaid
flowchart LR
 Form[Admin form] --> Auth[Auth + CSRF]
 Auth --> Controller[ProductController]
 Controller --> DB[(products)]
 DB --> Cache[Cache invalidation]
 Cache --> Public[Storefront]
```
### 6. Registration/login/account
```mermaid
flowchart LR
 Shopper[Browsing] --> Checkout[Checkout captures details]
 Checkout --> Order[Order record]
 Note[No customer account subsystem found]
```
### 7. Cart and order creation
```mermaid
flowchart LR
 Product[Product card/page] --> Cart[Session cart]
 Cart --> Checkout[Checkout form]
 Checkout --> Validate[Validation, rate limit, CSRF]
 Validate --> Order[(orders + order_items)]
 Order --> Summary[Summary / invoice / tracking]
```
### 8. Order, payment and shipping
```mermaid
flowchart LR
 Order[Order created] --> COD[COD / advance confirmation]
 COD --> Admin[Admin confirms advance and updates status]
 Admin --> Courier[Manual courier/tracking data]
 Courier --> Done[Delivered / returned / cancelled]
```

## 14. Known Issues and Recommended Improvements

### A. Critical
- Remove committed credentials and fallback secrets; rotate active supplier/app secrets and use deployment secret storage.
- Re-enable TLS peer and hostname verification for outbound HTTPS.

### B. High priority
- Stop exposing token previews/upstream snippets in admin messages; use sanitized errors and redacted diagnostics.
- Allowlist supplier/import URLs, restrict schemes/redirect targets and apply egress controls.
- Implement role/capability checks or clarify that staff and owner permissions are identical.
- Reconcile `ai_queue` schema enum with worker-written `completed`; add schema/migration consistency checks.
- Treat purge-and-sync as destructive: it deletes catalog before fetching, so failure leaves products absent.

### C. Medium
- Add foreign keys or documented integrity cleanup; align MySQL/SQLite schemas/migrations.
- Add image failure tracking, download bounds, URL validation and explicit placeholder policy.
- Add CSRF to cart mutations or establish why current behavior is safe.
- Verify order summary/invoice/tracking authorization and enumeration resistance.
- Add provider rate-limit/backoff and pagination handling if supplier contract requires them.
- Clarify multi-image semantics and the apparent unused `product_images` table.
- Move long sync out of web request; persist per-item diagnostics and monitoring/alerts.

### D. Low priority
- Add formal route/API schema, dependency manifests, reproducible build/deploy instructions, cron provisioning and smoke checks.
- Measure Core Web Vitals and query performance on deployment; add indexes after profiling.
- Define retention/access policies for customer IP/UA, exports, 404/audit logs and backups.

No recommendations were implemented.

## 15. Unknown and Unverified Information

- Live deployment code/version, production DB/config/schema/data may differ from checkout.
- Public inspection covered homepage only; no admin login, checkout submission, order creation, API sync or production mutation was performed.
- Supplier contract, response guarantees, official limits, pagination, credential lifecycle and separate detail endpoints are unverified with provider documentation.
- Actual cron schedules, cPanel/PHP versions/extensions, backup routine, storage exposure/permissions, proxy TLS setup and monitoring are unknown.
- AI provider/configuration is not established from reviewed code.
- Full controller validation, upload validation, role permissions, route response contracts and customer-data authorization need deeper review.
- Exact production columns/indexes are unknown; schema files and migrations differ.
- No browser/device test, tests, benchmark, vulnerability scan or exploitation was run.

## 16. Complete Source File Reference Index

| Concern | Files |
|---|---|
| Entry/config/routing | `index.php`, `router.php`, `app/bootstrap.php`, `app/config.php`, `app/config.sample.php`, `app/routes.php`, `.htaccess`, `.cpanel.yml` |
| Core | `app/Core/Router.php`, `Request.php`, `Response.php`, `View.php`, `Database.php`, `Cache.php`, `Session.php`, `Security.php`, `RateLimiter.php`, `Middleware/AuthMiddleware.php`, `CsrfMiddleware.php`, `SecurityHeadersMiddleware.php` |
| Supplier/pricing | `app/Services/SupplierSyncService.php`, `PricingService.php`, `app/Admin/SyncController.php`, `ImportController.php`, `app/cron/sync.php`, `queue_runner.php` |
| Images | `app/Services/ImageProcessor.php`, `app/cron/image_worker.php`, product-card and product views |
| Catalog/search | Home/Product/Category/Brand/Search/Cart controllers; `app/Services/SearchService.php` |
| Checkout/orders | Checkout/Order controllers, `app/Admin/OrderController.php`, schema files |
| Admin/auth | `app/Admin/*Controller.php`, AuthMiddleware, admin layout and `app/Views/admin/**` |
| SEO/content | SeoService, SitemapService, AiRewriteService, PopularityService, SeoController, GuideController, content/popularity workers, sitemap/robots files |
| Data schemas | `app/database/schema.sql`, `sqlite_schema.sql`, seed files, `app/Core/Database.php` migrations |
| Tests/fixtures | `tests/*.php`, `tools/mock_supplier/server.php`, `generate_products.php`, `products.json` (not executed) |

## Verification Record

- Existing application files were read only. The only created file is `MULTANTECH_COMPLETE_TECHNICAL_AUDIT.md`.
- No production API, import, sync, order, payment, admin mutation or database query was triggered.
- No credentials or customer records appear in this report.
- Local SQLite data/backups were not opened; only schema source was reviewed.
- Repository configuration contains credential literals; report values are intentionally omitted.
