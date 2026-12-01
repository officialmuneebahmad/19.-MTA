<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Versioned, allow-listed store backup format. Credentials and admin/auth tables are excluded. */
final class StoreBackupService
{
    public const VERSION = 1;
    public const MAX_UPLOAD_BYTES = 104857600;
    public const MAX_ARCHIVE_BYTES = 104857600;
    public const MAX_FILES = 2000;
    public const MAX_RATIO = 100;
    public const DATASETS = [
        'categories' => 'Catalog categories and public SEO fields',
        'brands' => 'Brands and public SEO fields',
        'products' => 'Products, pricing, publication and supplier identifiers',
        'product_images' => 'Product gallery metadata (product ID relationship)',
        'orders' => 'Customer and order history; included only in the full business backup',
        'order_items' => 'Order line snapshots and product references',
        'banners' => 'Promotions and display schedule',
        'posts' => 'Articles and public author references',
        'authors' => 'Article author profiles',
        'redirects' => 'SEO URL redirects',
        'supplier_category_map' => 'Supplier to store category mappings',
        'settings' => 'Allow-listed non-secret storefront settings',
    ];

    private const SAFE_SETTINGS = [
        'site_name','phone_display','phone_raw','whatsapp_number','store_address','announcement_strip',
        'delivery_free_threshold','delivery_multan_charge','delivery_standard_charge','markup_percent',
        'markup_fixed','markup_round_to','social_instagram','social_facebook','social_tiktok','adsense_enabled',
    ];

