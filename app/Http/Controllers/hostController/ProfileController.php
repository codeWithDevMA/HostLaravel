<?php

namespace App\Http\Controllers\hostController;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerDashboardController;
use App\Http\Controllers\DeveloperDashboardController;
use App\Models\Customer;
use App\Models\User as HostUser;
use App\Services\FieldEncryptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use App\Services\WebLoginEcdhService as HostWebLoginEcdhService;
use Ghazali\EPassPackage\Support\EpassCallbackContext;
use Ghazali\EPassPackage\Support\CallbackHostModelResolver;
use Ghazali\EPassPackage\Services\PassportAccountService;
use Ghazali\EPassPackage\Services\PassportDecryptionService;
use Ghazali\EPassPackage\Services\MobileDirectPassportFlowService;
use Ghazali\EPassPackage\Exceptions\PassportAccountException;
use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\EPassPackage\Traits\HandlesHostDashboardActions;

class ProfileController extends Controller
{
    use HandlesHostDashboardActions;

    public function __construct(
        private readonly HostWebLoginEcdhService $hostWebLoginEcdhService,
        private readonly PassportAccountService $passportAccountService,
        private readonly PassportDecryptionService $passportDecryptionService,
        private readonly MobileDirectPassportFlowService $mobileDirectPassportFlowService,
        private readonly FieldEncryptionService $fieldEncryptionService,
    ) {}

    private function resolveHostUser($authUser): mixed
    {
        if ($authUser instanceof \Illuminate\Database\Eloquent\Model && ! $authUser instanceof EpassUser) {
            return $authUser;
        }

        $hostModelClass = config('auth.providers.' . config('auth.guards.' . config('auth.defaults.guard', 'web') . '.provider', 'users') . '.model', HostUser::class);
        if (!is_string($hostModelClass) || !class_exists($hostModelClass)) {
            $hostModelClass = HostUser::class;
        }

        // Try to resolve the host user by the package UUID first (if authUser is EpassUser).
        if ($authUser instanceof EpassUser && Schema::hasColumn((new $hostModelClass())->getTable(), 'epass_uuid')) {
            $epassUuid = trim((string) ($authUser->uuid ?? ''));
            if ($epassUuid !== '') {
                $hostUser = $hostModelClass::query()->where('epass_uuid', $epassUuid)->first();
                if ($hostUser instanceof \Illuminate\Database\Eloquent\Model) {
                    return $hostUser;
                }
            }
        }

        return new HostUser();
    }

    public function hostGuardName(): string
    {
        return HostUser::hostGuardName();
    }

    private function resolveAuthUser(Request $request)
    {
        // Token middleware resolves the host model from the bearer token and
        // installs that exact identity on the request. Prefer it over any
        // unrelated browser session guard.
        return $request->user()
            ?? Auth::guard($this->hostGuardName())->user()
            ?? Auth::user();
    }

    /**
     * Return the full profile for the authenticated user (dashboard + app).
     */
    public function show(Request $request): JsonResponse
    {
        $authUser = $this->resolveAuthUser($request);
        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        $user = $this->resolveHostUser($authUser);

        $epassUser = null;
        if (!empty($user->epass_uuid)) {
            $epassUser = EpassUser::query()->where('uuid', $user->epass_uuid)->first();
            if ($epassUser instanceof EpassUser) {
                if ($user instanceof Customer) {
                    CustomerDashboardController::validateAccess($epassUser);
                } else {
                    DeveloperDashboardController::validateAccess($epassUser);
                }
            }
        }

        return response()->json([
            'success' => true,
            'profile' => $this->fullProfilePayload($user, $epassUser),
            'visibility' => $this->visibilityPayload($user),
        ]);
    }

    /**
     * Return only the publicly visible profile fields.
     */
    public function showPublic(Request $request): JsonResponse
    {
        $authUser = $request->user() ?? Auth::user();
        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        $user = $this->resolveHostUser($authUser);

        return response()->json([
            'success' => true,
            'profile' => $user->visibleProfilePayload(),
        ]);
    }

