<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Additive restore with stable identifiers; conflicts are skipped and never delete rows. */
final class StoreRestoreService
{
    private const MATCH = [
        'categories' => ['slug'], 'brands' => ['slug'], 'products' => ['supplier_id'],
        'product_images' => ['id'], 'orders' => ['order_number'], 'order_items' => ['id'],
        'banners' => ['id'], 'posts' => ['slug'], 'authors' => ['slug'], 'redirects' => ['source_url'],
        'supplier_category_map' => ['supplier_category_id','supplier_subcategory_id'], 'settings' => ['key'],
    ];
    private const ORDER = ['categories','brands','authors','products','supplier_category_map','product_images','banners','posts','redirects','orders','order_items','settings'];
    private const FORBIDDEN_SETTINGS = ['admin_path','supplier_api_url','supplier_api_key','supplier_api_token','ai_api_key','smtp_password','smtp_pass','require_2fa'];

    public static function preview(array $datasets): array
    {
        $db = Database::getInstance();
        $summary = ['create'=>0,'update'=>0,'skip'=>0,'invalid'=>0,'missing_relationships'=>0,'datasets'=>[]];
        $incomingIds = [];
        $seenKeys = [];
        foreach (self::ORDER as $candidate) { foreach (($datasets[$candidate] ?? []) as $candidateRow) { if (isset($candidateRow['id'])) { $incomingIds[$candidate][(int)$candidateRow['id']] = true; } } }
        foreach (self::ORDER as $table) {
            foreach (($datasets[$table] ?? []) as $row) {
                if (!is_array($row) || !self::validRecord($table, $row)) { $summary['invalid']++; continue; }
                $where = self::matchWhere($table, $row);
                $existing = $where ? $db->fetch('SELECT * FROM `' . $table . '` WHERE ' . $where[0] . ' LIMIT 1', $where[1]) : null;
                if ($table === 'products' && !$existing && !empty($row['slug'])) { $existing = $db->fetch('SELECT * FROM products WHERE slug=? LIMIT 1', [(string)$row['slug']]); }
                // Products are always skipped on conflict to retain manual overrides and gallery edits.
                $action = !$existing ? 'create' : 'skip';
                if ($table === 'settings' && $existing && StoreBackupService::isSafeSetting((string)($row['key'] ?? ''))) {
                    $changed = (string)($existing['value'] ?? '') !== (string)($row['value'] ?? '')
                        || (string)($existing['description'] ?? '') !== (string)($row['description'] ?? '')
                        || (string)($existing['group_name'] ?? 'general') !== (string)($row['group_name'] ?? 'general');
                    $action = $changed ? 'update' : 'skip';
                }
                $stableKey = json_encode($where[1] ?? [$row['id'] ?? null]);
                if (isset($seenKeys[$table][$stableKey])) { $action = 'skip'; }
                $seenKeys[$table][$stableKey] = true;
                $refs = ['category_id'=>'categories','brand_id'=>'brands','author_id'=>'authors','site_category_id'=>'categories','product_id'=>'products','order_id'=>'orders'];
                foreach ($refs as $field=>$refTable) {
                    if (!isset($row[$field]) || $row[$field] === '' || $row[$field] === null) { continue; }
                    $exists = $db->fetch('SELECT id FROM `' . $refTable . '` WHERE id = ?', [(int)$row[$field]]) || isset($incomingIds[$refTable][(int)$row[$field]]);
                    if (!$exists) { $summary['missing_relationships']++; $action = 'skip'; }
                }
                if ($table === 'settings' && !StoreBackupService::isSafeSetting((string)($row['key'] ?? ''))) { $action='skip'; }
                $summary[$action]++;
                $summary['datasets'][$table][$action] = ($summary['datasets'][$table][$action] ?? 0) + 1;
            }
        }
        return $summary;
    }

