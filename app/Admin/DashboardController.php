<?php
/**
 * Multan Tech Accessories â€” Master Admin Operations Dashboard Controller
 * MultanTech.store
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\DashboardService;

class DashboardController
{
    public function index(Request $request): Response
    {
        $db = Database::getInstance();

        // ---------------------------------------------------------------------
        // 0. User Greeting Resolution (No hardcoded names, use DB/Session)
        // ---------------------------------------------------------------------
        $currentUser = Session::get('admin_user', []);
        if (empty($currentUser['name'])) {
            $dbUser = $db->fetch("SELECT id, name, email, role FROM users WHERE id = 1 LIMIT 1");
            if ($dbUser) {
                $currentUser = $dbUser;
            }
        }
        $userName = $currentUser['name'] ?? ($currentUser['email'] ?? 'Administrator');
        $firstName = explode(' ', trim($userName))[0] ?? 'Admin';

        // ---------------------------------------------------------------------
        // 1. KPI 1: Gross Sales with Date Range Filter (Today / 7D / 30D / All)
        // ---------------------------------------------------------------------
        $range = (string)$request->get('range', '30d');
        $customStart = (string)$request->get('start', '');
        $customEnd = (string)$request->get('end', '');
        $startParts = array_map('intval', explode('-', $customStart));
        $endParts = array_map('intval', explode('-', $customEnd));
        $isCustomRange = $range === 'custom'
            && count($startParts) === 3 && checkdate($startParts[1], $startParts[2], $startParts[0])
            && count($endParts) === 3 && checkdate($endParts[1], $endParts[2], $endParts[0])
            && $customStart <= $customEnd
            && $customEnd <= date('Y-m-d');
        $rangeStartDate = match ($range) {
            'today' => date('Y-m-d 00:00:00'),
            '7d' => date('Y-m-d 00:00:00', strtotime('-7 days')),
            '30d' => date('Y-m-d 00:00:00', strtotime('-30 days')),
            'year' => date('Y-01-01 00:00:00'),
            'custom' => $isCustomRange ? $customStart . ' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-30 days')),
            default => '1970-01-01 00:00:00',
        };
        $rangeEndDate = $range === 'custom' && $isCustomRange ? $customEnd . ' 23:59:59' : null;

        // Gross sales from delivered orders in selected range
        $grossSalesRow = $db->fetch(
            "SELECT COALESCE(SUM(total), 0) as gross_sales, COUNT(*) as delivered_count 
             FROM orders 
             WHERE status = 'delivered' AND created_at >= ? AND (? IS NULL OR created_at <= ?)",
            [$rangeStartDate, $rangeEndDate, $rangeEndDate]
        );
        $grossSales = (float)($grossSalesRow['gross_sales'] ?? 0);

        // ---------------------------------------------------------------------
        // 2. KPI 2: Advance Verified
        // ---------------------------------------------------------------------
        $advRow = $db->fetch(
            "SELECT COALESCE(SUM(advance_amount), 0) as advance_verified, COUNT(*) as adv_count
             FROM orders
             WHERE advance_verified_at IS NOT NULL"
        );
        $advanceVerified = (float)($advRow['advance_verified'] ?? 0);

        // ---------------------------------------------------------------------
        // 3. KPI 3: Outstanding COD (Total pending collection on active orders)
        // ---------------------------------------------------------------------
        $codRow = $db->fetch(
            "SELECT COALESCE(SUM(cod_due), 0) as outstanding_cod, COUNT(*) as active_count
             FROM orders
             WHERE status NOT IN ('cancelled', 'delivered')"
        );
        $outstandingCod = (float)($codRow['outstanding_cod'] ?? 0);

        // ---------------------------------------------------------------------
        // 4. KPI 4: Pending Approvals
        // ---------------------------------------------------------------------
        $pendingRow = $db->fetch(
            "SELECT COUNT(*) as pending_count FROM orders WHERE status = 'pending'"
        );
        $pendingApprovals = (int)($pendingRow['pending_count'] ?? 0);

        // ---------------------------------------------------------------------
        // 5. Order Fulfillment Lifecycle Pipeline (5 Statuses)
        // ---------------------------------------------------------------------
        $pipelineRows = $db->fetchAll(
            "SELECT status, COUNT(*) as total_count FROM orders GROUP BY status"
        );
        $pipeline = [
            'pending' => 0,
            'confirmed' => 0,
            'dispatched' => 0,
            'delivered' => 0,
            'cancelled' => 0,
        ];
        foreach ($pipelineRows as $pr) {
            $st = strtolower((string)$pr['status']);
            if (isset($pipeline[$st])) {
                $pipeline[$st] = (int)$pr['total_count'];
            }
        }

        // ---------------------------------------------------------------------
        // 6. Recent Orders Placed (8 Rows Max)
        // ---------------------------------------------------------------------
        $recentOrders = $db->fetchAll(
            "SELECT id, order_number, customer_name, customer_phone, city, total, status, advance_amount, cod_due, created_at
             FROM orders
             ORDER BY id DESC
             LIMIT 8"
        );

        // ---------------------------------------------------------------------
        // 7. Product Performance (Strict Top Selling vs Engagement Fallback)
        // ---------------------------------------------------------------------
        $performance = DashboardService::getProductPerformance($rangeStartDate);

        // ---------------------------------------------------------------------
        // 8. Catalog Health Reconciliation & Sync Telemetry (DashboardService)
        // ---------------------------------------------------------------------
        $catalogHealth = DashboardService::getCatalogReconciliation();

        // ---------------------------------------------------------------------
        // 9. Total WhatsApp Clicks (Daily hits + Inquiries)
        // ---------------------------------------------------------------------
        $waHitsRow = $db->fetch("SELECT COALESCE(SUM(whatsapp_clicks), 0) as clicks FROM daily_hits");
        $waInqRow = $db->fetch("SELECT COUNT(*) as total_inquiries FROM whatsapp_inquiries");
        $totalWaClicks = (int)($waHitsRow['clicks'] ?? 0) + (int)($waInqRow['total_inquiries'] ?? 0);

        // ---------------------------------------------------------------------
        $orderSummary = $db->fetch("SELECT COUNT(*) AS total_orders, SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS completed_orders, SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_orders FROM orders");
        $productSummary = $db->fetch("SELECT COUNT(*) AS total_products, SUM(CASE WHEN is_active = 1 AND is_published = 1 THEN 1 ELSE 0 END) AS published_products, SUM(CASE WHEN stock_status = 'out_of_stock' THEN 1 ELSE 0 END) AS out_of_stock, SUM(CASE WHEN stock_status = 'in_stock' AND is_active = 1 THEN 1 ELSE 0 END) AS available_products FROM products");

        $dailySales = $db->fetchAll("SELECT date(created_at) AS day, COALESCE(SUM(total), 0) AS revenue, COUNT(*) AS order_count FROM orders WHERE status = 'delivered' AND created_at >= ? AND (? IS NULL OR created_at <= ?) GROUP BY date(created_at) ORDER BY day", [$rangeStartDate, $rangeEndDate, $rangeEndDate]);
        $salesByDay = [];
        foreach ($dailySales as $salesRow) {
            $salesByDay[(string)$salesRow['day']] = ['revenue' => (float)$salesRow['revenue'], 'orders' => (int)$salesRow['order_count']];
        }
        $chartEnd = $range === 'custom' && $isCustomRange ? $customEnd : date('Y-m-d');
        $chartStart = match ($range) {
            'today' => $chartEnd,
            '7d' => date('Y-m-d', strtotime('-6 days', strtotime($chartEnd))),
            'year' => date('Y-01-01', strtotime($chartEnd)),
            'all' => !empty($dailySales) ? (string)$dailySales[0]['day'] : date('Y-m-d', strtotime('-29 days', strtotime($chartEnd))),
            'custom' => $isCustomRange ? $customStart : date('Y-m-d', strtotime('-29 days', strtotime($chartEnd))),
            default => date('Y-m-d', strtotime('-29 days', strtotime($chartEnd))),
        };
        if (strtotime($chartEnd) - strtotime($chartStart) > 365 * 86400) {
            $chartStart = date('Y-m-d', strtotime('-365 days', strtotime($chartEnd)));
        }
        $salesChart = [];
        for ($dayTs = strtotime($chartStart); $dayTs <= strtotime($chartEnd); $dayTs += 86400) {
            $day = date('Y-m-d', $dayTs);
            $salesChart[] = ['label' => $day, 'revenue' => $salesByDay[$day]['revenue'] ?? 0.0, 'orders' => $salesByDay[$day]['orders'] ?? 0];
        }

        // ---------------------------------------------------------------------
        // 10. Render Dashboard View
        // ---------------------------------------------------------------------
        $content = View::render('admin/dashboard', [
            'userName' => $userName,
            'firstName' => $firstName,
            'grossSales' => $grossSales,
            'advanceVerified' => $advanceVerified,
            'outstandingCod' => $outstandingCod,
            'pendingApprovals' => $pendingApprovals,
            'totalOrders' => (int)($orderSummary['total_orders'] ?? 0),
            'completedOrders' => (int)($orderSummary['completed_orders'] ?? 0),
            'cancelledOrders' => (int)($orderSummary['cancelled_orders'] ?? 0),
            'publishedArticles' => (int)($db->fetch("SELECT COUNT(*) AS total FROM posts WHERE status = 'published'")['total'] ?? 0),
            'totalProducts' => (int)($productSummary['total_products'] ?? 0),
            'publishedProducts' => (int)($productSummary['published_products'] ?? 0),
            'outOfStockProducts' => (int)($productSummary['out_of_stock'] ?? 0),
            'salesChart' => $salesChart,
            'activeRange' => $range,
            'customStart' => $isCustomRange ? $customStart : '',
            'customEnd' => $isCustomRange ? $customEnd : '',
            'pipeline' => $pipeline,
            'recentOrders' => $recentOrders,
            'topSold' => $performance['top_sold'],
            'mostPopular' => $performance['most_popular'],
            'waPopular' => $performance['wa_popular'],
            'catalogHealth' => $catalogHealth,
            'totalWaClicks' => $totalWaClicks,
        ], null);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Dashboard',
            'meta_title' => 'Admin Console â€” Multan Tech Accessories',
        ], null));
    }
}
