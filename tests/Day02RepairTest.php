<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Cache;
use App\Core\Database;
use App\Core\Request;
use App\Admin\BannerController;
use App\Admin\GuideController;
use App\Admin\ProductController as AdminProductController;
use App\Controllers\CartController;
use App\Controllers\CheckoutController;
use App\Controllers\HomeController;
use App\Controllers\ProductController as StoreProductController;
use App\Controllers\GuideController as StoreGuideController;
use App\Services\ImageProcessor;
use App\Services\SupplierSyncService;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function requestWithPost(array $post): Request
{
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/test';
    $_POST = $post;
    $_GET = [];
    $_FILES = [];
    return new Request();
}

$db = Database::getInstance();
$db->execute("INSERT INTO categories (name, slug) VALUES ('Test Audio', 'test-audio')");
$categoryId = (int)$db->lastInsertId();
$db->execute("INSERT INTO brands (name, slug) VALUES ('Test Brand', 'test-brand')");
$brandId = (int)$db->lastInsertId();

// Banner creation, edit/activate/deactivate/delete, homepage eligibility and cache expiry.
$bannerController = new BannerController();
$bannerController->store(requestWithPost([
    'title' => 'Day02 banner', 'desktop_image' => 'https://example.com/banner.webp',
    'link_url' => '/categories', 'is_active' => '1', 'sort_order' => '1',
]));
$banner = $db->fetch("SELECT * FROM banners WHERE title = 'Day02 banner'");
check($banner !== null, 'Banner create failed');
$bannerId = (int)$banner['id'];
Cache::setPage('/', str_repeat('home-cache', 80));
$bannerController->update($bannerId, requestWithPost([
    'title' => 'Day02 banner edited', 'desktop_image' => 'https://example.com/banner.webp',
    'link_url' => '/categories', 'is_active' => '0', 'sort_order' => '2',
]));
check(Cache::getPage('/') === null, 'Banner update did not invalidate homepage cache');
$bannerController->update($bannerId, requestWithPost([
    'title' => 'Day02 banner edited', 'desktop_image' => 'https://example.com/banner.webp',
    'link_url' => '/categories', 'is_active' => '1', 'sort_order' => '2',
]));
$home = (new HomeController())->index()->getBody();
check(str_contains($home, 'Day02 banner edited'), 'Eligible banner is not rendered on homepage');
$bannerController->delete($bannerId);
check($db->fetch('SELECT id FROM banners WHERE id = ?', [$bannerId]) === null, 'Banner delete failed');

// Product availability, publication, overrides, derivatives, and safe deletion.
$db->execute("INSERT INTO products (source, supplier_id, sku, slug, title, category_id, brand_id, supplier_price, sell_price, status, stock_status, primary_image_url, content_state, is_active, is_published, price_override, manual_overrides) VALUES ('supplier','day02-1','D2-1','day02-product','Day02 product',?,?,1000,1999,1,'in_stock','https://example.com/old.jpg','approved',1,1,1999,'[]')", [$categoryId, $brandId]);
$productId = (int)$db->lastInsertId();
$db->execute("INSERT INTO product_images (product_id, url, is_primary) VALUES (?, 'https://example.com/old.jpg', 1)", [$productId]);
$db->execute("UPDATE products SET image_400='/storage/images/old.webp', image_800='/storage/images/old.webp', image_1200='/storage/images/old.webp' WHERE id=?", [$productId]);
$updatePayload = [
    'title' => 'Day02 product edited', 'category_id' => (string)$categoryId, 'brand_id' => (string)$brandId,
    'sell_price' => '1999', 'price_override' => '1999', 'stock_status' => 'in_stock', 'content_state' => 'approved',
    'is_active' => '1', 'is_published' => '1', 'primary_image_url' => 'https://example.com/new.jpg',
    'gallery_images' => ['https://example.com/new.jpg'], 'description_html' => '<p>Updated</p>',
];
(new AdminProductController())->update($productId, requestWithPost($updatePayload));
$product = $db->fetch('SELECT * FROM products WHERE id=?', [$productId]);
check($product['image_400'] === null && $product['image_800'] === null && $product['image_1200'] === null, 'Image update did not clear old derivatives');
check((float)$product['price_override'] === 1999.0, 'Price override was not retained');
check(in_array('title', json_decode((string)$product['manual_overrides'], true) ?: [], true), 'Manual title override not recorded');
check((int)$product['is_published'] === 1, 'Published checkbox was not persisted');
check(count($db->fetchAll('SELECT id FROM product_images WHERE product_id=?', [$productId])) === 1, 'Product gallery records are inconsistent');
if (function_exists('imagecreatetruecolor') && function_exists('imagewebp')) {
    $sourceDir = MTA_ROOT . '/assets/images/products';
    if (!is_dir($sourceDir)) { mkdir($sourceDir, 0755, true); }
    $sourceName = 'admin-' . bin2hex(random_bytes(16)) . '.webp';
    $sourceImage = imagecreatetruecolor(64, 64);
    imagefill($sourceImage, 0, 0, imagecolorallocate($sourceImage, 255, 0, 0));
    imagewebp($sourceImage, $sourceDir . '/' . $sourceName, 80);
    imagedestroy($sourceImage);
    $db->execute('UPDATE products SET primary_image_url=? WHERE id=?', ['/assets/images/products/' . $sourceName, $productId]);
    check((new ImageProcessor($db))->processProduct($productId, '/assets/images/products/' . $sourceName), 'Owned uploaded image did not generate WebP derivatives');
    $derivatives = $db->fetch('SELECT image_400, image_800, image_1200 FROM products WHERE id=?', [$productId]);
    check(str_contains((string)$derivatives['image_400'], 'prod_' . $productId . '_400-') && str_contains((string)$derivatives['image_800'], 'prod_' . $productId . '_800-') && str_contains((string)$derivatives['image_1200'], 'prod_' . $productId . '_1200-'), 'Versioned image derivatives were not saved');
}
$storeProduct = (new StoreProductController())->show('day02-product', new Request());
check($storeProduct->getStatusCode() === 200, 'Published product detail did not resolve');
$detailHtml = $storeProduct->getBody();
check(str_contains($detailHtml, 'In Stock'), 'Customer availability label does not reflect stock_status');
$db->execute('UPDATE products SET is_published=0 WHERE id=?', [$productId]);
check((new StoreProductController())->show('day02-product', new Request())->getStatusCode() === 404, 'Unpublished product remained publicly accessible');
$db->execute("UPDATE products SET is_published=1, status=2, stock_status='out_of_stock' WHERE id=?", [$productId]);
$_SESSION['cart'] = [$productId => 1];
(new CartController())->add(requestWithPost(['product_id' => (string)$productId]));
check((int)($_SESSION['cart'][$productId] ?? 0) === 1, 'Unavailable add unexpectedly changed the existing cart quantity');
$_SESSION['cart'] = [$productId => 1];
check((new CheckoutController())->index(new Request())->getStatusCode() === 302, 'Unavailable cart product passed checkout');
$db->execute("UPDATE products SET status=1, stock_status='in_stock' WHERE id=?", [$productId]);

