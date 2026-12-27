<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## ePass Dashboard Routing

This project keeps ePass responsible for identity, login, register, update, and verification. The host app owns the dashboard routes.

Define each dashboard explicitly in `routes/web.php` instead of relying on a package dashboard route:

```php
use App\Http\Controllers\DeveloperDashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web,epass')
    ->get('/test/dashboard', [DeveloperDashboardController::class, 'index'])
    ->name('developer.dashboard');
```

If the route is `/test/dashboard`, the Blade view should be `resources/views/test/dashboard.blade.php`.

If you need another dashboard, add another route and controller pair the same way.

The package no longer ships a `/epass/dashboard` page. After a successful ePass login, register, or update, the browser returns to the host page that launched the flow and the host dashboard controller can read callback state through `Ghazali\EPassPackage\Support\EpassCallbackContext` and render its own UI. The helper returns `action`, `message`, `epass_id`, and `host_model`.

The route-to-view resolution also lives in the package through `Ghazali\EPassPackage\Support\EpassDashboardViewResolver`, so the host dashboard controller does not need to implement that mapping itself.

On the normal ePass success path, the host controller should consume `epass_callback_epass_id` from the helper first and resolve the package row with `EpassUser::find($id)`. That avoids a second `epass_users` lookup on the normal callback path.

The dashboard controller should not backfill passport data from host-user email fields. If no linked `epass_users` row exists for the current account, treat it as a setup or linkage error instead of inventing new passport data.

If the host flow needs the package to create or link a host row, the dashboard controller must provide an alias key to the QR bootstrap payload as `callback_host_model`.
That alias is resolved server-side through `config/epass.php`:

```php
'callback_host_models' => [
    'developer' => \App\Models\User::class,
]
```

The package now exposes only a small callback context object/array. The host controller decides whether the next step is `host.login` or `host.register`.

There is no controller map in the package. The host app should call explicit controller classes directly; the alias map only hides model class names from the dashboard UI.

If you want a dashboard at another URL, create the Blade view path that matches the route path, then point the route to that controller and view.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
