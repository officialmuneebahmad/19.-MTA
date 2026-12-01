<?php
/**
 * Multan Tech Accessories — Master Bootstrap & Helpers
 * MultanTech.store
 */

declare(strict_types=1);

// Set default timezone for entire application to Pakistan Standard Time (PKT, UTC+5)
date_default_timezone_set('Asia/Karachi');

if (!defined('MTA_START')) {
    define('MTA_START', microtime(true));
}
if (!defined('MTA_APP')) {
    define('MTA_APP', __DIR__);
}
if (!defined('MTA_ROOT')) {
    define('MTA_ROOT', dirname(MTA_APP));
}
if (!defined('MTA_PUBLIC')) {
    define('MTA_PUBLIC', is_dir(MTA_ROOT . '/public_html') ? (MTA_ROOT . '/public_html') : MTA_ROOT);
}
if (!defined('MTA_STORAGE')) {
    define('MTA_STORAGE', MTA_APP . '/storage');
}
if (!defined('MTA_BUILD_VERSION')) {
    define('MTA_BUILD_VERSION', '2026.11.09-v5.0.0-adsense-consent-compliance');
}

// ----------------------------------------------------------------------
// PSR-4 Autoloader
// ----------------------------------------------------------------------
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    $baseDir = MTA_APP . '/';
    $len = strlen($prefix);

    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

// ----------------------------------------------------------------------
// Global Configuration Loader
// ----------------------------------------------------------------------
function mta_config(?string $key = null, mixed $default = null): mixed {
    static $config = null;
    if ($config === null) {
        $configFile = MTA_APP . '/config.php';
        if (file_exists($configFile)) {
            $config = require $configFile;
        } else {
            throw new \RuntimeException('Application configuration is missing. Configure the application using the hosting environment or protected configuration file.');
        }
        if (!is_array($config)) {
            throw new \RuntimeException('Application configuration is invalid.');
        }
    }

    if ($key === null) {
        return $config;
    }

    $parts = explode('.', $key);
    $current = $config;
    foreach ($parts as $part) {
        if (!is_array($current) || !array_key_exists($part, $current)) {
            return $default;
        }
        $current = $current[$part];
    }
    return $current;
}

// ----------------------------------------------------------------------
// Output Escaping Helper
// ----------------------------------------------------------------------
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ----------------------------------------------------------------------
// Currency Formatter: Rs. 1,400
// ----------------------------------------------------------------------
function mta_money(float|int|string|null $amount): string {
    $val = (float)($amount ?? 0);
    if ($val <= 0) {
        return 'Rs.&nbsp;0';
    }
    return 'Rs.&nbsp;' . number_format($val, 0);
}

function mta_money_precise(float|int|string|null $amount): string {
    $value = (float)($amount ?? 0);
    $digits = abs($value - round($value)) < 0.00001 ? 0 : 2;
    return 'Rs. ' . number_format($value, $digits);
}

// ----------------------------------------------------------------------
// Canonical Domain & URL Helpers
// ----------------------------------------------------------------------
function mta_canonical_base_url(): string {
    // 1. Explicit production/staging URL override from config if not localhost
    $configured = mta_config('app.url');
    if (!empty($configured) && !str_contains($configured, '127.0.0.1') && !str_contains($configured, 'localhost') && !str_contains($configured, 'multantech.store')) {
        return rtrim((string)$configured, '/');
    }
    // 2. Database setting if updated to .pk
    $dbUrl = mta_setting('site_url');
    if (!empty($dbUrl) && !str_contains($dbUrl, 'multantech.store')) {
        return rtrim((string)$dbUrl, '/');
    }
    // 3. Primary Canonical Website Domain
    return 'https://multantech.pk';
}

function mta_url(string $path = ''): string {
    $base = mta_canonical_base_url();
    if ($path === '' || $path === '/') {
        return $base;
    }
    return $base . '/' . ltrim($path, '/');
}

/**
 * Robust Product Image Resolver with Guaranteed Fallback (Zero Broken Images)
 */
function mta_product_image(?array $product, int $size = 400): string {
    if (!$product) {
        return '/assets/images/placeholder.svg';
    }
    // 1. Derivative WebP if generated locally
    $key = 'image_' . $size;
    if (!empty($product[$key])) {
        return (string)$product[$key];
    }
    if (!empty($product['image_400'])) {
        return (string)$product['image_400'];
    }
    // 2. Cloudinary or live supplier image (intercept dead mock cdn subdomain)
    if (!empty($product['primary_image_url'])) {
        $url = trim((string)$product['primary_image_url']);
        if (!str_contains($url, 'cdn.computerzone.pk')) {
            return $url;
        }
    }
    // 3. Category-specific vector illustration
    $catSlug = $product['category_slug'] ?? '';
    if (!empty($catSlug) && file_exists(MTA_ROOT . '/assets/images/products/' . $catSlug . '.svg')) {
        return '/assets/images/products/' . $catSlug . '.svg';
    }
    // 4. Guaranteed crisp vector placeholder
    return '/assets/images/placeholder.svg';
}

