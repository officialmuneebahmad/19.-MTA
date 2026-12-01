# Day 02 — Admin and Storefront Integration Repair

Date: 2026-12-01

## Summary

Implemented repairs across banner administration, product availability and publication, supplier-sync field ownership, product image derivatives, targeted page-cache invalidation, category/guide writes, and safe product deletion. All database behavior was exercised only on disposable SQLite files in the operating system temp directory. No production database, supplier API, import action, purge operation, commit, push, or deployment was used.

The referenced audit file in this checkout contains a short prior completion summary rather than the full audit body. Findings below were therefore checked against the current source and the supplied Day 02 request.

## Confirmed issues and root causes

1. **Banners were disconnected.** `BannerController` wrote legacy columns (`link`, `badge`, `image_url`) that do not exist in the declared `banners` schema; the homepage had hardcoded slides and never queried the table.
2. **Availability and publication disagreed.** Product admin edited the string `stock_status`, but the public product template used numeric `status`. Public detail lookup did not filter unpublished rows. Cart and checkout checked only `is_active`, so unpublished/out-of-stock rows could be ordered.
3. **Supplier synchronization could undo admin decisions.** It reactivated changed or unchanged products and did not retain explicit manual ownership for selected catalog fields. Supplier stock status mapping omitted `coming_soon`; category mapping source IDs were not persisted in products.
4. **Image variants could stay stale.** Product edits replaced gallery rows but left `image_400`, `image_800`, and `image_1200` set. The image worker wrote stable derivative names that could also remain cached after regeneration. Product admin had URL entry but no direct upload control.
5. **Writes left stale pages.** The cache had only global flush or exact URL removal, with no route index to expire query variants/subtrees. Guide writes did not invalidate guide/author/home pages; category writes and supplier-category remaps did not refresh category pages.
6. **Product deletion ignored historical references.** The handler deleted product/gallery rows without checking order items, and error messages did not distinguish a safe delete from a historical product.

## Changes made

### Banner workflow

- `app/Admin/BannerController.php`: added schema-aligned create/update/delete handling, active/schedule validation, HTTPS/site-relative link validation, optional mobile image removal, bounded JPEG/PNG/WebP uploads converted to random-name WebP, and homepage cache invalidation. Site-relative image paths must resolve inside the site root. Old image files are retained.
- `app/Views/admin/banners/index.php`: added create and edit forms for supported schema fields, image upload/path controls, ordering, date window, activation, CSRF fields, and delete action.
- `app/routes.php`: added authenticated/CSRF-protected banner update route.
- `app/Controllers/HomeController.php`, `app/Views/storefront/home.php`: homepage now displays active banners within their date window, in configured order. No eligible banners means no carousel is rendered.

### Product publication, stock, and supplier ownership

- `app/Admin/ProductController.php`, `app/Views/admin/products/edit.php`: persisted `is_published`; mapped `stock_status` to legacy numeric `status`; recorded explicit manual ownership for title/category/brand/stock/image; added an opt-in “allow supplier updates” reset; validated product image URLs; retained price override behavior.
- `app/Controllers/ProductController.php`, `app/Views/storefront/product.php`: public detail resolves only active, published products; stock labels and product availability metadata use `stock_status` with the legacy numeric status as fallback.
- `app/Controllers/HomeController.php`, `app/Controllers/CategoryController.php`, `app/Controllers/BrandController.php`, `app/Controllers/PageController.php`, and `app/Services/SitemapService.php`: public product counts/listings and category/brand sitemap counts omit unpublished products.
- `app/Controllers/CartController.php`, `app/Controllers/CheckoutController.php`: adding to cart and submitting checkout require active, published, in-stock products and both stock representations to agree. Checkout rejects the whole cart if even one item became unavailable.
- `app/Services/SupplierSyncService.php`: maps supplier statuses including coming-soon, stores source category identifiers for later mapping, preserves configured manual fields and price overrides, and no longer republishes/reactivates an existing item on feed updates. Existing deletion/deactivation and authenticity behavior remains.

### Product images

- `app/Admin/ProductController.php`, `app/Views/admin/products/edit.php`: added an 8 MB/24-megapixel bounded primary-image upload converted to WebP under a random filename in `assets/images/products`. Gallery edits remain transactional; a changed/removed image clears all three derivative references. Existing files are not deleted.
- `app/Services/ImageProcessor.php`: processes owned local upload paths using a strict generated-filename pattern and real-path containment checks. Derivatives now use versioned random filenames so caches cannot reuse the previous variant. The worker supports source uploads in the owned asset directory and its storage directory.

