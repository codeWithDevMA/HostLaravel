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
    'route_prefix' => trim((string) env('EPASS_ROUTE_PREFIX', 'epass'), '/'),
    'route_middleware' => ['api'],
    'auth_guard' => 'epass',

    /*
    |--------------------------------------------------------------------------
    | Callback Host Models
    |--------------------------------------------------------------------------
    |
    | Maps each short alias (stored in session) back to the real Eloquent model.
    | The alias is set when the developer calls the ePass start endpoint and
    | carries through the entire callback flow.
    |
    | Add one entry per user model that can authenticate via ePass.
    */
    'callback_host_models' => [
        'user_alias' => \App\Models\User::class,
        'customer'   => \App\Models\Customer::class,
        'airport'    => \App\Models\AirportTraveler::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard Route Map
    |--------------------------------------------------------------------------
    |
    | Maps each alias to the NAMED ROUTE the package should redirect to after
    | a successful ePass login or registration.
    |
    | IMPORTANT — this is only the redirect TARGET (a URL). What happens when
    | the user arrives at that URL is entirely up to your controller.
    |
    | One shared controller serving all models (current setup):
    |   All aliases point to the same route. The controller branches internally
    |   using EpassDashboardContext::peekCallbackHostModel() to decide which
    |   view to render.
    |
    |   Route::get('/developer/dashboard', [DeveloperDashboardController::class, 'index'])
    |       ->name('developer.dashboard');
    |
    | Separate controllers per model (alternative):
    |   Each alias points to its own route and controller.
    |   'user_alias' => 'user.dashboard',
    |   'customer'   => 'customer.dashboard',
    */
    'dashboard_routes' => [
        'user_alias' => 'developer.dashboard', // → DeveloperDashboardController@index
        'customer'   => 'customer.dashboard',  // → CustomerDashboardController@index
        'airport'    => 'airport.mode',         // → AirportDashboardController@index
    ],

    'signing' => [
        'private_key_path' => env('EPASS_SIGNING_PRIVATE_KEY_PATH', 'app/epass/attestation_signing_secret.key'),
        'public_key_path' => env('EPASS_SIGNING_PUBLIC_KEY_PATH', 'app/epass/attestation_signing_public.key'),
    ],
    'anti_qcp' => $resolvedAntiQcp,

    // Field-level encryption master key for sensitive EpassUser data.
    // Must be a base64-encoded 256-bit (32-byte) key.
    // Generate with: php -r "echo base64_encode(random_bytes(32));"
    'field_encryption_key' => env('EPASS_FIELD_ENCRYPTION_KEY', null),

    // Optional deployment-level HKDF salt (RFC 5869 §3.1).
    'field_encryption_salt' => env('EPASS_FIELD_ENCRYPTION_SALT', null),
];