function mta_admin_path(string $path = ''): string {
    $adminBase = (string)mta_config('app.admin_path', mta_setting('admin_path', 'mta-control-9872'));
    if ($path === '' || $path === '/') {
        return '/' . $adminBase;
    }
    return '/' . $adminBase . '/' . ltrim($path, '/');
}

// ----------------------------------------------------------------------
// Settings Helper (Database Key-Value Store)
// ----------------------------------------------------------------------
function mta_setting(string $key, mixed $default = null, bool $refresh = false): mixed {
    return \App\Services\SettingsService::get($key, $default, $refresh);
}

// ----------------------------------------------------------------------
// CSRF Helpers
// ----------------------------------------------------------------------
function mta_csrf_token(): string {
    return \App\Core\Session::csrfToken();
}

function mta_csrf_field(): string {
    $token = mta_csrf_token();
    return '<input type="hidden" name="_csrf_token" value="' . e($token) . '">';
}

// ----------------------------------------------------------------------
// WhatsApp Order / Chat Link Builder
// ----------------------------------------------------------------------
function mta_whatsapp_url(string $phone = '923070655275', string $message = ''): string {
    $configuredPhone = trim((string)mta_setting('store_whatsapp', mta_setting('whatsapp_number', '')));
    if ($configuredPhone !== '') { $phone = $configuredPhone; }
    $cleanPhone = preg_replace('/\D/', '', $phone);
    if (empty($cleanPhone)) {
        $cleanPhone = '923070655275';
    }
    $url = 'https://wa.me/' . $cleanPhone;
    if ($message !== '') {
        $url .= '?text=' . rawurlencode($message);
    }
    return $url;
}

function mta_store_phone_digits(): string {
    $display = trim((string)mta_setting('store_phone', ''));
    if ($display === '') { $display = (string)mta_setting('phone_display', '0307-0655275'); }
    $phone = preg_replace('/\D/', '', $display);
    if (strlen((string)$phone) < 7) { $phone = '03070655275'; }
    if (str_starts_with((string)$phone, '0')) { $phone = '92' . substr((string)$phone, 1); }
    return '+' . (string)$phone;
}

// ----------------------------------------------------------------------
// WhatsApp Share Link Builder (Server-Side URL-Encoded Message)
// ----------------------------------------------------------------------
function mta_share_whatsapp_url(string $title, int|float $price, string $cleanUrl): string {
    $priceText = ($price > 0) ? ('Rs. ' . number_format((float)$price, 0)) : 'Price on WhatsApp';
    $shareUrl = $cleanUrl;
    $sep = str_contains($shareUrl, '?') ? '&' : '?';
    $shareUrl .= $sep . 'utm_source=whatsapp&utm_medium=share';

    $text = $title . "\n" . $priceText . "\n" . $shareUrl;
    return 'https://wa.me/?text=' . rawurlencode($text);
}

// ----------------------------------------------------------------------
// Description HTML Cleaner (Removes stray &nbsp;, empty tags, duplicate titles, supplier wholesale artifacts)
// ----------------------------------------------------------------------
function mta_clean_description_html(?string $html, string $productTitle = ''): string {
    if (empty($html)) {
        return '';
    }

    // 1. Remove duplicate headings matching product title
    if ($productTitle !== '') {
        $escapedTitle = preg_quote($productTitle, '/');
        $html = preg_replace('/<h[1-6][^>]*>\s*' . $escapedTitle . '\s*<\/h[1-6]>/i', '', $html);
    }

    // 2. Replace excessive &nbsp; runs with standard space
    $html = preg_replace('/(&nbsp;|\x{00A0})+/u', ' ', $html);

    // 3. Strip supplier wholesale metadata blocks (e.g. "Price 300 Wt=0.5Description:", "Wt=0.5", "Description:")
    $html = preg_replace('/(?<=^|>|\A)\s*Price\s*[:\s]*[\d,]+(?:\.\d+)?[\s,;.-]*(?:(?:Wt|Weight)\s*=\s*[\d\.]+(?:\s*kg)?[\s,;.-]*)?(?:Description\s*:\s*)?/i', '', $html);
    $html = preg_replace('/(?<=^|>|\A|\s)(?:Wt|Weight)\s*=\s*[\d\.]+(?:\s*kg)?[\s,;.-]*(?:Description\s*:\s*)?/i', '', $html);
    $html = preg_replace('/(?<=^|>|\A)\s*Description\s*:\s*/i', '', $html);
    $html = preg_replace('/(?<=^|>|\A)\s*Price\s*[:\s]*[\d,]+(?:\.\d+)?[\s,;.-]*/i', '', $html);

    // 4. Remove empty paragraphs or spans
    $html = preg_replace('/<p[^>]*>(\s|&nbsp;|<br\s*\/?>)*<\/p>/i', '', $html);
    $html = preg_replace('/<span[^>]*>(\s|&nbsp;)*<\/span>/i', '', $html);

    // 5. Ensure tables have specs-table class
    $html = str_replace('<table', '<table class="specs-table"', $html);

    // 6. Clean up excessive line breaks
    $html = preg_replace('/(<br\s*\/?>\s*){3,}/i', '<br><br>', $html);

    return trim($html);
}

