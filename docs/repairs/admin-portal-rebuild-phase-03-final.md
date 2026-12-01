# Admin portal rebuild — phase 03 final

Date: 2026-12-01

## Completion summary

The phase 1 shell/dashboard and phase 2 management modules remain in place. This phase adds a versioned backup center, a validated preview-first backup restore path, protected file streaming, and a new restore regression test. The old quick-export button now opens the backup center so a customer-data archive is never created from an ambiguous modal.

The nine primary sections remain Dashboard, Orders, Products, Banners and Promos, Articles, Export Data, Upload Data, Settings, and Supplier Sync. Their controllers use the existing application services and database; the earlier phase reports describe their module behavior and integration matrix.

## Export format and controls

- A full business backup is a ZIP with `manifest.json` and one JSON array per allow-listed dataset under `data/`. It uses format `multantech-store-backup`, version 1, a UTC creation time, dataset descriptions and counts, and SHA-256 hashes.
- The archive contains categories, brands, products, product gallery metadata, orders and order items, banners, articles and authors, redirects, supplier category mappings, and an allow-list of non-secret storefront settings. Order data includes customer contact/address details and payment/order history. IP addresses and user agents are omitted.
- Passwords, admin accounts, sessions, authentication data, audit logs, supplier/API credentials, AI keys, security settings, and other settings outside the explicit allow-list are excluded. Product gallery rows retain their URLs and ordering; local image files are not included in this format.
- Export requires the authenticated admin route, CSRF, and recent password re-authentication. ZIPs are built in private storage outside the document root, use unpredictable names, stream without loading the archive into the response body, use no-store/nosniff headers, and are deleted after sending. A later backup-center visit removes abandoned export files older than one hour.
- The implementation requires PHP `ZipArchive`. The current development PHP runtime does not have that extension, so the interface disables ZIP actions and the export service fails closed with an operator-facing message. No real ZIP was generated or verified in this environment.

## Import and restore behavior

- The supported restore type is only the documented version 1 MultanTech ZIP. The upload is limited to 100 MB and validated without extraction: exact archive entry names, no duplicate/unexpected paths, supported version, all required datasets, record counts, JSON shape, SHA-256 checks, archive/file counts, total uncompressed size, and compression ratio are checked.
- Upload and restore are separate authenticated, CSRF-protected POSTs. The uploaded archive is staged outside the public directory under a random session-bound token. The preview is read-only, shows per-dataset add/update/skip counts, invalid records, and missing relationships. Staged uploads expire after 30 minutes and are removed on later import-page visits.
- Restore is additive. Products match by supplier ID, with exact slug as the stable fallback when no supplier ID exists; a title is never used by itself. Categories, brands, and articles match by slug; orders by order number; settings by key; other linked rows use their stored IDs. Numeric ID collisions are remapped and dependent product/order references follow the remapping. Existing products and order history are skipped, preserving manual price overrides and other existing catalog edits. No rows are deleted.
- Only allow-listed storefront settings may be updated. Before any such update, the service creates and validates a full private pre-import backup; if ZIP support, storage, or validation fails, the database transaction does not start. Verified pre-import backups are retained privately for seven days.
- Database writes use a transaction. HTML is sanitized, external image/link schemes are restricted to HTTPS, site paths reject traversal, and credential/security settings are never imported. After commit, the controller strictly flushes page caches and regenerates sitemaps; any refresh problem is reported separately from the committed restore.
- Local image files are not part of format v1. Gallery/media paths are not extracted from the archive, and filesystem hints are cleared on imported gallery rows. The interface states this before restore. Administrators should keep the source media separately and review images after restoring to another installation.
- The existing product CSV importer and product-page importer remain separate tools; they are not ZIP restore formats. CSV columns are `title` and `price` (required), with `sku`, `image_url`, and `description` optional. Arbitrary spreadsheets and ZIPs are not accepted as CSV imports.

## Storefront integration review

