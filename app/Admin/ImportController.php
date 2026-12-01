<?php
/**
 * Multan Tech Accessories Admin ImportController
 * Multi-Source Product Import: CSV Batch Ingestion & SSRF-Protected Web Scraping
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Security;
use App\Core\Session;
use App\Core\View;
use App\Services\StoreBackupService;
use App\Services\StoreRestoreService;
use App\Core\Cache;

class ImportController
{
    public function index(): Response
    {
        try { StoreBackupService::cleanup(StoreBackupService::privateDirectory('imports'), 1800); } catch (\Throwable) {}
        try { StoreBackupService::cleanup(StoreBackupService::privateDirectory('pre-import'), 604800); } catch (\Throwable) {}
        $restorePreview = Session::get('restore_preview');
        if (is_array($restorePreview) && time() - (int)($restorePreview['created_at'] ?? 0) > 1800) {
            Session::remove('restore_preview');
            $restorePreview = null;
        }
        $db = Database::getInstance();
        $categories = $db->fetchAll("SELECT id, name FROM categories ORDER BY name ASC");

        $content = View::render('admin/import/index', [
            'categories' => $categories,
            'zipAvailable' => class_exists(\ZipArchive::class),
            'restorePreview' => $restorePreview,
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Multi-Source Product Import',
            'meta_title' => 'Multi-Source Import - Multan Tech Accessories',
        ]));
    }

    /** Validate and stage a private backup archive; no database changes occur here. */
    public function uploadBackup(Request $request): Response
    {
        $adminPath = mta_admin_path(); $response = new Response(); $staged = null;
        try {
            if (!class_exists(\ZipArchive::class)) { throw new \RuntimeException('PHP ZIP support is not enabled on this server.'); }
            $file = $_FILES['backup_file'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) { throw new \RuntimeException('Choose a valid backup ZIP file.'); }
            if ((int)($file['size'] ?? 0) > StoreBackupService::MAX_UPLOAD_BYTES) { throw new \RuntimeException('Backup file exceeds the 100 MB upload limit.'); }
            StoreBackupService::validate($file['tmp_name']);
            $dir = StoreBackupService::privateDirectory('imports'); StoreBackupService::cleanup($dir, 1800);
            $token = bin2hex(random_bytes(24)); $staged = $dir . DIRECTORY_SEPARATOR . $token . '.zip';
            if (!move_uploaded_file($file['tmp_name'], $staged)) { throw new \RuntimeException('Could not stage the backup in private storage.'); }
            $validated = StoreBackupService::validate($staged);
            $preview = StoreRestoreService::preview($validated['datasets']);
            Session::set('restore_preview', ['token'=>$token,'summary'=>$preview,'created_at'=>time(),'scope'=>(string)($validated['manifest']['scope'] ?? 'unknown')]);
            Session::flash('success', 'Backup validated. Review the preview before applying the additive restore.');
        } catch (\Throwable $e) {
            if ($staged && is_file($staged)) { @unlink($staged); }
            error_log('Backup upload validation failed: ' . $e->getMessage());
            Session::flash('error', 'The backup could not be validated. Check that it is an intact MultanTech format v1 ZIP under 50 MB.');
        }
        return $response->redirect($adminPath . '/import');
    }

    /** Apply the validated private archive only after an explicit preview confirmation. */
    public function restoreBackup(Request $request): Response
    {
        $adminPath = mta_admin_path(); $response = new Response();
        $token = (string)$request->post('restore_token', '');
        $preview = Session::get('restore_preview', []);
        if (!preg_match('/^[a-f0-9]{48}$/', $token) || !is_array($preview) || !hash_equals((string)($preview['token'] ?? ''), $token) || time() - (int)($preview['created_at'] ?? 0) > 1800) {
            Session::remove('restore_preview');
            Session::flash('error', 'The backup preview expired. Upload the file again to review it.');
            return $response->redirect($adminPath . '/import');
        }
        $dir = StoreBackupService::privateDirectory('imports'); $path = $dir . DIRECTORY_SEPARATOR . $token . '.zip';
        try {
            if (!is_file($path) || realpath(dirname($path)) !== realpath($dir)) { throw new \RuntimeException('The private staged backup has expired. Upload it again.'); }
            $validated = StoreBackupService::validate($path);
            $result = StoreRestoreService::apply($validated['datasets']);
            @unlink($path); Session::remove('restore_preview');
            $refreshWarning = '';
            try { if (!Cache::flushStrict()) { $refreshWarning = ' Cache refresh needs administrator attention.'; } }
            catch (\Throwable) { $refreshWarning = ' Cache refresh needs administrator attention.'; }
            try { \App\Services\SitemapService::generateAll(); } catch (\Throwable) { $refreshWarning .= ' Sitemap refresh needs administrator attention.'; }
            \App\Services\AuditLogger::log('import_backup', 'full_business_backup', null, ['created'=>$result['created'],'updated'=>$result['updated'],'skipped'=>$result['skipped']]);
            $message = 'Restore completed: ' . $result['created'] . ' records added, ' . $result['updated'] . ' safe settings updated, and ' . $result['skipped'] . ' skipped. Other existing records were preserved.';
            if (!empty($result['pre_import_backup'])) { $message .= ' A verified pre-import backup is retained privately for 7 days.'; }
            Session::flash($refreshWarning === '' ? 'success' : 'warning', $message . $refreshWarning);
        } catch (\Throwable $e) {
            error_log('Backup restore failed: ' . $e->getMessage());
            Session::flash('error', 'The restore could not be completed. No partial database changes were kept; review the backup and server logs.');
        }
        return $response->redirect($adminPath . '/import');
    }

    public function importCsv(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();

        if (empty($_FILES['csv_file']['tmp_name']) || !is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
            Session::flash('error', 'Please upload a valid CSV file.');
            return $resp->redirect($adminPath . '/import');
        }

        $filePath = $_FILES['csv_file']['tmp_name'];
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            Session::flash('error', 'Could not open uploaded file.');
            return $resp->redirect($adminPath . '/import');
        }

        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            Session::flash('error', 'Uploaded CSV file is empty.');
            return $resp->redirect($adminPath . '/import');
        }

        $header = array_map(fn($col) => strtolower(trim((string)$col)), $header);
        $db = Database::getInstance();
        $imported = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (empty(array_filter($row))) continue;
            $data = array_combine($header, array_pad($row, count($header), ''));

            $title = trim($data['title'] ?? $data['name'] ?? '');
            $price = (float)($data['price'] ?? $data['sell_price'] ?? 0);
            $price = (float)\App\Services\PricingService::snapPrice($price);
            if ($title === '' || $price <= 0) {
                $skipped++;
                continue;
            }

            $sku = trim($data['sku'] ?? 'MTA-CSV-' . substr(bin2hex(random_bytes(3)), 0, 6));
            $cleanTitle = preg_replace('/[^a-z0-9]+/i', '-', strtolower($title));
            $slug = trim($cleanTitle, '-') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);

            $imgUrl = trim($data['image_url'] ?? $data['image'] ?? '/assets/images/placeholder.webp');
            $desc = Security::sanitizeHtml($data['description'] ?? '');

            try {
                $db->execute(
                    "INSERT INTO products (
                        supplier_id, sku, title, slug, supplier_price, sell_price, stock_status,
                        content_state, is_active, is_published, source, primary_image_url, description_html, created_at
                     ) VALUES (?, ?, ?, ?, ?, ?, 'in_stock', 'approved', 1, 1, 'manual', ?, ?, ?)",
                    [
                        'csv-' . bin2hex(random_bytes(4)),
                        $sku,
                        $title,
                        $slug,
                        $price * 0.9,
                        $price,
                        $imgUrl,
                        $desc,
                        date('Y-m-d H:i:s'),
                    ]
                );
                $imported++;
            } catch (\Throwable $e) {
                $skipped++;
            }
        }
        fclose($handle);

        Session::flash('success', "CSV Import Complete: {$imported} products added successfully, {$skipped} skipped.");
        return $resp->redirect($adminPath . '/products');
    }

    public function importUrl(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $targetUrl = trim((string)$request->post('target_url', ''));

        if (empty($targetUrl)) {
            Session::flash('error', 'Please enter a target product webpage URL.');
            return $resp->redirect($adminPath . '/import');
        }

        // SSRF Guard via Core\Security
        if (!Security::isSafeUrl($targetUrl)) {
            Session::flash('error', 'Access denied: Target URL failed SSRF security verification (private/internal networks and invalid schemes are blocked).');
            return $resp->redirect($adminPath . '/import');
        }

        // Fetch remote content with timeout
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $targetUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) MultanTechBot/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $html = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$html || $httpCode !== 200) {
            Session::flash('error', "Could not scrape page (HTTP Status: {$httpCode}). Verify URL and retry.");
            return $resp->redirect($adminPath . '/import');
        }

        // Basic DOM extraction
        $extractedTitle = '';
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches)) {
            $extractedTitle = trim(html_entity_decode(strip_tags($matches[1])));
            $extractedTitle = preg_replace('/(\s*[-|]\s*.*)$/', '', $extractedTitle); // Strip brand suffix
        }

        $price = (float)$request->post('fallback_price', 1500);
        $price = (float)\App\Services\PricingService::snapPrice($price);
        $categoryId = (int)$request->post('category_id', 1);

        if ($extractedTitle === '') {
            $extractedTitle = 'Imported Hardware Accessory ' . date('ymd-His');
        }

        $cleanTitle = preg_replace('/[^a-z0-9]+/i', '-', strtolower($extractedTitle));
        $slug = trim($cleanTitle, '-') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);

        $db = Database::getInstance();
        $db->execute(
            "INSERT INTO products (
                supplier_id, sku, title, slug, category_id, supplier_price, sell_price, stock_status,
                content_state, is_active, is_published, source, primary_image_url, description_html, created_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, 'in_stock', 'supplier_raw', 1, 1, 'scraped', '/assets/images/placeholder.webp', ?, ?)",
            [
                'url-' . bin2hex(random_bytes(4)),
                'MTA-SCR-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5)),
                $extractedTitle,
                $slug,
                $categoryId ?: null,
                $price * 0.9,
                $price,
                '<p>Imported from ' . htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8') . '</p>',
                date('Y-m-d H:i:s'),
            ]
        );

        $newId = (int)$db->lastInsertId();
        Session::flash('success', "Imported product draft '{$extractedTitle}' successfully.");
        return $resp->redirect($adminPath . '/products/' . $newId . '/edit');
    }
}
