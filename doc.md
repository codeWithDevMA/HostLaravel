# EPass Host Integration

This document describes how to use the ePass package with a host Laravel project that owns its own dashboard, controller, and app tables.

## Responsibilities

- The ePass package owns authentication, verification, callbacks, and the `epass_users` identity bridge.
- The host app owns the dashboard route, controller, Blade view, and any app-specific tables or models.
- The package should not guess the host table name. If your app uses `users`, `clients`, `customers`, or `admins`, that is the host app's decision.

## What To Copy Into A New Project

Copy only the host-side files you need:

- `routes/web.php`
- `app/Http/Controllers/DeveloperDashboardController.php`
- the matching Blade view folder, for example:
  - `/developer/dashboard` -> `resources/views/developer/dashboard.blade.php`
  - `/test/dashboard` -> `resources/views/test/dashboard.blade.php`
- any dashboard partials or components that your view includes
- only the ePass-related environment values that the package actually uses

Do not copy the package source code into the host project.

## Dashboard Routing Rule

The route path and the Blade path must match.

Examples:

- Route: `/developer/dashboard`
- View: `resources/views/developer/dashboard.blade.php`

- Route: `/test/dashboard`
- View: `resources/views/test/dashboard.blade.php`

If the route exists but the matching Blade file does not, the controller should raise a Laravel route/view exception instead of silently showing a wrong page.

## Example Route

```php
<?php

use App\Http\Controllers\DeveloperDashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:web,epass')
    ->get('/developer/dashboard', [DeveloperDashboardController::class, 'index'])
    ->name('developer.dashboard');
```

If you rename the controller class, update the import and the route target.

## Example Controller Behavior

The host controller should:

- read the current route path
- resolve the matching Blade view from that path
- read the active authenticated user from the host app
- resolve the linked `epass_users` record using the authenticated user's id or email
- show the callback status message after ePass login, register, update, or link

The controller should not hardcode a specific host table name unless the host app intentionally wants that.

## Package Fallback

If the host app does not define its own dashboard route, the package falls back to:

- `/epass/dashboard`

Do not rely on a single global `EPASS_DASHBOARD_URL` value if you need multiple dashboards. Define each dashboard route explicitly in the host app instead.

## After Adding Or Changing Routes

Run:

```bash
php artisan optimize:clear
```

This clears cached config, routes, and views so the new dashboard path is picked up immediately.

## Minimal Host Example

For one custom dashboard:

- `routes/web.php`
- `app/Http/Controllers/DeveloperDashboardController.php`
- `resources/views/developer/dashboard.blade.php`

For multiple custom dashboards:

- add one route per dashboard
- add one view per dashboard path
- either reuse the same controller or create separate controllers

## Field Encryption & Keys

To encrypt sensitive database fields (such as passport identity data, biometric hashes, and secret credentials), configure the encryption key and deployment salt in your host's `.env` file:

- `EPASS_FIELD_ENCRYPTION_KEY`: A base64-encoded 256-bit symmetric key.
- `EPASS_FIELD_ENCRYPTION_SALT`: An optional base64-encoded 256-bit salt to make KEK derivation unique to the deployment.

You can easily generate both values and automatically append them to your host `.env` file by running this command from your host project root:

```bash
php vendor/ghazali/epass-package/generate-field-keys.php
```


