<?php
/**
 * Multan Tech Accessories — Admin SettingsController (Part B)
 * Store Configuration, Pricing Engine, Delivery Rules & Integrations
 */

declare(strict_types=1);

namespace App\Admin;

use App\Core\Cache;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuditLogger;
use App\Services\PricingService;
use App\Services\SettingsService;

class SettingsController
{
    public function index(): Response
    {
        $settings = SettingsService::all(true);
        foreach ([
            'store_phone' => ['phone_display'],
            'store_whatsapp' => ['whatsapp_number'],
            'announcement_marquee' => ['announcement_text','announcement_strip'],
            'adsense_client_id' => ['adsense_publisher_id'],
            'google_analytics_id' => ['ga4_measurement_id'],
        ] as $field => $legacyKeys) {
            if (!array_key_exists($field, $settings)) {
                foreach ($legacyKeys as $legacyKey) {
                    if (array_key_exists($legacyKey, $settings)) { $settings[$field] = $settings[$legacyKey]; break; }
                }
            }
        }

        $content = View::render('admin/settings/index', [
            'settings' => $settings,
        ]);

        $resp = new Response();
        return $resp->html(View::render('layouts/admin', [
            'content' => $content,
            'page_title' => 'Store & Business Settings',
            'meta_title' => 'Settings — Multan Tech Accessories',
        ]));
    }

    public function update(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();
        $db = Database::getInstance();
        $allowedKeys = [
                'site_name', 'store_address', 'store_phone', 'store_whatsapp',
                'social_facebook', 'social_instagram', 'announcement_marquee',
                'show_wa_on_product_cards',
                'delivery_free_threshold', 'delivery_multan_charge', 'delivery_standard_charge',
                'pricing_threshold', 'pricing_tier1_add', 'pricing_tier1_mode', 'pricing_tier1_ending',
                'pricing_tier2_add', 'pricing_tier2_mode', 'pricing_tier2_ending',
                'advance_payment_required', 'advance_minimum_amount',
                'adsense_client_id', 'adsense_enabled', 'google_analytics_id',
                'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_secure',
            ];
        $values = [];
        try {
            foreach ($allowedKeys as $key) {
                if (!$request->hasPost($key)) { continue; }
                $raw = $request->post($key);
                if (!is_scalar($raw)) { throw new \InvalidArgumentException("Invalid value for {$key}."); }
                $values[$key] = $this->validateValue($key, trim((string)$raw));
            }
            if (!$values) { throw new \InvalidArgumentException('No supported settings were submitted.'); }
            if (array_key_exists('adsense_client_id', $values)) { $values['adsense_publisher_id'] = $values['adsense_client_id']; }
            if (array_key_exists('store_phone', $values)) { $values['phone_display'] = $values['store_phone']; }
            if (array_key_exists('store_whatsapp', $values)) { $values['whatsapp_number'] = $values['store_whatsapp']; }
            if (array_key_exists('announcement_marquee', $values)) {
                $values['announcement_text'] = $values['announcement_marquee'];
                $values['announcement_strip'] = $values['announcement_marquee'];
            }
            if (array_key_exists('google_analytics_id', $values)) { $values['ga4_measurement_id'] = $values['google_analytics_id']; }

            $oldValues = SettingsService::all(true);
            $pricingKeys = ['pricing_threshold','pricing_tier1_add','pricing_tier1_mode','pricing_tier1_ending','pricing_tier2_add','pricing_tier2_mode','pricing_tier2_ending'];
            $pricingChanged = false;
            foreach ($pricingKeys as $key) {
                if (array_key_exists($key, $values) && (string)($oldValues[$key] ?? '') !== (string)$values[$key]) { $pricingChanged = true; }
            }

            $db->beginTransaction();
            try {
                SettingsService::saveInTransaction($values);
                if (isset($values['pricing_threshold'])) {
                    SettingsService::saveInTransaction(['pricing_tier_threshold' => $values['pricing_threshold']]);
                }
                SettingsService::forgetCache();
                if ($pricingChanged) {
                    PricingService::resetConfigCache();
                    PricingService::repriceAllProducts(false);
                }
                $db->commit();
            } catch (\Throwable $e) {
                if ($db->inTransaction()) { $db->rollBack(); }
                SettingsService::forgetCache();
                PricingService::resetConfigCache();
                throw $e;
            }

            try { AuditLogger::log('update_settings', 'settings', null, ['keys_updated' => count($values), 'pricing_changed' => $pricingChanged]); }
            catch (\Throwable) { error_log('[Settings] Audit write failed after settings commit.'); }
            try { $cacheCleared = Cache::flushStrict(); } catch (\Throwable) { $cacheCleared = false; }
            if (!$cacheCleared) {
                error_log('[Settings] Page cache invalidation failed after committed settings update.');
                Session::flash('error', 'Settings were saved, but cached pages could not be cleared. Runtime checkout uses the new database values; retry Clear Page Cache before relying on cached storefront copy.');
                return $resp->redirect($adminPath . '/settings');
            }
            $repriceNotice = $pricingChanged ? ' Catalog product prices were recalculated.' : '';
            Session::flash('success', "Store settings saved successfully.{$repriceNotice} Storefront cache cleared.");
        } catch (\InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[Settings] Settings transaction failed (' . get_class($e) . ').');
            Session::flash('error', 'Settings could not be saved. No submitted settings or catalog repricing changes were committed.');
        }

        return $resp->redirect($adminPath . '/settings');
    }

