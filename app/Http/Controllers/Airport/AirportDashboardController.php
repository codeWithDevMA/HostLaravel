<?php

namespace App\Http\Controllers\Airport;

use App\Http\Controllers\Controller;
use App\Models\AirportTraveler;
use App\Models\AirportVisa;
use App\Traits\HandlesAirportAuth;
use Ghazali\EPassPackage\Exceptions\AirportEvidenceException;
use Ghazali\EPassPackage\Exceptions\AirportModeConfigurationException;
use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\EPassPackage\Services\AirportLdsEvidenceService;
use Ghazali\EPassPackage\Support\ClientIpResolver;
use Ghazali\EPassPackage\Traits\HandlesEpassProtocol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

class AirportDashboardController extends Controller
{
    use HandlesEpassProtocol;
    use HandlesAirportAuth;

    public const GATE_QR_PREFIX = 'EPGATE:';
    private const GATE_TOKEN_TTL_SECONDS = 300;

    /**
     * Main Airport Mode Dashboard Gateway.
     * Displays a one-time Airport Gate token QR for the traveler's mobile app
     * instead of embedding Start Linking directly on this terminal screen.
     */
    public function index(Request $request)
    {
        if ($this->isEpassProtocolIntent($request)) {
            return $this->handleEpassProtocolIntent($request);
        }

        $this->enforceAirportTerminalIp($request);

        if ($request->hasSession() && $request->session()->get('epass_callback_host_model') === 'airport') {
            $request->session()->forget('epass_callback_host_model');
        }

        $traveler = $this->resolveOrCreateTraveler($request);

        if ($updatedTraveler = $this->handleAirportPassportLink($request, $traveler)) {
            $traveler = $updatedTraveler;
        }

        $epassUser = !empty($traveler->epass_uuid)
            ? EpassUser::query()->whereKey($traveler->epass_uuid)->first()
            : null;

        $visas = $traveler->visas_pulled ? ($traveler->visas ?? []) : [];
        if (empty($visas) && $traveler->visas_pulled) {
            $visas = AirportVisa::where('country', 'Moon')->get()->toArray();
        }

        $gateQrPayload = null;
        if (empty($traveler->epass_uuid)) {
            if ($traveler->gate_token_status !== AirportTraveler::GATE_STATUS_CLAIMED || $traveler->isGateTokenExpired()) {
                $gateQrPayload = $this->issueGateToken($traveler, $request);
                $traveler->refresh();
            }
        }

        return view('airport.mode', [
            'authUser' => Auth::guard('web')->user() ?? Auth::guard('customer')->user() ?? Auth::user(),
            'traveler' => $traveler,
            'epassUser' => $epassUser,
            'passportLinked' => !empty($traveler->epass_uuid),
            'visas' => $visas,
            'gateQrPayload' => $gateQrPayload,
            'gateTokenStatus' => $traveler->gate_token_status,
        ]);
    }

    /**
     * Poll endpoint for /airport/mode agent UI to track gate token & passport link progress.
     */
    public function gateTokenStatus(Request $request): JsonResponse
    {
        $this->enforceAirportTerminalIp($request);
        $traveler = $this->resolveActiveTraveler($request);

        if (!$traveler) {
            return response()->json([
                'success' => true,
                'passport_linked' => false,
                'token_status' => null,
            ]);
        }

        $status = $traveler->gate_token_status;
        if (in_array($status, [AirportTraveler::GATE_STATUS_ISSUED, AirportTraveler::GATE_STATUS_CLAIMED], true) && $traveler->isGateTokenExpired()) {
            $status = 'expired';
        }

        return response()->json([
            'success' => true,
            'passport_linked' => !empty($traveler->epass_uuid),
            'token_status' => $status,
        ]);
    }

