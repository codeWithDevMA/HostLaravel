<?php

use App\Http\Controllers\CustomerDashboardController;
use App\Http\Controllers\DeveloperDashboardController;
use App\Http\Controllers\hostController\AuthController as AuthController;
use App\Http\Controllers\hostController\CustomerAuthController;
use App\Http\Controllers\hostController\CustomerProfileController;
use App\Http\Controllers\hostController\ProfileController as EpassProfileController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

Route::match(['get', 'post'], '/', function (\Illuminate\Http\Request $request) {
    if ($request->filled('intent') || $request->filled('action') || $request->filled('epass_callback_action') || $request->filled('callback_host_model')) {
        if ($request->input('callback_host_model') === 'customer') {
            return app(CustomerDashboardController::class)->index($request);
        }
        if ($request->input('callback_host_model') === 'airport') {
            return app(\App\Http\Controllers\Airport\AirportDashboardController::class)->index($request);
        }
        return app(DeveloperDashboardController::class)->index($request);
    }

    Log::info('route.root.landing', [
        'ip' => $request->ip(),
        'session_id' => $request->hasSession() ? $request->session()->getId() : null,
        'web_auth' => Auth::guard('web')->check(),
        'customer_auth' => Auth::guard('customer')->check(),
    ]);

    return view('welcome');
})->name('landing');

// Global Logout Route -> Redirects to /host/login with no-store headers
Route::match(['get', 'post'], '/logout', function (\Illuminate\Http\Request $request) {
    if (Auth::guard('web')->check()) {
        Auth::guard('web')->logout();
    }
    if (Auth::guard('customer')->check()) {
        Auth::guard('customer')->logout();
    }
    if ($request->hasSession()) {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
    return redirect('/host/login')->withHeaders([
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'Expires' => 'Sat, 01 Jan 2000 00:00:00 GMT',
    ]);
})->name('logout');

// Customer Dashboard Routes
Route::match(['get', 'post'], '/customer/dashboard', [CustomerDashboardController::class, 'index'])
    ->middleware('prevent.back')
    ->name('customer.dashboard');

Route::match(['get', 'post'], '/Customer/dashboard', [CustomerDashboardController::class, 'index'])
    ->middleware('prevent.back');

// Define each dashboard route explicitly in the host app.
// One shared parent controller can serve multiple dashboards by path.
Route::match(['get', 'post'], '/developer/dashboard', [DeveloperDashboardController::class, 'index'])
    ->middleware('prevent.back')
    ->name('developer.dashboard');

Route::post('/developer/passport/verify-sod', [DeveloperDashboardController::class, 'verifySod'])
    ->middleware('auth:web')
    ->name('developer.passport.verify-sod');

Route::post('/customer/passport/verify-sod', [CustomerDashboardController::class, 'verifySod'])
    ->middleware('auth:customer')
    ->name('customer.passport.verify-sod');

// Route::middleware('auth:web,epass')
//     ->get('/test/dashboard', [DeveloperDashboardController::class, 'index'])
//     ->name('test.dashboard');

Route::get('/host/login', [AuthController::class, 'showLoginForm'])
    ->name('host.login');

Route::get('/host/auth/public-key', [AuthController::class, 'loginPublicKey'])
    ->name('host.auth.public-key');

Route::get('/host/account/delete-public-key', [AuthController::class, 'loginPublicKey'])
    ->name('host.account.delete-public-key');


Route::get('/host/register', [AuthController::class, 'showRegistrationForm'])
    ->name('host.register');






Route::post('/host/auth/login-encrypted', [AuthController::class, 'loginEncrypted'])
    ->name('host.auth.login-encrypted');

Route::post('/host/auth/register-encrypted', [AuthController::class, 'registerEncrypted'])
    ->name('host.auth.register-encrypted');


Route::middleware('auth:web,epass')->group(function () {
    Route::post('/host/account/security/toggle-password-login-encrypted', [AuthController::class, 'updatePasswordLoginEncrypted'])
        ->name('host.account.security.toggle-password-login-encrypted');

    Route::post('/host/account/security/change-password-encrypted', [AuthController::class, 'changePasswordEncrypted'])
        ->name('host.account.security.change-password-encrypted');

    Route::post('/host/profile/update', [EpassProfileController::class, 'update'])->name('host.profile.update');
    Route::post('/host/profile/visibility', [EpassProfileController::class, 'updateVisibility'])->name('host.profile.visibility');
    Route::post('/host/account/delete-encrypted', [EpassProfileController::class, 'destroyAccount'])->name('host.account.destroy');
});

Route::middleware('auth.token')->prefix('api/auth/profile')->group(function () {
    Route::get('/', [EpassProfileController::class, 'show']);
    Route::post('/update', [EpassProfileController::class, 'update']);
    Route::post('/visibility', [EpassProfileController::class, 'updateVisibility']);
    Route::post('/link-passport', [EpassProfileController::class, 'linkPassportFromApp']);
    Route::post('/delete-encrypted', [EpassProfileController::class, 'destroyAccount'])
        ->name('api.auth.profile.destroy');
    Route::post('/toggle-password-login-encrypted', [EpassProfileController::class, 'updatePasswordLoginEncrypted']);
    Route::post('/change-password-encrypted', [EpassProfileController::class, 'changePasswordEncrypted']);
});

// Customer Web & Profile Routes
Route::get('/customer/login', [CustomerAuthController::class, 'showLoginForm'])
    ->name('customer.login');

Route::get('/customer/auth/public-key', [CustomerAuthController::class, 'loginPublicKey'])
    ->name('customer.auth.public-key');

Route::get('/customer/account/delete-public-key', [CustomerAuthController::class, 'loginPublicKey'])
    ->name('customer.account.delete-public-key');

Route::get('/customer/register', [CustomerAuthController::class, 'showRegistrationForm'])
    ->name('customer.register');

Route::post('/customer/auth/login-encrypted', [CustomerAuthController::class, 'loginEncrypted'])
    ->name('customer.auth.login-encrypted');

Route::post('/customer/auth/register-encrypted', [CustomerAuthController::class, 'registerEncrypted'])
    ->name('customer.auth.register-encrypted');

Route::middleware('auth:customer,epass')->group(function () {
    Route::post('/customer/account/security/toggle-password-login-encrypted', [CustomerAuthController::class, 'updatePasswordLoginEncrypted'])
        ->name('customer.account.security.toggle-password-login-encrypted');

    Route::post('/customer/account/security/change-password-encrypted', [CustomerAuthController::class, 'changePasswordEncrypted'])
        ->name('customer.account.security.change-password-encrypted');

    Route::post('/customer/profile/update', [CustomerProfileController::class, 'update'])->name('customer.profile.update');
    Route::post('/customer/profile/visibility', [CustomerProfileController::class, 'updateVisibility'])->name('customer.profile.visibility');
    Route::post('/customer/account/delete-encrypted', [CustomerProfileController::class, 'destroyAccount'])->name('customer.account.destroy');
});

if (file_exists(__DIR__ . '/airport.php')) {
    require __DIR__ . '/airport.php';
}
