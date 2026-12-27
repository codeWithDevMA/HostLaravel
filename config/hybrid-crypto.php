<?php

$dotenvAntiQcp = null;
$envFilePath = function_exists('base_path') ? base_path('.env') : __DIR__ . '/../../.env';
if (env('APP_ENV') !== 'testing' && file_exists($envFilePath)) {
    $envLines = @file($envFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($envLines as $line) {
        $trimmed = trim($line);
        if (str_starts_with($trimmed, '#')) {
            continue;
        }
        if (str_starts_with($trimmed, 'ANTI_QCP=')) {
            $rawVal = strtolower(trim(substr($trimmed, strlen('ANTI_QCP='))));
            $dotenvAntiQcp = filter_var($rawVal, FILTER_VALIDATE_BOOLEAN);
            break;
        }
    }
}
$resolvedAntiQcp = $dotenvAntiQcp ?? filter_var(env('ANTI_QCP', false), FILTER_VALIDATE_BOOLEAN);

return [
    /*
    |--------------------------------------------------------------------------
    | Crypto Family Selector
    |--------------------------------------------------------------------------
    */
    'anti_qcp' => $resolvedAntiQcp,

    'paths' => [
        'p384_private_key' => env('HYBRID_CRYPTO_P384_PRIVATE_KEY', 'app/private/hybrid-crypto/p384_private.pem'),
        'p256_private_key' => env('HYBRID_CRYPTO_P256_PRIVATE_KEY', 'app/web_login_ecdh_private.pem'),
        'ecdh_keypair' => env('HYBRID_CRYPTO_ECDH_KEYPAIR', 'app/private/hybrid-crypto/ecdh_keypair.json'),
        'mlkem768_keypair' => env('HYBRID_CRYPTO_MLKEM768_KEYPAIR', 'app/private/hybrid-crypto/mlkem768_keypair.json'),
    ],

    'kdf' => [
        'hash' => 'sha256',
        'info' => env('HYBRID_CRYPTO_KDF_INFO', 'laravel-hybrid-crypto:v1'),
    ],
];