    public static function privateDirectory(string $kind): string
    {
        $base = rtrim(MTA_STORAGE, '/\\');
        $public = realpath(MTA_PUBLIC);
        $baseReal = realpath($base);
        $privateBase = $base;
        $usingTemp = false;
        $baseCandidate = $baseReal ?: ((realpath(dirname($base)) ?: dirname($base)) . DIRECTORY_SEPARATOR . basename($base));
        $compareBase = DIRECTORY_SEPARATOR === '\\' ? strtolower($baseCandidate) : $baseCandidate;
        $comparePublic = $public && DIRECTORY_SEPARATOR === '\\' ? strtolower($public) : $public;
        if ($public && ($compareBase === $comparePublic || str_starts_with($compareBase, rtrim((string)$comparePublic, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) {
            $privateBase = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'mta-private-' . substr(hash('sha256', MTA_ROOT), 0, 20);
            $usingTemp = true;
        }
        if ($usingTemp) {
            if (is_link($privateBase)) { throw new \RuntimeException('Private backup storage is not safe to use.'); }
            if (!is_dir($privateBase) && !@mkdir($privateBase, 0700, true) && !is_dir($privateBase)) { throw new \RuntimeException('Private backup storage is unavailable.'); }
            @chmod($privateBase, 0700);
        }
        $dir = $privateBase . DIRECTORY_SEPARATOR . 'private-backups' . DIRECTORY_SEPARATOR . $kind;
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Private backup storage is unavailable.');
        }
        @chmod(dirname($dir), 0700);
        @chmod($dir, 0700);
        return $dir;
    }

    public static function create(string $kind = 'exports'): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('ZIP support is not enabled on this server. Ask the hosting administrator to enable PHP ZipArchive.');
        }
        if (!in_array($kind, ['exports','pre-import'], true)) { throw new \InvalidArgumentException('Invalid backup type.'); }
        $dir = self::privateDirectory($kind);
        self::cleanup($dir, $kind === 'pre-import' ? 604800 : 3600);
        $path = $dir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(24)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) {
            throw new \RuntimeException('Could not create a private backup archive.');
        }
        $db = Database::getInstance();
        $counts = [];
        $hashes = [];
        $staged = [];
        try {
            foreach (self::DATASETS as $table => $description) {
                $dataPath = tempnam($dir, 'dataset-');
                if ($dataPath === false) { throw new \RuntimeException('Could not stage a backup dataset.'); }
                $staged[] = $dataPath;
                $handle = fopen($dataPath, 'wb');
                if (!$handle) { throw new \RuntimeException('Could not stage a backup dataset.'); }
                fwrite($handle, '['); $count = 0;
                $rows = $table === 'settings' ? self::safeSettings($db) : null;
                $query = $table === 'orders'
                    ? 'SELECT id, order_number, customer_name, customer_phone, customer_email, city, shipping_address, customer_notes, subtotal, delivery_charge, discount, total, advance_amount, advance_verified_at, advance_reference, cod_due, payment_method, status, courier_name, tracking_number, tracking_link, is_second_order, is_archived, created_at, updated_at FROM orders ORDER BY id'
                    : 'SELECT * FROM `' . $table . '` ORDER BY 1';
                $iterable = $rows ?? $db->query($query);
                foreach ($iterable as $row) {
                    if ($table === 'settings' && !in_array((string)($row['key'] ?? ''), self::SAFE_SETTINGS, true)) { continue; }
                    if ($table === 'product_images') { $row['local_path'] = null; }
                    $encoded = json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    if ($count > 0) { fwrite($handle, ','); }
                    fwrite($handle, $encoded); $count++;
                }
                fwrite($handle, ']'); fclose($handle);
                $name = 'data/' . $table . '.json';
                if (!$zip->addFile($dataPath, $name)) {
                    throw new \RuntimeException('Could not write backup dataset.');
                }
                $counts[$table] = $count;
                $hashes[$name] = hash_file('sha256', $dataPath);
            }
            $manifest = [
                'format' => 'multantech-store-backup', 'version' => self::VERSION,
                'created_at' => gmdate('c'), 'scope' => 'full_business_backup',
                'customer_and_order_data_included' => true,
                'excluded' => ['users','password hashes','sessions','API keys','supplier credentials','private secrets','audit logs','runtime telemetry'],
                'datasets' => array_map(static fn($description, $table) => ['file' => 'data/' . $table . '.json', 'description' => $description, 'records' => $counts[$table]], array_values(self::DATASETS), array_keys(self::DATASETS)),
                'sha256' => $hashes,
            ];
            if (!$zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))) {
                throw new \RuntimeException('Could not write backup manifest.');
            }
            if (!$zip->close()) { throw new \RuntimeException('Could not finish the backup archive.'); }
            if (!is_file($path) || filesize($path) < 100 || filesize($path) > self::MAX_UPLOAD_BYTES) { throw new \RuntimeException('Backup archive verification failed or exceeded the supported 100 MB limit.'); }
            $verify = new \ZipArchive();
            if ($verify->open($path) !== true || $verify->locateName('manifest.json') === false) {
                throw new \RuntimeException('Backup archive verification failed.');
            }
            foreach ($hashes as $name => $expectedHash) {
                $stream = $verify->getStream($name);
                if (!is_resource($stream)) { $verify->close(); throw new \RuntimeException('Backup dataset verification failed.'); }
                $context = hash_init('sha256');
                while (!feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false) { fclose($stream); $verify->close(); throw new \RuntimeException('Backup dataset verification failed.'); }
                    hash_update($context, $chunk);
                }
                fclose($stream);
                if (!hash_equals((string)$expectedHash, hash_final($context))) { $verify->close(); throw new \RuntimeException('Backup dataset verification failed.'); }
            }
            $manifestContents = $verify->getFromName('manifest.json');
            $manifestCheck = is_string($manifestContents) ? json_decode($manifestContents, true) : null;
            if (!is_array($manifestCheck) || ($manifestCheck['format'] ?? '') !== 'multantech-store-backup' || ($manifestCheck['version'] ?? null) !== self::VERSION) {
                $verify->close(); throw new \RuntimeException('Backup manifest verification failed.');
            }
            $verify->close();
            foreach ($staged as $file) { @unlink($file); }
            return ['path' => $path, 'counts' => $counts, 'bytes' => filesize($path)];
        } catch (\Throwable $e) {
            @$zip->close();
            @unlink($path);
            foreach ($staged as $file) { @unlink($file); }
            throw $e;
        }
    }

    private static function safeSettings(Database $db): array
    {
        $rows = $db->fetchAll('SELECT `key`, value, description, group_name, updated_at FROM settings');
        return array_values(array_filter($rows, static fn(array $r): bool => in_array((string)$r['key'], self::SAFE_SETTINGS, true)));
    }

    public static function isSafeSetting(string $key): bool
    {
        return in_array($key, self::SAFE_SETTINGS, true);
    }

    public static function validate(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) { throw new \RuntimeException('ZIP support is not enabled on this server.'); }
        if (!is_file($path) || filesize($path) > self::MAX_UPLOAD_BYTES) { throw new \RuntimeException('Backup file is missing or exceeds the 100 MB upload limit.'); }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) { throw new \RuntimeException('This is not a readable ZIP backup.'); }
        try {
            if ($zip->numFiles < 2 || $zip->numFiles > self::MAX_FILES) { throw new \RuntimeException('Archive file count is outside the supported limits.'); }
            $total = 0;
            $seenNames = [];
            $allowedNames = ['manifest.json'];
            foreach (array_keys(self::DATASETS) as $dataset) { $allowedNames[] = 'data/' . $dataset . '.json'; }
            for ($i=0; $i<$zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string)($stat['name'] ?? '');
                if ($name === '' || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('/(^|\/)\.\.?($|\/)/', $name) || preg_match('/^[A-Za-z]:/', $name)) {
                    throw new \RuntimeException('Archive contains an unsafe path.');
                }
                if (isset($seenNames[$name]) || !in_array($name, $allowedNames, true)) { throw new \RuntimeException('Archive contains an unexpected or duplicate entry.'); }
                $seenNames[$name] = true;
                if (($stat['size'] ?? 0) > self::MAX_ARCHIVE_BYTES || ($stat['comp_size'] ?? 0) > self::MAX_ARCHIVE_BYTES) { throw new \RuntimeException('Archive entry exceeds the supported size.'); }
                $total += (int)($stat['size'] ?? 0);
                $compressed = max(1, (int)($stat['comp_size'] ?? 0));
                if (($stat['size'] ?? 0) / $compressed > self::MAX_RATIO) { throw new \RuntimeException('Archive compression ratio exceeds the supported limit.'); }
                if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'php' || str_starts_with($name, 'data/') && !preg_match('/^data\/[a-z_]+\.json$/', $name)) {
                    throw new \RuntimeException('Archive contains an unsupported file.');
                }
            }
            if ($total > self::MAX_ARCHIVE_BYTES) { throw new \RuntimeException('Uncompressed archive exceeds the 100 MB limit.'); }
            $raw = $zip->getFromName('manifest.json');
            $manifest = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($manifest) || ($manifest['format'] ?? '') !== 'multantech-store-backup') { throw new \RuntimeException('Backup manifest is missing or invalid.'); }
            if (($manifest['version'] ?? null) !== self::VERSION) { throw new \RuntimeException('This backup version is not supported.'); }
            $datasetRows = [];
            $checksums = $manifest['sha256'] ?? [];
            $manifestDatasets = [];
            foreach (($manifest['datasets'] ?? []) as $entry) {
                if (is_array($entry) && isset($entry['file'])) { $manifestDatasets[(string)$entry['file']] = $entry; }
            }
            foreach (self::DATASETS as $table => $_) {
                $name = 'data/' . $table . '.json';
                if ($zip->locateName($name) === false || !isset($manifestDatasets[$name])) { throw new \RuntimeException('Backup is missing a required dataset.'); }
                $json = $zip->getFromName($name);
                if (!is_string($json) || !isset($checksums[$name]) || !hash_equals((string)$checksums[$name], hash('sha256', $json))) { throw new \RuntimeException('A dataset failed its integrity check.'); }
                $rows = json_decode($json, true);
                if (!is_array($rows) || (array_is_list($rows) && $rows !== [] && !is_array($rows[0]))) { throw new \RuntimeException('A dataset has invalid JSON structure.'); }
                if ((int)($manifestDatasets[$name]['records'] ?? -1) !== count($rows)) { throw new \RuntimeException('A dataset record count does not match its manifest.'); }
                $datasetRows[$table] = $rows;
            }
            if (!$datasetRows) { throw new \RuntimeException('Backup contains no supported datasets.'); }
            return ['manifest' => $manifest, 'datasets' => $datasetRows];
        } finally { $zip->close(); }
    }

    public static function cleanup(string $dir, int $maxAge): void
    {
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.zip') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - $maxAge) { @unlink($file); }
        }
    }
}