    private function validateValue(string $key, string $value): string
    {
        $integerRanges = [
            'pricing_threshold' => [1, 100000000], 'pricing_tier1_add' => [0, 100000000],
            'pricing_tier1_ending' => [0, 99], 'pricing_tier2_add' => [0, 100000000],
            'pricing_tier2_ending' => [0, 99], 'smtp_port' => [1, 65535],
        ];
        $decimalRanges = [
            'delivery_free_threshold' => [0, 1000000000], 'delivery_multan_charge' => [0, 1000000000],
            'delivery_standard_charge' => [0, 1000000000], 'advance_minimum_amount' => [0, 1000000000],
        ];
        if (isset($integerRanges[$key])) {
            if (!preg_match('/^\d+$/', $value)) { throw new \InvalidArgumentException("{$key} must be a whole number in its allowed range."); }
            $number = (int)$value; [$min, $max] = $integerRanges[$key];
            if ($number < $min || $number > $max) { throw new \InvalidArgumentException("{$key} is outside its allowed range."); }
            return (string)$number;
        }
        if (isset($decimalRanges[$key])) {
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) { throw new \InvalidArgumentException("{$key} must be a non-negative amount with up to two decimal places."); }
            $number = (float)$value; [$min, $max] = $decimalRanges[$key];
            if ($number < $min || $number > $max) { throw new \InvalidArgumentException("{$key} is outside its allowed range."); }
            return number_format($number, 2, '.', '');
        }
        if (in_array($key, ['show_wa_on_product_cards','advance_payment_required','adsense_enabled'], true)) {
            if (!in_array($value, ['0','1'], true)) { throw new \InvalidArgumentException("{$key} must be enabled (1) or disabled (0)."); }
            return $value;
        }
        if (in_array($key, ['pricing_tier1_mode','pricing_tier2_mode'], true)) {
            if (!in_array($value, ['nearest','up','down'], true)) { throw new \InvalidArgumentException("{$key} has an unsupported rounding mode."); }
            return $value;
        }
        if ($key === 'smtp_secure') {
            if (!in_array($value, ['ssl','tls'], true)) { throw new \InvalidArgumentException('SMTP encryption must be SSL or TLS.'); }
            return $value;
        }
        if ($key === 'adsense_client_id' && $value !== '' && !preg_match('/^ca-pub-[0-9]{8,32}$/', $value)) {
            throw new \InvalidArgumentException('AdSense publisher ID must use the ca-pub- numeric format or be empty.');
        }
        if ($key === 'google_analytics_id' && $value !== '' && !preg_match('/^(?:G-[A-Z0-9]{4,20}|GTM-[A-Z0-9]{4,20})$/i', $value)) {
            throw new \InvalidArgumentException('Analytics ID must be a valid G- measurement ID, GTM- container ID, or empty.');
        }
        if (in_array($key, ['store_phone','store_whatsapp'], true) && $value !== '') {
            $digits = preg_replace('/\D/', '', $value);
            if (strlen((string)$digits) < 7 || strlen((string)$digits) > 15) { throw new \InvalidArgumentException("{$key} must contain between 7 and 15 digits."); }
        }
        if (in_array($key, ['social_facebook','social_instagram'], true) && $value !== '') {
            if (filter_var($value, FILTER_VALIDATE_URL) === false || strtolower((string)parse_url($value, PHP_URL_SCHEME)) !== 'https') {
                throw new \InvalidArgumentException("{$key} must be an HTTPS URL or empty.");
            }
        }
        if (strlen($value) > 2000) { throw new \InvalidArgumentException("{$key} is too long."); }
        return $value;
    }

    public function cacheClear(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();

        try { $cacheCleared = Cache::flushStrict(); } catch (\Throwable) { $cacheCleared = false; }
        AuditLogger::log('cache_cleared', 'system');
        if ($cacheCleared) {
            Session::flash('success', 'Full-page cache flushed successfully! Storefront pages will recompile dynamically on the next request.');
        } else {
            error_log('[Settings] Manual page cache invalidation failed.');
            Session::flash('error', 'Some cached pages could not be removed. Check cache directory permissions and retry.');
        }
        return $resp->redirect($adminPath . '/settings');
    }

    public function reprice(Request $request): Response
    {
        $adminPath = mta_admin_path();
        $resp = new Response();

        $count = PricingService::repriceAllProducts();
        AuditLogger::log('reprice_all_products', 'catalog', null, ['count' => $count]);

        Session::flash('success', "Pricing engine executed! {$count} products re-calculated and verified strictly ending in 99.");
        return $resp->redirect($adminPath . '/settings');
    }
}
