<?php
/**
 * Multan Tech Accessories — Admin SyncController
 * Live Supplier API Synchronization & Audit Diagnostics
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\SupplierSyncService;

class SyncController
{
    public function index(): Response
    {
        $db = Database::getInstance();

        // 1. Last Sync
        $lastSync = $db->fetch("SELECT * FROM sync_runs ORDER BY id DESC LIMIT 1");
        $lastSuccessful = $db->fetch("SELECT * FROM sync_runs WHERE status = 'success' ORDER BY id DESC LIMIT 1");

        // 2. Recent 15 Runs
        $runs = $db->fetchAll("SELECT * FROM sync_runs ORDER BY id DESC LIMIT 15");

        // 3. Current Catalog count
        $catalogCount = (int)$db->fetchColumn("SELECT COUNT(*) FROM products");
        $credentialsConfigured = trim((string)(function_exists('mta_config') ? mta_config('supplier.token', '') : '')) !== '';

        $content = View::render('admin/sync/index', [
            'lastSync' => $lastSync,
            'lastSuccessful' => $lastSuccessful,
            'runs' => $runs,
            'catalogCount' => $catalogCount,
            'credentialsConfigured' => $credentialsConfigured,
            'connectionTest' => (string)($_GET['connection_test'] ?? ''),
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Supplier API Synchronization',
            'meta_title' => 'Supplier Sync — Multan Tech Accessories',
        ]));
    }

    public function test(?SupplierSyncService $syncService = null): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();

        try {
            $syncService ??= new SupplierSyncService();
            $safeFailure = null;
            $diag = $syncService->testConnection(null, $safeFailure);

            if ($diag['success']) {
                Session::flash(
                    'success',
                    "Supplier API connection succeeded. Feed contains {$diag['products_count']} products."
                );
                return $resp->redirect($adminPath . '/sync');
            }
            $reason = (string)($safeFailure['reason'] ?? 'request_failed');
            $knownReasons = ['missing_credentials','invalid_endpoint','curl_unavailable','tls_certificate','network_unavailable','authentication_rejected','redirect_rejected','supplier_http_error','invalid_response','request_failed'];
            if (!in_array($reason, $knownReasons, true)) { $reason = 'request_failed'; }
            Session::flash('error', $safeFailure['message'] ?? 'Supplier API connection failed. Check the server error log for a redacted diagnostic.');
            return $resp->redirect($adminPath . '/sync?connection_test=' . rawurlencode($reason));
        } catch (\Throwable) {
            error_log('Supplier connection test controller failed; details suppressed.');
            Session::flash('error', 'Supplier API connection failed. Check the server error log for a redacted diagnostic.');
            return $resp->redirect($adminPath . '/sync?connection_test=request_failed');
        }
    }

    public function purgeAndSync(): Response
    {
        Session::flash('error', 'Catalog purge is disabled. Supplier sync updates matched records and preserves your catalog history.');
        return (new Response())->redirect(mta_admin_path('sync'));
    }

    public function seedFallback(): Response
    {
        return $this->purgeAndSync();
    }

    public function trigger(): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();

        // Extend execution time for synchronous import pass
        @set_time_limit(180);

        $lockPath = MTA_STORAGE . '/sync.lock';
        $lock = @fopen($lockPath, 'c+');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) { fclose($lock); }
            Session::flash('error', 'A scheduled or manual supplier sync is already running.');
            return $resp->redirect($adminPath . '/sync');
        }
        try {
            $syncService = new SupplierSyncService();
            $result = $syncService->run();

            if ($result['status'] === 'success') {
                $feedCount = $result['feed_count'] ?? $result['products_received'] ?? 0;
                $imported = $result['imported_count'] ?? $result['products_inserted'] ?? 0;
                $updated = $result['updated_count'] ?? $result['products_updated'] ?? 0;
                $unchanged = $result['unchanged_count'] ?? $result['products_unchanged'] ?? 0;
                Session::flash(
                    'success',
                    "Supplier Sync Completed: {$feedCount} products processed ({$imported} imported, {$updated} updated, {$unchanged} unchanged)."
                );
            } else {
                $err = $result['error_message'] ?? $result['error'] ?? 'Unknown error';
                Session::flash('error', "Sync aborted or encountered an error: " . $err);
            }
        } catch (\Throwable $e) {
            error_log('Admin supplier sync failed; details suppressed.');
            Session::flash('error', 'Supplier sync failed. Check the redacted server log.');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $resp->redirect($adminPath . '/sync');
    }
}
