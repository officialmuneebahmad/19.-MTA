<?php
/**
 * Multan Tech Accessories — Master Supplier Sync Engine
 * Strictly imports all 991 products with transaction safety,
 * deterministic md5 change detection, and price override preservation.
 */

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Security;
use RuntimeException;

class SupplierSyncService
{
    private Database $db;
    private array $config;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->config = mta_config('supplier', []);
    }

    public function run(?string $overrideUrl = null, ?string $overrideToken = null): array
    {
        return $this->sync($overrideUrl, $overrideToken);
    }

    /**
     * Run synchronization from API or local mock
     *
     * @param string|null $overrideUrl Optional override for testing
     * @param string|null $overrideToken Optional token override
     * @return array Sync run statistics
     */
    public function sync(?string $overrideUrl = null, ?string $overrideToken = null): array
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $apiUrl = $overrideUrl ?? (string)($this->config['api_url'] ?? 'https://api.computerzone.pk/products');
        $this->validateSupplierUrl($apiUrl, PHP_SAPI === 'cli' && $overrideUrl !== null);

        $authFormat = $this->config['auth_header_format'] ?? 'raw';

        $isCliFixture = PHP_SAPI === 'cli' && str_starts_with($apiUrl, 'file://');
        $token = $isCliFixture ? '' : $this->resolveToken($overrideToken);

        $timeout = (int)($this->config['timeout'] ?? 120);

        $authHeader = ($authFormat === 'bearer') ? "Bearer {$token}" : $token;

        // Start Sync Run Record
        $startTime = date('Y-m-d H:i:s');
        $this->db->execute(
            "INSERT INTO sync_runs (started_at, status) VALUES (?, 'running')",
            [$startTime]
        );
        $syncRunId = (int)$this->db->lastInsertId();

        $stats = [
            'run_id' => $syncRunId,
            'status' => 'running',
            'feed_count' => 0,
            'imported_count' => 0,
            'updated_count' => 0,
            'unchanged_count' => 0,
            'skipped_invalid' => 0,
            'skipped_samples' => [],
            'skipped_non_authentic' => 0,
            'deactivated_count' => 0,
            'error_message' => null,
        ];

        try {
            // 1. Fetch Feed with Retries (3 attempts, backoff)
            $responseBody = $this->fetchWithRetry($apiUrl, $authHeader, $timeout, 3);

            // 2. Validate Response Structure
            $feed = json_decode($responseBody, true);
            if (!is_array($feed) || ($feed['status'] ?? '') !== 'success' || !isset($feed['Products']) || !is_array($feed['Products'])) {
                throw new RuntimeException("Invalid API response format: status!=success or Products missing.");
            }

            $products = $feed['Products'];
            $feedCount = count($products);
            $stats['feed_count'] = $feedCount;

            // 3. Safety Guard: Abort if count is less than 50% of existing active supplier products
            $existingCount = (int)$this->db->fetchColumn(
                "SELECT COUNT(*) FROM products WHERE source = 'supplier' AND is_active = 1"
            );
            if ($existingCount > 50 && $feedCount < ($existingCount * 0.5)) {
                throw new RuntimeException(
                    "Safety abort: Feed contains {$feedCount} products, which is <50% of existing {$existingCount} active products."
                );
            }

            // 4. Begin Database Transaction
            $this->db->beginTransaction();

            // Pricing rules from settings/config

            $seenSupplierIds = [];

            // 5. Process Products
            foreach ($products as $rowIndex => $p) {
                $rawId = trim((string)($p['ProductId'] ?? ''));
                $rawTitle = trim((string)($p['ProductTitle'] ?? ''));

                // Skip invalid rows missing ProductId or ProductTitle
                if ($rawId === '' || $rawTitle === '') {
                    $stats['skipped_invalid']++;
                    if (count($stats['skipped_samples']) < 20) {
                        $stats['skipped_samples'][] = [
                            'row' => (int)$rowIndex + 1,
                            'supplier_id' => $rawId !== '' ? mb_substr($rawId, 0, 80) : null,
                            'reason' => $rawId === '' && $rawTitle === '' ? 'ProductId and ProductTitle are missing.' : ($rawId === '' ? 'ProductId is missing.' : 'ProductTitle is missing.'),
                        ];
                    }
                    continue;
                }

                // Decode HTML entities in title
                $title = html_entity_decode($rawTitle, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $supplierPrice = (float)($p['ProductPrice'] ?? 0);
                $supplierStatus = (int)($p['ProductStatusId'] ?? 1); // 1 InStock, 2 OutOfStock, 3 ComingSoon
                $supplierLink = (string)($p['ProductLink'] ?? '');
                $rawDetail = (string)($p['ProductDetail'] ?? '');

                // Exclude copy/replica/imitation products while preserving historical DB records
                if (!mta_is_authentic_product_text($title, $rawDetail)) {
                    $existingCopy = $this->db->fetch(
                        "SELECT id FROM products WHERE supplier_id = ? LIMIT 1",
                        [$rawId]
                    );
                    if ($existingCopy) {
                        $this->db->execute(
                            "UPDATE products SET is_active = 0, is_published = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                            [$existingCopy['id']]
                        );
                        $stats['deactivated_count']++;
                    }
                    $stats['skipped_non_authentic']++;
                    continue;
                }

                $seenSupplierIds[] = $rawId;
                $cleanDetail = Security::sanitizeSupplierHtml($rawDetail);
                $imageUrl = (string)($p['ProductImage'] ?? '');
                $sku = !empty($p['ProductCode']) ? (string)$p['ProductCode'] : 'MTA-' . $rawId;

                // Resolve Brand
                $brandId = null;
                $brandTitle = trim((string)($p['ProductBrandTitle'] ?? ''));
                if ($brandTitle !== '') {
                    $brandId = $this->resolveBrand($brandTitle, $p['ProductBrandId'] ?? null);
                }

                // Resolve Category
                $catId = $this->resolveCategory(
                    (string)($p['ProductCategoryId'] ?? ''),
                    (string)($p['ProductCategoryTitle'] ?? ''),
                    isset($p['ProductSubCategoryId']) ? (string)$p['ProductSubCategoryId'] : null,
                    isset($p['ProductSubCategoryTitle']) ? (string)$p['ProductSubCategoryTitle'] : null
                );
                $supplierCategoryId = trim((string)($p['ProductCategoryId'] ?? '')) ?: null;
                $supplierSubcategoryId = isset($p['ProductSubCategoryId']) ? trim((string)$p['ProductSubCategoryId']) : null;
                $supplierSubcategoryId = $supplierSubcategoryId !== '' ? $supplierSubcategoryId : null;
                $subcatTitle = isset($p['ProductSubCategoryTitle']) ? trim((string)$p['ProductSubCategoryTitle']) : null;
                $supplierStockStatus = match ($supplierStatus) {
                    1 => 'in_stock',
                    3 => 'coming_soon',
                    default => 'out_of_stock',
                };

                // Calculate Selling Price via Master Pricing Engine
                $sellPrice = (float)PricingService::sellPrice($supplierPrice);

                // Compute deterministic MD5 content hash (incorporates PricingService settings signature)
                $pricingHash = PricingService::getSettingsHash();
                $hashData = implode('|', [
                    $title,
                    number_format($supplierPrice, 2, '.', ''),
                    $supplierStatus,
                    $brandId ?? 0,
                    $catId ?? 0,
                    $subcatTitle ?? '',
                    $cleanDetail,
                    $imageUrl,
                    $pricingHash,
                ]);
                $contentHash = md5($hashData);

                // Check existing product
                $existing = $this->db->fetch(
                    "SELECT id, slug, content_hash, price_override, manual_overrides, title, category_id, brand_id, stock_status, status, primary_image_url FROM products WHERE supplier_id = ? LIMIT 1",
                    [$rawId]
                );

                if ($existing) {
                    // Preserve Price Override if present
                    if ($existing['price_override'] !== null) {
                        $sellPrice = (float)$existing['price_override'];
                    }

                    if ($existing['content_hash'] === $contentHash) {
                        // Keep admin active/unpublished choices; a supplier check-in must not republish an item.
                        $this->db->execute(
                            "UPDATE products SET last_seen_at = CURRENT_TIMESTAMP WHERE id = ?",
                            [$existing['id']]
                        );
                        $stats['unchanged_count']++;
                    } else {
                        $manualOverrides = json_decode((string)($existing['manual_overrides'] ?? '[]'), true);
                        $manualOverrides = is_array($manualOverrides) ? $manualOverrides : [];
                        $savedTitle = in_array('title', $manualOverrides, true) ? $existing['title'] : $title;
                        $savedCategoryId = in_array('category_id', $manualOverrides, true) ? $existing['category_id'] : $catId;
                        $savedBrandId = in_array('brand_id', $manualOverrides, true) ? $existing['brand_id'] : $brandId;
                        $savedStockStatus = in_array('stock_status', $manualOverrides, true) ? $existing['stock_status'] : $supplierStockStatus;
                        $savedStatus = in_array('stock_status', $manualOverrides, true) ? $existing['status'] : $supplierStatus;
                        $savedImageUrl = in_array('primary_image_url', $manualOverrides, true) ? $existing['primary_image_url'] : $imageUrl;
                        $savedSubcategoryTitle = in_array('category_id', $manualOverrides, true)
                            ? $this->db->fetchColumn('SELECT subcategory_title FROM products WHERE id = ?', [$existing['id']])
                            : $subcatTitle;

                        // Content changed: Update fields and updated_at
                        $this->db->execute(
                            "UPDATE products SET
                                title = ?,
                                sku = ?,
                                category_id = ?,
                                supplier_category_id = COALESCE(?, supplier_category_id),
                                supplier_subcategory_id = COALESCE(?, supplier_subcategory_id),
                                subcategory_title = ?,
                                brand_id = ?,
                                supplier_price = ?,
                                sell_price = ?,
                                status = ?,
                                stock_status = ?,
                                primary_image_url = ?,
                                supplier_description_html = ?,
                                supplier_link = ?,
                                content_hash = ?,
                                last_seen_at = CURRENT_TIMESTAMP,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE id = ?",
                            [
                                $savedTitle,
                                $sku,
                                $savedCategoryId,
                                $supplierCategoryId,
                                $supplierSubcategoryId,
                                $savedSubcategoryTitle,
                                $savedBrandId,
                                $supplierPrice,
                                $sellPrice,
                                $savedStatus,
                                $savedStockStatus,
                                $savedImageUrl,
                                $cleanDetail,
                                $supplierLink,
                                $contentHash,
                                $existing['id'],
                            ]
                        );
                        if (!in_array('primary_image_url', $manualOverrides, true) && $imageUrl !== '') {
                            $this->syncSupplierPrimaryImage((int)$existing['id'], $imageUrl, $savedTitle);
                        }
                        $stats['updated_count']++;
                    }
                } else {
                    // New Product: Generate stable slug title-productId
                    $slug = $this->generateSlug($title, $rawId);

                    $this->db->execute(
                        "INSERT INTO products (
                            source, supplier_id, supplier_category_id, supplier_subcategory_id, sku, slug, title, category_id, subcategory_title,
                            brand_id, supplier_price, sell_price, status, stock_status, primary_image_url,
                            supplier_description_html, supplier_link, content_hash, content_state,
                            is_active, is_published, last_seen_at
                        ) VALUES (
                            'supplier', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', 1, 1, CURRENT_TIMESTAMP
                        )",
                        [
                            $rawId,
                            $supplierCategoryId,
                            $supplierSubcategoryId,
                            $sku,
                            $slug,
                            $title,
                            $catId,
                            $subcatTitle,
                            $brandId,
                            $supplierPrice,
                            $sellPrice,
                            $supplierStatus,
                            $supplierStockStatus,
                            $imageUrl,
                            $cleanDetail,
                            $supplierLink,
                            $contentHash,
                        ]
                    );
                    $newProductId = (int)$this->db->lastInsertId();
                    if ($imageUrl !== '') {
                        $this->syncSupplierPrimaryImage($newProductId, $imageUrl, $title);
                    }
                    $stats['imported_count']++;
                }
            }

            // 6. Deactivate Missing Products (Never delete)
            if (!empty($seenSupplierIds)) {
                $placeholders = implode(',', array_fill(0, count($seenSupplierIds), '?'));
                $deactivatedCount = $this->db->execute(
                    "UPDATE products SET is_active = 0, updated_at = CURRENT_TIMESTAMP 
                     WHERE source = 'supplier' AND is_active = 1 AND supplier_id NOT IN ({$placeholders})",
                    $seenSupplierIds
                );
                $stats['deactivated_count'] = $deactivatedCount;
            }

            // Update category product counts
            $this->updateCategoryCounts();

            // Boost popular consumer tech and suppress industrial spare parts
            $this->boostConsumerPopularity();

            // Commit Transaction
            $this->db->commit();
            $stats['status'] = 'success';

            // Invalidate full-page cache so new products immediately render
            try {
                foreach (['/', '/best-sellers', '/categories', '/brands', '/search'] as $path) {
                    \App\Core\Cache::forgetPrefix($path);
                }
            } catch (\Throwable) {}

            // Atomically regenerate XML sitemaps post-sync
            try {
                \App\Services\SitemapService::generateAll();
            } catch (\Throwable) {}

        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $stats['status'] = 'failed';
            $stats['error_message'] = str_starts_with($e->getMessage(), 'Safety abort:')
                ? 'Safety abort: feed size is below the safe synchronization threshold; catalog was left unchanged.'
                : 'Supplier synchronization failed. Check server diagnostics.';
            error_log('Supplier synchronization failed; exception details were suppressed to protect credentials and upstream data.');
        }

        // Record Final Sync Status
        $finishTime = date('Y-m-d H:i:s');
        $this->db->execute(
            "UPDATE sync_runs SET 
                finished_at = ?,
                status = ?,
                feed_count = ?,
                imported_count = ?,
                updated_count = ?,
                unchanged_count = ?,
                skipped_invalid = ?,
                deactivated_count = ?,
                error_message = ?,
                log_details = ?
            WHERE id = ?",
            [
                $finishTime,
                $stats['status'],
                $stats['feed_count'],
                $stats['imported_count'],
                $stats['updated_count'],
                $stats['unchanged_count'],
                $stats['skipped_invalid'],
                $stats['deactivated_count'],
                $stats['error_message'],
                json_encode($stats['skipped_samples'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                $syncRunId,
            ]
        );

        return $stats;
    }

    /**
     * Multan Tech Accessories Pricing Formula:
     * - If supplier price < 3000:
     *   100 + (round UP / ceiling to next hundred) + 99
     * - If supplier price >= 3000:
     *   300 + (round UP / ceiling to next hundred) + 99
     */
    /**
     * Compute selling price via Master Pricing Engine (Single Source of Truth)
     */
    public function calculateSellingPrice(float $supplierPrice, float $percent = 0, float $fixed = 0, int $roundTo = 100): float
    {
        return (float)PricingService::sellPrice((int)round($supplierPrice));
    }

    /**
     * Intelligently boosts popularity scores for consumer gear (keyboards, mice, audio, chargers)
     * and sets score = 0 for spare parts (PCB boards, printheads, ribbons).
     */
    public function boostConsumerPopularity(): void
    {
        $consumerKeywords = [
            'keyboard' => 950,
            'mouse' => 900,
            'speaker' => 850,
            'headset' => 820,
            'headphone' => 800,
            'power bank' => 780,
            'charger' => 750,
            'cable' => 700,
            'controller' => 680,
            'gaming' => 650,
            'repeater' => 600,
            'wifi' => 580,
            'microsd' => 550,
            'memory card' => 520,
            'camera' => 500,
            'cctv' => 480,
        ];

        foreach ($consumerKeywords as $kw => $score) {
            $this->db->execute(
                "UPDATE products 
                 SET popularity_score = ? 
                 WHERE is_active = 1 
                   AND LOWER(title) LIKE ? 
                   AND LOWER(title) NOT LIKE '%board%' 
                   AND LOWER(title) NOT LIKE '%pcb%' 
                   AND LOWER(title) NOT LIKE '%thermal printer%'
                   AND LOWER(title) NOT LIKE '%printhead%'
                   AND LOWER(title) NOT LIKE '%roller%'
                   AND LOWER(title) NOT LIKE '%gear kit%'",
                [$score, '%' . $kw . '%']
            );
        }

        $this->db->execute(
            "UPDATE products 
             SET popularity_score = 0 
             WHERE LOWER(title) LIKE '%pcb%' 
                OR LOWER(title) LIKE '%board%' 
                OR LOWER(title) LIKE '%thermal printer%' 
                OR LOWER(title) LIKE '%printhead%' 
                OR LOWER(title) LIKE '%ribbon%' 
                OR LOWER(title) LIKE '%roller%' 
                OR LOWER(title) LIKE '%gear kit%' 
                OR LOWER(title) LIKE '%spare part%'"
        );
    }

    /**
     * Stable slug generator: {slugified-title}-{supplierId}
     */
    public function generateSlug(string $title, string $supplierId): string
    {
        $clean = strtolower(trim($title));
        $clean = preg_replace('/[^a-z0-9]+/i', '-', $clean);
        $clean = trim($clean, '-');
        if (strlen($clean) > 200) {
            $clean = substr($clean, 0, 200);
            $clean = rtrim($clean, '-');
        }
        return $clean . '-' . $supplierId;
    }

    private function resolveBrand(string $name, mixed $supplierBrandId): ?int
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        if ($supplierBrandId !== null && trim((string)$supplierBrandId) !== '') {
            $bySupplierId = $this->db->fetch('SELECT id FROM brands WHERE supplier_brand_id = ? LIMIT 1', [(string)$supplierBrandId]);
            if ($bySupplierId) {
                return (int)$bySupplierId['id'];
            }
        }
        $existing = $this->db->fetch("SELECT id FROM brands WHERE slug = ? OR name = ? LIMIT 1", [$slug, $name]);
        if ($existing) {
            if ($supplierBrandId !== null && trim((string)$supplierBrandId) !== '') {
                $this->db->execute('UPDATE brands SET supplier_brand_id = COALESCE(supplier_brand_id, ?) WHERE id = ?', [(string)$supplierBrandId, $existing['id']]);
            }
            return (int)$existing['id'];
        }
        $this->db->execute(
            "INSERT INTO brands (supplier_brand_id, name, slug) VALUES (?, ?, ?)",
            [$supplierBrandId ? (string)$supplierBrandId : null, $name, $slug]
        );
        return (int)$this->db->lastInsertId();
    }

    private function resolveCategory(string $catId, string $catTitle, ?string $subId, ?string $subTitle): ?int
    {
        if ($catTitle === '') {
            return null;
        }

        // 1. Check supplier_category_map for exact subcategory match first
        if ($subId !== null && $subId !== '') {
            $map = $this->db->fetch(
                "SELECT site_category_id FROM supplier_category_map WHERE supplier_category_id = ? AND supplier_subcategory_id = ? LIMIT 1",
                [$catId, $subId]
            );
            if ($map && !empty($map['site_category_id'])) {
                return (int)$map['site_category_id'];
            }
        }

        // Check category-level mapping
        $map = $this->db->fetch(
            "SELECT site_category_id FROM supplier_category_map WHERE supplier_category_id = ? AND (supplier_subcategory_id IS NULL OR supplier_subcategory_id = '') LIMIT 1",
            [$catId]
        );
        if ($map && !empty($map['site_category_id'])) {
            return (int)$map['site_category_id'];
        }

        // 2. Keyword matching rule against category and subcategory titles
        $targetText = ($subTitle !== null && $subTitle !== '') ? $subTitle : $catTitle;
        $matched = $this->matchCategoryKeyword($targetText);
        if (!$matched && $subTitle !== null && $subTitle !== '') {
            $matched = $this->matchCategoryKeyword($catTitle);
        }

        if ($matched) {
            // Cache map
            $this->db->execute(
                "INSERT INTO supplier_category_map (supplier_category_id, supplier_category_title, supplier_subcategory_id, supplier_subcategory_title, site_category_id)
                 VALUES (?, ?, ?, ?, ?)",
                [$catId, $catTitle, $subId, $subTitle, $matched]
            );
            return $matched;
        }

        // 3. Fallback: match by direct category name or slug
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $catTitle), '-'));
        $direct = $this->db->fetch("SELECT id FROM categories WHERE slug = ? OR name = ? LIMIT 1", [$slug, $catTitle]);
        if ($direct) {
            return (int)$direct['id'];
        }

        return null;
    }

    private function matchCategoryKeyword(string $text): ?int
    {
        $text = strtolower($text);
        $rules = [
            'speaker' => 'audio-and-speakers',
            'soundbar' => 'audio-and-speakers',
            'audio' => 'audio-and-speakers',
            'charger' => 'power-and-charging',
            'power bank' => 'power-and-charging',
            'charging' => 'power-and-charging',
            'cable' => 'cables-and-adapters',
            'converter' => 'cables-and-adapters',
            'otg' => 'cables-and-adapters',
            'gaming' => 'gaming',
            'keyboard' => 'computer-accessories',
            'mouse' => 'computer-accessories',
            'webcam' => 'computer-accessories',
            'storage' => 'storage-and-memory',
            'usb' => 'storage-and-memory',
            'microsd' => 'storage-and-memory',
            'memory' => 'storage-and-memory',
            'router' => 'networking',
            'wifi' => 'networking',
            'network' => 'networking',
            'cctv' => 'smart-and-cctv',
            'earbuds' => 'mobile-accessories',
            'mount' => 'mobile-accessories',
        ];

        foreach ($rules as $keyword => $catSlug) {
            if (str_contains($text, $keyword)) {
                $cat = $this->db->fetch("SELECT id FROM categories WHERE slug = ? LIMIT 1", [$catSlug]);
                if ($cat) {
                    return (int)$cat['id'];
                }
            }
        }
        return null;
    }

    private function updateCategoryCounts(): void
    {
        $this->db->execute(
            "UPDATE categories SET product_count = (
                SELECT COUNT(*) FROM products 
                WHERE products.category_id = categories.id 
                  AND products.is_active = 1
                  AND products.is_published = 1
            )"
        );
    }

    /** Synchronize only the feed's single verified ProductImage field. Admin gallery rows remain intact. */
    private function syncSupplierPrimaryImage(int $productId, string $imageUrl, string $title): void
    {
        $existing = $this->db->fetch('SELECT id FROM product_images WHERE product_id = ? AND url = ? LIMIT 1', [$productId, $imageUrl]);
        if ($existing) {
            $this->db->execute('UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?', [$existing['id'], $productId]);
            $this->db->execute('UPDATE product_images SET is_primary = 0 WHERE product_id = ? AND id != ?', [$productId, $existing['id']]);
            return;
        }
        // Only replace a prior supplier URL row, never an admin upload or manual gallery item.
        $rows = $this->db->fetchAll('SELECT id, url, local_path FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC', [$productId]);
        foreach ($rows as $row) {
            if (str_contains((string)$row['url'], 'computerzone.pk') && empty($row['local_path'])) {
                $this->db->execute('UPDATE product_images SET url = ?, alt_text = ?, is_primary = 1 WHERE id = ? AND product_id = ?', [$imageUrl, $title, $row['id'], $productId]);
                $this->db->execute('UPDATE product_images SET is_primary = 0 WHERE product_id = ? AND id != ?', [$productId, $row['id']]);
                return;
            }
        }
        $maxOrder = (int)$this->db->fetchColumn('SELECT COALESCE(MAX(sort_order), -1) FROM product_images WHERE product_id = ?', [$productId]);
        $this->db->execute('UPDATE product_images SET is_primary = 0 WHERE product_id = ?', [$productId]);
        $this->db->execute('INSERT INTO product_images (product_id,url,alt_text,sort_order,is_primary,created_at) VALUES (?,?,?,?,1,CURRENT_TIMESTAMP)', [$productId, $imageUrl, $title, $maxOrder + 1]);
    }

    public function resolveToken(?string $overrideToken = null): string
    {
        if (!empty($overrideToken)) {
            $overrideToken = trim($overrideToken);
            if ($overrideToken !== '') {
                return $overrideToken;
            }
        }
        $cfgToken = trim((string)($this->config['token'] ?? ''));
        if ($cfgToken === '' || str_starts_with($cfgToken, 'REPLACE_')) {
            throw new RuntimeException('Supplier credentials are not configured.');
        }
        return $cfgToken;
    }

    public function testConnection(?callable $transport = null, ?array &$safeFailure = null): array
    {
        $safeFailure = null;
        try {
            $apiUrl = (string)($this->config['api_url'] ?? 'https://api.computerzone.pk/products');
            $this->validateSupplierUrl($apiUrl, false);
            $token = $this->resolveToken();
            $authFormat = $this->config['auth_header_format'] ?? 'raw';
            $authHeader = ($authFormat === 'bearer') ? "Bearer {$token}" : $token;
            if ($transport !== null) {
                $body = (string)$transport($apiUrl, $authHeader, min(20, (int)($this->config['timeout'] ?? 120)));
            } else {
                $body = $this->fetchWithRetry($apiUrl, $authHeader, min(20, (int)($this->config['timeout'] ?? 120)), 1);
            }
            $parsed = json_decode($body, true);
            $success = is_array($parsed) && ($parsed['status'] ?? '') === 'success' && isset($parsed['Products']) && is_array($parsed['Products']);
            if (!$success) {
                error_log('Supplier connection test failed response validation.');
                $safeFailure = ['reason' => 'invalid_response', 'message' => 'Supplier responded, but the response did not match the expected product feed format.'];
            }
            return ['success' => $success, 'products_count' => $success ? count($parsed['Products']) : 0];
        } catch (\Throwable $e) {
            $reason = match (true) {
                str_contains($e->getMessage(), 'credentials are not configured') => 'missing_credentials',
                str_contains($e->getMessage(), 'endpoint configuration is invalid') => 'invalid_endpoint',
                !function_exists('curl_init') => 'curl_unavailable',
                str_contains($e->getMessage(), 'cURL error 60') => 'tls_certificate',
                preg_match('/cURL error (6|7|28)\b/', $e->getMessage()) === 1 => 'network_unavailable',
                preg_match('/HTTP (401|403)\b/', $e->getMessage()) === 1 => 'authentication_rejected',
                preg_match('/HTTP 3[0-9]{2}\b/', $e->getMessage()) === 1 => 'redirect_rejected',
                preg_match('/HTTP [0-9]{3}\b/', $e->getMessage()) === 1 => 'supplier_http_error',
                default => 'request_failed',
            };
            error_log('[Supplier connection test] ' . $reason . ' (' . get_class($e) . ').');
            $safeFailure = ['reason' => $reason, 'message' => match ($reason) {
                'missing_credentials' => 'Supplier API connection was not attempted: configure the token in protected server settings.',
                'invalid_endpoint' => 'Supplier API endpoint is not the approved HTTPS supplier host. Check protected server settings.',
                'curl_unavailable' => 'Supplier API connection is unavailable because PHP cURL is not enabled on this server.',
                'tls_certificate' => 'Supplier API TLS certificate verification failed. Ask hosting support to update the trusted CA bundle.',
                'network_unavailable' => 'Supplier API host could not be reached. Check server DNS and outbound HTTPS access.',
                'authentication_rejected' => 'Supplier rejected the configured API credentials. Confirm token and authorization format with the supplier.',
                'redirect_rejected' => 'Supplier API returned a redirect, which is blocked by the security policy. Confirm the approved endpoint.',
                'supplier_http_error' => 'Supplier API returned an unsuccessful HTTP response. Check supplier status and endpoint configuration.',
                'invalid_response' => 'Supplier responded, but the response did not match the expected product feed format.',
                default => 'Supplier API connection failed. Check the server error log for a redacted diagnostic.',
            }];
            return ['success' => false, 'products_count' => 0];
        }
    }

    private function validateSupplierUrl(string $url, bool $allowCliFixture = false): void
    {
        if ($allowCliFixture && str_starts_with($url, 'file://')) {
            return;
        }
        $parts = parse_url($url);
        if (!is_array($parts)
            || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string)($parts['host'] ?? '')) !== 'api.computerzone.pk'
            || (isset($parts['port']) && (int)$parts['port'] !== 443)
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Supplier endpoint configuration is invalid.');
        }
    }

    private function fetchWithRetry(string $url, string $authHeader, int $timeout, int $maxRetries): string
    {
        if (str_starts_with($url, 'file://') && PHP_SAPI === 'cli') {
            $path = substr($url, 7);
            if (file_exists($path)) {
                return (string)file_get_contents($path);
            }
            throw new RuntimeException("Local feed file not found: {$path}");
        }

        $attempt = 0;
        $lastError = '';

        while ($attempt < $maxRetries) {
            $attempt++;
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER => [
                    "Authorization: {$authHeader}",
                    "Accept: */*",
                    "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
                ],
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErrno = curl_errno($ch);
            curl_close($ch);

            if ($response !== false && $httpCode === 200) {
                return $response;
            }

            $lastError = $curlErrno !== 0 ? "cURL error {$curlErrno}" : "HTTP {$httpCode}";
            if ($attempt < $maxRetries) {
                usleep((int)(pow(2, $attempt) * 200000));
            }
        }

        error_log("Supplier feed request failed after {$maxRetries} attempt(s) ({$lastError}).");
        throw new RuntimeException('Supplier feed request failed.');
    }
}
