<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Admin\OrderController;
use App\Admin\SyncController;
use App\Admin\OrderController as AdminOrderController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\CsrfMiddleware;

function orderDeleteCheck(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}

function orderDeleteRequest(string $path, array $post = []): Request
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $path;
    $_POST = $post;
    $_GET = [];
    $_FILES = [];
    return new Request();
}

$db = Database::getInstance();
$adminPath = mta_admin_path();
$router = new Router();
$router->post($adminPath . '/orders/{id}/delete', [OrderController::class, 'destroy'], [AuthMiddleware::class, CsrfMiddleware::class]);
$router->post($adminPath . '/orders/bulk-delete', [OrderController::class, 'bulkDelete'], [AuthMiddleware::class, CsrfMiddleware::class]);

Session::set('admin_user', ['id' => 9, 'role' => 'owner']);
$csrf = Session::csrfToken();
$db->execute("INSERT INTO orders (order_number,customer_name,customer_phone,city,shipping_address,subtotal,delivery_charge,discount,total,status) VALUES ('OD-VALID','Valid','03000000001','Multan','Test',200,20,0,220,'pending')");
$validId = (int)$db->lastInsertId();
$db->execute("INSERT INTO orders (order_number,customer_name,customer_phone,city,shipping_address,subtotal,delivery_charge,discount,total,status) VALUES ('OD-OTHER','Other','03000000002','Lahore','Keep',300,30,0,330,'pending')");
$otherId = (int)$db->lastInsertId();
$db->execute("INSERT INTO order_items (order_id,product_id,product_title,product_sku,unit_price,quantity,total_price) VALUES (?,NULL,'Snapshot A','A',100,1,100),(?,NULL,'Snapshot B','B',100,1,100)", [$validId, $validId]);
$db->execute("INSERT INTO audit_log (user_id,action,entity_type,entity_id,details,ip_address,created_at) VALUES (9,'order_note','order',?,'existing record','127.0.0.1',CURRENT_TIMESTAMP)", [(string)$validId]);

$dispatch = static fn(int $id, array $post = []) => $router->dispatch(orderDeleteRequest($adminPath . '/orders/' . $id . '/delete', $post));

