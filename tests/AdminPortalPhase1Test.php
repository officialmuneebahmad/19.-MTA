<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Admin\DashboardController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;

function phaseOneCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "[PASS] {$message}\n";
}

$db = Database::getInstance();
$now = date('Y-m-d H:i:s');
$db->execute("INSERT INTO orders (order_number, customer_name, customer_phone, city, shipping_address, total, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", ['P1-DELIVERED-IN', 'Phase One', '03000000001', 'Multan', 'Fixture address', 1250, 'delivered', '2026-11-05 12:00:00']);
$db->execute("INSERT INTO orders (order_number, customer_name, customer_phone, city, shipping_address, total, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", ['P1-DELIVERED-OUT', 'Phase One', '03000000002', 'Multan', 'Fixture address', 900, 'delivered', '2026-11-20 12:00:00']);
$db->execute("INSERT INTO orders (order_number, customer_name, customer_phone, city, shipping_address, total, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", ['P1-PENDING', 'Phase One', '03000000003', 'Multan', 'Fixture address', 500, 'pending', $now]);
$db->execute("INSERT INTO orders (order_number, customer_name, customer_phone, city, shipping_address, total, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", ['P1-CANCELLED', 'Phase One', '03000000004', 'Multan', 'Fixture address', 300, 'cancelled', $now]);
$db->execute("INSERT INTO products (slug, title, sell_price, supplier_price, stock_status, status, is_active, is_published) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", ['phase-one-fixture', 'Phase One fixture product', 100, 80, 'out_of_stock', 0, 1, 1]);
$db->execute("INSERT INTO posts (slug, title, content_html, status, published_at) VALUES (?, ?, ?, ?, ?)", ['phase-one-fixture-article', 'Phase One fixture article', 'Fixture', 'published', $now]);

Session::set('admin_user', ['id' => 7, 'name' => 'Sample Admin', 'email' => 'sample@example.test', 'role' => 'owner']);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/mta-control-9872?range=custom&start=2026-11-01&end=2026-11-15';
$_GET = ['range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-15'];
$_POST = [];
$response = (new DashboardController())->index(new Request());
$html = $response->getBody();

phaseOneCheck($response->getStatusCode() === 200, 'Dashboard route renders successfully');
phaseOneCheck(str_contains($html, 'Sample Admin') && !str_contains($html, 'Muneeb Ahmad'), 'Admin identity comes from the signed-in session');
phaseOneCheck(str_contains($html, 'My Dashboard') && str_contains($html, 'My Orders') && str_contains($html, 'My Products') && str_contains($html, 'My Banners and Promos') && str_contains($html, 'My Articles') && str_contains($html, 'Export Data') && str_contains($html, 'Upload Data') && str_contains($html, 'My Settings') && str_contains($html, 'My Supplier Sync'), 'All nine requested primary sections appear in navigation');
phaseOneCheck(str_contains($html, '2026-11-01') && str_contains($html, '2026-11-15'), 'Custom date range is retained and shown on the dashboard');
phaseOneCheck(str_contains($html, 'Rs.&nbsp;1,250') && !str_contains($html, 'Rs.&nbsp;2,150'), 'Custom revenue filter includes only delivered orders inside the selected dates');
phaseOneCheck(str_contains($html, 'Cancelled orders') && str_contains($html, 'Published articles') && str_contains($html, 'No verified sales yet'), 'Database-backed order, article, and empty product-sales states render');
phaseOneCheck(str_contains($html, 'dashboard-sales-svg') && str_contains($html, 'chart-sales-line'), 'Sales trend renders as an SVG chart');
phaseOneCheck(str_contains($html, '/assets/css/admin-v2.css?v='), 'New admin stylesheet is cache-busted');