// ----------------------------------------------------------------------
// Category-Specific SVG Icons Helper
// ----------------------------------------------------------------------
function mta_category_icon(string $slug): string {
    $slug = strtolower(trim($slug));
    return match ($slug) {
        'mobile-accessories' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>',
        'computer-accessories' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>',
        'audio-and-speakers' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path></svg>',
        'gaming' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="6" y1="12" x2="10" y2="12"></line><line x1="8" y1="10" x2="8" y2="14"></line><line x1="15" y1="13" x2="15.01" y2="13"></line><line x1="18" y1="11" x2="18.01" y2="11"></line><rect x="2" y="6" width="20" height="12" rx="6"></rect></svg>',
        'power-and-charging' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>',
        'storage-and-memory' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12v6H6z"></path><path d="M4 8h16v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8z"></path><line x1="10" y1="12" x2="14" y2="12"></line><line x1="9" y1="5" x2="9" y2="6"></line><line x1="15" y1="5" x2="15" y2="6"></line></svg>',
        'networking' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0"></path><path d="M1.42 9a16 16 0 0 1 21.16 0"></path><path d="M8.53 16.11a6 6 0 0 1 6.95 0"></path><line x1="12" y1="20" x2="12.01" y2="20"></line></svg>',
        'cables-and-adapters' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2" width="10" height="7" rx="1"></rect><rect x="9" y="9" width="6" height="7" rx="1"></rect><line x1="12" y1="16" x2="12" y2="22"></line><line x1="10" y1="4" x2="10" y2="6"></line><line x1="14" y1="4" x2="14" y2="6"></line></svg>',
        'smart-and-cctv' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>',
        default => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>',
    };
}

// ----------------------------------------------------------------------
// Verified Brand Logo Validator Helper
// ----------------------------------------------------------------------
function mta_verify_brand_logo(?string $relPath): array {
    static $cache = [];
    if (empty($relPath)) {
        return ['status' => 'missing', 'is_dark_needed' => false];
    }
    if (isset($cache[$relPath])) {
        return $cache[$relPath];
    }

    $fullPath = MTA_ROOT . $relPath;
    if (!file_exists($fullPath) || !is_file($fullPath)) {
        return $cache[$relPath] = ['status' => 'missing', 'is_dark_needed' => false];
    }
    $size = @filesize($fullPath);
    if ($size < 50) {
        return $cache[$relPath] = ['status' => 'broken', 'is_dark_needed' => false];
    }

    $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        $content = @file_get_contents($fullPath);
        if ($content === false || stripos($content, '<svg') === false || stripos($content, 'Wikimedia Error') !== false || stripos($content, 'xmlns=') === false) {
            return $cache[$relPath] = ['status' => 'broken', 'is_dark_needed' => false];
        }
        $isDark = (stripos($content, 'fill="#fff"') !== false || stripos($content, 'fill="#ffffff"') !== false || stripos($content, 'fill="white"') !== false);
        return $cache[$relPath] = ['status' => 'ok', 'is_dark_needed' => $isDark];
    }

    if (function_exists('imagecreatefromwebp') && $ext === 'webp') {
        $img = @imagecreatefromwebp($fullPath);
    } elseif (function_exists('imagecreatefrompng') && $ext === 'png') {
        $img = @imagecreatefrompng($fullPath);
    } else {
        $img = @imagecreatefromstring(@file_get_contents($fullPath));
    }

    if (!$img) {
        return $cache[$relPath] = ['status' => 'broken', 'is_dark_needed' => false];
    }

    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 10 || $h < 10) {
        imagedestroy($img);
        return $cache[$relPath] = ['status' => 'broken', 'is_dark_needed' => false];
    }

    $samples = 0;
    $whiteSamples = 0;
    $stepX = max(1, (int)($w / 15));
    $stepY = max(1, (int)($h / 15));
    for ($y = 0; $y < $h; $y += $stepY) {
        for ($x = 0; $x < $w; $x += $stepX) {
            $rgba = imagecolorat($img, $x, $y);
            $alpha = ($rgba >> 24) & 0x7F;
            if ($alpha < 100) {
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                $samples++;
                if ($r > 240 && $g > 240 && $b > 240) {
                    $whiteSamples++;
                }
            }
        }
    }
    imagedestroy($img);
    $isDark = ($samples > 0 && ($whiteSamples / $samples) > 0.85);

    return $cache[$relPath] = ['status' => 'ok', 'is_dark_needed' => $isDark];
}