    public static function apply(array $datasets): array
    {
        $preview = self::preview($datasets);
        if ($preview['invalid'] > 0) { throw new \RuntimeException('The backup contains invalid records. No data was imported.'); }
        $preImportBackup = null;
        if ($preview['update'] > 0) {
            $preImportBackup = StoreBackupService::create('pre-import');
            try {
                $verified = StoreBackupService::validate($preImportBackup['path']);
                if (!is_file($preImportBackup['path']) || filesize($preImportBackup['path']) < 100 || ($verified['manifest']['version'] ?? null) !== StoreBackupService::VERSION) { throw new \RuntimeException('Backup validation did not pass.'); }
            } catch (\Throwable $e) {
                if (is_file($preImportBackup['path'])) { @unlink($preImportBackup['path']); }
                throw new \RuntimeException('Pre-import backup could not be verified. Import was stopped.', 0, $e);
            }
        }
        $db = Database::getInstance();
        $pdo = $db->getPdo();
        $created = 0; $updated = 0; $skipped = 0; $media = 0; $idMaps = [];
        $pdo->beginTransaction();
        try {
            foreach (self::ORDER as $table) {
                foreach (($datasets[$table] ?? []) as $row) {
                    if (!is_array($row) || !self::validRecord($table, $row)) { $skipped++; continue; }
                    if ($table === 'settings' && !StoreBackupService::isSafeSetting((string)$row['key'])) { $skipped++; continue; }
                    $sourceId = isset($row['id']) ? (int)$row['id'] : null;
                    foreach (['parent_id'=>'categories','category_id'=>'categories','site_category_id'=>'categories','brand_id'=>'brands','author_id'=>'authors','product_id'=>'products','order_id'=>'orders'] as $field=>$refTable) {
                        if (isset($row[$field]) && $row[$field] !== null && isset($idMaps[$refTable][(int)$row[$field]])) { $row[$field] = $idMaps[$refTable][(int)$row[$field]]; }
                    }
                    $where = self::matchWhere($table, $row);
                    if ($where && ($existing = $db->fetch('SELECT id FROM `' . $table . '` WHERE ' . $where[0] . ' LIMIT 1', $where[1]))) {
                        if ($table === 'settings' && StoreBackupService::isSafeSetting((string)$row['key'])) {
                            $current = $db->fetch('SELECT value, description, group_name FROM settings WHERE `key`=? LIMIT 1', [(string)$row['key']]);
                            $changed = !$current || (string)($current['value'] ?? '') !== (string)($row['value'] ?? '')
                                || (string)($current['description'] ?? '') !== (string)($row['description'] ?? '')
                                || (string)($current['group_name'] ?? 'general') !== (string)($row['group_name'] ?? 'general');
                            if (!$changed) { $skipped++; continue; }
                            $row = self::sanitizeRecord($table, $row);
                            $db->execute('UPDATE settings SET value=?, description=?, group_name=?, updated_at=? WHERE `key`=?', [$row['value'] ?? null, $row['description'] ?? null, $row['group_name'] ?? 'general', $row['updated_at'] ?? date('Y-m-d H:i:s'), (string)$row['key']]);
                            $updated++;
                            continue;
                        }
                        if ($sourceId !== null && isset($existing['id'])) { $idMaps[$table][$sourceId] = (int)$existing['id']; }
                        $skipped++; continue;
                    }
                    if ($table === 'products' && !empty($row['slug']) && ($existingSlug = $db->fetch('SELECT id FROM products WHERE slug=? LIMIT 1', [(string)$row['slug']]))) {
                        if ($sourceId !== null) { $idMaps['products'][$sourceId] = (int)$existingSlug['id']; }
                        $skipped++; continue;
                    }
                    if (!self::relationshipsAvailable($table, $row, $db)) { $skipped++; continue; }
                    $row = self::sanitizeRecord($table, $row);
                    if ($table === 'settings') {
                        $db->execute('INSERT INTO settings (`key`, value, description, group_name, updated_at) VALUES (?,?,?,?,?)', [(string)$row['key'], $row['value'] ?? null, $row['description'] ?? null, $row['group_name'] ?? 'general', $row['updated_at'] ?? date('Y-m-d H:i:s')]);
                    } else {
                        $columns = self::columns($table);
                        $safe = array_intersect_key($row, array_flip($columns));
                        if (isset($safe['id']) && $db->fetch('SELECT id FROM `' . $table . '` WHERE id = ? LIMIT 1', [(int)$safe['id']])) { unset($safe['id']); }
                        $keys = array_keys($safe);
                        if (!$keys) { $skipped++; continue; }
                        $quoted = array_map(static fn($key) => '`' . $key . '`', $keys);
                        $sql = 'INSERT INTO `' . $table . '` (' . implode(',', $quoted) . ') VALUES (' . implode(',', array_fill(0, count($keys), '?')) . ')';
                        $db->execute($sql, array_values($safe));
                    }
                    if ($sourceId !== null && $table !== 'settings') { $idMaps[$table][$sourceId] = (int)$db->lastInsertId(); }
                    $created++;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw new \RuntimeException('The restore could not be completed. Database changes were rolled back.', 0, $e);
        }
        return ['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'media'=>$media,'pre_import_backup'=>$preImportBackup['path'] ?? null,'preview'=>$preview];
    }

    private static function columns(string $table): array
    {
        return match ($table) {
            'categories' => ['id','parent_id','slug','name','intro_html','meta_title','meta_description','target_keyword','sort_order','pinned','is_active','product_count','created_at','updated_at'],
            'brands' => ['id','supplier_brand_id','name','slug','logo_url','intro_html','meta_title','meta_description','target_keyword','is_active','created_at','updated_at'],
            'products' => ['id','source','source_name','supplier_id','supplier_category_id','supplier_subcategory_id','sku','slug','title','category_id','subcategory_title','brand_id','supplier_price','sell_price','price_override','status','stock_status','primary_image_url','image_400','image_800','image_1200','supplier_description_html','description_html','short_description','key_features','specs','faq_json','meta_title','meta_description','target_keyword','content_state','is_active','is_published','pinned','popularity_score','supplier_link','content_hash','manual_overrides','last_seen_at','created_at','updated_at'],
            'product_images' => ['id','product_id','url','local_path','alt_text','sort_order','is_primary','created_at'],
            'orders' => ['id','order_number','customer_name','customer_phone','customer_email','city','shipping_address','customer_notes','subtotal','delivery_charge','discount','total','advance_amount','advance_verified_at','advance_reference','cod_due','payment_method','status','courier_name','tracking_number','tracking_link','is_second_order','is_archived','created_at','updated_at'],
            'order_items' => ['id','order_id','product_id','product_title','product_sku','unit_price','quantity','total_price'],
            'banners' => ['id','title','subtitle','desktop_image','mobile_image','link_url','button_text','alt_text','sort_order','start_date','end_date','is_active','created_at','updated_at'],
            'posts' => ['id','slug','title','author_id','featured_image','featured_image_alt','excerpt','content_html','status','meta_title','meta_description','target_keyword','published_at','created_at','updated_at'],
            'authors' => ['id','name','slug','bio','avatar','meta_title','meta_description','created_at','updated_at'],
            'redirects' => ['id','source_url','target_url','status_code','created_at'],
            'supplier_category_map' => ['id','supplier_category_id','supplier_category_title','supplier_subcategory_id','supplier_subcategory_title','site_category_id','auto_rule','created_at','updated_at'],
            default => [],
        };
    }

    private static function matchWhere(string $table, array $row): ?array
    {
        if ($table === 'products' && (string)($row['supplier_id'] ?? '') === '') {
            return isset($row['slug']) ? ['`slug` = ?', [(string)$row['slug']]] : null;
        }
        $keys = self::MATCH[$table] ?? [];
        if (!$keys) { return null; }
        $parts = []; $params = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $row)) { return null; }
            if ($row[$key] === null) { $parts[] = '`' . $key . '` IS NULL'; }
            else { $parts[] = '`' . $key . '` = ?'; $params[] = $row[$key]; }
        }
        return [implode(' AND ', $parts), $params];
    }

