<?php

namespace App\Http\Controllers;

use App\Models\User;
use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\EPassPackage\Exceptions\AirportModeConfigurationException;
use Ghazali\EPassPackage\Services\AirportLdsEvidenceService;
use Ghazali\EPassPackage\Support\EpassAccessValidator;
use Ghazali\EPassPackage\Support\{EpassCallbackContext, EpassDashboardContext};
use Ghazali\EPassPackage\Traits\{HandlesEpassProtocol, HandlesHostDashboardActions};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class DeveloperDashboardController extends Controller
{
    use HandlesEpassProtocol;
    use HandlesHostDashboardActions;

    public function hostGuardName(): string
    {
        return User::hostGuardName();
    }

    public static function validateAccess(?\Ghazali\EPassPackage\Models\EpassUser $epassUser): void
    {
        if (empty($epassUser)) {
            return;
        }
//notice i think i should build this to like spatie permission and policies or middleware to call it from route or from blade or .....
        EpassAccessValidator::for($epassUser)
            ->requirePassportLinked()
            ->requireNationality('DZA')
            ->requireNationalityIn(['DZA', 'MAR', 'TUN'])
            ->blacklistedCountries(['XYZ'])
            ->requireMinAge(18)
            ->requireMaxAge(60)
            ->requireAgeBetween(18, 60)
            ->requirePassportNotExpired()
//             ->requirePassportValidForMonths(2)
            ->requireGender('M')
            ->requirePlaceOfBirth('TAKHEMARET')
            ->requireSurnameStartsWith('G')
            ->requireSurname('GHAZALI')
            ->validate();
    }

    /**
     * Issue an API / Bearer token for mobile app authentication.
     * Grants the host developer 100% control over how API tokens are issued
     * (e.g. Laravel Sanctum, Passport, JWT, or database column).
     */
    public function issueHostApiToken(\Illuminate\Database\Eloquent\Model $hostUser, string $action): ?string
    {
        $token = \Illuminate\Support\Str::random(60);
        $fields = [
            'host_test_api_token' => hash('sha256', $token),
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn($hostUser->getTable(), 'host_test_api_token_expires_at')) {
            $fields['host_test_api_token_expires_at'] = now()->addMonthsNoOverflow(3);
        }

        $hostUser->forceFill($fields)->save();

        Log::info('[DEVELOPER_DASHBOARD][ISSUE_HOST_TOKEN]', [
            'action' => $action,
            'model' => get_class($hostUser),
            'host_user_id' => $hostUser->getKey(),
        ]);

        return $token;
    }

    public function index(Request $request)
    {
        Log::info('[DEVELOPER_DASHBOARD][ENTRY]', ['method' => $request->method(),'url' => $request->fullUrl(),'ip' => $request->ip(),'intent' => $request->input('intent'),'action' => $request->input('action'),'epass_callback_action' => $request->input('epass_callback_action'),'has_encrypted' => $request->filled('encrypted'),'has_bearer' => ! empty($request->bearerToken()),'is_protocol_intent' => $this->isEpassProtocolIntent($request),]);

        // ── 1. Technical Protocol Gateway (welcome, start, handoff, public_key, qr-status) ──
        if ($this->isEpassProtocolIntent($request)) {
            return $this->handleEpassProtocolIntent($request);
        }

        $alias = 'user_alias';
        EpassCallbackContext::hydrate($request, $alias);

        $guard = User::hostGuardName();
        $authUser = Auth::guard($guard)->user();

        // ── CASE 1: USER IS NOT AUTHENTICATED ──
        if (! $authUser) {
            // 1A. User returning from ePass app scan (action = login | register)
            if ($response = $this->handleEpassAuthHandoff($request, [
                'login_route'    => 'host.login',
                'register_route' => 'host.register',
            ])) {
                return $response;
            }

            // 1B. Policy Check: If logged in as Customer, reject with 403
            if (Auth::guard('customer')->check()) {
                Log::warning('[DEVELOPER_DASHBOARD][POLICY_VIOLATION]', [
                    'customer_id' => Auth::guard('customer')->id(),
                    'reason' => 'Customer account attempting to access Developer dashboard',
                ]);
                abort(403, 'Backend policy check: your role is not suitable for this dashboard.');
            }

            // 1C. Direct guest visit (no ePass action)
            if ($request->expectsJson() || $request->isJson()) {
                abort(401, 'Unauthorized');
            }

            return redirect()->route('host.login');
        }

        // ── POLICY CHECK ON AUTHENTICATED USER: Reject if role is customer ──
        if ($authUser instanceof \App\Models\Customer || ($authUser && method_exists($authUser, 'hasRole') && $authUser->hasRole('customer')) || ($authUser && ($authUser->role ?? null) === 'customer')) {
            Log::warning('[DEVELOPER_DASHBOARD][POLICY_VIOLATION]', [
                'user_id' => $authUser->getKey(),
                'model' => get_class($authUser),
                'role' => $authUser->role ?? null,
            ]);

            abort(403, 'Backend policy check: your role is not suitable for this dashboard.');
        }

        // ── CASE 2: USER IS ALREADY AUTHENTICATED ──
        // 2A. Process authenticated ePass actions (action = link | verify)
        // Trait handles: duplicate owner check, updating host model epass_uuid, step-up verification assertion
        if ($response = $this->handleEpassAuthenticatedAction($request, $authUser, [
            'alias' => $alias,
        ])) {
            return $response;
        }

        // 2B. Role-based routing (Multi-Role on same table)
        if ($authUser->role === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        // A host account without epass_uuid must not inherit an old ePass
        // callback from a previous browser account or linking attempt.
        if (empty($authUser->epass_uuid)) {
            $callback = EpassCallbackContext::peek($request);
            if (($callback['action'] ?? '') !== '' || ! empty($callback['epass_uuid'])) {
                Log::warning('[DEVELOPER_DASHBOARD][STALE_EPASS_CALLBACK_CLEARED]', [
                    'host_user_id' => $authUser->getKey(),
                    'callback_action' => $callback['action'] ?? null,
                    'callback_epass_uuid_present' => ! empty($callback['epass_uuid']),
                    'session_id' => $request->hasSession() ? $request->session()->getId() : null,
                ]);
                EpassCallbackContext::clear($request);
            }
        }

        // 2C. Access validation & Dashboard View Rendering
        $dashboardView = 'developer.dashboard';
        $viewData = EpassDashboardContext::orchestrate($request, $dashboardView, $authUser);
        $viewData['epassCallbackHostModel'] = $alias;
        $viewData['callbackHostModel'] = $alias;

        if (! empty($viewData['user'])) {
            static::validateAccess($viewData['user']);
        }

        return $request->expectsJson() || $request->isJson()
            ? response()->json(['success' => true, 'view_data' => $viewData])
            : view($dashboardView, $viewData);
    }

    public function verifySod(Request $request, AirportLdsEvidenceService $airportEvidenceService)
    {
        $authUser = Auth::guard($this->hostGuardName())->user();
        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $epassUuid = trim((string) ($authUser->epass_uuid ?? ''));
        if ($epassUuid === '') {
            return response()->json(['success' => false, 'message' => 'No passport is linked to this account.'], 422);
        }

        $epassUser = EpassUser::query()->where('uuid', $epassUuid)->first();
        if (!$epassUser instanceof EpassUser) {
            return response()->json(['success' => false, 'message' => 'Linked passport record was not found.'], 404);
        }

        try {
            $result = $airportEvidenceService->verify($epassUser);
        } catch (AirportModeConfigurationException $e) {
            $disabled = $e->getMessage() === 'Airport mode is disabled for this deployment.';

            return response()->json([
                'success' => false,
                'message' => $disabled
                    ? 'Airport passport verification is not enabled for this deployment.'
                    : 'Airport passport verification is unavailable due to server configuration.',
                'code' => $disabled
                    ? 'AIRPORT_MODE_DISABLED'
                    : 'AIRPORT_MODE_CONFIGURATION_INVALID',
            ], $disabled ? 409 : 500);
        }

        return response()->json(['success' => true, 'verification' => $result]);
    }
}
