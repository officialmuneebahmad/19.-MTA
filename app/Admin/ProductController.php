<?php
/**
 * Multan Tech Accessories — Admin ProductController
 * Search, filter, manual price override, pinning, content state control
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

class ProductController
{
    public function index(Request $request): Response
    {
        $db = Database::getInstance();
        $page = max(1, min(100000, (int)$request->get('page', 1)));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;

        $search = trim((string)$request->get('q', ''));
        $categoryId = (int)$request->get('category_id', 0);
        $brandId = (int)$request->get('brand_id', 0);
        $stockStatus = trim((string)$request->get('stock_status', ''));
        $contentState = trim((string)$request->get('content_state', ''));
        $publication = (string)$request->get('publication', '');
        $source = (string)$request->get('source', '');
        $sort = (string)$request->get('sort', 'updated');
        $direction = strtolower((string)$request->get('direction', 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $sortColumns = ['updated' => 'p.updated_at', 'name' => 'p.title', 'price' => 'p.sell_price'];
        $orderBy = $sortColumns[$sort] ?? $sortColumns['updated'];
        if (!in_array($stockStatus, ['in_stock', 'out_of_stock', 'coming_soon'], true)) { $stockStatus = ''; }
        if (!in_array($contentState, ['approved', 'ai_draft', 'supplier_raw'], true)) { $contentState = ''; }
        if (!in_array($publication, ['', 'published', 'unpublished'], true)) { $publication = ''; }
        if (!in_array($source, ['', 'supplier', 'manual'], true)) { $source = ''; }

        $where = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(p.title LIKE ? OR p.sku LIKE ? OR p.supplier_id LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
        }
        if ($categoryId > 0) { $where[] = 'p.category_id = ?'; $params[] = $categoryId; }
        if ($brandId > 0) { $where[] = 'p.brand_id = ?'; $params[] = $brandId; }
        if ($stockStatus !== '') { $where[] = 'p.stock_status = ?'; $params[] = $stockStatus; }
        if ($contentState !== '') { $where[] = 'p.content_state = ?'; $params[] = $contentState; }
        if ($publication === 'published') { $where[] = 'p.is_active = 1 AND p.is_published = 1'; }
        if ($publication === 'unpublished') { $where[] = '(p.is_active = 0 OR p.is_published = 0)'; }
        if ($source === 'supplier') { $where[] = "p.source = 'supplier'"; }
        if ($source === 'manual') { $where[] = "p.source != 'supplier'"; }
        $whereClause = implode(' AND ', $where);
        $countRow = $db->fetch("SELECT COUNT(p.id) AS total FROM products p WHERE {$whereClause}", $params);
        $total = (int)($countRow['total'] ?? 0);
        $products = $db->fetchAll(
            "SELECT p.*, b.name AS brand_name, c.name AS category_name
             FROM products p LEFT JOIN brands b ON b.id = p.brand_id LEFT JOIN categories c ON c.id = p.category_id
             WHERE {$whereClause} ORDER BY {$orderBy} {$direction}, p.id DESC LIMIT " . (int)$perPage . ' OFFSET ' . (int)$offset,
            $params
        );

        $totalPages = max(1, (int)ceil($total / $perPage));

        $categories = $db->fetchAll("SELECT id, name FROM categories ORDER BY name ASC");
        $brands = $db->fetchAll("SELECT id, name FROM brands ORDER BY name ASC");

        $content = View::render('admin/products/index', [
            'products' => $products,
            'categories' => $categories,
            'brands' => $brands,
            'search' => $search,
            'categoryId' => $categoryId,
            'brandId' => $brandId,
            'stockStatus' => $stockStatus,
            'contentState' => $contentState,
            'publication' => $publication,
            'source' => $source,
            'sort' => $sort,
            'direction' => strtolower($direction),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Product Catalog Management',
            'meta_title' => 'Products — Admin Multan Tech Accessories',
        ]));
    }

    public function bulkUpdate(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$request->post('product_ids', [])), static fn(int $id): bool => $id > 0)));
        $publish = (string)$request->post('publication', '');
        if (!$ids || count($ids) > 100 || !in_array($publish, ['published', 'unpublished'], true)) {
            Session::flash('error', 'Choose up to 100 products and a valid publish action.');
            return $resp->redirect($adminPath . '/products');
        }
        $db = Database::getInstance();
        $marks = implode(',', array_fill(0, count($ids), '?'));
        try {
            $db->beginTransaction();
            $rows = $db->fetchAll("SELECT id, slug FROM products WHERE id IN ({$marks})", $ids);
            if (count($rows) !== count($ids)) {
                throw new \RuntimeException('The selected product list changed. Reload and try again.');
            }
            $value = $publish === 'published' ? 1 : 0;
              $db->execute("UPDATE products SET is_published = ?, is_active = CASE WHEN ? = 1 THEN 1 ELSE is_active END, updated_at = CURRENT_TIMESTAMP WHERE id IN ({$marks})", array_merge([$value, $value], $ids));
              $this->refreshCategoryCounts();
            $db->commit();
            foreach ($rows as $row) { $this->invalidateProductPages((string)$row['slug']); }
            $this->regenerateSitemaps();
            Session::flash('success', count($rows) . ' products were ' . ($value ? 'published' : 'unpublished') . '.');
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            Session::flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'The selected products could not be updated.');
        }
        return $resp->redirect($adminPath . '/products');
    }

    public function edit(int $id): Response
    {
        $db = Database::getInstance();
        $product = $db->fetch("SELECT * FROM products WHERE id = ? LIMIT 1", [$id]);

        $resp = new Response();
        if (!$product) {
            Session::flash('error', 'Product not found.');
            return $resp->redirect(mta_admin_path('products'));
        }

        $categories = $db->fetchAll("SELECT id, name FROM categories ORDER BY name ASC");
        $brands = $db->fetchAll("SELECT id, name FROM brands ORDER BY name ASC");
        $productImages = $db->fetchAll(
            "SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );
        if (empty($productImages) && !empty($product['primary_image_url'])) {
            $productImages = [
                [
                    'url' => $product['primary_image_url'],
                    'is_primary' => 1,
                    'alt_text' => $product['title'],
                ]
            ];
        }

        $content = View::render('admin/products/edit', [
            'product' => $product,
            'categories' => $categories,
            'brands' => $brands,
            'productImages' => $productImages,
        ]);

        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Edit Product #' . $id . ' — ' . $product['title'],
            'meta_title' => 'Edit Product — Multan Tech Accessories',
        ]));
    }

    public function update(int $id, Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();

        $product = $db->fetch("SELECT * FROM products WHERE id = ? LIMIT 1", [$id]);
        if (!$product) {
            Session::flash('error', 'Product not found.');
            return $resp->redirect($adminPath . '/products');
        }

        $title = trim((string)$request->post('title', $product['title']));
        $categoryId = (int)$request->post('category_id', $product['category_id']);
        $brandId = (int)$request->post('brand_id', $product['brand_id']);
        $sellPrice = (float)$request->post('sell_price', $product['sell_price']);
        
        $priceOverrideRaw = trim((string)$request->post('price_override', ''));
        $priceOverride = ($priceOverrideRaw !== '') ? (float)$priceOverrideRaw : null;

        $stockStatus = trim((string)$request->post('stock_status', $product['stock_status']));
        if (!in_array($stockStatus, ['in_stock', 'out_of_stock', 'coming_soon'], true)) {
            Session::flash('error', 'Invalid stock availability selection.');
            return $resp->redirect($adminPath . '/products/' . $id . '/edit');
        }
        $status = match ($stockStatus) {
            'in_stock' => 1,
            'coming_soon' => 3,
            default => 2,
        };
        $contentState = trim((string)$request->post('content_state', $product['content_state']));
        $isActive = $request->post('is_active') === '1' ? 1 : 0;
        $isPublished = $request->post('is_published') === '1' ? 1 : 0;
        $pinned = (int)$request->post('pinned', 0);
        $metaTitle = trim((string)$request->post('meta_title', ''));
        $metaDesc = trim((string)$request->post('meta_description', ''));
        $descHtml = trim((string)$request->post('description_html', ''));
        $galleryResult = $this->prepareProductGallery($id, $product, $request);
        if ($galleryResult === null) {
            return $resp->redirect($adminPath . '/products/' . $id . '/edit');
        }
        $galleryImages = $galleryResult['images'];
        $primaryImageUrl = $galleryResult['primary_url'];

        $manualOverrides = json_decode((string)($product['manual_overrides'] ?? '[]'), true);
        $manualOverrides = is_array($manualOverrides) ? $manualOverrides : [];
        if ($request->post('allow_supplier_updates') === '1') {
            $manualOverrides = [];
        } else {
            $manualOverrides = array_fill_keys(array_values(array_filter($manualOverrides, 'is_string')), true);
            foreach (['title', 'category_id', 'brand_id', 'stock_status', 'primary_image_url'] as $field) {
                $manualOverrides[$field] = true;
            }
            $manualOverrides = array_keys($manualOverrides);
        }

        $oldPrimary = (string)($product['primary_image_url'] ?? '');
        $imagesChanged = $oldPrimary !== $primaryImageUrl;
        foreach ($galleryImages as $galleryImage) {
            if (($galleryImage['replace_from'] ?? null) === $oldPrimary || ($galleryImage['remove_from'] ?? null) === $oldPrimary) {
                $imagesChanged = true;
            }
        }

        // If override is set, auto-snap to next value ending in 99
        $notice = "Product #{$id} updated successfully.";
        if ($priceOverride !== null && $priceOverride > 0) {
            $effectiveSellPrice = \App\Services\PricingService::snapPrice($priceOverride);
            $priceOverride = $effectiveSellPrice;
            $notice = "Product #{$id} updated (price saved as Rs. " . number_format($effectiveSellPrice) . ").";
        } else {
            $effectiveSellPrice = \App\Services\PricingService::sellPrice((int)round((float)$product['supplier_price']));
        }

        try {
            $db->beginTransaction();
            $db->execute(
                "UPDATE products SET
                    title = ?, category_id = ?, brand_id = ?, sell_price = ?, price_override = ?,
                    status = ?, stock_status = ?, content_state = ?, is_active = ?, is_published = ?, pinned = ?,
                    meta_title = ?, meta_description = ?, description_html = ?, primary_image_url = ?,
                    image_400 = ?, image_800 = ?, image_1200 = ?, manual_overrides = ?, updated_at = ?
                 WHERE id = ?",
                [
                $title,
                $categoryId ?: null,
                $brandId ?: null,
                $effectiveSellPrice,
                $priceOverride,
                $status,
                $stockStatus,
                $contentState,
                $isActive,
                $isPublished,
                $pinned,
                $metaTitle ?: null,
                $metaDesc ?: null,
                $descHtml ?: null,
                $primaryImageUrl ?: null,
                $imagesChanged ? null : $product['image_400'],
                $imagesChanged ? null : $product['image_800'],
                $imagesChanged ? null : $product['image_1200'],
                json_encode(array_values(array_unique($manualOverrides))),
                date('Y-m-d H:i:s'),
                $id,
                ]
            );

            // Replace only this product's gallery records. Original image files are retained.
            $this->saveProductGallery($id, $galleryImages, $primaryImageUrl, $title);
            $this->refreshCategoryCounts();
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Product update failed; see server diagnostic for the request context.');
            Session::flash('error', 'Could not save product changes. Please try again.');
            return $resp->redirect($adminPath . '/products/' . $id . '/edit');
        }

        $this->invalidateProductPages((string)$product['slug']);
        $this->regenerateSitemaps();

        Session::flash('success', "Product #{$id} updated successfully.");
        return $resp->redirect($adminPath . '/products');
    }

    public function quickOverride(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $id = (int)$request->post('product_id', 0);

        if ($id <= 0) {
            Session::flash('error', 'Invalid product ID.');
            return $resp->redirect($adminPath . '/products');
        }

        $db = Database::getInstance();
        $product = $db->fetch("SELECT * FROM products WHERE id = ? LIMIT 1", [$id]);
        if (!$product) {
            Session::flash('error', 'Product not found.');
            return $resp->redirect($adminPath . '/products');
        }

        $overrideRaw = trim((string)$request->post('price_override', ''));
        $pinned = (int)$request->post('pinned', 0);
        $isActive = (int)$request->post('is_active', 1);

        $priceOverride = ($overrideRaw !== '') ? (float)$overrideRaw : null;
        if ($priceOverride !== null && $priceOverride > 0) {
            $priceOverride = \App\Services\PricingService::snapPrice($priceOverride);
            $sellPrice = $priceOverride;
            $msg = "Quick updates saved for product #{$id} (price saved as Rs. " . number_format($sellPrice) . ").";
        } else {
            $priceOverride = null;
            $sellPrice = \App\Services\PricingService::sellPrice((int)round((float)$product['supplier_price']));
            $msg = "Quick updates saved for product #{$id}.";
        }

        $db->execute(
            "UPDATE products SET price_override = ?, sell_price = ?, pinned = ?, is_active = ?, is_published = ?, updated_at = ? WHERE id = ?",
            [$priceOverride, $sellPrice, $pinned, $isActive, (int)$request->post('is_published', $product['is_published']), date('Y-m-d H:i:s'), $id]
        );
        $this->refreshCategoryCounts();

        $this->invalidateProductPages((string)$product['slug']);
        $this->regenerateSitemaps();

        $returnQuery = trim((string)$request->post('return_query', ''));
        $redirectUrl = $adminPath . '/products';
        if ($returnQuery !== '') {
            $redirectUrl .= '?' . ltrim($returnQuery, '?');
        } elseif (!empty($_SERVER['HTTP_REFERER']) && str_contains($_SERVER['HTTP_REFERER'], $adminPath . '/products')) {
            $redirectUrl = $_SERVER['HTTP_REFERER'];
        }

        Session::flash('success', $msg);
        return $resp->redirect($redirectUrl);
    }

    public function destroy(int $id, Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();

        $product = $db->fetch("SELECT id, title, slug FROM products WHERE id = ? LIMIT 1", [$id]);
        if (!$product) {
            Session::flash('error', 'Product not found.');
            return $resp->redirect($adminPath . '/products');
        }

        try {
            $db->beginTransaction();
            $orderReferences = (int)$db->fetchColumn('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [$id]);
            if ($orderReferences > 0) {
                $db->execute('UPDATE products SET is_active = 0, is_published = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$id]);
                $action = 'archive_product_with_order_history';
                $message = "Product '{$product['title']}' is referenced by order history and was archived instead of deleted.";
            } else {
                $db->execute("DELETE FROM product_images WHERE product_id = ?", [$id]);
                $db->execute("DELETE FROM products WHERE id = ?", [$id]);
                $action = 'delete_product';
                $message = "Product '{$product['title']}' was permanently deleted.";
            }
            $this->refreshCategoryCounts();
            $db->commit();

            $this->invalidateProductPages((string)$product['slug']);
            $this->regenerateSitemaps();

            \App\Services\AuditLogger::log($action, 'product', (string)$id, [
                'has_order_history' => $orderReferences > 0,
            ]);

            Session::flash('success', $message);
        } catch (\Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Session::flash('error', 'Could not safely remove this product. No order history was changed.');
        }

        return $resp->redirect($adminPath . '/products');
    }

    private function invalidateProductPages(string $slug): void
    {
        \App\Core\Cache::forgetPath('/products/' . $slug);
        foreach (['/', '/best-sellers', '/categories', '/brands'] as $path) {
            \App\Core\Cache::forgetPrefix($path);
        }
    }

    private function refreshCategoryCounts(): void
    {
        Database::getInstance()->execute("UPDATE categories SET product_count = (SELECT COUNT(*) FROM products WHERE products.category_id = categories.id AND products.is_active = 1 AND products.is_published = 1)");
    }

    private function regenerateSitemaps(): void
    {
        try { \App\Services\SitemapService::generateAll(); }
        catch (\Throwable) { error_log('Product sitemap refresh failed; catalog changes were saved.'); }
    }

    /** Validate and stage a complete gallery edit. Failed uploads leave the saved gallery untouched. */
    private function prepareProductGallery(int $productId, array $product, Request $request): ?array
    {
        $db = Database::getInstance();
        $rows = $db->fetchAll('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, id ASC', [$productId]);
        $images = [];
        foreach ($rows as $row) {
            $images[] = ['id' => (int)$row['id'], 'url' => (string)$row['url'], 'alt_text' => (string)($row['alt_text'] ?: $product['title']), 'is_primary' => (int)$row['is_primary'], 'sort_order' => (int)$row['sort_order'], 'local_path' => $row['local_path'] ?? null];
        }
        if (!$images && !empty($product['primary_image_url'])) {
            $images[] = ['id' => null, 'url' => (string)$product['primary_image_url'], 'alt_text' => (string)$product['title'], 'is_primary' => 1, 'sort_order' => 0, 'local_path' => null];
        }

        $ids = $request->post('gallery_id', []);
        $keys = $request->post('gallery_key', []);
        $urls = $request->post('gallery_url', []);
        $alts = $request->post('gallery_alt', []);
        $order = $request->post('gallery_order', []);
        $primaryId = (int)$request->post('gallery_primary_id', 0);
        $removeIds = array_map('intval', (array)$request->post('gallery_remove', []));
        $removeUrls = array_map('strval', (array)$request->post('gallery_remove_url', []));
        $replaceFiles = $request->file('gallery_replace');
        $uploadFiles = $request->file('gallery_upload');
        if ((!is_array($ids) || !$ids) && is_array($request->post('gallery_images', []))) {
            $legacyUrls = $request->post('gallery_images', []);
            if ($legacyUrls) {
                $legacy = [];
                foreach (array_values($legacyUrls) as $index => $url) {
                    $url = trim((string)$url);
                    if ($url !== '') { $legacy[] = ['id'=>null,'url'=>$url,'alt_text'=>(string)$product['title'],'is_primary'=>$index === 0 ? 1 : 0,'sort_order'=>$index,'local_path'=>null]; }
                }
                if (count($legacy) > 12) { Session::flash('error', 'A product can have at most 12 gallery images.'); return null; }
                foreach ($legacy as $image) {
                    if (!$this->validGalleryImageUrl((string)$image['url'])) { Session::flash('error', 'Gallery images must use HTTPS URLs.'); return null; }
                }
                return ['images'=>$legacy, 'primary_url'=>(string)($legacy[0]['url'] ?? '')];
            }
        }
        $byId = [];
        foreach ($images as $image) {
            if ($image['id'] !== null) { $byId[$image['id']] = $image; }
        }
        $next = [];
        foreach ((array)$ids as $index => $rawId) {
            $key = (string)($keys[$index] ?? $index);
            $imageId = (int)$rawId;
            $row = $imageId > 0 ? ($byId[$imageId] ?? null) : null;
            if ($imageId > 0 && !$row) {
                Session::flash('error', 'A gallery image did not belong to this product. Reload and try again.');
                return null;
            }
            if ($row === null) {
                $url = trim((string)($urls[$index] ?? ''));
                if ($url === '') { continue; }
                $row = ['id' => null, 'url' => $url, 'local_path' => null, 'alt_text' => '', 'sort_order' => 0];
            }
            if (in_array($imageId, $removeIds, true) || in_array((string)$row['url'], $removeUrls, true)) { continue; }
            $row['url'] = trim((string)($urls[$index] ?? $row['url']));
            $row['alt_text'] = trim((string)($alts[$index] ?? $row['alt_text'])) ?: (string)$product['title'];
            $row['sort_order'] = max(0, (int)($order[$index] ?? count($next)));
            $row['is_primary'] = ($imageId > 0 && $primaryId === $imageId) ? 1 : 0;
            $row['replace_from'] = null;
            $row['remove_from'] = null;
            $file = $this->fileAt($replaceFiles, $key);
            if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $newPath = $this->storeProductImage($file);
                if ($newPath === null) { return null; }
                $row['replace_from'] = $row['url'];
                $row['url'] = $newPath;
                $row['local_path'] = $newPath;
            }
            if (!$this->validGalleryImageUrl($row['url'])) {
                Session::flash('error', 'Gallery images must be valid HTTPS URLs or owned local image paths.');
                return null;
            }
            $row['file_key'] = $key;
            $next[] = $row;
        }
        // Append newly selected files, with a hard total gallery bound.
        $uploadKeys = array_keys((array)($uploadFiles['name'] ?? []));
        foreach ($this->fileEntries($uploadFiles) as $offset => $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { continue; }
            $path = $this->storeProductImage($file);
            if ($path === null) { return null; }
            $next[] = ['id' => null, 'url' => $path, 'local_path' => $path, 'alt_text' => (string)$product['title'], 'sort_order' => count($next), 'is_primary' => 0, 'file_key' => 'upload' . (string)($uploadKeys[$offset] ?? $offset)];
        }
        $deduped = [];
        foreach ($next as $image) {
            if (!isset($deduped[$image['url']])) { $deduped[$image['url']] = $image; }
        }
        $next = array_values($deduped);
        if (count($next) > 12) {
            Session::flash('error', 'A product can have at most 12 gallery images.');
            return null;
        }
        usort($next, static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
        if ($next) {
            $primaryExists = false;
            foreach ($next as &$image) {
                $image['is_primary'] = ($image['id'] !== null && (int)$image['id'] === $primaryId) || (!empty($image['is_primary']) && $primaryId === 0) ? 1 : 0;
                $primaryExists = $primaryExists || (bool)$image['is_primary'];
            }
            unset($image);
            if (!$primaryExists) { $next[0]['is_primary'] = 1; }
        }
        $primaryKey = (string)$request->post('gallery_primary_key', '');
        if ($primaryKey !== '') {
            foreach ($next as &$image) { $image['is_primary'] = (string)($image['file_key'] ?? '') === $primaryKey ? 1 : 0; }
            unset($image);
        }
        $primary = '';
        foreach ($next as $image) { if (!empty($image['is_primary'])) { $primary = $image['url']; break; } }
        $filePrimary = trim((string)$request->post('primary_image_url', ''));
        if ($primary === '' && $filePrimary !== '' && $this->validGalleryImageUrl($filePrimary) && in_array($filePrimary, array_column($next, 'url'), true)) {
            $primary = $filePrimary;
            foreach ($next as &$image) { $image['is_primary'] = $image['url'] === $primary ? 1 : 0; }
            unset($image);
        }
        return ['images' => $next, 'primary_url' => $primary];
    }

    private function saveProductGallery(int $productId, array $images, string $primaryUrl, string $title): void
    {
        $db = Database::getInstance();
        $existing = $db->fetchAll('SELECT * FROM product_images WHERE product_id = ? ORDER BY id', [$productId]);
        $existingById = [];
        foreach ($existing as $row) { $existingById[(int)$row['id']] = $row; }
        $keptIds = [];
        foreach ($images as $position => $image) {
            $isPrimary = $image['url'] === $primaryUrl ? 1 : 0;
            if (!empty($image['id']) && isset($existingById[(int)$image['id']])) {
                $id = (int)$image['id'];
                $db->execute('UPDATE product_images SET url=?, local_path=?, alt_text=?, sort_order=?, is_primary=? WHERE id=? AND product_id=?', [$image['url'], $image['local_path'] ?? null, $image['alt_text'] ?: $title, $position, $isPrimary, $id, $productId]);
                $keptIds[] = $id;
            } else {
                $db->execute('INSERT INTO product_images (product_id,url,local_path,alt_text,sort_order,is_primary,created_at) VALUES (?,?,?,?,?,?,CURRENT_TIMESTAMP)', [$productId,$image['url'],$image['local_path'] ?? null,$image['alt_text'] ?: $title,$position,$isPrimary]);
            }
        }
        foreach ($existingById as $id => $row) {
            if (!in_array($id, $keptIds, true) && !in_array((string)$row['url'], array_column($images, 'url'), true)) {
                $db->execute('DELETE FROM product_images WHERE id=? AND product_id=?', [$id, $productId]);
            }
        }
    }

    private function fileAt(?array $files, int|string $key): ?array
    {
        if (!$files || !isset($files['name'][$key])) { return null; }
        return ['name'=>$files['name'][$key], 'type'=>$files['type'][$key] ?? '', 'tmp_name'=>$files['tmp_name'][$key] ?? '', 'error'=>$files['error'][$key] ?? UPLOAD_ERR_NO_FILE, 'size'=>$files['size'][$key] ?? 0];
    }

    private function fileEntries(?array $files): array
    {
        if (!$files || !isset($files['name']) || !is_array($files['name'])) { return []; }
        $entries = [];
        foreach (array_keys($files['name']) as $key) { $entry = $this->fileAt($files, $key); if ($entry) { $entries[] = $entry; } }
        return $entries;
    }

    private function storeProductImage(array $file): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') || ($file['size'] ?? 0) > 8 * 1024 * 1024) {
            Session::flash('error', 'Each product image must upload successfully and be 8 MB or smaller.'); return null;
        }
        $binary = file_get_contents($file['tmp_name']);
        $info = $binary !== false ? @getimagesizefromstring($binary) : false;
        if (!$info || ($info[0] * $info[1]) > 24000000 || !in_array($info['mime'] ?? '', ['image/jpeg','image/png','image/webp'], true) || !function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            Session::flash('error', 'Use valid JPEG, PNG, or WebP images under 24 megapixels.'); return null;
        }
        $image = @imagecreatefromstring($binary);
        $directory = MTA_ROOT . '/assets/images/products';
        if (!$image || (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory))) {
            if ($image) { imagedestroy($image); } Session::flash('error', 'A product image could not be processed.'); return null;
        }
        $filename = 'admin-' . bin2hex(random_bytes(16)) . '.webp';
        $saved = imagewebp($image, $directory . '/' . $filename, 84); imagedestroy($image);
        if (!$saved) { Session::flash('error', 'A product image could not be saved.'); return null; }
        return '/assets/images/products/' . $filename;
    }

    private function validGalleryImageUrl(string $url): bool
    {
        if (str_starts_with($url, '/assets/images/products/admin-')) {
            return preg_match('#^/assets/images/products/admin-[a-f0-9]{32}\.webp$#', $url) === 1;
        }
        return filter_var($url, FILTER_VALIDATE_URL) !== false && strtolower((string)parse_url($url, PHP_URL_SCHEME)) === 'https';
    }
}
