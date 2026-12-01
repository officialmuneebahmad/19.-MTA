<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\Request;
use App\Controllers\ProductController as StoreProductController;
use App\Controllers\CategoryController as StoreCategoryController;
use App\Controllers\BrandController as StoreBrandController;
use App\Services\StoreRestoreService;
use App\Services\StoreBackupService;
use App\Core\Response;

function restoreCheck(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
    echo "[PASS] {$message}\n";
}

$db = Database::getInstance();
$tag = bin2hex(random_bytes(5));
$base = 900000000 + random_int(0, 9000000);
$db->execute('INSERT INTO categories (id,name,slug) VALUES (?,?,?)', [$base, 'Local collision ' . $tag, 'local-collision-' . $tag]);
$db->execute("INSERT INTO products (id,supplier_id,sku,slug,title,supplier_price,sell_price) VALUES (?,?,?, ?, ?, 10, 20)", [$base + 1, 'local-' . $tag, 'LOCAL-' . $tag, 'local-product-' . $tag, 'Local product']);
$db->execute('INSERT INTO orders (id,order_number,customer_name,customer_phone,city,shipping_address) VALUES (?,?,?,?,?,?)', [$base + 2, 'LOCAL-' . $tag, 'Local', '03000000000', 'Multan', 'Local address']);

$datasets = [
    'categories' => [['id'=>$base,'parent_id'=>null,'slug'=>'restore-' . $tag,'name'=>'Restore ' . $tag,'is_active'=>1]],
    'brands' => [['id'=>$base + 10,'name'=>'Restore Brand ' . $tag,'slug'=>'restore-brand-' . $tag,'is_active'=>1]],
    'products' => [['id'=>$base + 1,'source'=>'supplier','supplier_id'=>'restore-supplier-' . $tag,'sku'=>'RESTORE-' . $tag,'slug'=>'restore-product-' . $tag,'title'=>'Restore Product ' . $tag,'category_id'=>$base,'brand_id'=>$base + 10,'supplier_price'=>10,'sell_price'=>20,'price_override'=>17,'description_html'=>'<p>Safe</p><script>alert(1)</script>','stock_status'=>'in_stock','is_active'=>1,'is_published'=>1]],
    'orders' => [['id'=>$base + 2,'order_number'=>'RESTORE-' . $tag,'customer_name'=>'Restore Customer','customer_phone'=>'03000000001','city'=>'Multan','shipping_address'=>'Restore address','subtotal'=>20,'total'=>20,'payment_method'=>'cod','status'=>'pending']],
    'order_items' => [['id'=>$base + 3,'order_id'=>$base + 2,'product_id'=>$base + 1,'product_title'=>'Restore Product ' . $tag,'product_sku'=>'RESTORE-' . $tag,'unit_price'=>20,'quantity'=>1,'total_price'=>20]],
    'settings' => [['key'=>'admin_path','value'=>'must-not-import','group_name'=>'security']],
];

$beforeProducts = (int)$db->fetchColumn('SELECT COUNT(*) FROM products');
$preview = StoreRestoreService::preview($datasets);
restoreCheck((int)$db->fetchColumn('SELECT COUNT(*) FROM products') === $beforeProducts, 'Restore preview makes no database changes');
restoreCheck($preview['invalid'] === 0 && $preview['missing_relationships'] === 0, 'Valid backup records and relationships pass preview checks');

$result = StoreRestoreService::apply($datasets);
restoreCheck($result['created'] === 5, 'Restore adds supported catalog and order records while skipping protected settings');
$product = $db->fetch('SELECT * FROM products WHERE supplier_id=?', ['restore-supplier-' . $tag]);
$order = $db->fetch('SELECT * FROM orders WHERE order_number=?', ['RESTORE-' . $tag]);
$item = $db->fetch('SELECT * FROM order_items WHERE order_id=?', [(int)$order['id']]);
restoreCheck((int)$product['id'] !== $base + 1 && (int)$product['category_id'] !== $base && (int)$product['brand_id'] === $base + 10, 'ID collisions are remapped and product relationships stay connected');
restoreCheck((int)$item['product_id'] === (int)$product['id'] && (int)$item['order_id'] === (int)$order['id'], 'Order item product and order references are restored');
restoreCheck((float)$product['price_override'] === 17.0, 'Manual selling-price override is preserved from the backup');
restoreCheck(!str_contains((string)$product['description_html'], '<script'), 'Imported article and product HTML is sanitized');
restoreCheck((string)$db->fetchColumn('SELECT value FROM settings WHERE key=?', ['admin_path']) !== 'must-not-import', 'Security settings are never imported');
$request = static function (): Request { $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['REQUEST_URI']='/restore-test'; $_GET=[]; $_POST=[]; return new Request(); };
restoreCheck((new StoreProductController())->show('restore-product-' . $tag, $request())->getStatusCode() === 200, 'Restored published product is readable through the storefront controller');
restoreCheck((new StoreCategoryController())->show('restore-' . $tag, $request())->getStatusCode() === 200, 'Restored category is readable through the storefront controller');
restoreCheck((new StoreBrandController())->show('restore-brand-' . $tag, $request())->getStatusCode() === 200, 'Restored brand is readable through the storefront controller');
$unsafe = $datasets;
$unsafe['products'][0]['supplier_id'] = 'unsafe-' . $tag;
$unsafe['products'][0]['slug'] = 'unsafe-' . $tag;
$unsafe['products'][0]['primary_image_url'] = 'javascript:alert(1)';
restoreCheck(StoreRestoreService::preview($unsafe)['invalid'] === 1, 'Unsafe image schemes are rejected in preview');

