<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Admin\BannerController;
use App\Admin\BrandController;
use App\Admin\CategoryController;
use App\Admin\GuideController;
use App\Admin\OrderController;
use App\Admin\ProductController;
use App\Admin\SyncController;
use App\Controllers\ProductController as StoreProductController;
use App\Controllers\GuideController as StoreGuideController;
use App\Controllers\HomeController;
use App\Controllers\CategoryController as StoreCategoryController;
use App\Controllers\SeoController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Cache;

function moduleCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } echo "[PASS] {$message}\n"; }
function moduleRequest(string $method, array $get = [], array $post = []): Request {
    $_SERVER['REQUEST_METHOD'] = $method; $_SERVER['REQUEST_URI'] = '/module-test'; $_GET = $get; $_POST = $post; $_FILES = []; return new Request();
}
$db = Database::getInstance(); $tag = bin2hex(random_bytes(4));
$db->execute('INSERT INTO categories (name,slug,is_active,created_at) VALUES (?,?,1,CURRENT_TIMESTAMP)', ['Module ' . $tag, 'module-' . $tag]);
$catId = (int)$db->lastInsertId();
$db->execute('INSERT INTO categories (name,slug,is_active,created_at) VALUES (?,?,1,CURRENT_TIMESTAMP)', ['Manual ' . $tag, 'manual-' . $tag]);
$manualCatId = (int)$db->lastInsertId();
$db->execute('INSERT INTO categories (name,slug,is_active,created_at) VALUES (?,?,1,CURRENT_TIMESTAMP)', ['Mapped ' . $tag, 'mapped-' . $tag]);
$targetCatId = (int)$db->lastInsertId();
$db->execute('INSERT INTO brands (name,slug,is_active,created_at,updated_at) VALUES (?,?,1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)', ['Maker ' . $tag, 'maker-' . $tag]);
$brandId = (int)$db->lastInsertId();
$db->execute("INSERT INTO products (source,sku,supplier_id,slug,title,category_id,brand_id,supplier_category_id,supplier_price,sell_price,status,stock_status,is_active,is_published,manual_overrides) VALUES ('supplier',?,?,?,?,?,?,?,50,100,1,'in_stock',1,0,'[]')", ['SKU-' . $tag, 'SUP-' . $tag, 'module-product-' . $tag, 'Module Product ' . $tag, $catId, $brandId, 'SC-' . $tag]);
$productId = (int)$db->lastInsertId();
$db->execute("INSERT INTO products (source,sku,supplier_id,slug,title,category_id,brand_id,supplier_category_id,supplier_price,sell_price,status,stock_status,is_active,is_published,manual_overrides) VALUES ('supplier',?,?,?,?,?,?,?,50,100,1,'in_stock',1,0,'[\"category_id\"]')", ['SKU-MAN-' . $tag, 'SUP-MAN-' . $tag, 'module-manual-' . $tag, 'Manual Category ' . $tag, $manualCatId, $brandId, 'SC-' . $tag]);
$manualProductId = (int)$db->lastInsertId();
$db->execute('INSERT INTO supplier_category_map (supplier_category_id,supplier_category_title,site_category_id) VALUES (?,?,?)', ['SC-' . $tag, 'Supplier Cat ' . $tag, $catId]);
$mappingId = (int)$db->lastInsertId();
$db->execute('INSERT INTO orders (order_number,customer_name,customer_phone,city,shipping_address,subtotal,total,payment_method,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP)', ['MOD-' . $tag, 'Module Customer', '03001234567', 'Multan', 'Test address', 100, 100, 'cod', 'pending']);