// ----------------------------------------------------------------------
// Active Non-Empty Storefront Categories Helpers
// ----------------------------------------------------------------------
function mta_nav_categories(): array {
    try {
        $db = \App\Core\Database::getInstance();
        return $db->fetchAll(
            "SELECT c.id, c.slug, c.name, c.intro_html, COUNT(p.id) AS product_count
             FROM categories c
             INNER JOIN products p ON p.category_id = c.id AND p.is_active = 1 AND p.is_published = 1
             WHERE c.parent_id IS NULL AND c.is_active = 1
             GROUP BY c.id
             HAVING product_count > 0
             ORDER BY c.sort_order ASC, c.name ASC"
        );
    } catch (\Throwable $e) {
        return [];
    }
}

function mta_category_has_products(string $slug): bool {
    foreach (mta_nav_categories() as $cat) {
        if (($cat['slug'] ?? '') === $slug && (int)($cat['product_count'] ?? 0) > 0) {
            return true;
        }
    }
    return false;
}

// ----------------------------------------------------------------------
// Product Authenticity Filter (Single Source of Truth)
// ----------------------------------------------------------------------
function mta_product_authenticity_issue(string $title, string $descriptionText = ''): ?string {
    $titleLower = strtolower(strip_tags($title));
    $descSanitized = strtolower(html_entity_decode(strip_tags($descriptionText), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    // Normalize non-breaking spaces before sanitizing harmless phrases
    $titleSanitized = preg_replace('/\x{00A0}/u', ' ', $titleLower);
    $descSanitized = preg_replace('/\x{00A0}/u', ' ', $descSanitized);

    // Preserve cash/currency counting machines that mention counterfeit banknote detection
    $currencyDetectionPattern = '/\b(?:anti[\-\s]*counterfeit|counterfeit[\s\-_]*(?:note|notes|bill|bills|currency|money|banknote|banknotes|detect\w*|check\w*|sensor\w*|alert\w*|alarm\w*|function\w*|protection\w*|scan\w*)|(?:detect\w*|identif\w*|check\w*|spot\w*|reject\w*|catch\w*|deduct\w*|verif\w*|uv|mg|ir)\s+(?:of\s+|for\s+)?(?:fake|forged|counterfeit)(?:\s+(?:note|notes|bill|bills|currency|money|banknote|banknotes))?)\b/i';
    $titleSanitized = preg_replace($currencyDetectionPattern, ' ', $titleSanitized);
    $descSanitized = preg_replace($currencyDetectionPattern, ' ', $descSanitized);
    if (preg_match('/\b(?:cash|money|currency|note|bill)\s+count(?:er|ing)\b/i', $titleLower)) {
        $descSanitized = preg_replace('/\bcounterfeit\b/i', ' ', $descSanitized);
    }

    // Preserve harmless material/simulation phrases (e.g., imitation leather grip, racing wheel)
    $descSanitized = preg_replace('/\b(?:imitation[\s\-]+(?:leather|suede|wood|metal|rubber|carbon|texture|finish|feel|skin|pedal\w*|shifter\w*|racing|wheel)|racing\s+wheel\s+replica)\b/i', ' ', $descSanitized);
    $combined = $titleSanitized . ' ' . $descSanitized;

    // 1. Explicit counterfeit / copy phrases across title or description
    $blockedPatterns = [
        'high_copy' => '/\bhigh[\s\-_]*copy\b/i',
        'master_copy' => '/\bmaster[\s\-_]*copy\b/i',
        'first_copy' => '/\b(?:first|1st|2nd)[\s\-_]*copy\b/i',
        'grade_copy' => '/\b(?:a\+\+|aaa\+?|\d+a|1:1|super|king|oem|exact|grade[\s\-_]*a)[\s\-_]*copy\b/i',
        'copy_version' => '/\bcopy[\s\-_]*version\b/i',
        'replica_copy' => '/\b(?:1:1|aaa\+?|a\+\+|exact|high[\s\-_]*grade|super|master|first)[\s\-_]*replica\b/i',
        'like_original' => '/\b(?:like[\s\-_]+original|same[\s\-_]+as[\s\-_]+original|look[\s\-_]*alike)\b/i',
        'clone_chipset' => '/\b(?:hengxuan|zhongkelqnxun|jerry[\s\-_]+chipset|bluetrum)\b/i',
        'best_and_generic' => '/\bquality is best and generic\b/i',
        'fake_product' => '/\b(?:fake|counterfeit|imitation|replica)\s+(?:product|item|version|earbuds|airpods|charger|mouse|keyboard|watch|power\s*bank|combo|speaker)\b/i',
    ];

    foreach ($blockedPatterns as $label => $pattern) {
        if (preg_match($pattern, $combined, $m)) {
            return $label . ':' . $m[0];
        }
    }

    // 2. Title-only copy / clone / replica / imitation / counterfeit / unbranded clone AirPods
    if (preg_match('/\b(copy|clone|replica|imitation|counterfeit)\b/i', $titleSanitized, $m)) {
        return 'title:' . $m[0];
    }
    if (!preg_match('/\bfor\s+(?:iphone[,\s\/&]*(?:&|and)?\s*)?(?:apple\s+)?airpods\b/i', $titleSanitized)
        && preg_match('/\b(?:apple\s+airpods|airpods\s+pro\s*(?:2|3)|airpods\s+(?:4|max))\b/i', $titleSanitized, $m)) {
        return 'clone_airpods:' . $m[0];
    }

    return null;
}

function mta_is_authentic_product_text(string $title, string $descriptionText = ''): bool {
    return mta_product_authenticity_issue($title, $descriptionText) === null;
}

// ----------------------------------------------------------------------
// Editorial Buying Guides Topic & Reading Time Helpers
// ----------------------------------------------------------------------
function mta_guide_topic(string $slug, string $title = ''): array {
    $s = strtolower($slug . ' ' . $title);
    if (str_contains($s, 'cable') || str_contains($s, 'usb-c') || str_contains($s, 'adapter')) {
        return [
            'slug' => 'cables-connectivity',
            'label' => 'Cables & Connectivity',
            'description' => 'Wattage ratings, e-marker chips, USB data speeds, and connector compatibility.',
            'category_slug' => 'cables-and-adapters',
            'category_name' => 'Cables and Adapters',
        ];
    }
    if (str_contains($s, 'charger') || str_contains($s, 'power-bank') || str_contains($s, 'power bank') || str_contains($s, 'charging')) {
        return [
            'slug' => 'power-charging',
            'label' => 'Power & Charging',
            'description' => 'USB-C Power Delivery, PPS, battery capacity math, and safe charging advice.',
            'category_slug' => 'power-and-charging',
            'category_name' => 'Power and Charging',
        ];
    }
    if (str_contains($s, 'gaming') || str_contains($s, 'keyboard') || str_contains($s, 'mouse') || str_contains($s, 'headset')) {
        return [
            'slug' => 'gaming-peripherals',
            'label' => 'Gaming Peripherals',
            'description' => 'Practical budget breakdowns for mice, keyboards, and gaming headsets.',
            'category_slug' => 'gaming',
            'category_name' => 'Gaming Accessories',
        ];
    }
    if (str_contains($s, 'counterfeit') || str_contains($s, 'spot') || str_contains($s, 'authentic')) {
        return [
            'slug' => 'buyer-protection',
            'label' => 'Buyer Protection & Authenticity',
            'description' => 'How to check packaging, safety markings, and specifications before buying.',
            'category_slug' => 'mobile-accessories',
            'category_name' => 'Mobile Accessories',
        ];
    }
    return [
        'slug' => 'hardware-advice',
        'label' => 'Hardware Buying Advice',
        'description' => 'Clear buying guidance for everyday mobile and computer accessories.',
        'category_slug' => 'computer-accessories',
        'category_name' => 'Computer Accessories',
    ];
}

function mta_reading_time(string $html): int {
    $words = str_word_count(strip_tags($html));
    return max(3, (int)ceil($words / 200));
}