// Safe no-history deletion and archival when an order references product; preserve order snapshot.
$db->execute("INSERT INTO products (source, sku, slug, title, supplier_price, sell_price, status, stock_status) VALUES ('manual','D2-DELETE','day02-delete','Disposable',1,2,1,'in_stock')");
$noHistoryId = (int)$db->lastInsertId();
(new AdminProductController())->destroy($noHistoryId, requestWithPost([]));
check($db->fetch('SELECT id FROM products WHERE id=?', [$noHistoryId]) === null, 'Unreferenced product deletion failed');
$db->execute("INSERT INTO orders (order_number, customer_name, customer_phone, city, shipping_address, subtotal, delivery_charge, discount, total, status) VALUES ('D2-ORDER','Test','03000000000','Multan','Test address',100,0,0,100,'pending')");
$orderId = (int)$db->lastInsertId();
$db->execute("INSERT INTO order_items (order_id, product_id, product_title, product_sku, unit_price, quantity, total_price) VALUES (?, ?, 'Snapshot title', 'SNAP', 100, 1, 100)", [$orderId, $productId]);
(new AdminProductController())->destroy($productId, requestWithPost([]));
$archived = $db->fetch('SELECT is_active, is_published FROM products WHERE id=?', [$productId]);
$snapshot = $db->fetch('SELECT product_title, unit_price FROM order_items WHERE order_id=?', [$orderId]);
check($archived && (int)$archived['is_active'] === 0 && (int)$archived['is_published'] === 0, 'Ordered product was not archived');
check($snapshot['product_title'] === 'Snapshot title' && (float)$snapshot['unit_price'] === 100.0, 'Order snapshot was modified');

// Supplier sync honors manual overrides using only the local fixture, never the upstream API.
$db->execute("INSERT INTO products (source, supplier_id, sku, slug, title, supplier_price, sell_price, status, stock_status, primary_image_url, content_hash, manual_overrides, is_active, is_published) VALUES ('supplier','00001','MTA-00001','day02-sync-product','Manual protected title',550,999,1,'in_stock','https://example.com/manual.jpg','different-hash','[\"title\",\"primary_image_url\",\"stock_status\"]',1,0)");
$syncId = (int)$db->lastInsertId();
$sync = new SupplierSyncService($db);
$syncStats = $sync->sync('file://' . MTA_ROOT . '/tools/mock_supplier/products.json');
check(($syncStats['status'] ?? '') === 'success', 'Local fixture supplier sync failed: ' . (string)($syncStats['error_message'] ?? 'unknown'));
$synced = $db->fetch('SELECT title, primary_image_url, stock_status, sell_price, price_override, is_published FROM products WHERE id=?', [$syncId]);
check($synced['title'] === 'Manual protected title' && $synced['primary_image_url'] === 'https://example.com/manual.jpg' && $synced['stock_status'] === 'in_stock', 'Supplier sync overwrote protected manual fields');
check((int)$synced['is_published'] === 0, 'Supplier sync republished an unpublished product');

// Guide publication invalidates listing, author, and homepage pages; unpublished guides are not public.
$guideController = new GuideController();
$guideController->store(requestWithPost(['title' => 'Day02 Guide', 'content_html' => '<p>Guide content</p>', 'status' => 'draft', 'author_id' => '1']));
$guide = $db->fetch("SELECT * FROM posts WHERE slug='day02-guide'");
check($guide !== null, 'Guide creation failed');
Cache::setPage('/guides', str_repeat('guide-cache', 80));
$guideController->update((int)$guide['id'], requestWithPost(['title' => 'Day02 Guide', 'content_html' => '<p>Guide content</p>', 'status' => 'published', 'author_id' => '1']));
check(Cache::getPage('/guides') === null, 'Guide update did not invalidate guide listing');
check((new HomeController())->index()->getStatusCode() === 200, 'Homepage failed after guide write');
$guideController->delete((int)$guide['id']);
check($db->fetch('SELECT id FROM posts WHERE id=?', [$guide['id']]) === null, 'Guide deletion failed');
check((new StoreGuideController())->show('day02-guide', new Request())->getStatusCode() === 404, 'Deleted guide remained publicly accessible');

echo "Day02RepairTest: all isolated checks passed.\n";
