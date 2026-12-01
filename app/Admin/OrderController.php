<?php
/**
 * Multan Tech Accessories — Admin OrderController
 * Order Management, Status Updates & Courier Tracking Link Generator
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

class OrderController
{
    public function index(Request $request): Response
    {
        $db = Database::getInstance();
        $page = max(1, (int)$request->get('page', 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        $status = trim((string)$request->get('status', ''));
        $search = trim((string)$request->get('q', ''));

        $archived = (string)$request->get('archived', '0') === '1';
        $where = ['is_archived = ?'];
        $params = [$archived ? 1 : 0];

        if ($status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }

        if ($search !== '') {
            $where[] = '(order_number LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereClause = implode(' AND ', $where);

        $countRow = $db->fetch("SELECT COUNT(*) as total FROM orders WHERE {$whereClause}", $params);
        $total = (int)($countRow['total'] ?? 0);
        $totalPages = max(1, (int)ceil($total / $perPage));

        $orders = $db->fetchAll(
            "SELECT * FROM orders WHERE {$whereClause} ORDER BY id DESC LIMIT " . (int)$perPage . " OFFSET " . (int)$offset,
            $params
        );

        $content = View::render('admin/orders/index', [
            'orders' => $orders,
            'status' => $status,
            'search' => $search,
            'archived' => $archived,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Customer Orders Management',
            'meta_title' => 'Orders — Multan Tech Accessories',
        ]));
    }

    public function show(int $id): Response
    {
        $db = Database::getInstance();
        $order = $db->fetch("SELECT * FROM orders WHERE id = ? LIMIT 1", [$id]);

        $resp = new Response();
        if (!$order) {
            Session::flash('error', 'Order not found.');
            return $resp->redirect(mta_admin_path('orders'));
        }

        $items = $db->fetchAll("SELECT * FROM order_items WHERE order_id = ?", [$id]);

        $content = View::render('admin/orders/show', [
            'order' => $order,
            'items' => $items,
        ]);

        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Order #' . $order['order_number'],
            'meta_title' => 'Order Detail — Multan Tech Accessories',
        ]));
    }

    public function invoice(int $id): Response
    {
        $db = Database::getInstance();
        $order = $db->fetch("SELECT * FROM orders WHERE id = ? LIMIT 1", [$id]);

        $resp = new Response();
        if (!$order) {
            Session::flash('error', 'Order not found.');
            return $resp->redirect(mta_admin_path('orders'));
        }

        $items = $db->fetchAll("SELECT * FROM order_items WHERE order_id = ?", [$id]);

        return $resp->html(View::render('storefront/invoice', [
            'order' => $order,
            'items' => $items,
            'meta_title' => "Invoice #INV-{$order['order_number']} — Multan Tech Accessories",
            'noindex' => true,
        ], null));
    }

    public function destroy(string $id, Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        if (!Session::isAdmin()) {
            Session::flash('error', 'Administrator authorization is required to archive orders.');
            return $resp->redirect($adminPath . '/orders');
        }
        if (!$request->isPost() || !Session::validateCsrf($request->post('_csrf_token') ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            Session::flash('error', 'Your security token is invalid or expired. Refresh the order page and try again.');
            return $resp->redirect($adminPath . '/orders');
        }
        if (!preg_match('/^[1-9][0-9]*$/', $id) || (int)$id > PHP_INT_MAX) {
            Session::flash('error', 'Invalid order ID.');
            return $resp->redirect($adminPath . '/orders');
        }
        $orderId = (int)$id;
        $db = Database::getInstance();
        try {
            $db->beginTransaction();
            $order = $db->fetch('SELECT id, order_number, is_archived FROM orders WHERE id = ? LIMIT 1', [$orderId]);
            if (!$order) {
                $db->rollBack();
                Session::flash('error', 'Order not found. It may already have been removed.');
                return $resp->redirect($adminPath . '/orders');
            }
            if ((int)$order['is_archived'] === 1) {
                $db->rollBack();
                Session::flash('info', "Order #{$order['order_number']} is already archived.");
                return $resp->redirect($adminPath . '/orders?archived=1');
            }
            $changed = $db->execute('UPDATE orders SET is_archived = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND is_archived = 0', [$orderId]);
            if ($changed !== 1) {
                throw new \RuntimeException('Order archive did not update exactly one row.');
            }
            $this->recordOrderArchive($db, $orderId, (string)$order['order_number']);
            $db->commit();
            Session::flash('success', "Order #{$order['order_number']} was archived. Customer, financial, item, and audit history were retained.");
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Admin order archive] ' . get_class($e) . ' for order id ' . $orderId . ': ' . $e->getMessage());
            Session::flash('error', 'Could not archive this order. No order or item history was changed. Check the server log for the diagnostic reference.');
        }

        return $resp->redirect($adminPath . '/orders');
    }

    public function bulkDelete(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();

        if (!Session::isAdmin() || !$request->isPost() || !Session::validateCsrf($request->post('_csrf_token') ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            Session::flash('error', 'Administrator authorization or a valid security token is required. Refresh the page and try again.');
            return $resp->redirect($adminPath . '/orders');
        }

        $orderIds = $request->post('order_ids', []);
        if (empty($orderIds) || !is_array($orderIds)) {
            Session::flash('error', 'Select at least one active order to archive.');
            return $resp->redirect($adminPath . '/orders');
        }

        $validIds = [];
        foreach ($orderIds as $rawId) {
            if (!is_scalar($rawId) || !preg_match('/^[1-9][0-9]*$/', (string)$rawId) || (int)$rawId > PHP_INT_MAX) {
                Session::flash('error', 'Invalid order selection. No orders were changed.');
                return $resp->redirect($adminPath . '/orders');
            }
            $validIds[] = (int)$rawId;
        }
        $validIds = array_values(array_unique($validIds));
        if (empty($validIds)) {
            Session::flash('error', 'Invalid order selection.');
            return $resp->redirect($adminPath . '/orders');
        }

        try {
            $db->beginTransaction();
            $placeholders = implode(',', array_fill(0, count($validIds), '?'));
            $foundIds = array_map('intval', array_column(
                $db->fetchAll("SELECT id FROM orders WHERE id IN ({$placeholders}) AND is_archived = 0", $validIds),
                'id'
            ));
            if (count($foundIds) !== count($validIds)) {
                $db->rollBack();
                Session::flash('error', 'One or more selected orders are missing or already archived. No orders were changed; reload and select active orders again.');
                return $resp->redirect($adminPath . '/orders');
            }
            $count = 0;
            foreach ($foundIds as $orderId) {
                $order = $db->fetch('SELECT order_number FROM orders WHERE id = ? AND is_archived = 0', [$orderId]);
                if (!$order) { throw new \RuntimeException('Selected order disappeared during archive.'); }
                $changed = $db->execute('UPDATE orders SET is_archived = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND is_archived = 0', [$orderId]);
                if ($changed !== 1) {
                    throw new \RuntimeException('Bulk order archive did not update exactly one row.');
                }
                $this->recordOrderArchive($db, $orderId, (string)$order['order_number']);
                $count++;
            }
            if ($count === 0) {
                $db->rollBack();
                Session::flash('error', 'No active matching orders were found. They may already be archived or may not exist.');
                return $resp->redirect($adminPath . '/orders');
            }
            $db->commit();
            Session::flash('success', "Successfully archived {$count} of " . count($validIds) . " selected order(s). Order and item history was retained.");
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Admin bulk order archive] ' . get_class($e) . ': ' . $e->getMessage());
            Session::flash('error', 'Could not archive the selected orders. No order or item history was changed. Check the server log for the diagnostic reference.');
        }

        return $resp->redirect($adminPath . '/orders');
    }

    private function recordOrderArchive(Database $db, int $orderId, string $orderNumber): void
    {
        $user = Session::get('admin_user', []);
        $details = json_encode(['order_number' => $orderNumber, 'operation' => 'archive'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($details === false) {
            throw new \RuntimeException('Could not encode the order archive audit record.');
        }
        $db->execute(
            'INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
            [isset($user['id']) ? (int)$user['id'] : null, 'archive_order', 'order', (string)$orderId, $details, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']
        );
    }

    public function update(int $id, Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();

        $order = $db->fetch("SELECT * FROM orders WHERE id = ? LIMIT 1", [$id]);
        if (!$order) {
            Session::flash('error', 'Order not found.');
            return $resp->redirect($adminPath . '/orders');
        }

        $status = trim((string)$request->post('status', $order['status']));
        $courierName = trim((string)$request->post('courier_name', $order['courier_name'] ?? ''));
        $trackingNumber = trim((string)$request->post('tracking_number', $order['tracking_number'] ?? ''));
        $trackingLink = trim((string)$request->post('tracking_link', $order['tracking_link'] ?? ''));

        $advanceRequired = (string)mta_setting('advance_payment_required', '1') === '1';
        $advanceMinimum = max(0.0, (float)mta_setting('advance_minimum_amount', 100));
        if ($status === 'dispatched' && $advanceRequired
            && (empty($order['advance_verified_at']) || (float)($order['advance_amount'] ?? 0) <= 0
                || (float)$order['advance_amount'] + 0.00001 < $advanceMinimum)) {
            Session::flash('error', 'This order cannot be marked dispatched until the configured advance payment is verified.');
            return $resp->redirect($adminPath . '/orders/' . $id);
        }

        // Auto-generate tracking link if known Pakistani courier is selected
        if (!empty($trackingNumber) && empty($trackingLink)) {
            $trackingLink = match(strtolower($courierName)) {
                'trax' => "https://trax.pk/tracking/{$trackingNumber}",
                'leopard', 'leopards' => "https://leopardscourier.com/tracking?track={$trackingNumber}",
                'postex' => "https://postex.pk/tracking?order={$trackingNumber}",
                'tcs' => "https://www.tcsexpress.com/track/{$trackingNumber}",
                'mnp', 'm&p' => "https://mulphilog.com/tracking?consignmentNo={$trackingNumber}",
                default => null,
            };
        }

        $db->execute(
            "UPDATE orders SET 
                status = ?, courier_name = ?, tracking_number = ?, tracking_link = ?, updated_at = ?
             WHERE id = ?",
            [
                $status,
                $courierName ?: null,
                $trackingNumber ?: null,
                $trackingLink ?: null,
                date('Y-m-d H:i:s'),
                $id,
            ]
        );

        Session::flash('success', "Order #{$order['order_number']} status updated to '{$status}'.");
        return $resp->redirect($adminPath . '/orders/' . $id);
    }

    public function verifyAdvance(int $id, Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();

        $order = $db->fetch("SELECT * FROM orders WHERE id = ? LIMIT 1", [$id]);
        if (!$order) {
            Session::flash('error', 'Order not found.');
            return $resp->redirect($adminPath . '/orders');
        }

        $advance = max(0, (float)$request->post('advance_amount', 0));
        $ref = trim((string)$request->post('advance_reference', ''));

        if ($ref === '') {
            Session::flash('error', 'Reference / TID is mandatory. Advance payment cannot be verified without a valid Reference or Transaction ID (TID).');
            return $resp->redirect($adminPath . '/orders/' . $id);
        }

        if ($advance <= 0) {
            Session::flash('error', 'Advance amount must be greater than Rs. 0.');
            return $resp->redirect($adminPath . '/orders/' . $id);
        }
        $advanceMinimum = max(0.0, (float)mta_setting('advance_minimum_amount', 100));
        if ((string)mta_setting('advance_payment_required', '1') === '1' && $advance + 0.00001 < $advanceMinimum) {
            Session::flash('error', 'Advance amount is below the configured minimum of ' . mta_money_precise($advanceMinimum) . '.');
            return $resp->redirect($adminPath . '/orders/' . $id);
        }

        $total = (float)$order['total'];
        $codDue = max(0.0, $total - $advance);

        $notes = trim((string)($order['customer_notes'] ?? ''));
        $notes .= ($notes ? "\n" : '') . "[Advance Verified: Rs. " . number_format($advance) . " via Ref/TID: " . $ref . " on " . date('Y-m-d H:i') . "]";

        try {
            $db->execute(
                "UPDATE orders SET 
                    advance_amount = ?, 
                    advance_reference = ?,
                    advance_verified_at = CURRENT_TIMESTAMP, 
                    cod_due = ?, 
                    customer_notes = ?,
                    updated_at = CURRENT_TIMESTAMP 
                 WHERE id = ?",
                [$advance, $ref, $codDue, $notes, $id]
            );
        } catch (\Throwable $e) {
            // Fallback for database schema resilience
            $db->execute(
                "UPDATE orders SET 
                    advance_amount = ?, 
                    advance_verified_at = CURRENT_TIMESTAMP, 
                    cod_due = ?, 
                    customer_notes = ?,
                    updated_at = CURRENT_TIMESTAMP 
                 WHERE id = ?",
                [$advance, $codDue, $notes, $id]
            );
        }

        \App\Services\AuditLogger::log('verify_advance', 'order', (string)$id, [
            'order_number' => $order['order_number'],
            'advance_amount' => $advance,
            'reference' => $ref,
            'cod_due' => $codDue,
        ]);

        Session::flash('success', "Advance of Rs. " . number_format($advance) . " verified (Ref/TID: " . $ref . "). Outstanding COD is now Rs. " . number_format($codDue) . ".");
        return $resp->redirect($adminPath . '/orders/' . $id);
    }
}
