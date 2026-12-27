<?php

namespace App\Http\Controllers;

use App\Models\Customer;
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

class CustomerDashboardController extends Controller
{
    use HandlesEpassProtocol;
    use HandlesHostDashboardActions;

    public function hostGuardName(): string
    {
        return Customer::hostGuardName();
    }

    public static function validateAccess(?\Ghazali\EPassPackage\Models\EpassUser $epassUser): void
    {
        if (empty($epassUser)) {
            return;
        }

        EpassAccessValidator::for($epassUser)
            ->requirePassportLinked()
            ->requirePassportNotExpired()
            ->validate();
    }

    /**
     * Issue an API / Bearer token for mobile app customer authentication.
     */
    public function issueHostApiToken(\Illuminate\Database\Eloquent\Model $hostUser, string $action): ?string
    {
        $token = \Illuminate\Support\Str::random(60);
        $fields = [
            'host_customer_test_api_token' => hash('sha256', $token),
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn($hostUser->getTable(), 'host_customer_test_api_token_expires_at')) {
            $fields['host_customer_test_api_token_expires_at'] = now()->addMonthsNoOverflow(3);
        }

        $hostUser->forceFill($fields)->save();

        Log::info('[CUSTOMER_DASHBOARD][ISSUE_HOST_TOKEN]', [
            'action' => $action,
            'model' => get_class($hostUser),
            'host_user_id' => $hostUser->getKey(),
        ]);

        return $token;
    }

    public function index(Request $request)
    {
        Log::info('[CUSTOMER_DASHBOARD][ENTRY]', [
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'ip' => $request->ip(),
            'intent' => $request->input('intent'),
            'action' => $request->input('action'),
            'epass_callback_action' => $request->input('epass_callback_action'),
            'has_encrypted' => $request->filled('encrypted'),
            'has_bearer' => ! empty($request->bearerToken()),
            'is_protocol_intent' => $this->isEpassProtocolIntent($request),
        ]);

        // ── 1. Technical Protocol Gateway (welcome, start, handoff, public_key, qr-status) ──
        if ($this->isEpassProtocolIntent($request)) {
            return $this->handleEpassProtocolIntent($request);
        }

        $alias = 'customer';
        EpassCallbackContext::hydrate($request, $alias);

        $guard = Customer::hostGuardName();
        $authUser = Auth::guard($guard)->user();

        // ── CASE 1: USER IS NOT AUTHENTICATED ──
        if (! $authUser) {
            // 1A. User returning from ePass app scan (action = login | register)
            if ($response = $this->handleEpassAuthHandoff($request, [
                'login_route'    => 'customer.login',
                'register_route' => 'customer.register',
            ])) {
                return $response;
            }

            // 1B. Policy Check: If logged in as Developer, reject with 403
            if (Auth::guard('web')->check()) {
                Log::warning('[CUSTOMER_DASHBOARD][POLICY_VIOLATION]', [
                    'developer_id' => Auth::guard('web')->id(),
                    'reason' => 'Developer account attempting to access Customer dashboard',
                ]);
                abort(403, 'Backend policy check: your role is not suitable for this dashboard.');
            }

            // 1C. Direct guest visit (no ePass action)
            if ($request->expectsJson() || $request->isJson()) {
                abort(401, 'Unauthorized');
            }

            return redirect()->route('customer.login');
        }

        // ── POLICY CHECK ON AUTHENTICATED USER: Reject if role is developer ──
        if ($authUser instanceof \App\Models\User || ($authUser && method_exists($authUser, 'hasRole') && $authUser->hasRole('developer')) || ($authUser && ($authUser->role ?? null) === 'developer')) {
            Log::warning('[CUSTOMER_DASHBOARD][POLICY_VIOLATION]', [
                'user_id' => $authUser->getKey(),
                'model' => get_class($authUser),
                'role' => $authUser->role ?? null,
            ]);

            abort(403, 'Backend policy check: your role is not suitable for this dashboard.');
        }

        // ── CASE 2: USER IS ALREADY AUTHENTICATED ──
        // 2A. Process authenticated ePass actions (action = link | verify)
        if ($response = $this->handleEpassAuthenticatedAction($request, $authUser, [
            'alias' => $alias,
        ])) {
            return $response;
        }

        // 2B. Role-based routing (Multi-Role on same table)
        if (($authUser->role ?? null) === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        // Clear stale ePass callbacks
        if (empty($authUser->epass_uuid)) {
            $callback = EpassCallbackContext::peek($request);
            if (($callback['action'] ?? '') !== '' || ! empty($callback['epass_uuid'])) {
                Log::warning('[CUSTOMER_DASHBOARD][STALE_EPASS_CALLBACK_CLEARED]', [
                    'host_user_id' => $authUser->getKey(),
                    'callback_action' => $callback['action'] ?? null,
                    'callback_epass_uuid_present' => ! empty($callback['epass_uuid']),
                    'session_id' => $request->hasSession() ? $request->session()->getId() : null,
                ]);
                EpassCallbackContext::clear($request);
            }
        }

        // 2B. Access validation & Dashboard View Rendering
        $dashboardView = 'customer.dashboard';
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