| Area | Verified path / result |
|---|---|
| Products | Product editing and publication, price override, stock status, supplier mapping, cache invalidation, gallery behavior, and public product/category reads are covered by `AdminModulesTest`, `ProductGalleryTest`, `Day02RepairTest`, and `StoreSettingsTest`. Restored product/category/brand reads also pass through public controllers in `StoreRestoreTest`. |
| Orders | Listing, status, invoice/detail behavior, protected customer data, and transactional deletion are covered by `OrderDeletionTest` and `AdminModulesTest`. Restore keeps order snapshots and their product/order references. |
| Banners | Admin mutations invalidate the homepage cache; existing homepage read and schedule behavior are covered in `AdminModulesTest`. |
| Articles | Published/draft visibility, sanitized content, featured image alt text, redirects/cache/sitemap behavior are covered in `AdminModulesTest`. |
| Settings and checkout | Delivery, free-delivery threshold, price rules, cart and checkout consumers are covered by `StoreSettingsTest`. Restore only handles the named non-secret settings allow-list. |
| Supplier sync | `SyncTest` uses a local 991-product fixture and verifies matching, idempotency, manual overrides, invalid rows, and truncated-feed protection. It does not call the live supplier. The inspected feed provides one image and availability states, not numeric quantities or a gallery feed. |

Earlier phase reports contain the broader module matrix, dashboard data sources, and supplier field/credential review. No production orders, live API, real synchronization, production database, or production migration were accessed.

## Visual, security, and database review

- No browser automation or browser tool was available in this session. I did not claim a rendered desktop/tablet/mobile browser inspection. Static responsive/reduced-motion rules and the existing responsive shell were inspected; `AdminDashboardSmokeTest` checks mobile CSS/layout hooks. Manual rendered checks are still needed before deployment.
- Admin routes use the existing authentication middleware; backup upload, restore, and export POSTs also use CSRF middleware. Export requires recent re-authentication. Download filenames are sanitized, the private file is streamed, and sensitive error details are logged server-side rather than shown in the admin page.
- The restore format allow-lists every inserted column and does not include users or credentials. It does not extract uploads to public paths. URL/HTML validation and prepared SQL protect imported content and queries.
- No schema or migration changes were introduced in phase 03. SQLite restore behavior passed. MySQL-specific deployment behavior is supported by the shared PDO/backtick SQL layer and runtime-added order fields, but an actual MySQL server was not available for this verification.
- ZIP archive generation/validation and ZIP attack cases could not be exercised because PHP `ZipArchive` is absent. The validator and fail-closed behavior are implemented; enable the extension and run the archive-focused cases in staging before production use.

## Verification results

Passed on disposable SQLite databases and local fixtures:

- `AdminPortalPhase1Test.php`
- `AdminDashboardSmokeTest.php` — 41/41
- `AdminModulesTest.php`
- `ProductGalleryTest.php`
- `Day02RepairTest.php`
- `StoreSettingsTest.php`
- `SyncTest.php`
- `OrderDeletionTest.php`
- `CriticalSecurityRemediationTest.php`
- `StoreRestoreTest.php` — preview is read-only, ID collisions and relationships remap, unsafe HTML/URLs are handled, repeat import is idempotent, store reads work, CSRF route wiring and one-use streaming are checked, and missing ZIP support/pre-backup failure stops safely.

The repository master runner `tests/run_all_tests.php` passed 4 of its 5 component suites. Its `SeoTest.php` failed because the test excludes `status = 2` from its expected count while the current `SitemapService` intentionally includes published out-of-stock product pages. I did not change that existing sitemap policy to make the old assertion pass. The sitemap files generated by the test runs were returned to their original repository contents.

PHP syntax checks passed for all changed PHP files. `git diff --check` reported no whitespace errors; Git printed only expected LF/CRLF normalization notices. Tests ran on disposable SQLite database files; no fixture database or image outputs from the final run remain.

## Remaining deployment steps and limits

1. Enable PHP `ZipArchive`; set hosting `upload_max_filesize` and `post_max_size` to at least 100 MB and confirm private temp/storage capacity.
2. In a staging copy with ZIP support, verify archive creation, checksums/counts, malicious/corrupt/oversized archive rejection, failed transaction rollback, settings pre-backup retention, and a restore followed by public reads.
3. Keep media files separately for phase 03 format v1 and manually check media after a cross-install restore.
4. Perform rendered desktop and mobile checks in a browser before deployment.
5. Review the reported SEO test expectation against the chosen out-of-stock sitemap policy. No production import, migration, deployment, commit, or push was performed.
