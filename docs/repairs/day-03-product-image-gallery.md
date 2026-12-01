# Day 03 — Multiple Product Images and Product Gallery

Date: 2026-12-01

## Summary

Implemented a product gallery workflow in the existing `product_images` table and added a keyboard-accessible storefront image selector. No schema change was needed. Product edits and supplier synchronization were exercised only against disposable SQLite databases using local files; no production database, live supplier request, deploy, import operation, or commit was used.

The available audit note in this checkout is a short completion summary, not the full original audit body. Supplier image capabilities were checked against the checked-in local fixture and sync implementation. That evidence exposes one `ProductImage` URL per product; it does not establish that the supplier provides alternate images, image ordering, image alt text, or a gallery endpoint. Day 03 therefore treats supplier `ProductImage` as the supplier-owned primary image and keeps additional gallery entries admin-owned.

## Implemented

- Admin product edit now loads and saves a product-scoped gallery, supports up to 12 entries, HTTPS URLs and multiple JPEG/PNG/WebP uploads, editable alt text, primary selection, reorder, replacement, and removal.
- Uploads are checked for PHP upload success, actual image MIME, an 8 MB file limit, and a 24 megapixel limit, then stored as random-name WebP files. The UI also checks browser MIME and size as early feedback; server validation remains authoritative.
- Existing gallery IDs are checked against the current product. A failed or cross-product edit does not overwrite gallery rows.
- Saving updates the product's `primary_image_url` from the selected gallery primary. Existing image derivatives are cleared only when that primary URL changes; retained image files are not deleted.
- Product detail pages render unique gallery URLs, the primary derivative, alt text, responsive thumbnails, and an accessible selected state. Existing product-card image resolution is unchanged.
- Supplier sync consumes only its existing `ProductImage` field. It updates/reuses a supplier-hosted gallery row where possible and preserves other admin gallery rows. Repeated sync does not add duplicate supplier rows.
- Product detail cache is invalidated after product edits through the existing admin update path.

## Verification

- `tests/ProductGalleryTest.php`: disposable SQLite checks passed for URL add, reorder, primary selection, removal, cross-product ID rejection, detail rendering, duplicate URL handling, cache invalidation, and supplier image update preserving an additional admin gallery image.
- `tests/SyncTest.php`: all 991-product local fixture sync checks passed, including idempotency, manual price override preservation, truncation safety, and malformed row handling.
- `tests/Day02RepairTest.php`: all prior repair regression checks passed in a separate disposable SQLite database.
- `php -l` passed on the changed PHP files and `git diff --check` passed. Test-generated sitemap and telemetry changes were restored after the runs.

A successful multipart upload was not simulated from CLI because PHP's `is_uploaded_file()` correctly rejects ordinary local files. The upload handler's validation and storage branch still requires a staging HTTP upload against an environment with GD WebP support to verify end to end. The local supplier fixture test exercised URL metadata only and did not fetch or download supplier images.

## Deployment and rollback

No database migration is required. Deploy the application changes together, confirm PHP GD with WebP support and writable `assets/images/products`, then verify an admin upload through the staging web server before production use. Roll back the application files as a unit if needed. Keep uploaded random-name images and existing gallery rows during rollback because an earlier application version or a partially rolled-back deployment may still reference them.
