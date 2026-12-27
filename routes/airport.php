<?php

use App\Http\Controllers\Airport\AirportDashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Airport Mode Routes (Addon for test5laravel)
|--------------------------------------------------------------------------
|
| Dedicated routes for Airport Mode flight gate operations.
| Provides one-time Gate token issuance/claiming, ICAO SOD verification,
| Moon visa pulling, and traveler onboarding readiness.
|
*/

Route::middleware(['web'])->group(function () {
    Route::match(['get', 'post'], '/airport/mode', [AirportDashboardController::class, 'index'])
        ->middleware('prevent.back')
        ->name('airport.mode');

    Route::match(['get', 'post'], '/airport/dashboard', [AirportDashboardController::class, 'index'])
        ->middleware('prevent.back')
        ->name('airport.dashboard');

    Route::match(['get', 'post'], '/airport/gateway', [AirportDashboardController::class, 'index'])
        ->middleware('prevent.back')
        ->name('airport.gateway');

    Route::post('/airport/passport/verify-sod', [AirportDashboardController::class, 'verifySod'])
        ->name('airport.passport.verify-sod');

    Route::post('/airport/traveler/visas', [AirportDashboardController::class, 'pullVisas'])
        ->name('airport.traveler.visas');

    Route::post('/airport/traveler/finish', [AirportDashboardController::class, 'finishOnboarding'])
        ->name('airport.traveler.finish');

    Route::get('/airport/gate-token/status', [AirportDashboardController::class, 'gateTokenStatus'])
        ->name('airport.gate-token.status');

    Route::post('/airport/gate-token/refresh', [AirportDashboardController::class, 'refreshGateToken'])
        ->name('airport.gate-token.refresh');

    Route::post('/airport/traveler/reset', [AirportDashboardController::class, 'resetTraveler'])
        ->name('airport.traveler.reset');
});

Route::middleware(['throttle:60,1'])->prefix('api/airport')->group(function () {
    Route::post('/gate-token/claim', [AirportDashboardController::class, 'claimGateToken'])
        ->name('api.airport.gate-token.claim');
});
