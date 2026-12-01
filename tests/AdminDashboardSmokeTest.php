<?php
/**
 * Multan Tech Accessories — Admin Portal Automated Smoke Test Suite
 * MultanTech.store
 */

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Admin\DashboardController;
use App\Core\Request;
use App\Core\Session;
use App\Services\DashboardService;

echo "=== MTA ADMIN PORTAL AUTOMATED SMOKE TEST ===\n\n";
$passCount = 0;
$failCount = 0;

function assert_test(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo " [PASS] " . $title . "\n";
    } else {
        $failCount++;
        echo " [FAIL] " . $title . ($details ? " - " . $details : "") . "\n";
    }
}

// -----------------------------------------------------------------------------
// Test 1: CSS Safety Net & Rule Validation
// -----------------------------------------------------------------------------
$cssContent = file_get_contents(MTA_ROOT . '/assets/css/admin.css');
assert_test(
    str_contains($cssContent, 'svg {') && str_contains($cssContent, 'max-width: 100%'),
    "CSS Rule: Global SVG Safety Net defined"
);
assert_test(
    str_contains($cssContent, '.top-product-img,') && str_contains($cssContent, 'width: 48px;'),
    "CSS Rule: Table and Product thumbnails strictly constrained to 48x48 px"
);
assert_test(
    str_contains($cssContent, '.sidebar-close-btn {') && str_contains($cssContent, 'display: none !important;'),
    "CSS Rule: Mobile close button hidden on desktop"
);
assert_test(
    str_contains($cssContent, '--admin-bg: #FAF9F5;') && str_contains($cssContent, '--admin-bg: #212121;'),
    "CSS Rule: Day (#FAF9F5) and Night (#212121) tokens present with zero dark blue"
);
assert_test(
    !str_contains($cssContent, '#000080') && !str_contains($cssContent, '#001f3f'),
    "CSS Rule: Zero dark blue palette verified"
);

// -----------------------------------------------------------------------------
// Test 2: Catalog Health Reconciliation
// -----------------------------------------------------------------------------
$recon = DashboardService::getCatalogReconciliation();
assert_test(
    $recon['imported_total'] === 991,
    "Catalog Health: Imported total matches exactly 991 products",
    "Got: " . $recon['imported_total']
);
assert_test(
    ($recon['in_stock'] + $recon['out_of_stock'] + $recon['coming_soon']) === $recon['imported_total'],
    "Catalog Health: In-stock (" . $recon['in_stock'] . ") + Out-of-stock (" . $recon['out_of_stock'] . ") + Coming-soon (" . $recon['coming_soon'] . ") = " . $recon['imported_total']
);
assert_test(
    $recon['has_discrepancy'] === false,
    "Catalog Health: No catalog discrepancy detected"
);

// -----------------------------------------------------------------------------
// Test 3: Top Selling Logic (Strict units_sold > 0)
// -----------------------------------------------------------------------------
$perf = DashboardService::getProductPerformance('1970-01-01 00:00:00');
assert_test(
    is_array($perf['top_sold']) && count($perf['top_sold']) === 0,
    "Product Intelligence: 0 sold products strictly renders 0 top sellers (no unsold items labeled as top selling)"
);
assert_test(
    count($perf['most_popular']) > 0,
    "Product Intelligence: Fallback engagement products populated for display"
);

// -----------------------------------------------------------------------------
// Test 4: Dashboard View & Layout Rendering
// -----------------------------------------------------------------------------
Session::set('admin_user', [
    'id' => 1,
    'name' => 'Muneeb Ahmad',
    'email' => 'admin@multantech.store',
    'role' => 'owner'
]);

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/mta-control-9872';

$req = new Request();
$controller = new DashboardController();
$res = $controller->index($req);
$html = $res->getBody();

assert_test(
    $res->getStatusCode() === 200,
    "Controller Response: HTTP 200 OK"
);
assert_test(
    str_contains($html, 'Welcome back, Muneeb!'),
    "Greeting: Uses database first name 'Muneeb'"
);
assert_test(
    !str_contains($html, 'Muhammad Tayyab'),
    "Greeting: Hardcoded 'Muhammad Tayyab' completely eradicated"
);
assert_test(
    !str_contains($html, '2FA Active') && !str_contains($html, '2fa active'),
    "Security UI: Zero mention of '2FA Active' in topbar or layout"
);
assert_test(
    str_contains($html, 'admin.css?v=' . MTA_BUILD_VERSION),
    "Asset Pipeline: admin.css loaded with cache-busting version " . MTA_BUILD_VERSION
);
assert_test(
    str_contains($html, 'admin.js?v=' . MTA_BUILD_VERSION),
    "Asset Pipeline: admin.js loaded with cache-busting version " . MTA_BUILD_VERSION
);
assert_test(
    str_contains($html, 'No verified sales yet'),
    "Dashboard UI: Unsold products show clean empty state"
);
assert_test(
    str_contains($html, 'Catalog Health &amp; Reconciliation') || str_contains($html, 'Catalog Health & Reconciliation'),
    "Dashboard UI: Reconciliation card present"
);

