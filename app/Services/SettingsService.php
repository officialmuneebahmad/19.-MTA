<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Single request-scoped reader and writer for the settings key/value store. */
final class SettingsService
{
    private static ?array $settings = null;

    public static function all(bool $refresh = false): array
    {
        if (self::$settings === null || $refresh) {
            $rows = Database::getInstance()->fetchAll('SELECT `key`, `value` FROM settings');
            $values = [];
            foreach ($rows as $row) { $values[(string)$row['key']] = $row['value']; }
            self::$settings = $values;
        }
        return self::$settings;
    }

    public static function get(string $key, mixed $default = null, bool $refresh = false): mixed
    {
        $values = self::all($refresh);
        return array_key_exists($key, $values) && $values[$key] !== null ? $values[$key] : $default;
    }

    public static function forgetCache(): void
    {
        self::$settings = null;
    }

    /** Persist a validated subset in the caller's active transaction. */
    public static function saveInTransaction(array $values): void
    {
        $db = Database::getInstance();
        if (!$db->inTransaction()) { throw new \LogicException('Settings writes require an active database transaction.'); }
        foreach ($values as $key => $value) {
            $existing = $db->fetch('SELECT `key` FROM settings WHERE `key` = ? LIMIT 1', [$key]);
            if ($existing) {
                $db->execute('UPDATE settings SET value = ?, updated_at = CURRENT_TIMESTAMP WHERE `key` = ?', [(string)$value, $key]);
            } else {
                $db->execute('INSERT INTO settings (`key`, value, description, group_name, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)', [(string)$key, (string)$value, '', self::groupFor((string)$key)]);
            }
        }
    }

    private static function groupFor(string $key): string
    {
        if (str_starts_with($key, 'pricing_')) { return 'pricing'; }
        if (str_starts_with($key, 'delivery_')) { return 'delivery'; }
        if (str_starts_with($key, 'advance_')) { return 'orders'; }
        if (str_starts_with($key, 'social_')) { return 'social'; }
        if (str_starts_with($key, 'smtp_') || in_array($key, ['adsense_client_id', 'adsense_enabled', 'google_analytics_id'], true)) { return 'integrations'; }
        return 'storefront';
    }
}