$repeat = StoreRestoreService::apply($datasets);
restoreCheck($repeat['created'] === 0 && $repeat['skipped'] >= 5, 'Repeated restore is idempotent and skips matching records');

if (class_exists(ZipArchive::class)) {
    $archive = StoreBackupService::create();
    $validatedArchive = StoreBackupService::validate($archive['path']);
    restoreCheck(($validatedArchive['manifest']['version'] ?? null) === StoreBackupService::VERSION, 'Created ZIP opens and its versioned manifest validates');
    restoreCheck(($validatedArchive['manifest']['datasets'][0]['records'] ?? -1) === $archive['counts']['categories'], 'Manifest dataset counts match exported records');
    restoreCheck(!array_key_exists('users', $validatedArchive['datasets']) && !array_key_exists('audit_log', $validatedArchive['datasets']), 'Archive excludes administrator and audit tables');
    @unlink($archive['path']);
} else {
    try { StoreBackupService::create(); restoreCheck(false, 'Missing ZIP extension is rejected safely'); }
    catch (RuntimeException $e) { restoreCheck(str_contains($e->getMessage(), 'ZIP support'), 'Missing ZIP extension is reported safely before export'); }
}
$privateDir = StoreBackupService::privateDirectory('imports');
$privateReal = realpath($privateDir); $publicReal = realpath(MTA_PUBLIC);
restoreCheck($privateReal !== false && $publicReal !== false && !str_starts_with($privateReal, $publicReal . DIRECTORY_SEPARATOR), 'Private staging directory resolves outside the public document root');

$settingKey = 'phone_display';
$originalSetting = $db->fetchColumn('SELECT value FROM settings WHERE `key`=?', [$settingKey]);
$db->execute('UPDATE settings SET value=? WHERE `key`=?', ['Restore test original', $settingKey]);
$settingRestore = ['settings'=>[['key'=>$settingKey,'value'=>'Restore test updated','group_name'=>'contact']]];
if (class_exists(ZipArchive::class)) {
    $settingResult = StoreRestoreService::apply($settingRestore);
    $backupValid = is_string($settingResult['pre_import_backup'] ?? null) && is_file($settingResult['pre_import_backup']);
    restoreCheck($settingResult['updated'] === 1 && $backupValid, 'Existing safe settings update only after a retained verified pre-import backup');
    if ($backupValid) { @unlink($settingResult['pre_import_backup']); }
} else {
    try { StoreRestoreService::apply($settingRestore); restoreCheck(false, 'Settings update is blocked without a pre-import backup'); }
    catch (RuntimeException) { restoreCheck((string)$db->fetchColumn('SELECT value FROM settings WHERE `key`=?', [$settingKey]) === 'Restore test original', 'Settings update aborts safely when pre-import backup cannot be made'); }
}
$db->execute('UPDATE settings SET value=? WHERE `key`=?', [$originalSetting, $settingKey]);

$routes = file_get_contents(dirname(__DIR__) . '/app/routes.php');
restoreCheck(str_contains($routes, "'uploadBackup'], " . '$adminCsrfMw') && str_contains($routes, "'restoreBackup'], " . '$adminCsrfMw'), 'Backup upload and restore routes require admin and CSRF middleware');
$downloadPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mta-response-test-' . bin2hex(random_bytes(8)) . '.zip';
file_put_contents($downloadPath, 'private fixture');
$download = (new Response())->fileDownload($downloadPath, 'backup.zip', true);
ob_start(); $download->send(); $streamed = ob_get_clean();
restoreCheck($streamed === 'private fixture' && !is_file($downloadPath), 'Private download streams content and deletes its one-use file');
