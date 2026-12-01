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
        $paymentMethod = trim((string)$request->get('payment_method', ''));
        $dateFrom = trim((string)$request->get('date_from', ''));
        $dateTo = trim((string)$request->get('date_to', ''));
        $sort = (string)$request->get('sort', 'newest');
        $sortColumn = match ($sort) { 'oldest' => 'created_at ASC, id ASC', 'total_high' => 'total DESC, id DESC', 'total_low' => 'total ASC, id DESC', default => 'created_at DESC, id DESC' };
        $validStatuses = ['pending', 'confirmed', 'dispatched', 'delivered', 'cancelled', 'returned'];
        if (!in_array($status, $validStatuses, true)) { $status = ''; }
        $validDate = static function (string $date): bool {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { return false; }
            [$year, $month, $day] = array_map('intval', explode('-', $date));
            return checkdate($month, $day, $year);
        };
        if (!$validDate($dateFrom)) { $dateFrom = ''; }
        if (!$validDate($dateTo)) { $dateTo = ''; }
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) { [$dateFrom, $dateTo] = [$dateTo, $dateFrom]; }

        $where = ['1 = 1'];
        $params = [];

        if ($status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($paymentMethod !== '' && preg_match('/^[a-z_]{1,30}$/', $paymentMethod)) { $where[] = 'payment_method = ?'; $params[] = $paymentMethod; }
        else { $paymentMethod = ''; }
        if ($dateFrom !== '') { $where[] = 'created_at >= ?'; $params[] = $dateFrom . ' 00:00:00'; }
        if ($dateTo !== '') { $where[] = 'created_at <= ?'; $params[] = $dateTo . ' 23:59:59'; }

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
            "SELECT * FROM orders WHERE {$whereClause} ORDER BY {$sortColumn} LIMIT " . (int)$perPage . " OFFSET " . (int)$offset,
            $params
        );

        $content = View::render('admin/orders/index', [
            'orders' => $orders,
            'status' => $status,
            'search' => $search,
            'paymentMethod' => $paymentMethod,
            'paymentMethods' => $db->fetchAll('SELECT DISTINCT payment_method FROM orders WHERE payment_method IS NOT NULL AND payment_method != ? ORDER BY payment_method', ['']),
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'sort' => $sort,
            'archived' => false,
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
            Session::flash('error', 'Administrator authorization is required to delete orders.');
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
            $order = $db->fetch('SELECT id, order_number FROM orders WHERE id = ? LIMIT 1', [$orderId]);
            if (!$order) {
                $db->rollBack();
                Session::flash('error', 'Order not found. It may already have been deleted.');
                return $resp->redirect($adminPath . '/orders');
            }
            $itemsDeleted = $db->execute('DELETE FROM order_items WHERE order_id = ?', [$orderId]);
            $orderDeleted = $db->execute('DELETE FROM orders WHERE id = ?', [$orderId]);
            if ($orderDeleted !== 1) {
                throw new \RuntimeException('Order delete did not remove exactly one row.');
            }
            $this->recordOrderDeletion($db, $orderId, (string)$order['order_number'], $itemsDeleted);
            $db->commit();
            Session::flash('success', "Order #{$order['order_number']} and its {$itemsDeleted} item row(s) were permanently deleted. A deletion audit record was retained.");
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Admin order delete] ' . get_class($e) . ' for order id ' . $orderId . ': ' . $e->getMessage());
            Session::flash('error', 'Could not delete this order. The transaction was rolled back; check server logs for the diagnostic.');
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
            Session::flash('error', 'Select at least one order to delete.');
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
                $db->fetchAll("SELECT id FROM orders WHERE id IN ({$placeholders})", $validIds),
                'id'
            ));
            if (count($foundIds) !== count($validIds)) {
                $db->rollBack();
                Session::flash('error', 'One or more selected orders no longer exist. No orders were changed; reload and select again.');
                return $resp->redirect($adminPath . '/orders');
            }
            $count = 0;
            foreach ($foundIds as $orderId) {
                $order = $db->fetch('SELECT order_number FROM orders WHERE id = ?', [$orderId]);
                if (!$order) { throw new \RuntimeException('Selected order disappeared during delete.'); }
                $itemsDeleted = $db->execute('DELETE FROM order_items WHERE order_id = ?', [$orderId]);
                $orderDeleted = $db->execute('DELETE FROM orders WHERE id = ?', [$orderId]);
                if ($orderDeleted !== 1) {
                    throw new \RuntimeException('Bulk order delete did not remove exactly one row.');
                }
                $this->recordOrderDeletion($db, $orderId, (string)$order['order_number'], $itemsDeleted);
                $count++;
            }
            if ($count === 0) {
                $db->rollBack();
                Session::flash('error', 'No selected orders were found.');
                return $resp->redirect($adminPath . '/orders');
            }
            $db->commit();
            Session::flash('success', "Permanently deleted {$count} selected order(s) and their items. Deletion audit records were retained.");
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[Admin bulk order delete] ' . get_class($e) . ': ' . $e->getMessage());
            Session::flash('error', 'Could not delete the selected orders. The transaction was rolled back; check server logs for the diagnostic.');
        }

        return $resp->redirect($adminPath . '/orders');
    }

    private function recordOrderDeletion(Database $db, int $orderId, string $orderNumber, int $itemsDeleted): void
    {
        $user = Session::get('admin_user', []);
        $details = json_encode(['order_number' => $orderNumber, 'operation' => 'permanent_delete', 'item_count' => $itemsDeleted], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($details === false) {
            throw new \RuntimeException('Could not encode the order archive audit record.');
        }
        $db->execute(
            'INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
            [isset($user['id']) ? (int)$user['id'] : null, 'delete_order', 'order', (string)$orderId, $details, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']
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
        if (!in_array($status, ['pending', 'confirmed', 'dispatched', 'delivered', 'cancelled', 'returned'], true)) {
            Session::flash('error', 'Choose a supported order status.');
            return $resp->redirect($adminPath . '/orders/' . $id);
        }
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
