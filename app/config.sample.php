<?php
/**
 * Documentation-only configuration template. Copy the structure (not this
 * file) into a protected config.php outside the public document root, or set
 * the corresponding MTA_* environment variables. Replace placeholders only
 * in that protected location. This file is not loaded as a runtime fallback.
 */

declare(strict_types=1);

return [
    'app' => [
        'name' => 'Multan Tech Accessories',
        'url' => 'https://your-domain.example',
        'key' => 'REPLACE_WITH_RANDOM_APP_KEY',
        'env' => 'production',
        'debug' => false,
        'admin_path' => 'REPLACE_WITH_PRIVATE_ADMIN_PATH',
    ],
    'db' => [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'REPLACE_WITH_DATABASE_NAME',
        'username' => 'REPLACE_WITH_DATABASE_USER',
        'password' => 'REPLACE_WITH_DATABASE_PASSWORD',
        'sqlite_path' => __DIR__ . '/storage/database.sqlite',
        'charset' => 'utf8mb4',
    ],
    'supplier' => [
        'api_url' => 'https://api.computerzone.pk/products',
        'auth_header_format' => 'raw',
        'token' => 'REPLACE_WITH_ROTATED_SUPPLIER_TOKEN',
        'timeout' => 120,
    ],
    'pricing' => [
        'default_percent' => 10,
        'default_fixed' => 0,
        'round_to' => 10,
    ],
    'delivery' => [
        'free_threshold' => 5000,
        'multan_charge' => 100,
        'standard_charge' => 250,
    ],
];
