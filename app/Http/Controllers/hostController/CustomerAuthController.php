<?php

namespace App\Http\Controllers\hostController;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use App\Services\WebLoginEcdhService;
use App\Services\FieldEncryptionService;
use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\EPassPackage\Support\{CallbackHostModelResolver,EpassAuthContext,EpassCallbackContext,EpassDashboardRouteResolver};
use Ghazali\EPassPackage\Traits\HandlesHostDashboardActions;

class CustomerAuthController extends Controller
{
    use HandlesHostDashboardActions;

    private const PASSWORD_CHANGE_VERIFICATION_TTL = 600;
    private const HOST_CALLBACK_ALIAS = 'customer';

    public function __construct(
        private readonly WebLoginEcdhService $ecdhService,
        private readonly FieldEncryptionService $fieldEncryptionService,
    ) {}

    private function hostGuardName(): string
    {
        $model = $this->resolveHostUserModelClass();
        if (method_exists($model, 'hostGuardName')) {
            return $model::hostGuardName();
        }

        return \App\Models\Customer::hostGuardName();
    }

    private function resolveHostUserModelClass(): string
    {
        $guard = 'customer';
        $provider = (string) config("auth.guards.$guard.provider", 'customers');
        $modelClass = config("auth.providers.$provider.model", \App\Models\Customer::class);

        if (!is_string($modelClass) || !class_exists($modelClass)) {
            return \App\Models\Customer::class;
        }

        return $modelClass;
    }

    private function issueHostApiToken(Model $user): string
    {
        if (!Schema::hasColumn($user->getTable(), 'host_customer_test_api_token')) {
            throw new \RuntimeException('Host customers table must include host_customer_test_api_token for mobile app authentication.');
        }

        $token = Str::random(60);
        $fields = [
            'host_customer_test_api_token' => hash('sha256', $token),
        ];

        if (Schema::hasColumn($user->getTable(), 'host_customer_test_api_token_expires_at')) {
            $fields['host_customer_test_api_token_expires_at'] = now()->addMonthsNoOverflow(3);
        }

        $user->forceFill($fields)->save();

        return $token;
    }

    /**
     * Browser authentication creates a cookie session only. Mobile authentication
     * additionally receives the bearer token used for host API requests.
     *
     * @return array{0: ?string, 1: ?JsonResponse}
     */
    private function requireHostAuthClient(Request $request): array
    {
        $client = strtolower(trim((string) $request->header('X-Host-Client')));

        if (! in_array($client, ['browser', 'mobile'], true)) {
            Log::warning('[host-auth] rejected request without an explicit client type', [
                'ip' => $request->ip(),
                'client_header' => $client !== '' ? $client : null,
            ]);

            return [null, response()->json([
                'success' => false,
                'message' => 'An explicit host authentication client is required.',
                'code' => 'HOST_AUTH_CLIENT_REQUIRED',
            ], 422)];
        }

        return [$client, null];
    }

    private function hostUserPayload(Model $user): array
    {
        return [
            'id' => $user->getKey(),
            'name' => $user->name ?? '',
            'email' => $user->email ?? '',
            'epass_uuid' => $user->epass_uuid ?? null,
        ];
    }

    private function findHostUserByEpassUuid(Model|string $modelClass, string $epassUuid): ?Model
    {
        /** @var class-string<Model> $modelClass */
        $instance = new $modelClass();
        $table = $instance->getTable();

        if (! Schema::hasColumn($table, 'epass_uuid')) {
            throw new \RuntimeException("Host table [{$table}] must include epass_uuid for ePass linking.");
        }

        if ($epassUuid === '') {
            return null;
        }

        $hostUser = $modelClass::query()->where('epass_uuid', $epassUuid)->first();
        return $hostUser instanceof Model ? $hostUser : null;
    }

