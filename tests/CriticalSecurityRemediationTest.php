<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\SupplierSyncService;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$serviceClass = new ReflectionClass(SupplierSyncService::class);
$service = $serviceClass->newInstanceWithoutConstructor();
$configProperty = $serviceClass->getProperty('config');
$configProperty->setAccessible(true);
$validate = $serviceClass->getMethod('validateSupplierUrl');
$validate->setAccessible(true);
$resolveToken = $serviceClass->getMethod('resolveToken');
$resolveToken->setAccessible(true);

$configProperty->setValue($service, ['api_url' => 'https://api.computerzone.pk/products', 'token' => '']);
$assert(mta_config('supplier.token') === '', 'No supplier token should be configured by default.');

$missingTokenFailed = false;
try {
    $resolveToken->invoke($service);
} catch (ReflectionException|RuntimeException $e) {
    $missingTokenFailed = true;
} catch (Throwable $e) {
    $missingTokenFailed = str_contains($e->getMessage(), 'Supplier credentials are not configured.');
}
$assert($missingTokenFailed, 'Missing supplier credentials must fail closed.');

$validate->invoke($service, 'https://api.computerzone.pk/products', false);
$unsafeRejected = false;
try {
    $validate->invoke($service, 'https://attacker.example/collect', false);
} catch (Throwable) {
    $unsafeRejected = true;
}
$assert($unsafeRejected, 'Untrusted HTTPS hosts must be rejected.');

$insecureRejected = false;
try {
    $validate->invoke($service, 'http://api.computerzone.pk/products', false);
} catch (Throwable) {
    $insecureRejected = true;
}
$assert($insecureRejected, 'HTTP supplier endpoints must be rejected.');

$configProperty->setValue($service, ['api_url' => 'https://attacker.example/collect', 'token' => 'DIAGNOSTIC_SENTINEL']);
$diagnostic = $service->testConnection();
$assert($diagnostic === ['success' => false, 'products_count' => 0], 'Connection diagnostics must expose only safe status fields.');
$assert(!str_contains(json_encode($diagnostic), 'DIAGNOSTIC_SENTINEL'), 'Connection diagnostics must not expose tokens.');

$serviceSource = file_get_contents(dirname(__DIR__) . '/app/Services/SupplierSyncService.php');
$assert(str_contains($serviceSource, 'CURLOPT_SSL_VERIFYPEER => true'), 'TLS peer verification must be enabled.');
$assert(str_contains($serviceSource, 'CURLOPT_SSL_VERIFYHOST => 2'), 'TLS hostname verification must be enabled.');
$assert(str_contains($serviceSource, 'CURLOPT_FOLLOWLOCATION => false'), 'Supplier redirects must not be followed.');
$assert(!preg_match('/CURLOPT_SSL_VERIFYPEER\s*=>\s*false|CURLOPT_SSL_VERIFYHOST\s*=>\s*false/', $serviceSource), 'TLS verification must never be disabled.');

echo "Critical security remediation checks passed.\n";