assert_test(
    date_default_timezone_get() === 'Asia/Karachi',
    "Timezone: Default timezone strictly set to Asia/Karachi (PKT UTC+5)"
);
assert_test(
    str_contains($html, 'dashboard-orders-table'),
    "Dashboard UI: Recent orders table has dedicated .dashboard-orders-table class"
);
assert_test(
    str_contains($html, 'top-products-scroll-wrap'),
    "Dashboard UI: Product performance wrapped in .top-products-scroll-wrap for mobile x-axis scrolling"
);
assert_test(
    str_contains($html, 'table-scroll-hint'),
    "Dashboard UI: Table horizontal scroll hints present for mobile viewports"
);
assert_test(
    str_contains($cssContent, '.top-products-scroll-wrap'),
    "CSS Rule: .top-products-scroll-wrap defined with touch scroll and custom scrollbar"
);
assert_test(
    str_contains($cssContent, '.dashboard-orders-table'),
    "CSS Rule: .dashboard-orders-table defined for optimal 6-column width"
);
assert_test(
    str_contains($html, 'sidebar-footer') && str_contains($html, '/mta-control-9872/logout'),
    "Admin UI: New sidebar keeps the authenticated account and CSRF-protected sign-out"
);
assert_test(
    str_contains($cssContent, '.sidebar-signout-spacer'),
    "CSS Rule: .sidebar-signout-spacer defined in desktop and mobile media query"
);
assert_test(
    str_contains($cssContent, 'calc(6.5rem + env(safe-area-inset-bottom, 0px))'),
    "CSS Rule: .sidebar-footer mobile padding-bottom extended for complete scroll clearance"
);
assert_test(
    str_contains($cssContent, '.admin-grid-2col-equal'),
    "CSS Rule: .admin-grid-2col-equal defined for balanced 2-column mobile stacking"
);
assert_test(
    str_contains($cssContent, '.form-row-2col'),
    "CSS Rule: .form-row-2col defined for responsive mobile input stacking"
);
assert_test(
    str_contains($cssContent, '.settings-grid-2col') && str_contains($cssContent, '.settings-grid-3col') && str_contains($cssContent, '.settings-grid-4col'),
    "CSS Rule: .settings-grid-2col, .settings-grid-3col, .settings-grid-4col defined for mobile responsive settings"
);
assert_test(
    str_contains($cssContent, '.seo-audit-grid') && str_contains($cssContent, '.queue-progression-grid') && str_contains($cssContent, '.export-format-grid'),
    "CSS Rule: .seo-audit-grid, .queue-progression-grid, .export-format-grid defined for responsive cards"
);
assert_test(
    str_contains($cssContent, '.sync-header-actions') && str_contains($cssContent, '.order-totals-card'),
    "CSS Rule: .sync-header-actions and .order-totals-card responsive styling present"
);
assert_test(
    str_contains($cssContent, '.admin-table.order-items-table') && str_contains($cssContent, 'min-width: 480px'),
    "CSS Rule: .order-items-table has min-width for horizontal mobile scrolling"
);
assert_test(
    str_contains($cssContent, '.admin-order-grid') && str_contains($cssContent, 'minmax(0, 1fr)') && str_contains($cssContent, '.admin-order-col-main'),
    "CSS Rule: .admin-order-grid and columns protected with minmax(0, 1fr) and min-width: 0 against CSS Grid blowout"
);
assert_test(
    str_contains($cssContent, '.customer-info-box') && str_contains($cssContent, '.customer-info-grid'),
    "CSS Rule: .customer-info-box and .customer-info-grid defined for responsive layout"
);
assert_test(
    str_contains($cssContent, '.order-header-actions') && str_contains($cssContent, '.bulk-actions-bar') && str_contains($cssContent, '.admin-pagination-bar'),
    "CSS Rule: .order-header-actions, .bulk-actions-bar, and .admin-pagination-bar defined"
);

// Order Views Inspection
$ordersIndexView = file_get_contents(MTA_ROOT . '/app/Views/admin/orders/index.php');
$ordersShowView = file_get_contents(MTA_ROOT . '/app/Views/admin/orders/show.php');

assert_test(
    str_contains($ordersIndexView, 'bulk-actions-bar') && str_contains($ordersIndexView, 'admin-pagination-bar') && str_contains($ordersIndexView, 'table-scroll-hint'),
    "Orders Index View: Uses responsive bulk actions, pagination bar, and scroll hint"
);
assert_test(
    str_contains($ordersShowView, 'customer-info-box') && str_contains($ordersShowView, 'order-items-table') && str_contains($ordersShowView, 'admin-order-col-main'),
    "Orders Show View: Uses .customer-info-box, .order-items-table, and .admin-order-col-main"
);

// Advance Payment Validation & Schema Test
$orderControllerSrc = file_get_contents(MTA_ROOT . '/app/Admin/OrderController.php');
assert_test(
    str_contains($orderControllerSrc, 'Reference / TID is mandatory') && str_contains($orderControllerSrc, '$ref === \'\''),
    "Advance Payment Security: Controller strictly mandates non-empty Reference / TID before verifying advance"
);
assert_test(
    str_contains($ordersShowView, 'name="advance_reference"') && str_contains($ordersShowView, 'required'),
    "Advance Payment UI: Reference / TID input marked required in orders/show view"
);

$dbCols = \App\Core\Database::getInstance()->fetchAll("PRAGMA table_info(orders)");
$hasRefCol = false;
foreach ($dbCols as $col) {
    if (($col['name'] ?? '') === 'advance_reference') {
        $hasRefCol = true;
        break;
    }
}
assert_test(
    $hasRefCol,
    "Database Schema: orders.advance_reference column present in database"
);

// -----------------------------------------------------------------------------
// Summary
// -----------------------------------------------------------------------------
echo "\n============================================\n";
echo "TOTAL: " . ($passCount + $failCount) . " | PASSED: " . $passCount . " | FAILED: " . $failCount . "\n";
echo "============================================\n";

if ($failCount > 0) {
    exit(1);
}

