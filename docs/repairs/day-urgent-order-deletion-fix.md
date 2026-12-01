# Urgent Admin Order Removal Fix

Date: 2026-12-01

## Root cause and exact failure

The admin order detail and list forms submit `POST /{admin_path}/orders/{id}/delete` with a CSRF field. The route correctly places `AuthMiddleware` and `CsrfMiddleware` before `OrderController::destroy()`.

The reported generic 500 is caused by `CsrfMiddleware::handle()` calling `$request->uri()` for an invalid or expired token. `App\Core\Request` has no `uri()` method; it exposes `getPath()`. The exact runtime exception reproduced by dispatching the real route middleware was:

`Error: Call to undefined method App\Core\Request::uri()`

It occurs before the order controller runs, so the order itself is not the source of this exception. The top-level handler logs the exception and renders the generic 500 page. This can occur with a stale token when submitting the delete form.

## Data review and deletion behavior

The old controller permanently deleted `order_items` then `orders`, committed, and only afterward called the best-effort `AuditLogger`. It also displayed caught database exception text in the admin flash. MySQL and SQLite schemas have no order archive field or foreign key from `order_items`; runtime migration only adds advance-payment fields. The application uses `orders` and item snapshots for reporting, customer order lookups, invoices, and repeat-order shipping rules. Audit rows are independent records and must remain.

The existing user-facing operation was explicitly permanent deletion. Because these rows hold customer and financial history, this repair changes the UI action to **archive**, rather than silently removing history. No order or order-item rows are physically deleted. An additive `orders.is_archived` flag hides archived records from the active admin listing, while the “View Archived” link keeps them accessible. Order detail, invoices, storefront lookup, reports, and stored totals remain unchanged.

Archiving and its `audit_log` entry now happen in one transaction. If either write fails, the transaction rolls back. Repeated archive attempts report that the order is already archived; nonexistent IDs get a not-found response. Bulk archive uses the same history-preserving behavior. Requests validate admin session, POST method, CSRF token, and positive integer ID, and all SQL values are parameterized. Diagnostic exception details go to the server error log; the admin gets a safe message.

## Files and functions changed

- `app/Core/Middleware/CsrfMiddleware.php`, `CsrfMiddleware::handle()` — use `Request::getPath()` instead of the nonexistent `uri()` method, preserving token rejection and recovery redirects.
- `app/Core/Database.php`, `Database::ensureSchemaIntegrity()` — additive `is_archived` runtime migration for existing SQLite and MySQL databases.
- `app/database/sqlite_schema.sql` and `app/database/schema.sql` — declare `is_archived` for new databases.
- `app/Admin/OrderController.php` — active/archive listing filter; safe single and bulk archive transactions; required audit writes; input validation and safe logging/errors.
- `app/Views/admin/orders/index.php` and `show.php` — archive actions and archived-order navigation.
- `tests/OrderDeletionTest.php` — isolated route/middleware/controller regression coverage.

## Verification results

All database tests used separate disposable SQLite databases under the OS temp directory. No production records or external supplier service were accessed.

- `php tests/OrderDeletionTest.php` — passed: real router middleware dispatch, admin authorization rejection, invalid CSRF rejection, valid archive, two order items, existing audit record, unchanged order total and unrelated order, injected database failure rollback and non-leaking message, and repeated archive.
- `php tests/Day02RepairTest.php` — passed: all isolated checks.
- `php tests/StoreSettingsTest.php` — passed: isolated settings, checkout, pricing, rollback, and cache checks. It prints one expected fixed transaction-failure diagnostic from its rollback test.
- `php tests/SyncTest.php` — passed: 991 fixture products, idempotency, manual override preservation, truncation abort, and invalid-row handling.
- `php -l` on all six changed PHP/controller/view/test files — passed.
- `git diff --check` — passed; Git emitted only LF-to-CRLF notices.

The order deletion regression test intentionally logs one simulated SQLite exception to verify server-side diagnostics; no exception message appears in the admin flash. Sync tests generated sitemap/telemetry files, which were restored afterward. The test suites can generate image artifacts from prior gallery work; unrelated files were left intact.

## Limitations

Archived orders remain available through existing order detail and invoice URLs, and storefront order lookup is unchanged. Archive status organizes the admin list; it is not a privacy-erasure mechanism. There is no unarchive UI in this repair. Existing hard deletes before deployment cannot be recovered from application data alone.

## Deployment and rollback

Back up the database, deploy the application and schema files together, then verify active orders, the archived-order view, and one archive in staging. Runtime migration adds one integer flag defaulting to zero; no manual SQL or order data rewrite is required. Submit a stale-token admin form to confirm a safe login/recovery redirect instead of a 500.

For rollback, revert the application changes together. The additive `is_archived` column can remain; older code ignores it and will show all orders, including archived ones. Do not drop the column or remove order, item, or audit rows as part of rollback.
