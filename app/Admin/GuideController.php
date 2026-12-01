<?php
/**
 * Multan Tech Accessories — Admin GuideController
 * Editorial Management of Tech Buying Guides
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use App\Core\View;
use App\Core\Cache;

class GuideController
{
    public function index(Request $request): Response
    {
        $db = Database::getInstance();
        $page = max(1, (int)$request->get('page', 1));
        $perPage = 20;
        $search = trim((string)$request->get('q', ''));
        $filterStatus = (string)$request->get('status', '');
        if (!in_array($filterStatus, ['', 'draft', 'published', 'archived'], true)) { $filterStatus = ''; }
        $where = ['1 = 1']; $params = [];
        if ($search !== '') { $where[] = '(p.title LIKE ? OR p.slug LIKE ? OR p.excerpt LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
        if ($filterStatus === 'draft') { $where[] = "p.status != 'published' AND p.status != 'archived'"; }
        elseif ($filterStatus !== '') { $where[] = 'p.status = ?'; $params[] = $filterStatus; }
        $whereSql = implode(' AND ', $where);
        $total = (int)$db->fetchColumn("SELECT COUNT(*) FROM posts p WHERE {$whereSql}", $params);
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        $guides = $db->fetchAll(
            "SELECT p.*, a.name AS author_name
             FROM posts p
             LEFT JOIN authors a ON a.id = p.author_id
             WHERE {$whereSql}
             ORDER BY p.updated_at DESC, p.id DESC LIMIT " . (int)$perPage . ' OFFSET ' . (int)$offset,
            $params
        );

        $content = View::render('admin/guides/index', [
            'guides' => $guides,
            'search' => $search,
            'filterStatus' => $filterStatus,
            'pagination' => ['page'=>$page, 'per_page'=>$perPage, 'total'=>$total, 'total_pages'=>$totalPages],
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Tech Buying Guides & Editorial Content',
            'meta_title' => 'Guides — Multan Tech Accessories',
        ]));
    }

    public function create(): Response
    {
        $db = Database::getInstance();
        $authors = $db->fetchAll("SELECT id, name FROM authors ORDER BY name ASC");

        $content = View::render('admin/guides/edit', [
            'guide' => null,
            'authors' => $authors,
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Create New Buying Guide',
            'meta_title' => 'Create Guide — Multan Tech Accessories',
        ]));
    }

    public function store(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();

        $title = trim((string)$request->post('title', ''));
        $contentHtml = trim((string)$request->post('content_html', ''));
        $excerpt = trim((string)$request->post('excerpt', ''));
        $statusInput = trim((string)$request->post('status', 'draft'));
        $status = $statusInput === 'published' ? 'published' : 'draft_needs_owner_review';
        $authorId = (int)$request->post('author_id', 1);
        $metaTitle = trim((string)$request->post('meta_title', ''));
        $metaDesc = trim((string)$request->post('meta_description', ''));
        $slug = $this->slug((string)$request->post('slug', $title));
        $featuredImage = $this->validImage((string)$request->post('featured_image', ''));
        $featuredImageAlt = trim((string)$request->post('featured_image_alt', ''));
        $publishedAtInput = trim((string)$request->post('published_at', ''));

        if (empty($title) || empty($contentHtml)) {
            Session::flash('error', 'Title and content are required.');
            return $resp->redirect($adminPath . '/guides/create');
        }

        if ($slug === '' || strlen($slug) > 200 || $featuredImage === false || strlen($title) > 255 || strlen($metaTitle) > 255 || strlen($featuredImageAlt) > 255) {
            Session::flash('error', 'Review the article title, URL key, and featured image URL.');
            return $resp->redirect($adminPath . '/guides/create');
        }
        $safeContent = \App\Core\Security::sanitizeArticleHtml($contentHtml);
        if ($safeContent === '') { Session::flash('error', 'Add article content using the supported text, headings, lists, tables, links, and images.'); return $resp->redirect($adminPath . '/guides/create'); }

        $db = Database::getInstance();
        try { $db->execute(
            "INSERT INTO posts (
                title, slug, excerpt, content_html, status, author_id,
                meta_title, meta_description, published_at, featured_image, featured_image_alt, created_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $title,
                $slug,
                $excerpt ?: substr(strip_tags($safeContent), 0, 160),
                $safeContent,
                $status,
                $authorId > 0 ? $authorId : null,
                $metaTitle ?: null,
                $metaDesc ?: null,
                $status === 'published' ? ($this->validDateTime($publishedAtInput) ?? date('Y-m-d H:i:s')) : null,
                $featuredImage ?: null,
                $featuredImageAlt ?: $title,
                date('Y-m-d H:i:s'),
            ]
        ); } catch (\Throwable) { Session::flash('error', 'Could not save this article. Its URL key may already be in use.'); return $resp->redirect($adminPath . '/guides/create'); }

        $this->invalidateGuidePages($slug);
        $this->regenerateSitemaps();

        Session::flash('success', "Guide '{$title}' created successfully.");
        return $resp->redirect($adminPath . '/guides');
    }

    public function edit(int $id): Response
    {
        $db = Database::getInstance();
        $guide = $db->fetch("SELECT * FROM posts WHERE id = ? LIMIT 1", [$id]);

        $resp = new Response();
        if (!$guide) {
            Session::flash('error', 'Guide not found.');
            return $resp->redirect(mta_admin_path('guides'));
        }

        $authors = $db->fetchAll("SELECT id, name FROM authors ORDER BY name ASC");

        $content = View::render('admin/guides/edit', [
            'guide' => $guide,
            'authors' => $authors,
        ]);

        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Edit Guide — ' . $guide['title'],
            'meta_title' => 'Edit Guide — Multan Tech Accessories',
        ]));
    }

    public function update(int $id, Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();

        $guide = $db->fetch("SELECT * FROM posts WHERE id = ? LIMIT 1", [$id]);
        if (!$guide) {
            Session::flash('error', 'Guide not found.');
            return $resp->redirect($adminPath . '/guides');
        }

        $title = trim((string)$request->post('title', $guide['title']));
        $contentHtml = trim((string)$request->post('content_html', $guide['content_html']));
        $excerpt = trim((string)$request->post('excerpt', $guide['excerpt']));
        $statusInput = trim((string)$request->post('status', $guide['status']));
        $status = $statusInput === 'published' ? 'published' : ($statusInput === 'archived' ? 'archived' : 'draft_needs_owner_review');
        $authorId = (int)$request->post('author_id', $guide['author_id']);
        $metaTitle = trim((string)$request->post('meta_title', ''));
        $metaDesc = trim((string)$request->post('meta_description', ''));
        $slug = $this->slug((string)$request->post('slug', $guide['slug']));
        $featuredImage = $this->validImage((string)$request->post('featured_image', $guide['featured_image'] ?? ''));
        $featuredImageAlt = trim((string)$request->post('featured_image_alt', $guide['featured_image_alt'] ?? ''));
        $publishedAtInput = trim((string)$request->post('published_at', ''));
        $safeContent = \App\Core\Security::sanitizeArticleHtml($contentHtml);
        if ($title === '' || $safeContent === '' || $slug === '' || strlen($slug) > 200 || $featuredImage === false || strlen($title) > 255 || strlen($featuredImageAlt) > 255) {
            Session::flash('error', 'Review the title, content, URL key, and featured image URL.');
            return $resp->redirect($adminPath . '/guides/' . $id . '/edit');
        }
        $slugOwner = $db->fetch('SELECT id FROM posts WHERE slug = ? AND id != ? LIMIT 1', [$slug, $id]);
        if ($slugOwner) { Session::flash('error', 'That article URL key is already used by another article.'); return $resp->redirect($adminPath . '/guides/' . $id . '/edit'); }
        $publishedAt = $status === 'published'
            ? ($guide['status'] === 'published' && !empty($guide['published_at']) ? $guide['published_at'] : ($this->validDateTime($publishedAtInput) ?? date('Y-m-d H:i:s')))
            : null;

        $db->execute(
            "UPDATE posts SET 
                title = ?, slug = ?, excerpt = ?, content_html = ?, status = ?, author_id = ?,
                meta_title = ?, meta_description = ?, featured_image = ?, featured_image_alt = ?, published_at = ?, updated_at = ?
             WHERE id = ?",
            [
                $title,
                $slug,
                $excerpt ?: substr(strip_tags($safeContent), 0, 160),
                $safeContent,
                $status,
                $authorId > 0 ? $authorId : null,
                $metaTitle ?: null,
                $metaDesc ?: null,
                $featuredImage ?: null,
                $featuredImageAlt ?: $title,
                $publishedAt,
                date('Y-m-d H:i:s'),
                $id,
            ]
        );

        if ($slug !== $guide['slug']) { $this->saveRedirect((string)$guide['slug'], $slug); }
        $this->invalidateGuidePages((string)$guide['slug']);
        $this->invalidateGuidePages($slug);
        $this->regenerateSitemaps();

        Session::flash('success', "Guide '{$title}' updated successfully.");
        return $resp->redirect($adminPath . '/guides');
    }

    public function delete(int $id): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();

        $guide = $db->fetch('SELECT slug FROM posts WHERE id = ? LIMIT 1', [$id]);
        $db->execute("DELETE FROM posts WHERE id = ?", [$id]);
        if ($guide && (string)$guide['slug'] !== '') { $this->saveRedirect((string)$guide['slug'], ''); }
        $this->invalidateGuidePages((string)($guide['slug'] ?? ''));
        $this->regenerateSitemaps();
        Session::flash('success', 'Article deleted. Its former URL redirects to the article directory.');
        return $resp->redirect($adminPath . '/guides');
    }

    private function invalidateGuidePages(string $slug): void
    {
        Cache::forgetPrefix('/guides');
        Cache::forgetPrefix('/author');
        Cache::forgetPrefix('/');
        if ($slug !== '') {
            Cache::forgetPath('/guides/' . $slug);
        }
    }

    private function regenerateSitemaps(): void
    {
        try { \App\Services\SitemapService::generateAll(); }
        catch (\Throwable) { error_log('Guide sitemap refresh failed; article changes were saved.'); }
    }

    private function slug(string $value): string
    {
        return trim((string)preg_replace('/[^a-z0-9-]+/i', '-', strtolower(trim($value))), '-');
    }

    private function validImage(string $url): string|false
    {
        $url = trim($url);
        if ($url === '') { return ''; }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) { return $url; }
        return filter_var($url, FILTER_VALIDATE_URL) && strtolower((string)parse_url($url, PHP_URL_SCHEME)) === 'https' ? $url : false;
    }

    private function validDateTime(string $value): ?string
    {
        if ($value === '') { return null; }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$date || ($errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) { return null; }
        return $date->format('Y-m-d H:i:s');
    }

    private function saveRedirect(string $oldSlug, string $newSlug): void
    {
        if ($oldSlug === '' || $oldSlug === $newSlug) { return; }
        $source = '/guides/' . $oldSlug; $target = $newSlug === '' ? '/guides' : '/guides/' . $newSlug;
        $db = Database::getInstance(); $existing = $db->fetch('SELECT id FROM redirects WHERE source_url = ? LIMIT 1', [$source]);
        if ($existing) { $db->execute('UPDATE redirects SET target_url = ?, status_code = 301 WHERE id = ?', [$target, $existing['id']]); }
        else { $db->execute('INSERT INTO redirects (source_url, target_url, status_code, created_at) VALUES (?, ?, 301, CURRENT_TIMESTAMP)', [$source, $target]); }
    }
}
