<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Admin\SettingsController;
use App\Admin\OrderController;
use App\Core\Cache;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Controllers\CheckoutController;
use App\Controllers\CartController;
use App\Services\DeliveryCalculator;
use App\Services\PricingService;
use App\Services\SettingsService;

function settingCheck(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function settingsRequest(array $post): Request {
    $_SERVER['REQUEST_METHOD']='POST'; $_SERVER['REQUEST_URI']='/settings-test'; $_POST=$post; $_GET=[]; $_FILES=[]; return new Request();
}
function updateSettings(array $post): void { (new SettingsController())->update(settingsRequest($post)); }
$db = Database::getInstance();
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('site_name','Original Store','test','general')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('pricing_threshold','2000','test','pricing')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('pricing_tier1_add','100','test','pricing')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('pricing_tier1_mode','nearest','test','pricing')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('pricing_tier1_ending','99','test','pricing')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('pricing_tier2_add','300','test','pricing')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('pricing_tier2_mode','up','test','pricing')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('pricing_tier2_ending','99','test','pricing')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('delivery_free_threshold','5000','test','delivery')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('delivery_multan_charge','100','test','delivery')");
$db->execute("INSERT OR REPLACE INTO settings (`key`,value,description,group_name) VALUES ('delivery_standard_charge','250','test','delivery')");
SettingsService::forgetCache(); PricingService::resetConfigCache();
$original = (string)SettingsService::get('delivery_standard_charge');
settingCheck($original==='250', 'Test original settings value did not load');

Cache::setPage('/settings-cache-probe', str_repeat('cached-', 20));
updateSettings(['delivery_free_threshold'=>'1000.50','delivery_multan_charge'=>'0','delivery_standard_charge'=>'88.25','show_wa_on_product_cards'=>'0','advance_payment_required'=>'0']);
settingCheck((string)$db->fetchColumn("SELECT value FROM settings WHERE `key`='delivery_free_threshold'")==='1000.50', 'Threshold was not persisted exactly');
settingCheck((string)$db->fetchColumn("SELECT value FROM settings WHERE `key`='delivery_multan_charge'")==='0.00', 'Zero delivery charge was not preserved');
settingCheck((float)SettingsService::get('delivery_standard_charge')===88.25 && (float)mta_setting('delivery_standard_charge')===88.25, 'Authoritative settings readers returned stale delivery rate');
settingCheck(Cache::getPage('/settings-cache-probe')===null, 'Successful settings save did not invalidate page cache');
settingCheck(mta_setting('show_wa_on_product_cards')==='0' && mta_setting('advance_payment_required')==='0', 'Boolean zero values were not saved or read');
$calculator = new DeliveryCalculator($db);
$below = $calculator->calculate(1000.49, 'Lahore');
$at = $calculator->calculate(1000.50, 'Lahore');
$above = $calculator->calculate(1000.51, 'Lahore');
settingCheck((float)$below['charge']===88.25 && empty($below['is_free']), 'Below-threshold order used the wrong delivery rule');
settingCheck((float)$at['charge']===0.0 && !empty($at['is_free']), 'Exact threshold boundary did not receive free delivery');
settingCheck((float)$above['charge']===0.0 && !empty($above['is_free']), 'Above-threshold order did not receive free delivery');
settingCheck((float)$calculator->calculate(10,'Multan')['charge']===0.0, 'Configured zero local delivery charge was not respected');

// Reopening the admin settings page uses the same persisted values.
$settingsPage = (new SettingsController())->index()->getBody();
settingCheck(str_contains($settingsPage, '1000.50') && str_contains($settingsPage, '88.25'), 'Settings form did not reload current database values');

// Actual checkout HTML uses the shared policy for initial charges and totals.
$db->execute("INSERT INTO products (source,sku,slug,title,supplier_price,sell_price,status,stock_status,is_active,is_published) VALUES ('manual','SET-CHECKOUT','settings-checkout','Settings checkout product',999.99,999.99,1,'in_stock',1,1)");
$checkoutProductId=(int)$db->lastInsertId();
Session::set('cart', [$checkoutProductId=>1]);
$cartHtml=(new CartController())->index()->getBody();
settingCheck(str_contains($cartHtml, 'Other cities Rs. 88.25'), 'Cart summary did not show the configured nationwide delivery charge');
updateSettings(['delivery_multan_charge'=>'12.50']);
$checkoutHtml=(new CheckoutController())->index(new Request())->getBody();
settingCheck(str_contains($checkoutHtml, 'Rs. 12.50') && str_contains($checkoutHtml, '1,012.49'), 'Checkout view did not show the saved decimal charge and correct total');

// Pricing settings recalculate current catalog prices, honor overrides, and preserve historical order snapshots.
$db->execute("INSERT INTO products (source,sku,slug,title,supplier_price,sell_price,price_override,status,stock_status,is_active,is_published) VALUES ('manual','SET-PRICE','settings-price','Settings priced product',110,999,NULL,1,'in_stock',1,1)");
$pricedId=(int)$db->lastInsertId();
$db->execute("INSERT INTO products (source,sku,slug,title,supplier_price,sell_price,price_override,status,stock_status,is_active,is_published) VALUES ('manual','SET-OVERRIDE','settings-override','Override product',110,499,499,1,'in_stock',1,1)");
$overrideId=(int)$db->lastInsertId();
$db->execute("INSERT INTO orders (order_number,customer_name,customer_phone,city,shipping_address,subtotal,delivery_charge,discount,total,status) VALUES ('SETTINGS-HIST','Settings Test','03001234567','Multan','Isolated',777.77,0,0,777.77,'pending')");
$orderId=(int)$db->lastInsertId();
$db->execute("INSERT INTO order_items (order_id,product_id,product_title,product_sku,unit_price,quantity,total_price) VALUES (?,?,'Historical snapshot','HIST',777.77,1,777.77)",[$orderId,$pricedId]);
updateSettings(['pricing_threshold'=>'200','pricing_tier1_add'=>'0','pricing_tier1_mode'=>'down','pricing_tier1_ending'=>'25','pricing_tier2_add'=>'0','pricing_tier2_mode'=>'down','pricing_tier2_ending'=>'75']);
settingCheck((float)$db->fetchColumn('SELECT sell_price FROM products WHERE id=?',[$pricedId])===125.0, 'Current product price was not recalculated with configured tier ending');
settingCheck((float)$db->fetchColumn('SELECT sell_price FROM products WHERE id=?',[$overrideId])===499.0, 'Individual manual price override was not preserved');
settingCheck((float)$db->fetchColumn('SELECT unit_price FROM order_items WHERE order_id=?',[$orderId])===777.77 && (float)$db->fetchColumn('SELECT total FROM orders WHERE id=?',[$orderId])===777.77, 'Settings update modified historical order totals');
settingCheck((string)$db->fetchColumn("SELECT value FROM settings WHERE `key`='delivery_free_threshold'")==='1000.50', 'Saving pricing section reset the delivery section');
settingCheck((string)$db->fetchColumn("SELECT value FROM settings WHERE `key`='pricing_tier_threshold'")==='200', 'Legacy pricing threshold alias was not synchronized');

// Required advance policy gates dispatch; optional policy leaves COD dispatch available.
updateSettings(['advance_payment_required'=>'1','advance_minimum_amount'=>'50.00']);
(new OrderController())->update($orderId, settingsRequest(['status'=>'dispatched']));
settingCheck((string)$db->fetchColumn('SELECT status FROM orders WHERE id=?',[$orderId])==='pending', 'Required advance policy allowed an unverified order to dispatch');
$db->execute('UPDATE orders SET advance_amount=50, advance_verified_at=CURRENT_TIMESTAMP WHERE id=?',[$orderId]);
(new OrderController())->update($orderId, settingsRequest(['status'=>'dispatched']));
settingCheck((string)$db->fetchColumn('SELECT status FROM orders WHERE id=?',[$orderId])==='dispatched', 'Sufficient verified advance did not allow dispatch');
$db->execute("UPDATE orders SET status='pending', advance_amount=0, advance_verified_at=NULL WHERE id=?",[$orderId]);
updateSettings(['advance_payment_required'=>'0','advance_minimum_amount'=>'0']);
(new OrderController())->update($orderId, settingsRequest(['status'=>'dispatched']));
settingCheck((string)$db->fetchColumn('SELECT status FROM orders WHERE id=?',[$orderId])==='dispatched', 'Optional advance setting continued to gate dispatch');

// Invalid inputs and failed SQL writes leave all settings in the submitted transaction unchanged.
$beforeName=(string)SettingsService::get('site_name','');
updateSettings(['delivery_free_threshold'=>'-1']);
settingCheck((string)$db->fetchColumn("SELECT value FROM settings WHERE `key`='delivery_free_threshold'")==='1000.50', 'Invalid negative setting changed the database');
$db->execute("CREATE TRIGGER fail_settings_write BEFORE UPDATE ON settings WHEN NEW.`key`='delivery_standard_charge' BEGIN SELECT RAISE(ABORT,'test failure'); END");
updateSettings(['site_name'=>'Should Roll Back','delivery_standard_charge'=>'123.45']);
$db->execute('DROP TRIGGER fail_settings_write');
settingCheck((string)$db->fetchColumn("SELECT value FROM settings WHERE `key`='site_name'")===$beforeName, 'A failed multi-setting write was not rolled back atomically');

// Verify strict cache failure reporting; simulated unlink refusal is not treated as success.
Cache::setPage('/settings-failure-probe', str_repeat('cached-',20));
settingCheck(Cache::flushStrict(static fn(string $file): bool => false)===false, 'Cache invalidation failure was reported as success');
Cache::flushStrict();

// The normal settings service also reloads after a successful save in this process.
SettingsService::forgetCache();
settingCheck((string)mta_setting('delivery_standard_charge')==='88.25', 'Settings value did not persist after cache reload');

echo "StoreSettingsTest: isolated settings, checkout, pricing, rollback, and cache checks passed.\n";