try {
    $response = $dispatch($validId, ['_csrf_token' => $csrf]);
    orderDeleteCheck($response->getStatusCode() === 302, 'Valid delete route did not redirect (HTTP ' . $response->getStatusCode() . ', Location ' . (string)($response->getHeaders()['Location'] ?? 'none') . ').');
    orderDeleteCheck((int)$db->fetchColumn('SELECT is_archived FROM orders WHERE id=?', [$validId]) === 1, 'Valid order was not archived.');
    orderDeleteCheck((int)$db->fetchColumn('SELECT COUNT(*) FROM order_items WHERE order_id=?', [$validId]) === 2, 'Order item history was not preserved.');
    orderDeleteCheck((float)$db->fetchColumn('SELECT total FROM orders WHERE id=?', [$validId]) === 220.0, 'Historical order total was changed.');
    orderDeleteCheck((int)$db->fetchColumn("SELECT COUNT(*) FROM audit_log WHERE entity_id=? AND action='order_note'", [(string)$validId]) === 1, 'Existing audit record was removed.');
    orderDeleteCheck($db->fetch('SELECT id FROM orders WHERE id=?', [$otherId]) !== null, 'Unrelated order was modified.');

    $db->execute("INSERT INTO orders (order_number,customer_name,customer_phone,city,shipping_address,subtotal,delivery_charge,discount,total,status) VALUES ('OD-BULK-A','Bulk A','03000000003','Multan','Bulk',50,5,0,55,'pending'),('OD-BULK-B','Bulk B','03000000004','Lahore','Bulk',60,6,0,66,'pending')");
    $bulkIds = array_map('intval', array_column($db->fetchAll("SELECT id FROM orders WHERE order_number IN ('OD-BULK-A','OD-BULK-B')"), 'id'));
    $bulkResponse = $router->dispatch(orderDeleteRequest($adminPath . '/orders/bulk-delete', ['_csrf_token' => $csrf, 'order_ids' => array_map('strval', $bulkIds)]));
    orderDeleteCheck($bulkResponse->getStatusCode() === 302, 'Bulk archive route did not redirect successfully.');
    orderDeleteCheck((int)$db->fetchColumn('SELECT COUNT(*) FROM orders WHERE is_archived=1 AND id IN (' . implode(',', array_fill(0, count($bulkIds), '?')) . ')', $bulkIds) === 2, 'Selected orders were not both archived.');
    orderDeleteCheck(str_contains((string)Session::getFlash('success'), '2 of 2'), 'Bulk archive did not report the selected count.');
    $partialBulk = $router->dispatch(orderDeleteRequest($adminPath . '/orders/bulk-delete', ['_csrf_token' => $csrf, 'order_ids' => [(string)$bulkIds[0], '999999']]));
    orderDeleteCheck($partialBulk->getStatusCode() === 302 && (int)$db->fetchColumn('SELECT is_archived FROM orders WHERE id=?', [$bulkIds[0]]) === 1, 'Invalid bulk selection changed an order unexpectedly.');

    $syncController = new SyncController();
    $testResponse = $syncController->test(new \App\Services\SupplierSyncService($db));
    orderDeleteCheck(($testResponse->getHeaders()['Location'] ?? '') === $adminPath . '/sync', 'API connection test controller did not return to sync page.');
    orderDeleteCheck(str_contains((string)Session::getFlash('error'), 'configure the token in protected server settings'), 'API test did not explain the local missing-token failure safely.');

    $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = $adminPath . '/orders'; $_GET = []; $_POST = []; $_FILES = [];
    $indexRequest = new Request();
    $activeList = (new AdminOrderController())->index($indexRequest)->getBody();
    orderDeleteCheck(str_contains($activeList, 'bulkDeleteForm') && !str_contains($activeList, 'name="order_ids[]"'), 'Bulk archive listing does not provide its external form submission fields correctly.');
    $_SERVER['REQUEST_URI'] = $adminPath . '/orders?archived=1'; $_GET = ['archived' => '1'];
    $archivedList = (new AdminOrderController())->index(new Request())->getBody();
    orderDeleteCheck(!str_contains($archivedList, 'id="bulkDeleteForm"') && !str_contains($archivedList, 'class="order-select-cb"') && !str_contains($archivedList, '/orders/3/delete'), 'Archived order rows still expose active archive controls.');

    $missing = $dispatch(999999, ['_csrf_token' => $csrf]);
    orderDeleteCheck($missing->getStatusCode() === 302 && str_contains((string)Session::getFlash('error'), 'not found'), 'Nonexistent order did not return a clear not-found message.');

    Session::remove('admin_user');
    $unauthorized = $dispatch($otherId, ['_csrf_token' => $csrf]);
    orderDeleteCheck(($unauthorized->getHeaders()['Location'] ?? '') === $adminPath . '/login', 'Unauthenticated deletion was not blocked.');
    Session::set('admin_user', ['id' => 9, 'role' => 'owner']);

    $badCsrf = $dispatch($otherId, ['_csrf_token' => 'invalid-token']);
    orderDeleteCheck(($badCsrf->getHeaders()['Location'] ?? '') === $adminPath . '/login', 'Invalid CSRF token was not rejected.');
    orderDeleteCheck($db->fetch('SELECT id FROM orders WHERE id=?', [$otherId]) !== null, 'Invalid CSRF request modified an order.');
    $csrf = Session::csrfToken();
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $adminPath . '/orders/' . $otherId . '/delete';
    $_POST = ['_csrf_token' => $csrf];
    $_GET = [];
    $_FILES = [];

    $db->execute('CREATE TRIGGER fail_order_archive BEFORE UPDATE OF is_archived ON orders BEGIN SELECT RAISE(ABORT, "simulated archive failure"); END');
    $failure = $dispatch($otherId, ['_csrf_token' => $csrf]);
    orderDeleteCheck($failure->getStatusCode() === 302, 'Database failure did not redirect safely.');
    orderDeleteCheck($db->fetch('SELECT id FROM orders WHERE id=?', [$otherId]) !== null, 'Failed delete did not preserve the order.');
    orderDeleteCheck((int)$db->fetchColumn('SELECT is_archived FROM orders WHERE id=?', [$otherId]) === 0, 'Failed deletion unexpectedly archived the order.');
    $error = (string)Session::getFlash('error');
    orderDeleteCheck(str_contains(strtolower($error), 'could not') && !str_contains($error, 'simulated delete failure'), 'Database exception leaked or user message was unclear.');
    $db->execute('DROP TRIGGER fail_order_archive');

    $deleted = $dispatch($otherId, ['_csrf_token' => $csrf]);
    orderDeleteCheck($deleted->getStatusCode() === 302, 'Second valid deletion failed.');
    $repeated = $dispatch($otherId, ['_csrf_token' => $csrf]);
    $repeatedMessage = (string)Session::getFlash('info') . ' ' . (string)Session::getFlash('error');
    orderDeleteCheck($repeated->getStatusCode() === 302 && str_contains(strtolower($repeatedMessage), 'already archived'), 'Repeated deletion was not treated as already archived.');

    echo "OrderDeletionTest: single/bulk archive, authorization, CSRF, integrity, rollback, and repeated archive checks passed.\n";
} finally {
    try { $db->execute('DROP TRIGGER IF EXISTS fail_order_archive'); } catch (Throwable) {}
}
