<?php
/**
 * Multan Tech Accessories — Full-Page & Data Cache Engine
 */

declare(strict_types=1);

namespace App\Core;

class Cache
{
    private static string $cacheDir = MTA_STORAGE . '/cache';

    public static function init(): void
    {
        if (!is_dir(self::$cacheDir)) {
            mkdir(self::$cacheDir, 0755, true);
        }
    }

    public static function key(string $url): string
    {
        return md5(strtolower(trim($url, '/')));
    }

    public static function getPage(string $url): ?string
    {
        self::init();
        $file = self::$cacheDir . '/' . self::key($url) . '.html';
        if (file_exists($file)) {
            $mtime = filemtime($file);
            // Default 1 hour cache lifetime
            if (time() - $mtime < 3600) {
                return file_get_contents($file);
            }
            unlink($file);
            @unlink(substr($file, 0, -5) . '.path');
        }
        return null;
    }

    public static function setPage(string $url, string $html): void
    {
        self::init();
        $file = self::$cacheDir . '/' . self::key($url) . '.html';
        file_put_contents($file, $html, LOCK_EX);
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        file_put_contents(substr($file, 0, -5) . '.path', $path, LOCK_EX);
    }

    public static function forget(string $url): void
    {
        self::init();
        $file = self::$cacheDir . '/' . self::key($url) . '.html';
        if (file_exists($file)) {
            unlink($file);
        }
        $pathFile = substr($file, 0, -5) . '.path';
        if (file_exists($pathFile)) {
            unlink($pathFile);
        }
    }

    /** Forget all query-string variants of a route or route subtree. */
    public static function forgetPrefix(string $prefix): void
    {
        self::init();
        $prefix = '/' . trim($prefix, '/');
        if ($prefix === '//') {
            $prefix = '/';
        }
        foreach (glob(self::$cacheDir . '/*.path') ?: [] as $pathFile) {
            $path = trim((string)@file_get_contents($pathFile));
            if ($prefix === '/') {
                $matches = $path === '/';
            } else {
                $matches = $path === $prefix || str_starts_with($path, $prefix . '/');
            }
            if ($matches) {
                $htmlFile = substr($pathFile, 0, -5) . '.html';
                if (is_file($htmlFile)) {
                    @unlink($htmlFile);
                }
                @unlink($pathFile);
            }
        }

        // Legacy cache files lack path metadata, so targeted invalidation cannot
        // identify them. Cache entries naturally expire after one hour.
    }

    public static function forgetPath(string $path): void
    {
        $path = '/' . trim(parse_url($path, PHP_URL_PATH) ?: '/', '/');
        if ($path === '//') {
            $path = '/';
        }
        self::forgetPrefix($path);
    }

    public static function flush(): void
    {
        self::init();
        foreach (glob(self::$cacheDir . '/*') ?: [] as $file) {
            if (is_file($file) && (str_ends_with($file, '.html') || str_ends_with($file, '.path'))) {
                @unlink($file);
            }
        }
    }

    /** Flush page entries and report incomplete invalidation to the caller. */
    public static function flushStrict(?callable $unlinker = null): bool
    {
        if (!is_dir(self::$cacheDir) && !@mkdir(self::$cacheDir, 0755, true) && !is_dir(self::$cacheDir)) {
            return false;
        }
        $ok = true;
        $files = glob(self::$cacheDir . '/*');
        if ($files === false) { return false; }
        foreach ($files as $file) {
            if (!is_file($file) || (!str_ends_with($file, '.html') && !str_ends_with($file, '.path'))) { continue; }
            $removed = $unlinker ? (bool)$unlinker($file) : @unlink($file);
            if (!$removed && is_file($file)) { $ok = false; }
        }
        return $ok;
    }
}