    private function epassLinkFields(Model $hostUser, string $epassUuid): array
    {
        $table = $hostUser->getTable();

        if (! Schema::hasColumn($table, 'epass_uuid')) {
            throw new \RuntimeException("Host table [{$table}] must include epass_uuid for ePass linking.");
        }

        return ['epass_uuid' => $epassUuid];
    }

    private function hostDashboardRedirect(string $alias): \Illuminate\Http\RedirectResponse
    {
        $routeName = config("epass.dashboard_routes.$alias");

        if (! is_string($routeName) || trim($routeName) === '') {
            throw new \RuntimeException("Dashboard route is not configured for alias [$alias].");
        }

        return redirect()->route($routeName);
    }

    private function generateHostEncryptedDek(Request $request, string $emailHash): ?string
    {
        try {
            if (! $this->fieldEncryptionService->isEnabled()) {
                Log::warning('[epass:register] host field encryption disabled; encrypted_dek will be null', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'email_hash' => $emailHash]);
                return null;
            }

            $wrappedDek = $this->fieldEncryptionService->wrapDek($this->fieldEncryptionService->generateDek());
            Log::info('[epass:register] host encrypted_dek generated', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'email_hash' => $emailHash, 'wrapped_dek_length' => strlen($wrappedDek)]);
            return $wrappedDek;
        } catch (\Throwable $e) {
            Log::error('[epass:register] host encrypted_dek generation failed', ['exception' => get_class($e), 'message' => $e->getMessage(), 'ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'email_hash' => $emailHash]);
            return null;
        }
    }

    // ── Views ─────────────────────────────────────────────────────────────────

    public function showLoginForm()
    {
        if ($user = $this->completeEpassAuthCallback(request(), 'login')) {
            Auth::guard($this->hostGuardName())->login($user);
            request()->session()->regenerate();

            Log::info('[epass:auth] login callback host user logged in', [
                'action' => 'login',
                'host_user_id' => $user->getKey(),
                'guard' => $this->hostGuardName(),
            ]);

            return $this->hostDashboardRedirect(self::HOST_CALLBACK_ALIAS);
        }

        if (request()->hasSession() && request()->session()->get('epass_callback_host_model') === 'airport') {
            request()->session()->forget('epass_callback_host_model');
        }

        Log::info('[epass:auth] showLoginForm entry', ['ip' => request()->ip(), 'session_id' => request()->hasSession() ? request()->session()->getId() : null, 'web_auth' => Auth::check(), 'host_auth' => Auth::guard($this->hostGuardName())->check(), 'host_guard' => $this->hostGuardName()]);

        if (Auth::guard($this->hostGuardName())->check()) {
            return $this->hostDashboardRedirect(self::HOST_CALLBACK_ALIAS);
        }

        Log::info('[epass:auth] showLoginForm rendering guest form');
        return view('host.auth.login', [
            'loginUrl' => route('customer.auth.login-encrypted'),
            'registerUrl' => route('customer.register'),
            'publicKeyUrl' => route('customer.auth.public-key'),
            'dashboardAlias' => self::HOST_CALLBACK_ALIAS,
            'dashboardUrl' => route('customer.dashboard'),
            'title' => 'Customer Login - ePass',
            'isCustomer' => true,
        ]);
    }

    public function showRegistrationForm()
    {
        if (request()->hasSession() && request()->session()->get('epass_callback_host_model') === 'airport') {
            request()->session()->forget('epass_callback_host_model');
        }

        if ($user = $this->completeEpassAuthCallback(request(), 'register')) {
            Auth::guard($this->hostGuardName())->login($user);
            request()->session()->regenerate();

            Log::info('[epass:auth] register callback host user logged in', [
                'action' => 'register',
                'host_user_id' => $user->getKey(),
                'guard' => $this->hostGuardName(),
            ]);

            return $this->hostDashboardRedirect(self::HOST_CALLBACK_ALIAS);
        }

        Log::info('[epass:auth] showRegistrationForm entry', ['ip' => request()->ip(), 'session_id' => request()->hasSession() ? request()->session()->getId() : null, 'web_auth' => Auth::check(), 'host_auth' => Auth::guard($this->hostGuardName())->check(), 'host_guard' => $this->hostGuardName()]);

        if (Auth::guard($this->hostGuardName())->check()) {
            return $this->hostDashboardRedirect(self::HOST_CALLBACK_ALIAS);
        }

        Log::info('[epass:auth] showRegistrationForm rendering guest form');
        return view('host.auth.register', [
            'registerUrl' => route('customer.auth.register-encrypted'),
            'loginUrl' => route('customer.login'),
            'publicKeyUrl' => route('customer.auth.public-key'),
            'dashboardAlias' => self::HOST_CALLBACK_ALIAS,
            'dashboardUrl' => route('customer.dashboard'),
            'title' => 'Customer Register - ePass',
            'isCustomer' => true,
        ]);
    }

    // ── ECDH public key endpoint ──────────────────────────────────────────────

    public function loginPublicKey(): JsonResponse
    {
        try {
            Log::info('[epass:auth] login public key requested', ['ip' => request()->ip(), 'session_id' => request()->hasSession() ? request()->session()->getId() : null]);
            $publicKey = $this->ecdhService->getServerPublicKeyBase64();
            return response()->json([
                'success' => true,
                'server_public' => $publicKey,
                'public_key' => $publicKey,
                'anti_qcp' => (bool) config('epass.anti_qcp', false),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Key unavailable.'], 500);
        }
    }

    public function csrfToken(): JsonResponse
    {
        Log::info('[epass:auth] csrf token requested', ['ip' => request()->ip(), 'session_id' => request()->hasSession() ? request()->session()->getId() : null]);
        return response()->json([
            'success' => true,
            'csrf_token' => csrf_token(),
        ]);
    }

    // ── Request Decryption Helper ─────────────────────────────────────────────

    /**
     * Validate and decrypt incoming ECDH/ML-KEM encrypted request.
     *
     * @return array{0: ?array, 1: ?JsonResponse}
     */
    private function validateAndDecryptPayload(
        Request $request,
        string $logChannel,
        string $validationErrorMessage = 'Invalid encrypted request.',
        string $decryptErrorMessage = 'Unable to decrypt payload.'
    ): array {
        $validator = Validator::make($request->all(), [
            'encrypted'        => ['required', 'string'],
            'iv'               => ['required', 'string'],
            'algorithm'        => ['required', 'string'],
            'client_public'    => ['nullable', 'string'],
            'mlkem_ciphertext' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            Log::warning("[{$logChannel}] encrypted request validation failed", ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'errors' => $validator->errors()->toArray(), 'host_guard' => $this->hostGuardName()]);
            return [null, response()->json(['success' => false, 'message' => $validationErrorMessage, 'errors' => $validator->errors()], 422)];
        }

        if ($logChannel === 'epass:register') {
            Log::info('[epass:register] encrypted request validated', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'host_guard' => $this->hostGuardName()]);
        }

        try {
            $payload = $this->ecdhService->decrypt($request->only([
                'encrypted', 'iv', 'algorithm', 'client_public', 'mlkem_ciphertext',
            ]));
        } catch (\Throwable $e) {
            Log::error("[{$logChannel}] decrypt failed", ['exception' => get_class($e), 'message' => $e->getMessage(), 'ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null]);
            return [null, response()->json(['success' => false, 'message' => $decryptErrorMessage], 500)];
        }

        if (!is_array($payload)) {
            Log::warning("[{$logChannel}] invalid decrypted payload", ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'payload_type' => gettype($payload), 'payload_keys' => is_array($payload) ? array_keys($payload) : []]);
            return [null, response()->json(['success' => false, 'message' => 'Invalid encrypted payload.'], 422)];
        }

        return [$payload, null];
    }

    // ── ECDH encrypted login ──────────────────────────────────────────────────

    /**
     * POST /customer/auth/login-encrypted
     * Receives: { encrypted, iv, client_public, mlkem_ciphertext }
     * Nothing is in plaintext — email and password arrive encrypted.
     */
    public function loginEncrypted(Request $request): JsonResponse
    {
        [$hostAuthClient, $clientError] = $this->requireHostAuthClient($request);
        if ($clientError instanceof JsonResponse) {
            return $clientError;
        }

        $callbackHostModel = EpassCallbackContext::resolveHostModelAlias($request) ?? '';
        Log::info('[epass:login] request received', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'callback_host_model' => $callbackHostModel !== '' ? $callbackHostModel : null]);

        [$payload, $errorResponse] = $this->validateAndDecryptPayload($request, 'epass:login', 'Invalid encrypted login request.', 'Unable to decrypt login payload.');
        if ($errorResponse) {
            return $errorResponse;
        }

        if (empty($payload['email']) || empty($payload['password'])) {
            Log::warning('[epass:login] invalid decrypted payload', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'payload_type' => gettype($payload), 'payload_keys' => is_array($payload) ? array_keys($payload) : []]);
            return response()->json(['success' => false, 'message' => 'Invalid encrypted payload.'], 422);
        }

        $email    = strtolower(trim((string) $payload['email']));
        $password = (string) $payload['password'];
        $remember = (bool) ($payload['remember'] ?? false);
        $emailHash = substr(hash('sha256', $email), 0, 12);

        Log::info('[epass:login] payload decrypted', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'email_hash' => $emailHash, 'remember' => $remember, 'host_guard' => $this->hostGuardName()]);

        try {
            $hostUserModelClass = $this->resolveHostUserModelClass();
        } catch (\Throwable $e) {
            Log::error('[epass:login] Host auth model resolution failed', ['exception' => get_class($e), 'message' => $e->getMessage(), 'ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        Log::info('[epass:login] host model resolved', ['email_hash' => $emailHash, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName()]);

        $searchEmail = $email;
        if (in_array('email', FieldEncryptionService::encryptableFields())) {
            $searchEmail = $this->fieldEncryptionService->encryptEmail($email);
        }

        $user = $hostUserModelClass::where('email', $searchEmail)->first();
        if (! $user) {
            Log::warning('[epass:login] host user not found', ['email_hash' => $emailHash, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName()]);
            return response()->json(['success' => false, 'message' => __('auth.failed')], 401);
        }

        if (isset($user->password_login_enabled) && ! $user->password_login_enabled) {
            Log::warning('[epass:login] password login disabled for host account', ['email_hash' => $emailHash, 'model' => $hostUserModelClass, 'user_id' => $user->id ?? null]);
            return response()->json(['success' => false, 'message' => 'Password login is disabled for this account. Use ePass login instead.'], 403);
        }

        $credentials = ['email' => $searchEmail, 'password' => $password];
        Log::info('[epass:login] attempting host auth', ['email_hash' => $emailHash, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName()]);

        if (! Auth::guard($this->hostGuardName())->attempt($credentials, $remember)) {
            Log::warning('[epass:login] host auth failed', ['email_hash' => $emailHash, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName()]);
            return response()->json(['success' => false, 'message' => __('auth.failed')], 401);
        }

        $user = Auth::guard($this->hostGuardName())->user();
        $request->session()->regenerate();

        $redirect = null;
        if (! empty($payload['redirect'])) {
            $redirectTo = trim((string) $payload['redirect']);
            if (str_starts_with($redirectTo, '/') && ! str_starts_with($redirectTo, '//')) {
                $redirect = $redirectTo;
            }
        }

        if (! $redirect) {
            $targetAlias = (! empty($callbackHostModel) && $callbackHostModel === self::HOST_CALLBACK_ALIAS)
                ? $callbackHostModel
                : self::HOST_CALLBACK_ALIAS;
            $redirect = EpassDashboardRouteResolver::resolve($targetAlias);
        }

        Log::info('epass.auth.login.redirect', ['host_user_auth' => true, 'user_id' => $user?->id, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName(), 'redirect' => $redirect, 'client' => $hostAuthClient]);

        $response = [
            'success'  => true,
            'redirect' => $redirect,
            'user'     => $user ? ['id' => $user->id, 'name' => $user->name ?? '', 'email' => $user->email ?? ''] : null,
        ];

        if ($hostAuthClient === 'mobile') {
            $response['token'] = $this->issueHostApiToken($user);
        }

        return response()->json($response);
    }

    // ── ECDH encrypted register ───────────────────────────────────────────────

    /**
     * POST /customer/auth/register-encrypted
     * Receives: { encrypted, iv, client_public, mlkem_ciphertext }
     * Nothing is in plaintext — name, email, password arrive encrypted.
     */
    public function registerEncrypted(Request $request): JsonResponse
    {
        [$hostAuthClient, $clientError] = $this->requireHostAuthClient($request);
        if ($clientError instanceof JsonResponse) {
            return $clientError;
        }

        $callbackHostModel = EpassCallbackContext::resolveHostModelAlias($request) ?? '';
        Log::info('route.hit', ['route' => '/customer/auth/register-encrypted', 'handler' => 'registerEncrypted', 'ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'host_guard' => $this->hostGuardName(), 'callback_host_model' => $callbackHostModel !== '' ? $callbackHostModel : null]);

        [$payload, $errorResponse] = $this->validateAndDecryptPayload($request, 'epass:register', 'Invalid encrypted register request.', 'Unable to decrypt registration payload.');
        if ($errorResponse) {
            return $errorResponse;
        }

        Log::info('[epass:register] payload decrypted', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'payload_keys' => array_keys($payload), 'host_guard' => $this->hostGuardName()]);

        $validator = Validator::make($payload, [
            'name'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'string', 'email', 'max:255'],
            'password'              => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers()->symbols()],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ], [
            'password_confirmation.same' => 'Passwords do not match.',
        ]);

        if ($validator->fails()) {
            Log::warning('[epass:register] validation failed', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'errors' => $validator->errors()->toArray()]);
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $email = strtolower(trim((string) $payload['email']));
        $name = trim((string) $payload['name']);
        $emailHash = substr(hash('sha256', $email), 0, 12);

        Log::info('[epass:register] payload normalized', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'email_hash' => $emailHash, 'name_present' => $name !== '', 'host_guard' => $this->hostGuardName()]);

        try {
            $hostUserModelClass = $this->resolveHostUserModelClass();
        } catch (\Throwable $e) {
            Log::error('[epass:register] Host auth model resolution failed', ['exception' => get_class($e), 'message' => $e->getMessage(), 'ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        Log::info('[epass:register] host model resolved', ['email_hash' => $emailHash, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName()]);

        $searchEmail = $email;
        if (in_array('email', FieldEncryptionService::encryptableFields())) {
            $svc = app(FieldEncryptionService::class);
            $searchEmail = $svc->encryptEmail($email);
        }

        if ($hostUserModelClass::where('email', $searchEmail)->exists()) {
            Log::warning('[epass:register] host email already exists', ['email_hash' => $emailHash, 'model' => $hostUserModelClass]);
            return response()->json(['success' => false, 'message' => 'The email has already been taken.', 'errors' => ['email' => ['The email has already been taken.']]], 422);
        }

        try {
            $hostPrototype = new $hostUserModelClass();
            $hostTable = $hostPrototype->getTable();

            $attributes = [
                'name'     => trim((string) $payload['name']),
                'email'    => $email,
                'password' => Hash::make((string) $payload['password']),
            ];

            if (Schema::hasColumn($hostTable, 'role')) {
                $attributes['role'] = 'customer';
            }
            if (Schema::hasColumn($hostTable, 'password_login_enabled')) {
                $attributes['password_login_enabled'] = true;
            }
            if (Schema::hasColumn($hostTable, 'portal_access_enabled')) {
                $attributes['portal_access_enabled'] = true;
            }
            if (Schema::hasColumn($hostTable, 'email_verified_at')) {
                $attributes['email_verified_at'] = now();
            }

            $wrappedDek = $this->generateHostEncryptedDek($request, $emailHash);
            if ($wrappedDek !== null && Schema::hasColumn($hostTable, 'encrypted_dek')) {
                $attributes['encrypted_dek'] = $wrappedDek;
            }

            $user = new $hostUserModelClass();
            $user->forceFill($attributes);
            $user->save();

            Log::info('[epass:register] host user created', ['user_id' => $user->id, 'model' => $hostUserModelClass, 'table' => $hostTable, 'email_hash' => $emailHash, 'encrypted_dek_present' => !empty($user->encrypted_dek)]);
        } catch (\Throwable $e) {
            Log::error('[epass:register] Host user creation failed', ['exception' => get_class($e), 'message' => $e->getMessage(), 'model' => $hostUserModelClass ?? null, 'email_hash' => $emailHash ?? null, 'ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null]);
            return response()->json(['success' => false, 'message' => 'Registration failed. Please try again.'], 500);
        }

        Auth::guard($this->hostGuardName())->login($user);
        $request->session()->regenerate();

        Log::info('[epass:register] registration successful', ['user_id' => $user->id, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName()]);

        $targetAlias = (! empty($callbackHostModel) && $callbackHostModel === self::HOST_CALLBACK_ALIAS)
            ? $callbackHostModel
            : self::HOST_CALLBACK_ALIAS;
        $redirect = EpassDashboardRouteResolver::resolve($targetAlias);

        Log::info('[epass:register] redirect resolved', ['host_user_auth' => true, 'user_id' => $user->id, 'model' => $hostUserModelClass, 'guard' => $this->hostGuardName(), 'email_hash' => $emailHash, 'redirect' => $redirect, 'client' => $hostAuthClient]);

        $response = [
            'success'  => true,
            'redirect' => $redirect,
            'user'     => [
                'id'    => $user->id,
                'name'  => $user->name ?? '',
                'email' => $user->email ?? '',
            ],
        ];

        if ($hostAuthClient === 'mobile') {
            $response['token'] = $this->issueHostApiToken($user);
        }

        return response()->json($response);
    }


    /**
     * POST /host/account/security/toggle-password-login-encrypted
     *
     * Toggles whether traditional password login is allowed or disabled for this account
     * ($user->password_login_enabled = true|false).
     *
     * Purpose: Passwordless toggle mode. Allows users to disable standard email/password
     * authentication so that only ePass QR authentication is permitted going forward.
     * Requires a linked passport before password login can be disabled.
     */
    public function updatePasswordLoginEncrypted(Request $request): JsonResponse
    {
        Log::info('[epass:password-login] request received', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'host_guard' => $this->hostGuardName()]);

        [$payload, $errorResponse] = $this->validateAndDecryptPayload($request, 'epass:password-login', 'Invalid encrypted request.', 'Unable to decrypt payload.');
        if ($errorResponse) {
            return $errorResponse;
        }

        if (!array_key_exists('password_login_enabled', $payload)) {
            Log::warning('[epass:password-login] invalid decrypted payload', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null, 'payload_type' => gettype($payload), 'payload_keys' => is_array($payload) ? array_keys($payload) : []]);
            return response()->json(['success' => false, 'message' => 'Invalid encrypted payload.'], 422);
        }

        $user = Auth::guard($this->hostGuardName())->user();
        if (! $user) {
            Log::warning('[epass:password-login] host user not authenticated', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? $request->session()->getId() : null]);
            return response()->json(['success' => false, 'message' => 'Authenticated ePass account not found.'], 401);
        }

        if (method_exists($user, 'canDisablePasswordLogin') && ! $user->canDisablePasswordLogin()) {
            Log::warning('[epass:password-login] host user cannot disable password login', ['user_id' => $user->id ?? null, 'model' => $user::class]);
            return response()->json(['success' => false, 'message' => 'Link your passport before changing password login settings.'], 409);
        }

        $user->password_login_enabled = (bool) $payload['password_login_enabled'];
        $user->save();

        Log::info('[epass:password-login] updated', ['user_id' => $user->id ?? null, 'model' => $user::class, 'password_login_enabled' => (bool) $user->password_login_enabled]);

        return response()->json([
            'success' => true,
            'password_login_enabled' => (bool) $user->password_login_enabled,
        ]);
    }

    // ── Change Password ───────────────────────────────────────────────────────

    /**
     * POST /host/account/security/change-password-encrypted
     *
     * Authenticated In-Session Operation (Change Password).
     *
     * Purpose: Account password reset/change.
     * Security Requirement: Relies strictly on the active authenticated user ($user = Auth::user()).
     * Does NOT use or require callback_host_model because the user is already authenticated.
     * Requires a linked passport ($user->epass_uuid) and a fresh ePass QR scan verification.
     *
     * Nothing is in plaintext — all fields arrive ECDH-encrypted.
     */
    public function changePasswordEncrypted(Request $request): JsonResponse
    {
        Log::info('[epass:change-password] host request received', ['ip' => $request->ip(), 'session_id' => $request->hasSession() ? request()->session()->getId() : null, 'host_guard' => $this->hostGuardName(), 'input_keys' => array_keys($request->all())]);

        [$payload, $errorResponse] = $this->validateAndDecryptPayload($request, 'epass:change-password', 'Invalid encrypted request.', 'Unable to decrypt payload.');
        if ($errorResponse) {
            return $errorResponse;
        }

        $user = Auth::guard($this->hostGuardName())->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Authenticated host account not found.'], 401);
        }

        if (empty($user->epass_uuid)) {
            return response()->json([
                'success' => false,
                'message' => 'Link your passport before changing your password with ePass.',
            ], 409);
        }

        if (! $this->hasFreshPasswordChangeVerification($request, $user)) {
            $verifiedUuid = $request->session()->get('epass_verified_epass_uuid') ?? $request->session()->get('epass_verified_verified_epass_uuid');
            $verifiedAt = (int) ($request->session()->get('epass_verified_at') ?? $request->session()->get('epass_verified_verified_at') ?? 0);
            Log::warning('[epass:change-password] missing fresh ePass verification', [
                'host_user_id' => $user->id ?? null,
                'host_epass_uuid' => $user->epass_uuid ?? null,
                'verified_epass_uuid' => $verifiedUuid,
                'verified_at' => $verifiedAt,
            ]);
            return response()->json(['success' => false, 'message' => 'Fresh ePass verification is required before changing your password.'], 403);
        }

        $passwordValidator = Validator::make($payload, [
            'new_password' => [
                'required',
                'string',
                Password::min(8)->letters()->mixedCase()->numbers()->symbols(),
            ],
            'new_password_confirmation' => ['required', 'string', 'same:new_password'],
        ], [
            'new_password_confirmation.same' => 'Passwords do not match.',
        ]);

        if ($passwordValidator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $passwordValidator->errors()->first(),
                'errors' => $passwordValidator->errors(),
            ], 422);
        }

        $user->password = Hash::make((string) $payload['new_password']);
        $user->save();
        $this->clearPasswordChangeVerification($request);

        Log::info('[epass:change-password] host password updated', ['host_user_id' => $user->id ?? null, 'host_guard' => $this->hostGuardName()]);

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
        ]);
    }

    private function hasFreshPasswordChangeVerification(Request $request, Model $user): bool
    {
        return EpassAuthContext::hasFreshStepUp($request, 'verified', $user->epass_uuid, self::PASSWORD_CHANGE_VERIFICATION_TTL);
    }

    private function clearPasswordChangeVerification(Request $request): void
    {
        EpassAuthContext::clearStepUp($request, 'verified');
    }
}