    /**
     * Update editable profile fields.
     */
    public function update(Request $request): JsonResponse
    {
        $authUser = $request->user() ?? Auth::user();
        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        $user = $this->resolveHostUser($authUser);

        $data = $request->all();

        // Normalize array fields (convert string inputs like "English, French" into array)
        foreach (['languages_spoken', 'communication_preferences'] as $field) {
            if (isset($data[$field])) {
                if (is_string($data[$field])) {
                    $raw = trim($data[$field]);
                    if ($raw === '') {
                        $data[$field] = [];
                    } else {
                        $data[$field] = array_filter(array_map('trim', explode(',', $raw)));
                    }
                }
                if (is_array($data[$field])) {
                    $data[$field] = array_values(array_map(fn($item) => strtolower(trim((string)$item)), $data[$field]));
                }
            }
        }

        $rules = array_merge([
            // Allow editing email and display name
            'email'           => ['sometimes', 'nullable', 'email', 'max:255'],
            'name'            => ['sometimes', 'nullable', 'string', 'max:255'],
            'face_image'      => ['sometimes', 'nullable', 'image', 'mimes:jpeg,png,jpg,gif', 'max:2048'],
            'face_image_path' => ['sometimes', 'nullable', 'string', 'max:500'],
        ], HostUser::epassProfileValidationRules());

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        if (array_key_exists('email', $data) && is_string($data['email']) && trim($data['email']) !== '') {
            $emailForLookup = $this->fieldEncryptionService->isEnabled()
                ? $this->fieldEncryptionService->encryptEmail($data['email'])
                : $data['email'];
            $emailAlreadyOwned = $user::query()
                ->where('email', $emailForLookup)
                ->whereKeyNot($user->getKey())
                ->exists();

            if ($emailAlreadyOwned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed.',
                    'errors' => ['email' => ['The email has already been taken.']],
                ], 422);
            }
        }

        // Handle file upload
        if ($request->hasFile('face_image')) {
            $file = $request->file('face_image');
            $path = $file->store('profiles', 'public');
            $data['face_image_path'] = $path;
        }

        // Only include keys that were actually sent in the request.
        $updates = [];
        $fillable = $user->getFillable();

        foreach ($data as $key => $value) {
            if (in_array($key, $fillable)) {
                // Convert empty strings to null
                $updates[$key] = (is_string($value) && trim($value) === '') ? null : $value;
            }
        }

        if (!empty($updates)) {
            try {
                $user->forceFill($updates)->save();
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                Log::warning('[epass:profile-update] unique host field conflict', [
                    'host_user_id' => $user->getKey(),
                    'host_user_class' => get_class($user),
                    'email_submitted' => array_key_exists('email', $updates),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed.',
                    'errors' => ['email' => ['The email has already been taken.']],
                ], 422);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'profile' => $this->fullProfilePayload($user->fresh()),
        ]);
    }

    /**
     * Toggle visibility of one or more fields.
     */
    public function updateVisibility(Request $request): JsonResponse
    {
        $authUser = $request->user() ?? Auth::user();
        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        $user = $this->resolveHostUser($authUser);

        $rules = HostUser::epassVisibilityValidationRules();

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        if (!empty($data)) {
            $user->forceFill($data)->save();
        }

        return response()->json([
            'success'    => true,
            'message'    => 'Visibility preferences updated.',
            'visibility' => $this->visibilityPayload($user->fresh()),
        ]);
    }

    /**
     * Update the password login toggle securely using ECDH.
     */
    public function updatePasswordLoginEncrypted(Request $request): JsonResponse
    {
        Log::info('[epass:profile-password-login] request received', [
            'ip' => $request->ip(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'has_bearer_token' => (bool) $request->bearerToken(),
            'input_keys' => array_keys($request->all()),
        ]);

        $validator = Validator::make($request->all(), [
            'encrypted'        => ['required', 'string'],
            'iv'               => ['required', 'string'],
            'algorithm'        => ['required', 'string'],
            'client_public'    => ['nullable', 'string'],
            'mlkem_ciphertext' => ['nullable', 'string'],
        ]);
        if ($validator->fails()) {
            Log::warning('[epass:profile-password-login] request validation failed', [
                'ip' => $request->ip(),
                'session_id' => $request->hasSession() ? $request->session()->getId() : null,
                'errors' => $validator->errors()->toArray(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid encrypted request.',
                'errors' => $validator->errors(),
            ], 422);
        }

        Log::info('[epass:profile-password-login] request validated', [
            'ip' => $request->ip(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'encrypted_length' => strlen((string) $request->input('encrypted', '')),
            'iv_length' => strlen((string) $request->input('iv', '')),
            'algorithm' => (string) $request->input('algorithm', ''),
            'client_public_length' => strlen((string) $request->input('client_public', '')),
            'mlkem_ciphertext_length' => strlen((string) $request->input('mlkem_ciphertext', '')),
        ]);

        $payload = $this->hostWebLoginEcdhService->decrypt($request->only([
            'encrypted',
            'iv',
            'algorithm',
            'client_public',
            'mlkem_ciphertext',
        ]));
        Log::info('[epass:profile-password-login] decrypt completed', [
            'ip' => $request->ip(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'payload_type' => gettype($payload),
            'payload_keys' => is_array($payload) ? array_keys($payload) : [],
        ]);
        if (!is_array($payload) || !array_key_exists('password_login_enabled', $payload)) {
            Log::warning('[epass:profile-password-login] invalid decrypted payload', [
                'ip' => $request->ip(),
                'session_id' => $request->hasSession() ? $request->session()->getId() : null,
                'payload_type' => gettype($payload),
                'payload_keys' => is_array($payload) ? array_keys($payload) : [],
            ]);

            return response()->json(['success' => false, 'message' => 'Invalid encrypted payload.'], 422);
        }

        $authUser = $request->user() ?? Auth::user();
        if (!$authUser) {
            Log::warning('[epass:profile-password-login] unauthenticated request', [
                'ip' => $request->ip(),
                'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            ]);

            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        $user = $this->resolveHostUser($authUser);

        Log::info('[epass:profile-password-login] host user resolved', [
            'auth_user_class' => get_class($authUser),
            'auth_user_id' => $authUser->id ?? null,
            'host_user_class' => get_class($user),
            'host_user_id' => $user->id ?? null,
            'host_user_exists' => $user->exists ?? null,
            'host_user_epass_uuid' => $user->epass_uuid ?? null,
            'host_table' => $user->getTable(),
            'current_password_login_enabled' => $user->password_login_enabled ?? null,
        ]);

        if (!$user->canDisablePasswordLogin()) {
            Log::warning('[epass:profile-password-login] password login change denied by model policy', [
                'host_user_id' => $user->id ?? null,
                'host_user_class' => get_class($user),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Link your passport before changing password login settings.',
            ], 409);
        }

        $newState = (bool) $payload['password_login_enabled'];
        Log::info('[epass:profile-password-login] applying password login update', [
            'host_user_id' => $user->id ?? null,
            'previous_password_login_enabled' => $user->password_login_enabled ?? null,
            'new_password_login_enabled' => $newState,
        ]);

        $user->password_login_enabled = $newState;
        $saved = $user->save();

        Log::info('[epass:profile-password-login] save completed', [
            'saved' => $saved,
            'host_user_id' => $user->id ?? null,
            'stored_password_login_enabled' => $user->password_login_enabled,
            'was_changed' => $user->wasChanged('password_login_enabled'),
        ]);

        return response()->json([
            'success' => true,
            'password_login_enabled' => (bool) $user->password_login_enabled,
        ]);
    }

    /**
     * Change password securely using ECDH.
     *
     * API counterpart of the web-only route in AuthController.
     * The payload is X25519 + AES-256-GCM encrypted — passwords never travel as plaintext.
     * Protected by the host auth.token middleware (Bearer token, no CSRF needed).
     */
     //notice this function is too long we can use intent and reduce the code
    public function changePasswordEncrypted(Request $request): JsonResponse
    {
        Log::info('[epass:change-password] request received', [
            'ip' => $request->ip(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'has_bearer_token' => (bool) $request->bearerToken(),
            'input_keys' => array_keys($request->all()),
        ]);

        $validator = Validator::make($request->all(), [
            'encrypted'        => ['required', 'string'],
            'iv'               => ['required', 'string'],
            'algorithm'        => ['required', 'string'],
            'client_public'    => ['nullable', 'string'],
            'mlkem_ciphertext' => ['nullable', 'string'],
        ]);
        if ($validator->fails()) {
            Log::warning('[epass:change-password] request validation failed', [
                'ip' => $request->ip(),
                'session_id' => $request->hasSession() ? $request->session()->getId() : null,
                'errors' => $validator->errors()->toArray(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid encrypted request.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $payload = $this->hostWebLoginEcdhService->decrypt($request->only([
            'encrypted',
            'iv',
            'algorithm',
            'client_public',
            'mlkem_ciphertext',
        ]));
        if (!is_array($payload)) {
            Log::warning('[epass:change-password] host payload decryption failed', [
                'ip' => $request->ip(),
                'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            ]);

            return response()->json(['success' => false, 'message' => 'Invalid encrypted payload.'], 422);
        }

        // The host payload contains the password and either a one-time server
        // grant (direct mobile path) or the legacy encrypted passport envelope.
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
                'errors'  => $passwordValidator->errors(),
            ], 422);
        }

        $authUser = $request->user() ?? Auth::user();
        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }
        $user = $this->resolveHostUser($authUser);

        $completionGrant = trim((string) ($payload['completion_grant'] ?? ''));
        if ($completionGrant !== '') {
            $grant = $this->mobileDirectPassportFlowService->consumeGrant($completionGrant, 'verify_passport');
            if ($grant === null || !hash_equals(trim((string) ($user->epass_uuid ?? '')), $grant['epass_uuid'])) {
                return response()->json(['success' => false, 'message' => 'Passport verification is invalid or expired.'], 422);
            }
        } else {
            $passportPayload = $payload['passport'] ?? null;
            if (!is_array($passportPayload)) {
                return response()->json(['success' => false, 'message' => 'Passport verification is required.'], 422);
            }
            $decryptedPassport = $this->passportDecryptionService->decrypt($passportPayload);
            if (!is_array($decryptedPassport)) {
                return response()->json(['success' => false, 'message' => 'Failed to decrypt passport payload.'], 422);
            }

            $epassUser = $this->resolveEpassPassport(
                decryptedPassport: $decryptedPassport,
                action: 'verify',
                hostUser: $user,
                service: $this->passportAccountService,
            );
            if ($epassUser instanceof JsonResponse) {
                return $epassUser;
            }
        }

        $user->password = Hash::make((string) $payload['new_password']);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
        ]);
    }
//notice this function linkPassportFromApp is too long we can use intent and reduce the code
    public function linkPassportFromApp(Request $request): JsonResponse
    {
        Log::info('[epass:app-profile-link] request received', [
            'ip' => $request->ip(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'has_bearer_token' => (bool) $request->bearerToken(),
            'input_keys' => array_keys($request->all()),
        ]);

        $validator = Validator::make($request->all(), [
            'encrypted' => ['required', 'string'],
            'iv' => ['required_without:gcmNonce', 'string'],
            'gcmNonce' => ['required_without:iv', 'string'],
        ]);

        if ($validator->fails()) {
            Log::warning('[epass:app-profile-link] request validation failed', [
                'errors' => $validator->errors()->toArray(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Encrypted passport payload is required.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $authUser = $request->user() ?? Auth::user();
        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $user = $this->resolveHostUser($authUser);
        if (!$user->exists) {
            Log::warning('[epass:app-profile-link] host user could not be resolved', [
                'auth_user_class' => is_object($authUser) ? get_class($authUser) : gettype($authUser),
                'auth_user_id' => is_object($authUser) ? ($authUser->id ?? null) : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Authenticated host account was not found.',
            ], 401);
        }

        $hostPayload = $this->hostWebLoginEcdhService->decrypt($request->only([
            'encrypted', 'iv', 'gcmNonce', 'algorithm', 'client_public', 'mlkem_ciphertext',
        ]));
        $completionGrant = is_array($hostPayload)
            ? trim((string) ($hostPayload['completion_grant'] ?? ''))
            : '';
        if ($completionGrant !== '') {
            $grant = $this->mobileDirectPassportFlowService->consumeGrant($completionGrant, 'link');
            if ($grant === null) {
                return response()->json(['success' => false, 'message' => 'Passport verification is invalid or expired.'], 422);
            }
            $epassUuid = $grant['epass_uuid'];

            if ($user instanceof \App\Models\AirportTraveler) {
                $epassUser = EpassUser::query()->whereKey($epassUuid)->firstOrFail();
                $user->linkFromEpassUser($epassUser);

                return response()->json([
                    'success' => true,
                    'message' => 'Biometric passport verified and delivered to Airport Gate.',
                    'user' => EpassCallbackContext::userPayload($epassUuid, true),
                ]);
            }

            $bindingError = $this->bindEpassUuidToHostUser($user, $epassUuid);
            if ($bindingError instanceof JsonResponse) {
                return $bindingError;
            }
            return response()->json([
                'success' => true,
                'message' => 'Passport linked to your account successfully.',
                'user' => EpassCallbackContext::userPayload($epassUuid, true),
            ]);
        }

        $decryptedPassport = $this->passportDecryptionService->decrypt($request->all());
        if (!is_array($decryptedPassport)) {
            return response()->json(['success' => false, 'message' => 'Failed to decrypt passport payload.'], 422);
        }

        /*KeyPoint:DocExplanation::link
         * resolveEpassPassport (link mode) verifies ePass ownership, checks for duplicate host
         * owners, and saves epass_uuid to the host row — all delegated to the package trait.
         */
        $epassUser = $this->resolveEpassPassport(
            decryptedPassport: $decryptedPassport,
            action: 'link',
            hostUser: $user,
            service: $this->passportAccountService,
        );

        if ($epassUser instanceof JsonResponse) {
            return $epassUser;
        }

        $epassUuid = (string) ($epassUser->uuid ?? $epassUser->getKey());

        return response()->json([
            'success' => true,
            'message' => 'Passport linked to your account successfully.',
            'user'    => EpassCallbackContext::userPayload($epassUuid, true),
        ]);
    }

    public function destroyAccount(Request $request): JsonResponse
    {
        $request->validate([
            'encrypted'        => ['required', 'string'],
            'iv'               => ['required', 'string'],
            'algorithm'        => ['required', 'string'],
            'client_public'    => ['nullable', 'string'],
            'mlkem_ciphertext' => ['nullable', 'string'],
        ]);

        $payload = $this->hostWebLoginEcdhService->decrypt($request->only([
            'encrypted',
            'iv',
            'algorithm',
            'client_public',
            'mlkem_ciphertext',
        ]));
        if (!is_array($payload)) {
            return response()->json(['success' => false, 'message' => 'Invalid encrypted payload.'], 422);
        }

        $validated = Validator::make($payload, [
            'delete_confirmation' => ['required', 'in:DELETE'],
        ], [
            'delete_confirmation.in' => 'Type DELETE exactly to confirm account deletion.',
        ])->validate();

        $authUser = $this->resolveAuthUser($request);

        if (!$authUser) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        // Host-owned web auth uses the application's own user session.
        // When a QR flow created a linked host row, we remove it too so no orphan remains.
        $fallbackUrl = \Illuminate\Support\Facades\Route::has('host.login')
            ? route('host.login')
            : url('/host/login');

        // 1. Teardown package session, ePass contexts, guards, and package-owned EpassUser
        $this->teardownEpassAccountSession($request, $authUser);

        // 2. Delete host user model (host application data)
        if ($authUser instanceof \Illuminate\Database\Eloquent\Model && $authUser->exists) {
            $table = $authUser->getTable();
            $fields = ['remember_token' => null];
            if (Schema::hasColumn($table, 'host_test_api_token')) {
                $fields['host_test_api_token'] = null;
            }
            if (Schema::hasColumn($table, 'host_test_api_token_expires_at')) {
                $fields['host_test_api_token_expires_at'] = null;
            }
            $authUser->forceFill($fields)->save();
            $authUser->delete();
        }

        return response()->json([
            'success'  => true,
            'message'  => 'Your account was deleted successfully.',
            'redirect' => $fallbackUrl,
        ]);
    }

    private function fullProfilePayload($user, ?EpassUser $epassUser = null): array
    {
        $passportFullName = trim((string) (($epassUser?->given_names ?? '') . ' ' . ($epassUser?->surname ?? '')));
        if ($passportFullName === '') {
            $passportFullName = $user->passport_full_name ?? '';
        }

        // NOTE: You don't need to send the full passport/user object or sensitive profile attributes; you only need to send epass_uuid.
        // Sending full passport data here is done for testing/demo purposes.
        // If you are required to send sensitive passport data over APIs, ensure you encrypt the data
        // and decrypt it securely on the client side.
        return [
            // Passport (read-only)
            'epass_uuid'                 => $user->epass_uuid ?? $epassUser?->uuid,
            'epass_registered_at'        => $user->epass_registered_at,
            'name'                       => $user->name,
            'passport_full_name'         => $passportFullName,
            'passport_surname'           => $epassUser?->surname ?? $user->passport_surname,
            'passport_given_names'       => $epassUser?->given_names ?? $user->passport_given_names,
            'passport_gender'            => $epassUser?->gender ?? $user->passport_gender,
            'passport_nationality'       => $epassUser?->nationality ?? $user->passport_nationality,
            'passport_place_of_birth'    => $epassUser?->place_of_birth ?? $user->place_of_birth,
            'passport_birth_date'        => optional($epassUser?->birth_date ?? $user->passport_birth_date)->toDateString(),
            'passport_current_expiry_date' => optional($epassUser?->current_expiry_date ?? $user->passport_current_expiry_date)->toDateString(),
            'current_expiry_date'        => optional($epassUser?->current_expiry_date ?? $user->current_expiry_date)->toDateString(),
            'face_image_path'            => $user->face_image_path ?? $epassUser?->face_image_path,

            'password_login_enabled'     => (bool) $user->password_login_enabled,

            // User-editable
            'email'                      => $user->email,
            'phone_number'               => $user->phone_number,
            'address_line'               => $user->address_line,
            'address_city'               => $user->address_city,
            'address_country'            => $user->address_country,
            'address_postal_code'        => $user->address_postal_code,
            'occupation'                 => $user->occupation,
            'marital_status'             => $user->marital_status,
            'languages_spoken'           => $user->languages_spoken ?? [],
            'emergency_contact_name'     => $user->emergency_contact_name,
            'emergency_contact_relationship' => $user->emergency_contact_relationship,
            'emergency_contact_phone'    => $user->emergency_contact_phone,
            'timezone'                   => $user->timezone,
            'preferred_language'         => $user->preferred_language,
            'communication_preferences'  => $user->communication_preferences ?? [],
        ];
    }

    private function visibilityPayload($user): array
    {
        return [
            'email_visible'                        => (bool) $user->email_visible,
            'phone_number_visible'                 => (bool) $user->phone_number_visible,
            'address_line_visible'                 => (bool) $user->address_line_visible,
            'address_city_visible'                 => (bool) $user->address_city_visible,
            'address_country_visible'              => (bool) $user->address_country_visible,
            'address_postal_code_visible'          => (bool) $user->address_postal_code_visible,
            'address_visible'                      => (bool) $user->address_visible,
            'occupation_visible'                   => (bool) $user->occupation_visible,
            'marital_status_visible'               => (bool) $user->marital_status_visible,
            'languages_spoken_visible'             => (bool) $user->languages_spoken_visible,
            'emergency_contact_name_visible'       => (bool) $user->emergency_contact_name_visible,
            'emergency_contact_relationship_visible' => (bool) $user->emergency_contact_relationship_visible,
            'emergency_contact_phone_visible'      => (bool) $user->emergency_contact_phone_visible,
            'emergency_contact_visible'            => (bool) $user->emergency_contact_visible,
            'timezone_visible'                     => (bool) $user->timezone_visible,
            'preferred_language_visible'           => (bool) $user->preferred_language_visible,
            'communication_preferences_visible'    => (bool) $user->communication_preferences_visible,
            'profile_photo_visible'                => (bool) $user->profile_photo_visible,
            'full_name_visible'                    => (bool) $user->full_name_visible,
            'gender_visible'                       => (bool) $user->gender_visible,
            'nationality_visible'                  => (bool) $user->nationality_visible,
            'place_of_birth_visible'               => (bool) $user->place_of_birth_visible,
            'birth_date_visible'                   => (bool) $user->birth_date_visible,
            'expiry_date_visible'                  => (bool) $user->expiry_date_visible,
        ];
    }
}
