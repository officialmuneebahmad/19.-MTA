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
use App\Services\SearchService;

class ProductController
{
    public function index(Request $request): Response
    {
        $db = Database::getInstance();
        $page = max(1, (int)$request->get('page', 1));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;

        $search = trim((string)$request->get('q', ''));
        $categoryId = (int)$request->get('category_id', 0);
        $stockStatus = trim((string)$request->get('stock_status', ''));
        $contentState = trim((string)$request->get('content_state', ''));

        if ($search !== '') {
            $searchResult = SearchService::searchAdmin(
                $search,
                [
                    'category_id' => $categoryId,
                    'stock_status' => $stockStatus,
                    'content_state' => $contentState,
                ],
                $perPage,
                $offset
            );
            $products = $searchResult['items'];
            $total = $searchResult['total'];
        } else {
            $where = ['1=1'];
            $params = [];

            if ($categoryId > 0) {
                $where[] = 'p.category_id = ?';
                $params[] = $categoryId;
            }

            if ($stockStatus !== '') {
                $where[] = 'p.stock_status = ?';
                $params[] = $stockStatus;
            }

            if ($contentState !== '') {
                $where[] = 'p.content_state = ?';
                $params[] = $contentState;
            }

            $whereClause = implode(' AND ', $where);

            // Count total
            $countRow = $db->fetch(
                "SELECT COUNT(p.id) as total FROM products p WHERE {$whereClause}",
                $params
            );
            $total = (int)($countRow['total'] ?? 0);

            // Fetch products
            $products = $db->fetchAll(
                "SELECT p.*, b.name AS brand_name, c.name AS category_name
                 FROM products p
                 LEFT JOIN brands b ON b.id = p.brand_id
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE {$whereClause}
                 ORDER BY p.id DESC
                 LIMIT " . (int)$perPage . " OFFSET " . (int)$offset,
                $params
            );
        }

        $totalPages = max(1, (int)ceil($total / $perPage));

        $categories = $db->fetchAll("SELECT id, name FROM categories ORDER BY name ASC");

        $content = View::render('admin/products/index', [
            'products' => $products,
            'categories' => $categories,
            'search' => $search,
            'categoryId' => $categoryId,
            'stockStatus' => $stockStatus,
            'contentState' => $contentState,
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
            "SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC",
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
        $primaryImageUrl = trim((string)$request->post('primary_image_url', $product['primary_image_url'] ?? ''));
        $galleryImagesRaw = $request->post('gallery_images', []);
        $galleryImages = is_array($galleryImagesRaw) ? $galleryImagesRaw : [];
        $upload = $request->file('primary_image_upload');
        if ($upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '') || ($upload['size'] ?? 0) > 8 * 1024 * 1024) {
                Session::flash('error', 'Product image upload failed or exceeds the 8 MB limit.');
                return $resp->redirect($adminPath . '/products/' . $id . '/edit');
            }
            $binary = file_get_contents($upload['tmp_name']);
            $info = $binary !== false ? @getimagesizefromstring($binary) : false;
            if (!$info || ($info[0] * $info[1]) > 24000000 || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) || !function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
                Session::flash('error', 'Use a valid JPEG, PNG, or WebP product image under 24 megapixels.');
                return $resp->redirect($adminPath . '/products/' . $id . '/edit');
            }
            $image = @imagecreatefromstring($binary);
            $directory = MTA_ROOT . '/assets/images/products';
            if (!$image || (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory))) {
                if ($image) { imagedestroy($image); }
                Session::flash('error', 'The product image could not be processed.');
                return $resp->redirect($adminPath . '/products/' . $id . '/edit');
            }
            $filename = 'admin-' . bin2hex(random_bytes(16)) . '.webp';
            $saved = imagewebp($image, $directory . '/' . $filename, 84);
            imagedestroy($image);
            if (!$saved) {
                Session::flash('error', 'The product image could not be saved.');
                return $resp->redirect($adminPath . '/products/' . $id . '/edit');
            }
            $primaryImageUrl = '/assets/images/products/' . $filename;
            $galleryImages = array_values(array_filter($galleryImages, static fn($url): bool => trim((string)$url) !== (string)$product['primary_image_url']));
            array_unshift($galleryImages, $primaryImageUrl);
        }
        foreach (array_merge([$primaryImageUrl], $galleryImages) as $imageUrl) {
            $imageUrl = trim((string)$imageUrl);
            if ($imageUrl !== '' && (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($imageUrl, PHP_URL_SCHEME)), ['http', 'https'], true))) {
                Session::flash('error', 'Product images must use valid HTTP or HTTPS URLs.');
                return $resp->redirect($adminPath . '/products/' . $id . '/edit');
            }
        }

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

        $existingImages = $db->fetchAll('SELECT url FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC', [$id]);
        $newImages = [];
        if ($primaryImageUrl !== '') {
            $newImages[] = $primaryImageUrl;
        }
        foreach ($galleryImages as $galleryImage) {
            $galleryImage = trim((string)$galleryImage);
            if ($galleryImage !== '' && !in_array($galleryImage, $newImages, true)) {
                $newImages[] = $galleryImage;
            }
        }
        $oldImages = array_values(array_map(static fn(array $image): string => (string)$image['url'], $existingImages));
        // If gallery has images but primary is empty, use first
        if (empty($primaryImageUrl) && !empty($galleryImages)) {
            $primaryImageUrl = trim((string)$galleryImages[0]);
        }
        if ($primaryImageUrl !== '' && !in_array($primaryImageUrl, $newImages, true)) {
            array_unshift($newImages, $primaryImageUrl);
        }
        $imagesChanged = $oldImages !== $newImages || (string)($product['primary_image_url'] ?? '') !== $primaryImageUrl;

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
            $db->execute("DELETE FROM product_images WHERE product_id = ?", [$id]);
            
            $allImages = [];
            if (!empty($primaryImageUrl)) {
                $allImages[] = $primaryImageUrl;
            }
            foreach ($galleryImages as $gUrl) {
                $gUrl = trim((string)$gUrl);
                if (!empty($gUrl) && !in_array($gUrl, $allImages, true)) {
                    $allImages[] = $gUrl;
                }
            }

            $sortOrder = 0;
            foreach ($allImages as $imgUrl) {
                $isPrimary = ($imgUrl === $primaryImageUrl) ? 1 : 0;
                $db->execute(
                    "INSERT INTO product_images (product_id, url, alt_text, sort_order, is_primary, created_at)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [
                        $id,
                        $imgUrl,
                        $title,
                        $sortOrder++,
                        $isPrimary,
                        date('Y-m-d H:i:s'),
                    ]
                );
            }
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

        $this->invalidateProductPages((string)$product['slug']);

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
            $db->commit();

            $this->invalidateProductPages((string)$product['slug']);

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
}
