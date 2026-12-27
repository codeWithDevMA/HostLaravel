<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Dynamically exempt all configured ePass dashboard routes from CSRF
        $configuredRoutes = (array) config('epass.dashboard_routes', []);
        $exemptUris = [];
        foreach ($configuredRoutes as $alias => $routeNameOrUri) {
            if (\Illuminate\Support\Facades\Route::has($routeNameOrUri)) {
                $exemptUris[] = trim(\Illuminate\Support\Facades\Route::getRoutes()->getByName($routeNameOrUri)->uri(), '/');
                $exemptUris[] = trim(\Illuminate\Support\Facades\Route::getRoutes()->getByName($routeNameOrUri)->uri(), '/') . '/*';
            } else {
                $uri = trim(str_replace('.', '/', (string) $routeNameOrUri), '/');
                if ($uri !== '') {
                    $exemptUris[] = $uri;
                    $exemptUris[] = $uri . '/*';
                }
            }
        }
        if (!empty($exemptUris)) {
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::except(array_values(array_unique($exemptUris)));
        }
    }
}