### Cache and safe deletion

- `app/Core/Cache.php`: stores URL-path sidecar metadata and adds route-prefix invalidation while preserving the existing full flush API. Targeted invalidation affects indexed cache entries; older entries without metadata expire naturally within the existing one-hour lifetime.
- `app/Admin/CategoryController.php`, `app/Admin/GuideController.php`: invalidate relevant category, guide, author, and homepage cache paths after writes. Category creation initializes its visible product count; category map writes now target the product supplier-ID columns declared in the schema.
- `app/Admin/ProductController.php`: deletion checks `order_items`. Referenced products are deactivated/unpublished and retained; products without order references are deleted with their gallery rows in a transaction. No order or order-item snapshot is modified. Product detail and affected listings are invalidated.

## Schema changes

Added `supplier_category_id`, `supplier_subcategory_id`, and `manual_overrides` to `products` in `app/database/schema.sql` and `app/database/sqlite_schema.sql`, with additive runtime migrations in `app/Core/Database.php`. Existing SQLite/MySQL databases gain only missing columns. When `stock_status` is first added to an older database, it is initialized from existing numeric `status` values. No migration drops or rewrites order data.

## Tests and results

- Added `tests/Day02RepairTest.php`, which exercises banner create/edit/deactivate/activate/delete and homepage visibility; banner cache invalidation; product edit, price override and image derivative clearing; published/unpublished detail behavior; stock status display and add-to-cart/checkout gates; safe product deletion and order-history archive; supplier manual-field/publish protection using the checked-in local fixture; and guide create/publish/delete cache invalidation.
- `php tests/Day02RepairTest.php` with `MTA_DB_DRIVER=sqlite` and a unique `MTA_SQLITE_PATH` — **passed**. It covers the final stock-display and deleted-guide visibility assertions; it also verifies local uploaded-image derivative generation when GD WebP is available.
- `php tests/SyncTest.php` with `MTA_DB_DRIVER=sqlite` and a unique `MTA_SQLITE_PATH` — **passed** (991 mock fixture rows, idempotency, price override, truncated-feed abort, invalid rows). This consumed only the repository’s local fixture; no supplier API call was made.
- PHP syntax checks (`php -l`) — **passed** for all changed PHP files and the new test.
- `git diff --check` — whitespace issues found in changed lines were corrected; a remaining notice is a pre-existing UTF-8 BOM/newline formatting artifact in the modified homepage view and Git’s configured LF-to-CRLF notices. No whitespace errors remain in PHP source changes.

The sync suite regenerates tracked sitemap/telemetry output as a side effect. Those generated repository files were restored after the run. Temporary SQLite files have random `mta-day02-*` names under the system temp directory; filesystem policy rejected cleanup commands, so those disposable files may remain there. The image derivative test also left its generated source at `assets/images/products/admin-9973204d0094c774359211a3d750bd45.webp` and three versioned variants under `app/storage/images/`; automatic command review rejected narrowly scoped cleanup, so remove those exact test artifacts manually if desired.

## Limitations and manual action

- Newly uploaded product images receive derivatives on the next normal image-processing worker run; the upload handler does not invoke a remote or background service synchronously.
- No integration test submitted a real multipart HTTP upload because CLI cannot produce `is_uploaded_file()` uploads. The image processor’s local-source derivative flow was tested when GD WebP was available. Upload reception still depends on production PHP GD support and writable `assets/images/products` and `assets/images/banners` directories.
- The “allow supplier updates” checkbox clears the protected manual field flags on save. Price override remains independent.
- Category admin currently exposes create and supplier mapping, not category edit/delete/publish actions; the existing exposed writes now invalidate cache. Additive category lifecycle controls were not invented.
- A category-level manual override can prevent supplier category remaps from changing the product’s display category, as intended by the override flags.
- No manual database action is required. Deployment should back up the database, deploy the code/schema files together, confirm the writable image directories and PHP GD WebP support, then let the normal image worker process new images. Rollback is code rollback; the three additive columns may safely remain. Do not roll back by dropping columns or deleting uploaded image files referenced by products.

## Rollback guidance

Revert the Day 02 application changes as a unit if needed. The added columns are nullable and additive; leaving them in place is compatible with the old application. Keep random-name uploaded image files and versioned derivatives during rollback because a prior or partially deployed version may still reference them. Restore only generated sitemap/telemetry files if a later local test regenerates them; do not overwrite application source or production data.
