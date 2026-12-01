<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\SupplierSyncService;
use App\Admin\SyncController;
use App\Core\Session;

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

$safeFailure = null;
$serviceClass = new ReflectionClass(SupplierSyncService::class);
$service = $serviceClass->newInstanceWithoutConstructor();
$configProperty = $serviceClass->getProperty('config');
$configProperty->setAccessible(true);
$configProperty->setValue($service, ['api_url' => 'https://api.computerzone.pk/products', 'token' => '']);
$withReason = $service->testConnection(null, $safeFailure);
$assert($withReason === ['success' => false, 'products_count' => 0], 'Connection-test service must keep the original public result shape.');
$assert(($safeFailure['reason'] ?? '') === 'missing_credentials', 'Missing credentials need an internal safe failure category.');
$assert(str_contains((string)($safeFailure['message'] ?? ''), 'protected server settings'), 'Missing credentials need an actionable safe message.');

$configProperty->setValue($service, ['api_url' => 'https://api.computerzone.pk/products', 'token' => 'LOCAL_TEST_TOKEN']);
$transportCalled = false;
$successFailure = null;
$success = $service->testConnection(static function (string $url, string $authorization, int $timeout) use (&$transportCalled): string {
    $transportCalled = true;
    if ($url !== 'https://api.computerzone.pk/products' || $authorization !== 'LOCAL_TEST_TOKEN' || $timeout > 20) {
        throw new RuntimeException('Unexpected connection-test request settings.');
    }
    return '{"status":"success","Products":[{"ProductId":"local-1"}]}';
}, $successFailure);
$assert($transportCalled && $success === ['success' => true, 'products_count' => 1], 'Injected local successful feed was not validated.');
$assert($successFailure === null, 'Successful API diagnostic unexpectedly returned a failure reason.');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/' . mta_admin_path() . '/sync/test';
$_POST = ['_csrf_token' => Session::csrfToken()];
$_GET = [];
$_FILES = [];
$controllerSuccessService = new class extends SupplierSyncService {
    public function testConnection(?callable $transport = null, ?array &$safeFailure = null): array
    {
        $safeFailure = null;
        return ['success' => true, 'products_count' => 1];
    }
};
$controllerResponse = (new SyncController())->test($controllerSuccessService);
$assert(($controllerResponse->getHeaders()['Location'] ?? '') === mta_admin_path() . '/sync', 'Successful test did not redirect to the sync page.');
$assert(str_contains((string)Session::getFlash('success'), 'connection succeeded'), 'Successful test result was not retained for the admin.');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/' . mta_admin_path() . '/sync/test';
$_POST = ['_csrf_token' => Session::csrfToken()];
$_GET = [];
$missingService = $serviceClass->newInstanceWithoutConstructor();
$configProperty->setValue($missingService, ['api_url' => 'https://api.computerzone.pk/products', 'token' => '']);
$controllerResponse = (new SyncController())->test($missingService);
$assert(str_ends_with((string)($controllerResponse->getHeaders()['Location'] ?? ''), '/sync?connection_test=missing_credentials'), 'Missing-token failure category was not preserved across redirect.');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/' . mta_admin_path() . '/sync?connection_test=missing_credentials';
$_GET = ['connection_test' => 'missing_credentials'];
$controllerPage = (new SyncController())->index()->getBody();
$assert(str_contains($controllerPage, 'configure the supplier token in protected server settings'), 'Sync page did not display the actionable missing-token result.');

$serviceSource = file_get_contents(dirname(__DIR__) . '/app/Services/SupplierSyncService.php');
$assert(str_contains($serviceSource, 'CURLOPT_SSL_VERIFYPEER => true'), 'TLS peer verification must be enabled.');
$assert(str_contains($serviceSource, 'CURLOPT_SSL_VERIFYHOST => 2'), 'TLS hostname verification must be enabled.');
$assert(str_contains($serviceSource, 'CURLOPT_FOLLOWLOCATION => false'), 'Supplier redirects must not be followed.');
$assert(!preg_match('/CURLOPT_SSL_VERIFYPEER\s*=>\s*false|CURLOPT_SSL_VERIFYHOST\s*=>\s*false/', $serviceSource), 'TLS verification must never be disabled.');

echo "Critical security remediation checks passed.\n";
