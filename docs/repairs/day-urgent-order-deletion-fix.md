# Urgent Admin Order Deletion Fix

Date: 2026-12-01

## Root cause and failure details

The admin order list and detail forms submit POST requests with a CSRF field to the existing order delete routes. Those routes use the authenticated admin and CSRF middleware.

The generic error reported earlier was caused by `CsrfMiddleware::handle()` calling `$request->uri()` for an invalid or expired token. `App\Core\Request` has no `uri()` method; it exposes `getPath()`. The reproduced exception was `Error: Call to undefined method App\Core\Request::uri()`. It occurred before the deletion controller ran. The middleware now calls `getPath()` and still rejects invalid tokens.

The subsequent “delete” action was not deleting orders: the controller changed `is_archived` to 1 and wrote an archive audit event. This is why orders remained in the database after using Delete. Single and bulk actions now perform permanent deletion.

## Data relationships and deletion behavior

The schemas declare no foreign key from `order_items` to `orders`, and application searches found no other order-owned tables. `audit_log` is independent. The delete transaction removes only the selected order’s `order_items` rows and its `orders` row, then adds an audit record containing the order number and item count. Existing audit history is retained. It does not update other orders, customer records, products, or historical totals.

This operation is **permanent deletion**. The detail and list confirmations state that the order and item rows will be permanently deleted and cannot be restored through the application. Repeated deletion receives a not-found message. Bulk deletion validates the entire selected set first; a missing ID means no selected rows are changed. Any database/audit failure rolls back the complete transaction.

The old `is_archived` column and additive schema migration from the prior archive implementation remain harmlessly in the schema, but the order list no longer filters by it and delete actions no longer archive. Previously archived orders are visible in the list and can now be permanently deleted through the same action.

## Security and error handling

Routes remain behind admin authentication and CSRF middleware; controller handlers also verify the session and token. IDs are validated as positive integers. SQL uses bound parameters. Database exceptions are logged server-side and the admin receives a generic actionable failure message without SQL/path details. Audit writes occur inside the same transaction as deletion.

## Files/functions changed

- `app/Admin/OrderController.php` — `destroy()`, `bulkDelete()`, and `recordOrderDeletion()` implement permanent single/bulk deletion, required audit inserts, full-set validation, transaction rollback, and safe messages.
- `app/Views/admin/orders/index.php` and `app/Views/admin/orders/show.php` — label the action as permanent deletion and explain the consequences before submit.
- `tests/OrderDeletionTest.php` — route-level SQLite coverage for single/bulk deletion and security/data-integrity cases.
- The prior middleware correction is in `app/Core/Middleware/CsrfMiddleware.php`: use `Request::getPath()` instead of the missing `uri()` method.

No new schema migration is required for deletion. The prior `is_archived` additive field is retained for compatibility.

## Verification

Each database run used a separate disposable SQLite file under the operating-system temp directory. No production order/customer data or live supplier endpoint was used.

- `php tests/OrderDeletionTest.php` — passed single and bulk permanent deletion, multiple item rows, retained old and new audit entries, unrelated order intact, mixed missing bulk ID causes no partial change, nonexistent/repeated deletion, unauthorized and invalid-CSRF rejection, injected database failure rollback, and safe error message.
- `php tests/Day02RepairTest.php` — passed all isolated checks.
- `php tests/StoreSettingsTest.php` — passed isolated settings, checkout, pricing, rollback, and cache checks; its injected DB failure emits one expected fixed diagnostic.
- `php tests/SyncTest.php` — passed all 991 local fixture products, idempotency, price override preservation, truncation protection, and invalid-row handling.
- `php tests/CriticalSecurityRemediationTest.php` — passed credential, TLS, endpoint, and safe diagnostics checks.
- `php -l` on changed PHP files and views — passed. `git diff --check` — passed with only configured LF/CRLF notices.

The delete test’s SQLite trigger intentionally logs one simulated database failure; the exception text is not returned in the admin flash. Sync-generated sitemap and telemetry outputs were restored.

## Limitations and deployment/rollback

Permanent deletion removes order and item snapshots from application reports and invoices. The audit event records that deletion occurred but does not retain the removed customer or financial snapshot. Take the normal database backup before deployment and use the permanent action only when that history may be removed.

Deploy application changes together and verify single and bulk deletion on disposable staging orders. No manual SQL is needed. Rollback is an application-code rollback; leave the additive `is_archived` column in place. Deleted records can only be restored from a database backup.