$html = (new ProductController())->index(moduleRequest('GET', ['q' => 'SUP-' . $tag]))->getBody();
moduleCheck(str_contains($html, 'Module Product ' . $tag) && str_contains($html, 'Supplier cost') && str_contains($html, 'Content status'), 'Product filters render supplier-ID results and management fields');
(new CategoryController())->updateMapping(moduleRequest('POST', [], ['mapping_id' => $mappingId, 'site_category_id' => $targetCatId]));
moduleCheck((int)$db->fetchColumn('SELECT category_id FROM products WHERE id=?', [$productId]) === $targetCatId, 'Supplier mapping updates products without a manual category choice');
moduleCheck((int)$db->fetchColumn('SELECT category_id FROM products WHERE id=?', [$manualProductId]) === $manualCatId, 'Existing manual category choice remains stored during supplier remapping');
(new ProductController())->bulkUpdate(moduleRequest('POST', [], ['product_ids' => [$productId], 'publication' => 'published']));
moduleCheck((int)$db->fetchColumn('SELECT is_published FROM products WHERE id=?', [$productId]) === 1, 'Bulk product publication updates the storefront record');
(new ProductController())->update($productId, moduleRequest('POST', [], ['title'=>'Updated Module Product ' . $tag, 'category_id'=>$targetCatId, 'brand_id'=>$brandId, 'sell_price'=>'1234', 'price_override'=>'1234', 'stock_status'=>'out_of_stock', 'content_state'=>'approved', 'is_active'=>'1', 'is_published'=>'1', 'description_html'=>'<p>Updated product description</p>', 'meta_title'=>'Updated Product SEO']));
$publicProduct = (new StoreProductController())->show('module-product-' . $tag, moduleRequest('GET'));
moduleCheck($publicProduct->getStatusCode() === 200 && str_contains($publicProduct->getBody(), 'Updated Module Product ' . $tag) && str_contains($publicProduct->getBody(), '1,299'), 'Product edit invalidates cache and storefront read shows the saved title and manual price');
moduleCheck(str_contains((new SeoController())->products()->getBody(), 'module-product-' . $tag), 'Product publication refreshes the public product sitemap');
moduleCheck((string)$db->fetchColumn('SELECT stock_status FROM products WHERE id=?', [$productId]) === 'out_of_stock', 'Product editor persists supplier availability separately as stock status');
$publicCategory = (new StoreCategoryController())->show('mapped-' . $tag, moduleRequest('GET'));
moduleCheck($publicCategory->getStatusCode() === 200 && str_contains($publicCategory->getBody(), 'Updated Module Product ' . $tag), 'Supplier category remap is reflected on the public category listing');
(new CategoryController())->update($targetCatId, moduleRequest('POST', [], ['name'=>'Mapped ' . $tag, 'slug'=>'mapped-renamed-' . $tag, 'is_active'=>'1']));
moduleCheck((string)$db->fetchColumn('SELECT target_url FROM redirects WHERE source_url=?', ['/categories/mapped-' . $tag]) === '/categories/mapped-renamed-' . $tag, 'Category slug changes create a permanent old-URL redirect');
moduleCheck(str_contains((new SeoController())->categories()->getBody(), 'mapped-renamed-' . $tag), 'Category changes refresh the public category sitemap');

$catHtml = (new CategoryController())->index()->getBody(); moduleCheck(str_contains($catHtml, 'Delete unused') && str_contains($catHtml, 'Linked items'), 'Category screen shows referenced-item protection and linked counts');

$orderHtml = (new OrderController())->index(moduleRequest('GET', ['q' => 'Module Customer', 'status' => 'pending']))->getBody();
moduleCheck(str_contains($orderHtml, 'MOD-' . $tag) && str_contains($orderHtml, '03001234567'), 'Order search filters by customer and phone and displays order details');

$brandHtml = (new BrandController())->index(moduleRequest('GET'))->getBody(); moduleCheck(str_contains($brandHtml, 'Add a brand') && str_contains($brandHtml, 'Maker ' . $tag) && str_contains($brandHtml, 'Deletion unavailable while products are linked'), 'Brand manager includes create flow and guards linked brands against deletion');
(new BrandController())->delete($brandId);
moduleCheck((int)$db->fetchColumn('SELECT COUNT(*) FROM brands WHERE id=?', [$brandId]) === 1, 'Referenced brand cannot be deleted');
$db->execute('INSERT INTO brands (name,slug,is_active) VALUES (?,?,1)', ['Unused ' . $tag, 'unused-' . $tag]);
$unusedBrandId = (int)$db->lastInsertId();
(new BrandController())->delete($unusedBrandId);
moduleCheck((int)$db->fetchColumn('SELECT COUNT(*) FROM brands WHERE id=?', [$unusedBrandId]) === 0 && (string)$db->fetchColumn('SELECT target_url FROM redirects WHERE source_url=?', ['/brands/unused-' . $tag]) === '/brands', 'Unused brand deletion redirects its old URL to the brand directory');
$bannerHtml = (new BannerController())->index()->getBody(); moduleCheck(str_contains($bannerHtml, 'Homepage banners') && str_contains($bannerHtml, 'Add a slide'), 'Banner management renders ordered slides and a create workflow');
(new BannerController())->store(moduleRequest('POST', [], ['title'=>'Module Banner ' . $tag, 'desktop_image'=>'https://images.example.test/banner-' . $tag . '.webp', 'link_url'=>'/categories', 'button_text'=>'Shop', 'sort_order'=>'1', 'is_active'=>'1']));
$bannerId = (int)$db->fetchColumn('SELECT id FROM banners WHERE title=?', ['Module Banner ' . $tag]);
moduleCheck($bannerId > 0 && str_contains((new HomeController())->index()->getBody(), 'Module Banner ' . $tag), 'Created banner appears in the actual public homepage read path');
Cache::setPage('/', 'cached-homepage-probe-content-that-is-long-enough');
(new BannerController())->delete($bannerId);
moduleCheck(Cache::getPage('/') === null && !str_contains((new HomeController())->index()->getBody(), 'Module Banner ' . $tag), 'Banner deletion invalidates homepage cache and removes its public slide');

