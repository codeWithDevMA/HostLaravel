<?php

namespace App\Http\Middleware;

use App\Models\AirportTraveler;
use App\Models\User;
use Closure;
use Ghazali\EPassPackage\Support\ClientIpResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class HostApiTokenAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = trim((string) ($request->bearerToken() ?? $request->header('X-Auth-Token') ?? ''));
        if ($token === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $hash = hash('sha256', $token);

        if (strtolower(trim((string) $request->header('X-Callback-Host-Model', ''))) === 'airport') {
            return $this->authenticateAirportTraveler($request, $next, $hash);
        }

        $userTable = (new User())->getTable();
        $user = null;
        if (Schema::hasColumn($userTable, 'host_test_api_token')) {
            $user = User::query()->where('host_test_api_token', $hash)->first();
        }

        if ($user) {
            if (
                Schema::hasColumn($userTable, 'host_test_api_token_expires_at') &&
                $user->host_test_api_token_expires_at !== null &&
                now()->greaterThan($user->host_test_api_token_expires_at)
            ) {
                $user->forceFill([
                    'host_test_api_token' => null,
                    'host_test_api_token_expires_at' => null,
                ])->save();

                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            auth()->setUser($user);
            $request->setUserResolver(static fn () => $user);

            return $next($request);
        }

        // Support Customer model API tokens
        if (class_exists(\App\Models\Customer::class)) {
            $customerTable = (new \App\Models\Customer())->getTable();
            if (Schema::hasColumn($customerTable, 'host_customer_test_api_token')) {
                $customer = \App\Models\Customer::query()->where('host_customer_test_api_token', $hash)->first();
                if ($customer) {
                    if (
                        Schema::hasColumn($customerTable, 'host_customer_test_api_token_expires_at') &&
                        $customer->host_customer_test_api_token_expires_at !== null &&
                        now()->greaterThan($customer->host_customer_test_api_token_expires_at)
                    ) {
                        $customer->forceFill([
                            'host_customer_test_api_token' => null,
                            'host_customer_test_api_token_expires_at' => null,
                        ])->save();

                        return response()->json(['message' => 'Unauthenticated.'], 401);
                    }

                    auth()->guard('customer')->setUser($customer);
                    $request->setUserResolver(static fn () => $customer);

                    return $next($request);
                }
            }
        }

        return response()->json(['message' => 'Unauthenticated.'], 401);
    }

    private function authenticateAirportTraveler(Request $request, Closure $next, string $secretHash): Response
    {
        $traveler = AirportTraveler::query()->where('gate_claim_secret_hash', $secretHash)->first();
        if (!$traveler) {
            return response()->json([
                'success' => false,
                'code' => 'GATE_CLAIM_INVALID',
                'message' => 'Airport Gate claim token is invalid.',
            ], 401);
        }

        if ($traveler->gate_token_status === AirportTraveler::GATE_STATUS_REVOKED) {
            return response()->json([
                'success' => false,
                'code' => 'GATE_TOKEN_REVOKED',
                'message' => 'This Airport Gate session was revoked. Scan a fresh Gate QR.',
            ], 410);
        }

        if ($traveler->gate_token_status !== AirportTraveler::GATE_STATUS_CLAIMED) {
            return response()->json([
                'success' => false,
                'code' => 'GATE_TOKEN_NOT_CLAIMED',
                'message' => 'Airport Gate token is not in an active claimed state.',
            ], 409);
        }

        if ($traveler->isGateTokenExpired()) {
            return response()->json([
                'success' => false,
                'code' => 'GATE_TOKEN_EXPIRED',
                'message' => 'Airport Gate claim expired. Scan a fresh Gate QR.',
            ], 410);
        }

        $clientIp = ClientIpResolver::resolve($request);
        if (!ClientIpResolver::matches($traveler->gate_claimed_ip, $clientIp)) {
            return response()->json([
                'success' => false,
                'code' => 'IP_MISMATCH',
                'message' => 'Network IP changed between scanning the Gate QR and linking your passport.',
            ], 403);
        }

        $request->setUserResolver(static fn () => $traveler);

        return $next($request);
    }
}
