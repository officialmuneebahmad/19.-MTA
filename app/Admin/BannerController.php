<?php
/** Admin management for homepage carousel banners. */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Cache;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

class BannerController
{
    public function index(): Response
    {
        $banners = Database::getInstance()->fetchAll('SELECT * FROM banners ORDER BY sort_order ASC, id ASC');
        $content = View::render('admin/banners/index', ['banners' => $banners]);
        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Hero Carousel Banners',
            'meta_title' => 'Banners — Multan Tech Accessories',
        ]));
    }

    public function store(Request $request): Response
    {
        $resp = new Response();
        $data = $this->readBannerData($request);
        if ($data === null) {
            return $resp->redirect(mta_admin_path('banners'));
        }

        try {
            $desktop = $this->resolveImage($request, 'desktop_image_upload', (string)$data['desktop_image']);
            $mobile = $this->resolveImage($request, 'mobile_image_upload', (string)($data['mobile_image'] ?? ''));
            if ($desktop === '') {
                throw new \RuntimeException('A desktop banner image is required.');
            }
            $data['desktop_image'] = $desktop;
            $data['mobile_image'] = $mobile !== '' ? $mobile : null;

            $db = Database::getInstance();
            $db->execute(
                'INSERT INTO banners (title, subtitle, desktop_image, mobile_image, link_url, button_text, alt_text, sort_order, start_date, end_date, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)',
                [$data['title'], $data['subtitle'], $data['desktop_image'], $data['mobile_image'], $data['link_url'], $data['button_text'], $data['alt_text'], $data['sort_order'], $data['start_date'], $data['end_date'], $data['is_active']]
            );
            Cache::forgetPath('/');
            Session::flash('success', 'Banner created successfully.');
        } catch (\Throwable $e) {
            error_log('Banner create failed.');
            Session::flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'Could not save the banner.');
        }
        return $resp->redirect(mta_admin_path('banners'));
    }

    public function update(int $id, Request $request): Response
    {
        $resp = new Response();
        $data = $this->readBannerData($request);
        if ($data === null) {
            return $resp->redirect(mta_admin_path('banners'));
        }

        try {
            $db = Database::getInstance();
            $existing = $db->fetch('SELECT * FROM banners WHERE id = ? LIMIT 1', [$id]);
            if (!$existing) {
                Session::flash('error', 'Banner not found.');
                return $resp->redirect(mta_admin_path('banners'));
            }
            $desktop = $this->resolveImage($request, 'desktop_image_upload', (string)$data['desktop_image']);
            $mobile = $this->resolveImage($request, 'mobile_image_upload', (string)($data['mobile_image'] ?? ''));
            $data['desktop_image'] = $desktop !== '' ? $desktop : $existing['desktop_image'];
            $data['mobile_image'] = $request->post('remove_mobile_image') === '1'
                ? null
                : ($mobile !== '' ? $mobile : ($data['mobile_image'] !== '' ? $data['mobile_image'] : ($existing['mobile_image'] ?? null)));

            $db->execute(
                'UPDATE banners SET title = ?, subtitle = ?, desktop_image = ?, mobile_image = ?, link_url = ?, button_text = ?, alt_text = ?, sort_order = ?, start_date = ?, end_date = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                [$data['title'], $data['subtitle'], $data['desktop_image'], $data['mobile_image'], $data['link_url'], $data['button_text'], $data['alt_text'], $data['sort_order'], $data['start_date'], $data['end_date'], $data['is_active'], $id]
            );
            Cache::forgetPath('/');
            Session::flash('success', 'Banner updated successfully.');
        } catch (\Throwable $e) {
            error_log('Banner update failed.');
            Session::flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'Could not save the banner.');
        }
        return $resp->redirect(mta_admin_path('banners'));
    }

    public function delete(int $id): Response
    {
        $resp = new Response();
        try {
            $db = Database::getInstance();
            $db->execute('DELETE FROM banners WHERE id = ?', [$id]);
            Cache::forgetPath('/');
            Session::flash('success', 'Banner deleted successfully.');
        } catch (\Throwable) {
            Session::flash('error', 'Could not delete the banner.');
        }
        return $resp->redirect(mta_admin_path('banners'));
    }

    private function readBannerData(Request $request): ?array
    {
        $title = trim((string)$request->post('title', ''));
        if ($title === '' || mb_strlen($title) > 255) {
            Session::flash('error', 'Banner title is required and must be 255 characters or fewer.');
            return null;
        }
        $link = trim((string)$request->post('link_url', '/categories'));
        if ($link !== '' && !str_starts_with($link, '/') && !str_starts_with($link, 'https://')) {
            Session::flash('error', 'Banner links must be site-relative or use HTTPS.');
            return null;
        }
        if ($link !== '' && (
            (str_starts_with($link, '/') && str_starts_with($link, '//'))
            || (!str_starts_with($link, '/') && (
                !filter_var($link, FILTER_VALIDATE_URL)
                || strtolower((string)parse_url($link, PHP_URL_SCHEME)) !== 'https'
            ))
        )) {
            Session::flash('error', 'Banner links must be site-relative or use HTTPS.');
            return null;
        }
        $startDate = $this->dateValue((string)$request->post('start_date', ''));
        $endDate = $this->dateValue((string)$request->post('end_date', ''));
        if ($startDate === false || $endDate === false || ($startDate && $endDate && $startDate > $endDate)) {
            Session::flash('error', 'Banner schedule dates are invalid.');
            return null;
        }
        return [
            'title' => $title,
            'subtitle' => trim((string)$request->post('subtitle', '')) ?: null,
            'desktop_image' => trim((string)$request->post('desktop_image', '')),
            'mobile_image' => trim((string)$request->post('mobile_image', '')),
            'link_url' => $link ?: null,
            'button_text' => trim((string)$request->post('button_text', '')) ?: null,
            'alt_text' => trim((string)$request->post('alt_text', '')) ?: $title,
            'sort_order' => (int)$request->post('sort_order', 0),
            'start_date' => $startDate ?: null,
            'end_date' => $endDate ?: null,
            'is_active' => $request->post('is_active') === '1' ? 1 : 0,
        ];
    }

    private function dateValue(string $value): string|false|null
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
        return $date && $date->format('Y-m-d\TH:i') === $value ? $date->format('Y-m-d H:i:s') : false;
    }

    private function resolveImage(Request $request, string $field, string $providedPath): string
    {
        if ($providedPath !== '' && str_starts_with($providedPath, '/') && !str_starts_with($providedPath, '//')) {
            $resolvedRoot = realpath(MTA_ROOT);
            $resolvedFile = realpath(MTA_ROOT . $providedPath);
            if ($resolvedRoot === false || $resolvedFile === false || !str_starts_with($resolvedFile, $resolvedRoot . DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('Choose a valid banner image path within the site.');
            }
        } elseif ($providedPath !== '' && (!filter_var($providedPath, FILTER_VALIDATE_URL) || strtolower((string)parse_url($providedPath, PHP_URL_SCHEME)) !== 'https')) {
            throw new \RuntimeException('Banner images must use a site path or HTTPS URL.');
        }
        $file = $request->file($field);
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $providedPath;
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new \RuntimeException('Banner image upload failed.');
        }
        if (($file['size'] ?? 0) > 8 * 1024 * 1024) {
            throw new \RuntimeException('Banner images must be 8 MB or smaller.');
        }
        $binary = file_get_contents($file['tmp_name']);
        $info = $binary !== false ? @getimagesizefromstring($binary) : false;
        if (!$info || ($info[0] * $info[1]) > 24000000 || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \RuntimeException('Use a valid JPEG, PNG, or WebP banner image.');
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            throw new \RuntimeException('The server image processing extension is unavailable.');
        }
        $image = @imagecreatefromstring($binary);
        if (!$image) {
            throw new \RuntimeException('The uploaded banner image could not be decoded.');
        }
        $directory = MTA_ROOT . '/assets/images/banners';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            imagedestroy($image);
            throw new \RuntimeException('The banner image directory is unavailable.');
        }
        $filename = 'admin-' . bin2hex(random_bytes(16)) . '.webp';
        $destination = $directory . '/' . $filename;
        $saved = imagewebp($image, $destination, 84);
        imagedestroy($image);
        if (!$saved) {
            throw new \RuntimeException('The banner image could not be saved.');
        }
        return '/assets/images/banners/' . $filename;
    }
}