$articleTitle = 'Module Article ' . $tag;
(new GuideController())->store(moduleRequest('POST', [], ['title' => $articleTitle, 'slug' => 'module-article-' . $tag, 'content_html' => '<h2>Safe</h2><script>alert(1)</script><p onclick="bad()">Text</p>', 'status' => 'published', 'published_at' => '2026-11-25T10:30', 'featured_image' => '/assets/images/article.webp', 'featured_image_alt' => 'Article photo']));
$article = $db->fetch('SELECT * FROM posts WHERE slug=?', ['module-article-' . $tag]);
moduleCheck($article && $article['status'] === 'published' && str_contains($article['content_html'], '<h2>Safe</h2>') && !str_contains($article['content_html'], '<script') && !str_contains($article['content_html'], 'onclick') && $article['published_at'] === '2026-11-25 10:30:00', 'Article save sanitizes unsafe HTML and persists publication metadata');
moduleCheck(str_contains((new SeoController())->guides()->getBody(), 'module-article-' . $tag), 'Article publishing refreshes the public guide sitemap');
$guideHtml = (new GuideController())->index(moduleRequest('GET', ['q' => $articleTitle, 'status' => 'published']))->getBody(); moduleCheck(str_contains($guideHtml, $articleTitle), 'Article list search and published filter show the saved article');
$publicGuide = (new StoreGuideController())->show('module-article-' . $tag, moduleRequest('GET'));
moduleCheck($publicGuide->getStatusCode() === 200 && str_contains($publicGuide->getBody(), $articleTitle) && str_contains($publicGuide->getBody(), 'Article photo'), 'Published article is available through the public controller with featured-image alt text');
(new GuideController())->store(moduleRequest('POST', [], ['title'=>'Private Draft ' . $tag, 'slug'=>'private-draft-' . $tag, 'content_html'=>'<p>Private body</p>', 'status'=>'draft']));
$privateGuide = (new StoreGuideController())->show('private-draft-' . $tag, moduleRequest('GET'));
moduleCheck($privateGuide->getStatusCode() === 404, 'Draft articles remain private on the public website');

$beforePurge = (int)$db->fetchColumn('SELECT COUNT(*) FROM products');
(new SyncController())->purgeAndSync();
(new SyncController())->seedFallback();
moduleCheck((int)$db->fetchColumn('SELECT COUNT(*) FROM products') === $beforePurge, 'Legacy purge routes are inert and preserve the catalog');
$syncHtml = (new SyncController())->index()->getBody();
moduleCheck(str_contains($syncHtml, 'Last successful run') && !str_contains($syncHtml, 'Clean & Fresh Sync') && !str_contains($syncHtml, 'Target: 991'), 'Supplier dashboard reports available run state without unsafe purge or fabricated feed targets');

$db->execute('DELETE FROM orders WHERE order_number=?', ['MOD-' . $tag]);
$db->execute('DELETE FROM posts WHERE slug=?', ['module-article-' . $tag]);
$db->execute('DELETE FROM posts WHERE slug=?', ['private-draft-' . $tag]);
$db->execute('DELETE FROM products WHERE id IN (?,?)', [$productId, $manualProductId]);
$db->execute('DELETE FROM supplier_category_map WHERE id=?', [$mappingId]);
$db->execute('DELETE FROM brands WHERE id=?', [$brandId]);
$db->execute('DELETE FROM categories WHERE id=?', [$catId]);
$db->execute('DELETE FROM categories WHERE id=?', [$manualCatId]);
$db->execute('DELETE FROM categories WHERE id=?', [$targetCatId]);
$db->execute('DELETE FROM redirects WHERE source_url IN (?,?)', ['/categories/mapped-' . $tag, '/brands/unused-' . $tag]);