    /**
     * Revoke any previous gate token and generate a fresh one-time Gate QR.
     */
    public function refreshGateToken(Request $request): JsonResponse
    {
        $this->enforceAirportTerminalIp($request);
        $traveler = $this->resolveActiveTraveler($request);

        if (!$traveler) {
            return response()->json(['success' => false, 'message' => 'No active traveler session found.'], 404);
        }

        if (!empty($traveler->epass_uuid)) {
            return response()->json(['success' => false, 'message' => 'Passport is already linked for this traveler.'], 409);
        }

        return response()->json([
            'success' => true,
            'status' => AirportTraveler::GATE_STATUS_ISSUED,
            'qr_payload' => $this->issueGateToken($traveler, $request),
        ]);
    }

    /**
     * Mobile App API: claim a one-time Gate token scanned from EPGATE:<token>.
     * Atomically moves issued -> claimed and returns a Bearer claim_secret scoped to this phone IP.
     */
    public function claimGateToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cement_token' => ['required', 'string', 'regex:/^[0-9a-fA-F]{48}$/'],
        ]);

        $tokenHash = hash('sha256', strtolower(trim($validated['cement_token'])));
        $clientIp = ClientIpResolver::resolve($request);

        return DB::transaction(function () use ($tokenHash, $clientIp): JsonResponse {
            $traveler = AirportTraveler::query()
                ->where('gate_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (!$traveler) {
                return response()->json([
                    'success' => false,
                    'code' => 'GATE_TOKEN_NOT_FOUND',
                    'message' => 'Airport Gate QR token was not recognized.',
                ], 404);
            }

            if ($traveler->gate_token_status === AirportTraveler::GATE_STATUS_REVOKED) {
                return response()->json([
                    'success' => false,
                    'code' => 'GATE_TOKEN_REVOKED',
                    'message' => 'This Airport Gate QR has been revoked. Scan the latest QR at the gate.',
                ], 410);
            }

            if ($traveler->gate_token_status !== AirportTraveler::GATE_STATUS_ISSUED) {
                return response()->json([
                    'success' => false,
                    'code' => 'GATE_TOKEN_ALREADY_CLAIMED',
                    'message' => 'This Airport Gate QR has already been scanned. Ask the gate agent for a new QR.',
                ], 409);
            }

            if ($traveler->isGateTokenExpired()) {
                return response()->json([
                    'success' => false,
                    'code' => 'GATE_TOKEN_EXPIRED',
                    'message' => 'This Airport Gate QR has expired. Ask the gate agent to refresh the QR.',
                ], 410);
            }

            if (!empty($traveler->epass_uuid) || in_array($traveler->onboarding_status, ['ready_for_onboarding', 'boarded'], true)) {
                return response()->json([
                    'success' => false,
                    'code' => 'GATE_TRAVELER_UNAVAILABLE',
                    'message' => 'This traveler session is already linked or closed.',
                ], 409);
            }

            $claimSecret = bin2hex(random_bytes(32));
            $traveler->forceFill([
                'gate_claim_secret_hash' => hash('sha256', $claimSecret),
                'gate_token_status' => AirportTraveler::GATE_STATUS_CLAIMED,
                'gate_claimed_ip' => $clientIp,
            ])->save();

            return response()->json([
                'success' => true,
                'message' => 'Gate QR accepted. Start ePass linking on your phone.',
                'claim_secret' => $claimSecret,
                'traveler' => [
                    'flight_number' => $traveler->flight_number,
                    'destination' => $traveler->destination,
                    'gate' => $traveler->gate,
                ],
            ]);
        });
    }

    /**
     * ICAO Security Object (SOD) and LDS Evidence Verification.
     */
    public function verifySod(Request $request, AirportLdsEvidenceService $airportEvidenceService): JsonResponse
    {
        $this->enforceAirportTerminalIp($request);
        $traveler = $this->resolveActiveTraveler($request);

        if (!$traveler || empty($traveler->epass_uuid)) {
            return response()->json([
                'success' => false,
                'message' => 'No passport is linked to this traveler session. Please scan and link your passport first.',
            ], 422);
        }

        $epassUser = EpassUser::query()->whereKey($traveler->epass_uuid)->first();
        if (!$epassUser instanceof EpassUser) {
            return response()->json([
                'success' => false,
                'message' => 'Linked passport record was not found in ePass database.',
            ], 404);
        }

        try {
            $result = $airportEvidenceService->verify($epassUser);

            if (empty($result['verified'])) {
                $status = (string) ($result['status'] ?? 'invalid');
                $cscaOutcome = (string) ($result['csca_outcome'] ?? $status);
                $traveler->update([
                    'sod_verification_status' => $status,
                    'sod_details' => $result,
                ]);

                $sodSignatureValid = (bool) ($result['sod_signature_valid'] ?? false);
                $aaStatus = (string) ($result['aa_status'] ?? 'absent');
                $isCscaGap = $sodSignatureValid
                    && $aaStatus !== 'key_not_bound'
                    && in_array($cscaOutcome, ['unmatched', 'invalid'], true);

                return response()->json([
                    'success' => false,
                    'status' => $status,
                    'sod_signature_valid' => $sodSignatureValid,
                    'csca_outcome' => $cscaOutcome,
                    'csca_verified' => (bool) ($result['csca_verified'] ?? false),
                    'aa_status' => $aaStatus,
                    'issuer_country' => (string) ($result['issuer_country'] ?? ''),
                    'latest_csca_date' => $result['latest_csca_date'] ?? null,
                    'message' => $isCscaGap
                        ? ($cscaOutcome === 'unmatched'
                            ? 'EF.SOD CMS signature is valid, but no CSCA certificate is available in the trust store for this country.'
                            : 'EF.SOD CMS signature is valid, but this Document Signer certificate did not chain to the older CSCA certificate(s) in the trust store.')
                        : 'EF.SOD cryptographic signature or LDS data group hash verification failed.',
                    'verification' => $result,
                ], $isCscaGap ? 200 : 422);
            }

            $traveler->update([
                'sod_verification_status' => 'verified',
                'sod_verified_at' => now(),
                'sod_details' => $result,
            ]);

            return response()->json([
                'success' => true,
                'status' => 'verified',
                'csca_verified' => (bool) ($result['csca_verified'] ?? true),
                'issuer_country' => (string) ($result['issuer_country'] ?? ''),
                'latest_csca_date' => $result['latest_csca_date'] ?? null,
                'message' => 'ICAO Security Object (SOD) and LDS evidence verified successfully against Document Signer certificate.',
                'verification' => $result,
            ]);
        } catch (AirportModeConfigurationException $e) {
            $disabled = $e->getMessage() === 'Airport mode is disabled for this deployment.';

            return response()->json([
                'success' => false,
                'status' => 'configuration_notice',
                'message' => $disabled
                    ? 'SOD Verification Notice: Airport LDS mode is set to false in deployment configuration (EPASS_AIRPORT_MODE=false). In live airport operations with CSCA masterlist certificates, this checks the Document Signer (DS) digital signature over EF.SOD and AA/device proof.'
                    : 'Airport passport SOD verification unavailable: ' . $e->getMessage(),
                'code' => $disabled ? 'AIRPORT_MODE_DISABLED' : 'AIRPORT_MODE_CONFIGURATION_INVALID',
            ], 200);
        } catch (AirportEvidenceException $e) {
            $traveler->update([
                'sod_verification_status' => 'insufficient_evidence',
                'sod_details' => ['error' => $e->getMessage()],
            ]);

            return response()->json([
                'success' => false,
                'status' => 'insufficient_evidence',
                'message' => 'LDS Evidence Check: ' . $e->getMessage(),
            ], 200);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'SOD Verification error: ' . $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Static button endpoint: "Pull all visas available".
     */
    public function pullVisas(Request $request): JsonResponse
    {
        $this->enforceAirportTerminalIp($request);
        $traveler = $this->resolveActiveTraveler($request);

        if (!$traveler || empty($traveler->epass_uuid)) {
            return response()->json([
                'success' => false,
                'message' => 'Please complete biometric passport linking before pulling visas.',
            ], 422);
        }

        $visas = AirportVisa::where('country', 'Moon')->get()->toArray();
        if (empty($visas)) {
            $visas = [
                [
                    'country' => 'Moon',
                    'destination_code' => 'LUN-MOON',
                    'visa_number' => 'MOON-VIS-2026-90812',
                    'visa_type' => 'Space Tourism & Orbital Expedition Permit',
                    'entry_type' => 'Multiple Entry (Orbital + Surface)',
                    'status' => 'Approved',
                    'issuer' => 'United Nations Outer Space Affairs / Lunar Port Authority',
                    'issued_at' => now()->toDateString(),
                    'expires_at' => now()->addYears(5)->toDateString(),
                    'remarks' => 'Biometric Authenticator verified traveler. Single-touch onboarding authorized without paper passport.',
                ],
            ];
        }

        $traveler->update([
            'visas_pulled' => true,
            'visas' => $visas,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Visas retrieved successfully. 1 valid visa found for country Moon.',
            'visas' => $visas,
        ]);
    }

    /**
     * Finish onboarding and revoke the traveler's gate token.
     */
    public function finishOnboarding(Request $request): JsonResponse
    {
        $this->enforceAirportTerminalIp($request);
        $traveler = $this->resolveActiveTraveler($request);

        if (!$traveler || empty($traveler->epass_uuid)) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot finish onboarding without a verified passport link.',
            ], 422);
        }

        $traveler->update([
            'onboarding_status' => 'ready_for_onboarding',
            'onboarding_ready_at' => now(),
        ]);
        $traveler->revokeGateToken();

        return response()->json([
            'success' => true,
            'status' => 'ready_for_onboarding',
            'message' => 'Traveler is ready for onboarding.',
            'traveler' => [
                'full_name' => $traveler->full_name,
                'passport_number' => $traveler->passport_number,
                'flight_number' => $traveler->flight_number,
                'destination' => $traveler->destination,
                'gate' => $traveler->gate,
                'onboarding_ready_at' => $traveler->onboarding_ready_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * Reset traveler session and revoke prior gate tokens to process a new traveler.
     */
    public function resetTraveler(Request $request)
    {
        $this->enforceAirportTerminalIp($request);
        $traveler = $this->resolveActiveTraveler($request);
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        if ($traveler) {
            if ($traveler->onboarding_status === 'ready_for_onboarding') {
                $traveler->update(['onboarding_status' => 'boarded']);
            }
            $traveler->revokeGateToken();
        }
        $this->revokeSessionGateTokens($sessionId);

        $authUser = Auth::guard('web')->user() ?? Auth::guard('customer')->user() ?? Auth::user();
        $newTraveler = AirportTraveler::create([
            'user_id' => $authUser?->getKey(),
            'session_id' => $sessionId,
            'flight_number' => 'FL-MOON-01',
            'destination' => 'Moon',
            'gate' => 'Gate 42',
            'onboarding_status' => 'pending',
            'notes' => 'New Traveler Session',
        ]);

        if ($request->hasSession()) {
            $request->session()->put('airport_active_traveler_id', $newTraveler->id);
            $request->session()->save();
        }

        return redirect()->route('airport.mode')->with('success', 'New traveler session initiated.');
    }

    private function resolveOrCreateTraveler(Request $request): AirportTraveler
    {
        if ($traveler = $this->resolveActiveTraveler($request)) {
            return $traveler;
        }

        $sessionId = $request->hasSession() ? $request->session()->getId() : null;
        $authUser = Auth::guard('web')->user() ?? Auth::guard('customer')->user() ?? Auth::user();

        $traveler = AirportTraveler::create([
            'user_id' => $authUser?->getKey(),
            'session_id' => $sessionId,
            'flight_number' => 'FL-MOON-01',
            'destination' => 'Moon',
            'gate' => 'Gate 42',
            'onboarding_status' => 'pending',
            'notes' => 'FastGate Paperless Terminal',
        ]);

        if ($request->hasSession()) {
            $request->session()->put('airport_active_traveler_id', $traveler->id);
            $request->session()->save();
        }

        return $traveler;
    }

    private function resolveActiveTraveler(Request $request): ?AirportTraveler
    {
        $authUser = Auth::guard('web')->user() ?? Auth::guard('customer')->user() ?? Auth::user();

        if ($authUser) {
            $traveler = AirportTraveler::where('user_id', $authUser->getKey())
                ->where('onboarding_status', '!=', 'boarded')
                ->latest()
                ->first();
            if ($traveler) {
                return $traveler;
            }
        }

        if ($request->hasSession()) {
            $sessionTravelerId = $request->session()->get('airport_active_traveler_id');
            if ($sessionTravelerId && ($traveler = AirportTraveler::find($sessionTravelerId)) && $traveler->onboarding_status !== 'boarded') {
                if ($authUser && !$traveler->user_id) {
                    $traveler->update(['user_id' => $authUser->getKey()]);
                }
                return $traveler;
            }

            if ($sessionId = $request->session()->getId()) {
                return AirportTraveler::where('session_id', $sessionId)
                    ->where('onboarding_status', '!=', 'boarded')
                    ->latest()
                    ->first();
            }
        }

        return null;
    }

    private function issueGateToken(AirportTraveler $traveler, Request $request): string
    {
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;
        $rawToken = bin2hex(random_bytes(24));

        DB::transaction(function () use ($traveler, $sessionId, $rawToken): void {
            $this->revokeSessionGateTokens($sessionId, $traveler->id);

            $traveler->forceFill([
                'gate_token_hash' => hash('sha256', $rawToken),
                'gate_claim_secret_hash' => null,
                'gate_token_status' => AirportTraveler::GATE_STATUS_ISSUED,
                'gate_claimed_ip' => null,
                'gate_token_expires_at' => now()->addSeconds(self::GATE_TOKEN_TTL_SECONDS),
            ])->save();
        });

        return self::GATE_QR_PREFIX . $rawToken;
    }

    private function revokeSessionGateTokens(?string $sessionId, ?int $exceptTravelerId = null): void
    {
        if ($sessionId === null || $sessionId === '') {
            return;
        }

        AirportTraveler::query()
            ->where('session_id', $sessionId)
            ->when($exceptTravelerId !== null, fn ($q) => $q->whereKeyNot($exceptTravelerId))
            ->whereIn('gate_token_status', [
                AirportTraveler::GATE_STATUS_ISSUED,
                AirportTraveler::GATE_STATUS_CLAIMED,
                AirportTraveler::GATE_STATUS_LINKED,
            ])
            ->update([
                'gate_token_hash' => null,
                'gate_claim_secret_hash' => null,
                'gate_token_status' => AirportTraveler::GATE_STATUS_REVOKED,
                'gate_token_expires_at' => null,
            ]);
    }

    private function enforceAirportTerminalIp(Request $request): void
    {
        $rawAllowed = trim((string) env('AIRPORT_GATE_ALLOWED_IPS', ''));
        if ($rawAllowed === '') {
            return;
        }

        $allowedIps = array_values(array_filter(array_map('trim', explode(',', $rawAllowed))));
        if ($allowedIps === []) {
            return;
        }

        $clientIp = ClientIpResolver::resolve($request);
        if ($clientIp === '' || !IpUtils::checkIp($clientIp, $allowedIps)) {
            Log::warning('[AIRPORT_GATE][TERMINAL_FIREWALL_BLOCKED]', [
                'client_ip' => $clientIp ?: null,
            ]);
            abort(403, 'Airport terminal access is restricted to authorized gate IP addresses.');
        }
    }
}
