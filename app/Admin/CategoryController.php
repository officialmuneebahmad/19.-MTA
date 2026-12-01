<?php
/**
 * Multan Tech Accessories — Admin CategoryController
 * Category Management & Supplier Category Mapping Interface
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Core\Cache;

class CategoryController
{
    public function index(): Response
    {
        $db = Database::getInstance();
        $categories = $db->fetchAll(
            "SELECT c.*, p.name AS parent_name,
                    (SELECT COUNT(*) FROM products pr WHERE pr.category_id = c.id) AS linked_product_count
             FROM categories c
             LEFT JOIN categories p ON p.id = c.parent_id
             ORDER BY c.parent_id ASC, c.sort_order ASC, c.name ASC"
        );

        $parents = $db->fetchAll("SELECT id, name FROM categories WHERE parent_id IS NULL AND is_active = 1 ORDER BY name ASC");

        $content = View::render('admin/categories/index', [
            'categories' => $categories,
            'parents' => $parents,
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Categories & Hierarchy',
            'meta_title' => 'Categories — Multan Tech Accessories',
        ]));
    }

    public function update(int $id, Request $request): Response
    {
        $adminPath = mta_admin_path(); $resp = new Response(); $db = Database::getInstance();
        $category = $db->fetch('SELECT * FROM categories WHERE id = ? LIMIT 1', [$id]);
        if (!$category) { Session::flash('error', 'Category not found.'); return $resp->redirect($adminPath . '/categories'); }
        $name = trim((string)$request->post('name', $category['name']));
        $clean = trim((string)preg_replace('/[^a-z0-9]+/i', '-', strtolower($name)), '-');
        $slug = trim((string)$request->post('slug', $clean));
        $slug = trim((string)preg_replace('/[^a-z0-9-]+/i', '-', strtolower($slug)), '-');
        $parentId = (int)$request->post('parent_id', 0) ?: null;
        if ($name === '' || $slug === '' || strlen($slug) > 160 || $parentId === $id) {
            Session::flash('error', 'Provide a valid name and URL key, and choose a different parent.');
            return $resp->redirect($adminPath . '/categories');
        }
        if ($parentId !== null && !$db->fetch('SELECT id FROM categories WHERE id = ? AND parent_id IS NULL AND is_active = 1', [$parentId])) {
            Session::flash('error', 'Choose an active top-level parent category.');
            return $resp->redirect($adminPath . '/categories');
        }
        try {
            $db->execute('UPDATE categories SET name = ?, slug = ?, parent_id = ?, intro_html = ?, meta_title = ?, meta_description = ?, sort_order = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [
                $name, $slug, $parentId, \App\Core\Security::sanitizeHtml((string)$request->post('intro_html', $category['intro_html'] ?? '')) ?: null,
                trim((string)$request->post('meta_title', $category['meta_title'] ?? '')) ?: null,
                trim((string)$request->post('meta_description', $category['meta_description'] ?? '')) ?: null,
                (int)$request->post('sort_order', $category['sort_order']), $request->post('is_active') === '1' ? 1 : 0, $id,
            ]);
            if ($slug !== $category['slug']) { $this->saveCategoryRedirect((string)$category['slug'], $slug); }
            Cache::forgetPrefix('/categories'); Cache::forgetPath('/');
            $this->regenerateSitemaps();
            if ($slug !== $category['slug']) { Cache::forgetPath('/categories/' . $category['slug']); }
            Session::flash('success', 'Category updated.');
        } catch (\Throwable) { Session::flash('error', 'Could not update this category. Check whether its URL key is already in use.'); }
        return $resp->redirect($adminPath . '/categories');
    }

    public function delete(int $id): Response
    {
        $adminPath = mta_admin_path(); $resp = new Response(); $db = Database::getInstance();
        $category = $db->fetch('SELECT id, name, slug FROM categories WHERE id = ? LIMIT 1', [$id]);
        if (!$category) { Session::flash('error', 'Category not found.'); return $resp->redirect($adminPath . '/categories'); }
        $products = (int)$db->fetchColumn('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]);
        $children = (int)$db->fetchColumn('SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$id]);
        $mappings = (int)$db->fetchColumn('SELECT COUNT(*) FROM supplier_category_map WHERE site_category_id = ?', [$id]);
        if ($products || $children || $mappings) {
            Session::flash('error', "Category retained because it is linked to {$products} products, {$children} child categories, or {$mappings} supplier mappings. Deactivate it or remap those records first.");
            return $resp->redirect($adminPath . '/categories');
        }
        $db->execute('DELETE FROM categories WHERE id = ?', [$id]);
        $this->saveCategoryRedirect((string)$category['slug'], '');
        Cache::forgetPrefix('/categories'); Cache::forgetPath('/');
        $this->regenerateSitemaps();
        Session::flash('success', 'Unused category deleted.');
        return $resp->redirect($adminPath . '/categories');
    }

    public function store(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();

        $name = trim((string)$request->post('name', ''));
        $parentId = (int)$request->post('parent_id', 0) ?: null;
        $intro = trim((string)$request->post('intro_html', ''));
        $sortOrder = (int)$request->post('sort_order', 0);

        if (empty($name)) {
            Session::flash('error', 'Category name is required.');
            return $resp->redirect($adminPath . '/categories');
        }
        $clean = preg_replace('/[^a-z0-9]+/i', '-', strtolower($name));
        $slug = trim($clean, '-');

        $db = Database::getInstance();
        if ($parentId !== null && !$db->fetch('SELECT id FROM categories WHERE id = ? AND parent_id IS NULL AND is_active = 1', [$parentId])) {
            Session::flash('error', 'Choose an active top-level parent category.');
            return $resp->redirect($adminPath . '/categories');
        }
        try {
            $db->execute(
                "INSERT INTO categories (name, slug, parent_id, intro_html, sort_order, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?)",
                [$name, $slug, $parentId, \App\Core\Security::sanitizeHtml($intro) ?: null, $sortOrder, date('Y-m-d H:i:s')]
            );
            $newCategoryId = (int)$db->lastInsertId();
            $db->execute('UPDATE categories SET product_count = (SELECT COUNT(*) FROM products WHERE category_id = categories.id AND is_active = 1 AND is_published = 1) WHERE id = ?', [$newCategoryId]);
            Cache::forgetPrefix('/categories');
            Cache::forgetPath('/');
            $this->regenerateSitemaps();
            Session::flash('success', "Category '{$name}' created successfully.");
        } catch (\Throwable $e) {
            Session::flash('error', 'Could not create this category. Check that its name or URL key is not already in use.');
        }

        return $resp->redirect($adminPath . '/categories');
    }

    public function mappings(): Response
    {
        $db = Database::getInstance();
        $mappings = $db->fetchAll(
            "SELECT scm.*, c.name AS site_category_name
             FROM supplier_category_map scm
             LEFT JOIN categories c ON c.id = scm.site_category_id
             ORDER BY scm.supplier_category_title ASC, scm.supplier_subcategory_title ASC"
        );

        $categories = $db->fetchAll("SELECT id, name FROM categories ORDER BY name ASC");

        $content = View::render('admin/categories/mappings', [
            'mappings' => $mappings,
            'categories' => $categories,
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Supplier Category Mappings',
            'meta_title' => 'Category Mappings — Multan Tech Accessories',
        ]));
    }

    private function saveCategoryRedirect(string $oldSlug, string $newSlug): void
    {
        if ($oldSlug === '' || $oldSlug === $newSlug) { return; }
        $source = '/categories/' . $oldSlug;
        $target = $newSlug === '' ? '/categories' : '/categories/' . $newSlug;
        $db = Database::getInstance();
        $existing = $db->fetch('SELECT id FROM redirects WHERE source_url = ? LIMIT 1', [$source]);
        if ($existing) { $db->execute('UPDATE redirects SET target_url = ?, status_code = 301 WHERE id = ?', [$target, $existing['id']]); }
        else { $db->execute('INSERT INTO redirects (source_url, target_url, status_code, created_at) VALUES (?, ?, 301, CURRENT_TIMESTAMP)', [$source, $target]); }
    }

    private function regenerateSitemaps(): void
    {
        try { \App\Services\SitemapService::generateAll(); }
        catch (\Throwable) { error_log('Category sitemap refresh failed; category changes were saved.'); }
    }

    public function updateMapping(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $mappingId = (int)$request->post('mapping_id', 0);
        $siteCategoryId = (int)$request->post('site_category_id', 0) ?: null;

        if ($mappingId > 0) {
            $db = Database::getInstance();
            $db->execute(
                "UPDATE supplier_category_map SET site_category_id = ?, updated_at = ? WHERE id = ?",
                [$siteCategoryId, date('Y-m-d H:i:s'), $mappingId]
            );

            // Also optionally remap already imported products for this supplier mapping
            $mapping = $db->fetch("SELECT * FROM supplier_category_map WHERE id = ?", [$mappingId]);
            if ($mapping && $siteCategoryId !== null) {
                $sql = 'SELECT id, slug, manual_overrides FROM products WHERE supplier_category_id = ?';
                $args = [$mapping['supplier_category_id']];
                if (!empty($mapping['supplier_subcategory_id'])) { $sql .= ' AND supplier_subcategory_id = ?'; $args[] = $mapping['supplier_subcategory_id']; }
                $products = $db->fetchAll($sql, $args);
                $changed = 0;
                foreach ($products as $product) {
                    $overrides = json_decode((string)($product['manual_overrides'] ?? '[]'), true);
                    if (is_array($overrides) && (!empty($overrides['category_id']) || in_array('category_id', $overrides, true))) { continue; }
                    $db->execute('UPDATE products SET category_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$siteCategoryId, $product['id']]);
                    \App\Core\Cache::forgetPath('/products/' . $product['slug']);
                    $changed++;
                }
                $db->execute('UPDATE categories SET product_count = (SELECT COUNT(*) FROM products WHERE category_id = categories.id AND is_active = 1 AND is_published = 1)');
                Cache::forgetPrefix('/products');
                Session::flash('success', "Mapping saved. {$changed} products updated; manual category overrides were preserved.");
            } else {
                Session::flash('success', 'Supplier category mapping saved.');
            }

            Cache::forgetPrefix('/categories');
            Cache::forgetPath('/');

        }

        return $resp->redirect($adminPath . '/categories/mappings');
    }
}
