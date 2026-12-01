<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Cache;
use App\Core\Database;
use App\Core\Request;
use App\Admin\ProductController as AdminProductController;
use App\Controllers\ProductController as StoreProductController;
use App\Services\SupplierSyncService;

function galleryCheck(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function galleryRequest(array $post, array $files = []): Request {
    $_SERVER['REQUEST_METHOD'] = 'POST'; $_SERVER['REQUEST_URI'] = '/test'; $_POST = $post; $_GET = []; $_FILES = $files; return new Request();
}
$db = Database::getInstance();
$db->execute("INSERT INTO products (source, sku, slug, title, supplier_price, sell_price, status, stock_status, primary_image_url, content_state, is_active, is_published, manual_overrides) VALUES ('manual','GALLERY-TEST','gallery-test-product','Gallery test product',100,199,1,'in_stock','https://images.example.test/a.jpg','approved',1,1,'[]')");
$productId = (int)$db->lastInsertId();
$db->execute("INSERT INTO product_images (product_id,url,alt_text,sort_order,is_primary) VALUES (?, 'https://images.example.test/a.jpg','Primary A',0,1)", [$productId]);
$db->execute("INSERT INTO product_images (product_id,url,alt_text,sort_order,is_primary) VALUES (?, 'https://images.example.test/b.jpg','Side B',1,0)", [$productId]);
$rows = $db->fetchAll('SELECT id,url FROM product_images WHERE product_id=? ORDER BY sort_order,id', [$productId]);
$idA = (int)$rows[0]['id']; $idB = (int)$rows[1]['id'];
function updateGallery(int $id, array $gallery, array $extra = [], array $files = []): void {
    $base = ['title'=>'Gallery test product','sell_price'=>'199','stock_status'=>'in_stock','content_state'=>'approved','is_active'=>'1','is_published'=>'1','primary_image_url'=>'https://images.example.test/a.jpg'];
    (new AdminProductController())->update($id, galleryRequest(array_merge($base,$gallery,$extra), $files));
}

// Add a URL image and select it as primary while retaining existing records.
updateGallery($productId, [
 'gallery_id'=>[(string)$idA,(string)$idB,''], 'gallery_key'=>[(string)$idA,(string)$idB,'new-c'],
 'gallery_url'=>['https://images.example.test/a.jpg','https://images.example.test/b.jpg','https://images.example.test/c.jpg'],
 'gallery_alt'=>['Primary A','Side B','Side C'], 'gallery_order'=>['0','1','2'], 'gallery_primary_id'=>(string)$idA, 'gallery_primary_key'=>'new-c',
]);
$gallery = $db->fetchAll('SELECT * FROM product_images WHERE product_id=? ORDER BY sort_order,id', [$productId]);
galleryCheck(count($gallery)===3, 'Adding a gallery URL did not preserve all three images');
galleryCheck((string)$db->fetch('SELECT primary_image_url FROM products WHERE id=?',[$productId])['primary_image_url']==='https://images.example.test/c.jpg', 'New URL could not become the primary image');
galleryCheck((int)$gallery[2]['is_primary']===1, 'Selected new primary was not persisted');

// Reorder retained rows, then remove one without affecting another product.
$idC = (int)$gallery[2]['id'];
updateGallery($productId, [
 'gallery_id'=>[(string)$idC,(string)$idB], 'gallery_key'=>[(string)$idC,(string)$idB],
 'gallery_url'=>['https://images.example.test/c.jpg','https://images.example.test/b.jpg'],
 'gallery_alt'=>['Side C','Side B'], 'gallery_order'=>['0','1'], 'gallery_primary_id'=>(string)$idC,
]);
$gallery = $db->fetchAll('SELECT * FROM product_images WHERE product_id=? ORDER BY sort_order,id', [$productId]);
galleryCheck(count($gallery)===2 && (int)$gallery[0]['id']===$idC && (int)$gallery[0]['is_primary']===1, 'Gallery reorder or removal failed');

$db->execute("INSERT INTO products (source, sku, slug, title, supplier_price, sell_price) VALUES ('manual','GALLERY-OTHER','gallery-other-product','Other product',1,2)");
$otherId = (int)$db->lastInsertId();
$db->execute("INSERT INTO product_images (product_id,url) VALUES (?, 'https://images.example.test/other.jpg')", [$otherId]);
$otherGalleryId = (int)$db->lastInsertId();
$before = count($db->fetchAll('SELECT id FROM product_images WHERE product_id=?',[$productId]));
updateGallery($productId, [
 'gallery_id'=>[(string)$otherGalleryId], 'gallery_key'=>['foreign'], 'gallery_url'=>['https://images.example.test/other.jpg'],
 'gallery_alt'=>['Foreign'], 'gallery_order'=>['0'], 'gallery_primary_id'=>(string)$otherGalleryId,
]);
galleryCheck(count($db->fetchAll('SELECT id FROM product_images WHERE product_id=?',[$productId]))===$before, 'Foreign gallery ID altered the current product gallery');
galleryCheck($db->fetch('SELECT id FROM product_images WHERE id=? AND product_id=?',[$otherGalleryId,$otherId])!==null, 'Foreign gallery record was changed');

Cache::setPage('/products/gallery-test-product', str_repeat('cached-page-', 20));
updateGallery($productId, [
 'gallery_id'=>[(string)$idB], 'gallery_key'=>[(string)$idB], 'gallery_url'=>['https://images.example.test/b.jpg'],
 'gallery_alt'=>['Side B'], 'gallery_order'=>['0'], 'gallery_primary_id'=>(string)$idB,
]);
galleryCheck(Cache::getPage('/products/gallery-test-product')===null, 'Product detail cache was not invalidated after gallery update');
$detail = (new StoreProductController())->show('gallery-test-product', new Request());
galleryCheck($detail->getStatusCode()===200 && str_contains($detail->getBody(),'product-gallery-thumb'), 'Storefront gallery was not rendered');
galleryCheck(substr_count($detail->getBody(),'https://images.example.test/b.jpg') <= 2, 'Storefront emitted duplicate gallery image URLs');
$savedGalleryCount = count($db->fetchAll('SELECT id FROM product_images WHERE product_id=?', [$productId]));
$uploadFailure = ['name'=>['reject.jpg'],'type'=>['image/jpeg'],'tmp_name'=>[''],'error'=>[UPLOAD_ERR_INI_SIZE],'size'=>[9000000]];
updateGallery($productId, [
 'gallery_id'=>[(string)$idB], 'gallery_key'=>[(string)$idB], 'gallery_url'=>['https://images.example.test/b.jpg'],
 'gallery_alt'=>['Side B'], 'gallery_order'=>['0'], 'gallery_primary_id'=>(string)$idB,
], [], ['gallery_upload'=>$uploadFailure]);
galleryCheck(count($db->fetchAll('SELECT id FROM product_images WHERE product_id=?', [$productId]))===$savedGalleryCount, 'Rejected upload changed the saved gallery');

// Local mini-feed verifies supplier image updates preserve the admin's other gallery rows.
$fixture = json_decode((string)file_get_contents(MTA_ROOT . '/tools/mock_supplier/products.json'), true);
$feedProduct = $fixture['Products'][0];
$feedProduct['ProductId'] = 'DAY03-GALLERY-SUPPLIER';
$feedProduct['ProductTitle'] = 'Day03 Authentic Gallery Accessory';
$feedProduct['ProductImage'] = 'https://cdn.computerzone.pk/products/day03-first.webp';
$feedProduct['ProductUpdate'] = '2026-12-01 10:00:00';
$miniFeed = $fixture; $miniFeed['Products'] = [$feedProduct];
$miniFeedPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mta-day03-feed-' . bin2hex(random_bytes(8)) . '.json';
file_put_contents($miniFeedPath, json_encode($miniFeed, JSON_UNESCAPED_SLASHES));
$sync = new SupplierSyncService($db);
$syncResult = $sync->sync('file://' . $miniFeedPath);
galleryCheck(($syncResult['status'] ?? '') === 'success', 'Local mini supplier feed did not sync');
$supplierProduct = $db->fetch("SELECT id FROM products WHERE supplier_id='DAY03-GALLERY-SUPPLIER'");
galleryCheck($supplierProduct !== null, 'Mini supplier product was not imported');
$supplierProductId = (int)$supplierProduct['id'];
$db->execute("INSERT INTO product_images (product_id,url,alt_text,sort_order,is_primary) VALUES (?, 'https://admin.example.test/extra.webp','Admin extra',1,0)", [$supplierProductId]);
$feedProduct['ProductImage'] = 'https://cdn.computerzone.pk/products/day03-updated.webp';
$feedProduct['ProductUpdate'] = '2026-12-01 11:00:00';
$miniFeed['Products'] = [$feedProduct];
file_put_contents($miniFeedPath, json_encode($miniFeed, JSON_UNESCAPED_SLASHES));
$syncResult = $sync->sync('file://' . $miniFeedPath);
galleryCheck(($syncResult['status'] ?? '') === 'success', 'Changed local mini supplier feed did not sync');
$supplierImages = $db->fetchAll('SELECT url,is_primary FROM product_images WHERE product_id=? ORDER BY sort_order,id', [$supplierProductId]);
galleryCheck(count($supplierImages)===2 && in_array('https://admin.example.test/extra.webp', array_column($supplierImages,'url'), true), 'Supplier update removed the admin gallery image');
galleryCheck(in_array('https://cdn.computerzone.pk/products/day03-updated.webp', array_column($supplierImages,'url'), true), 'Supplier image update was not reflected in the gallery');
unlink($miniFeedPath);

echo "ProductGalleryTest: isolated gallery checks passed.\n";
