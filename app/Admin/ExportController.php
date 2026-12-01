<?php
declare(strict_types=1);

namespace App\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuditLogger;
use App\Services\StoreBackupService;

final class ExportController
{
    public function index(): Response
    {
        try { StoreBackupService::cleanup(StoreBackupService::privateDirectory('exports'), 3600); } catch (\Throwable) {}
        $db = Database::getInstance();
        $counts = [];
        foreach (['products','categories','brands','orders','banners','posts'] as $table) {
            $counts[$table] = (int)$db->fetchColumn('SELECT COUNT(*) FROM `' . $table . '`');
        }
        $logs = $db->fetchAll("SELECT * FROM audit_log WHERE action = 'export_data' ORDER BY id DESC LIMIT 10");
        $content = View::render('admin/export/index', ['counts'=>$counts,'recentLogs'=>$logs,'zipAvailable'=>class_exists(\ZipArchive::class)]);
        return (new Response())->html(View::render('layouts/admin', ['content'=>$content,'page_title'=>'Data Export & Backup Center','meta_title'=>'Export Data — Multan Tech Accessories']));
    }

    public function download(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $response = new Response();
        if (!Session::isReauthenticated()) {
            Session::flash('warning', 'Verify your password again before creating a backup.');
            return $response->redirect($adminPath . '/reauth?return_to=' . urlencode($adminPath . '/export'));
        }
        if (!class_exists(\ZipArchive::class)) {
            Session::flash('error', 'ZIP support is not enabled on this server. Ask the hosting administrator to enable PHP ZipArchive.');
            return $response->redirect($adminPath . '/export');
        }
        $path = null;
        try {
            $backup = StoreBackupService::create();
            $path = $backup['path'];
            AuditLogger::log('export_data', 'full_business_backup', null, ['format'=>'zip-v1','counts'=>$backup['counts'],'bytes'=>$backup['bytes']]);
            return $response->fileDownload($path, 'multantech-full-backup-' . date('Y-m-d-His') . '.zip', true);
        } catch (\Throwable $e) {
            if ($path && is_file($path)) { @unlink($path); }
            error_log('Store backup generation failed: ' . $e->getMessage());
            Session::flash('error', 'The backup could not be created. Check private storage and server logs, then try again.');
            return $response->redirect($adminPath . '/export');
        }
    }
}