    private static function validRecord(string $table, array $row): bool
    {
        if (!isset(self::MATCH[$table])) { return false; }
        foreach (self::MATCH[$table] as $key) {
            if (!array_key_exists($key, $row)) { return false; }
            if ($table === 'products' && $key === 'supplier_id' && ($row[$key] === null || (string)$row[$key] === '')) {
                if (!isset($row['id'])) { return false; }
                continue;
            }
            if ($table === 'supplier_category_map' && $key === 'supplier_subcategory_id') { continue; }
            if ($row[$key] === null || (string)$row[$key] === '') { return false; }
        }
        if (isset($row['id']) && (!is_numeric($row['id']) || (int)$row['id'] < 1)) { return false; }
        if ($table === 'products' && (!isset($row['title'], $row['slug']) || !is_numeric($row['sell_price'] ?? null))) { return false; }
        if ($table === 'orders' && (!isset($row['customer_name'],$row['customer_phone'],$row['city'],$row['shipping_address']))) { return false; }
        if ($table === 'order_items' && (!isset($row['order_id'],$row['product_title']) || !is_numeric($row['quantity'] ?? null) || (int)$row['quantity'] < 1)) { return false; }
        if ($table === 'product_images' && (!isset($row['product_id'],$row['url']) || (int)$row['product_id'] < 1)) { return false; }
        if ($table === 'settings' && (!preg_match('/^[a-z0-9_]{1,100}$/i', (string)$row['key']))) { return false; }
        if ($table === 'posts' && !in_array((string)($row['status'] ?? ''), ['published','archived','draft_needs_owner_review','draft_ai_rewritten'], true)) { return false; }
        if ($table === 'orders' && !in_array((string)($row['status'] ?? ''), ['pending','confirmed','processing','dispatched','shipped','delivered','cancelled','returned'], true)) { return false; }
        foreach (['primary_image_url','image_400','image_800','image_1200','featured_image','avatar','logo_url','desktop_image','mobile_image','url','link_url'] as $field) {
            if (array_key_exists($field, $row) && $row[$field] !== null && !self::safeUrl((string)$row[$field])) { return false; }
        }
        if ($table === 'redirects') {
            foreach (['source_url','target_url'] as $field) { if (!isset($row[$field]) || !str_starts_with((string)$row[$field], '/') || str_starts_with((string)$row[$field], '//') || str_contains((string)$row[$field], "\0")) { return false; } }
        }
        if ($table === 'products' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/i', (string)$row['slug'])) { return false; }
        if (isset($row['slug']) && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/i', (string)$row['slug'])) { return false; }
        if ($table === 'product_images' && isset($row['local_path']) && $row['local_path'] !== null && !self::safeUrl((string)$row['local_path'])) { return false; }
        if (isset($row['faq_json']) && $row['faq_json'] !== null && json_decode((string)$row['faq_json'], true) === null && (string)$row['faq_json'] !== 'null') { return false; }
        return true;
    }

    private static function safeUrl(string $value): bool
    {
        if ($value === '') { return true; }
        if (str_starts_with($value, '/') && !str_starts_with($value, '//') && !str_contains($value, "\0") && !str_contains($value, '\\') && !preg_match('/[\r\n]/', $value) && !preg_match('~(?:^|/)\.\.(?:/|$)|%2e%2e~i', $value)) { return true; }
        return filter_var($value, FILTER_VALIDATE_URL) !== false && strtolower((string)parse_url($value, PHP_URL_SCHEME)) === 'https';
    }

    private static function sanitizeRecord(string $table, array $row): array
    {
        foreach (['intro_html','description_html','supplier_description_html','excerpt','content_html','bio'] as $field) {
            if (isset($row[$field])) { $row[$field] = \App\Core\Security::sanitizeHtml((string)$row[$field]); }
        }
        // Never restore a filesystem hint that could point outside managed media storage.
        if (array_key_exists('local_path', $row)) { $row['local_path'] = null; }
        return $row;
    }

    private static function relationshipsAvailable(string $table, array $row, Database $db): bool
    {
        foreach (['category_id'=>'categories','brand_id'=>'brands','author_id'=>'authors','site_category_id'=>'categories','product_id'=>'products','order_id'=>'orders'] as $field=>$ref) {
            if (isset($row[$field]) && $row[$field] !== '' && !$db->fetch('SELECT id FROM `' . $ref . '` WHERE id = ?', [(int)$row[$field]])) { return false; }
        }
        return true;
    }
}
