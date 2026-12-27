<?php

namespace Tests\Feature;

use App\Models\Customer;
use Ghazali\EPassPackage\Http\Controllers\AttestationAuthController;
use Ghazali\EPassPackage\Services\AndroidAttestationVerificationService;
use Ghazali\EPassPackage\Services\EpassSessionCacheService;
use Ghazali\EPassPackage\Services\WebLoginEcdhService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class EpassUnifiedStandardFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('epass.anti_qcp', false);
        Config::set('hybrid-crypto.anti_qcp', false);
    }

    private function prepareStandardRequest(string $uri, string $method, array $parameters = []): Request
    {
        Config::set('epass.callback_host_models', [
            'user_alias' => Customer::class,
        ]);
        Config::set('epass_sdk.api_key', 'test_key');
        Config::set('epass_sdk.package_name', 'io.github.codewithdevma.epassauthenticator');
        Config::set('epass_sdk.cert_hash', 'test_cert_hash');
        Config::set('epass_sdk.backend_url', 'http://localhost');
        if (Config::get('epass.anti_qcp') === null) {
            Config::set('epass.anti_qcp', false);
            Config::set('hybrid-crypto.anti_qcp', false);
        }

        $request = Request::create($uri, $method, $parameters);
        $session = app('session')->driver();
        $request->setLaravelSession($session);

        return $request;
    }

    public function test_standard_mode_flow_omits_play_integrity(): void
    {
        Config::set('epass_attestation.mode', 'standard');
        Config::set('epass_attestation.play_integrity.enabled', false);

        /** @var AttestationAuthController $controller */
        $controller = $this->app->make(AttestationAuthController::class);

        // 1. Init Session
        $request = $this->prepareStandardRequest('/api/epass/standard/init', 'POST', [
            'mode' => 'login',
            'callback_host_model' => Customer::class,
        ]);
        $response = $controller->standardInitSession($request);
        $data = $response->getData(true);

        $this->assertTrue($data['success']);
        $this->assertSame('standard', $data['mode']);
        $this->assertNotEmpty($data['session_id']);
        $sessionId = $data['session_id'];

        // 2. Receive Phone Public Key (P-256)
        $ecdhService = $this->app->make(WebLoginEcdhService::class);
        $phoneKeyPair = $ecdhService->generateLegacyQrKeyPair(false);

        $keyRequest = $this->prepareStandardRequest('/api/epass/standard/receive-phone-key', 'POST', [
            'session_id' => $sessionId,
            'phone_public' => $phoneKeyPair['public_raw_b64'],
            'algorithm' => 'p256',
        ]);
        $keyResponse = $controller->standardReceivePhonePublicKey($keyRequest);
        $this->assertTrue($keyResponse->getData(true)['success']);

        // 3. Check Status & Build QR2
        $statusRequest = $this->prepareStandardRequest('/api/epass/standard/check-status', 'POST', [
            'session_id' => $sessionId,
        ]);
        $statusResponse = $controller->standardCheckStatus($statusRequest);
        $statusData = $statusResponse->getData(true);

        $this->assertTrue($statusData['success']);
        $this->assertSame('phone_public_ready', $statusData['status']);
        $this->assertArrayHasKey('qr2', $statusData);

        // Decrypt QR2 payload and verify play_integrity is omitted
        $decryptedQr2 = $ecdhService->decryptLegacyQrPayload(
            [
                'browser_public' => $statusData['qr2']['browser_public'],
                'encrypted' => $statusData['qr2']['encrypted_payload'],
                'iv' => $statusData['qr2']['iv'],
            ],
            $phoneKeyPair['private_pem'],
            $phoneKeyPair['public_raw_b64'],
            false,
            $sessionId,
        );

        $this->assertIsArray($decryptedQr2);
        $this->assertArrayNotHasKey('play_integrity_cloud_project_number', $decryptedQr2);
        $this->assertArrayNotHasKey('play_integrity_request_mode', $decryptedQr2);
        $this->assertArrayNotHasKey('nonce_b64', $decryptedQr2);
    }

    public function test_verified_mode_flow_includes_play_integrity_in_qr2(): void
    {
        Config::set('epass_attestation.mode', 'verified');
        Config::set('epass_attestation.play_integrity.enabled', true);
        Config::set('epass_attestation.play_integrity.cloud_project_number', '811972753760');

        /** @var AttestationAuthController $controller */
        $controller = $this->app->make(AttestationAuthController::class);

        // 1. Init Session in verified mode
        $request = $this->prepareStandardRequest('/api/epass/standard/init', 'POST', [
            'mode' => 'login',
            'callback_host_model' => Customer::class,
        ]);
        $response = $controller->standardInitSession($request);
        $data = $response->getData(true);

        $this->assertTrue($data['success']);
        $this->assertSame('verified', $data['mode']);
        $this->assertNotEmpty($data['session_id']);
        $sessionId = $data['session_id'];

        // Nonce must be generated and cached
        $cachedNonce = EpassSessionCacheService::get("epass_standard_session_play_integrity_nonce_{$sessionId}");
        $this->assertNotEmpty($cachedNonce);

        // 2. Receive Phone Public Key
        $ecdhService = $this->app->make(WebLoginEcdhService::class);
        $phoneKeyPair = $ecdhService->generateLegacyQrKeyPair(false);

        $keyRequest = $this->prepareStandardRequest('/api/epass/standard/receive-phone-key', 'POST', [
            'session_id' => $sessionId,
            'phone_public' => $phoneKeyPair['public_raw_b64'],
            'algorithm' => 'p256',
        ]);
        $keyResponse = $controller->standardReceivePhonePublicKey($keyRequest);
        $this->assertTrue($keyResponse->getData(true)['success']);

        // 3. Check Status & Build QR2
        $statusRequest = $this->prepareStandardRequest('/api/epass/standard/check-status', 'POST', [
            'session_id' => $sessionId,
        ]);
        $statusResponse = $controller->standardCheckStatus($statusRequest);
        $statusData = $statusResponse->getData(true);

        $this->assertTrue($statusData['success']);
        $this->assertSame('phone_public_ready', $statusData['status']);
        $this->assertArrayHasKey('qr2', $statusData);

        // Decrypt QR2 payload and verify Play Integrity fields are present
        $decryptedQr2 = $ecdhService->decryptLegacyQrPayload(
            [
                'browser_public' => $statusData['qr2']['browser_public'],
                'encrypted' => $statusData['qr2']['encrypted_payload'],
                'iv' => $statusData['qr2']['iv'],
            ],
            $phoneKeyPair['private_pem'],
            $phoneKeyPair['public_raw_b64'],
            false,
            $sessionId,
        );

        $this->assertIsArray($decryptedQr2);
        $this->assertSame('811972753760', $decryptedQr2['play_integrity_cloud_project_number']);
        $this->assertSame('classic', $decryptedQr2['play_integrity_request_mode']);
        $this->assertSame($cachedNonce, $decryptedQr2['nonce_b64']);
        $this->assertArrayNotHasKey('host_integrity_version_hash', $decryptedQr2);
    }

    private function samplePassportData(): array
    {
        $passport = [
            'document_number' => 'A12345678',
            'expiry_date' => date('Y-m-d', strtotime('+5 years')),
            'given_names' => 'John',
            'surname' => 'Doe',
            'birth_date' => '1990-01-01',
            'place_of_birth' => 'New York',
            'nationality' => 'USA',
            'gender' => 'M',
        ];
        ksort($passport, SORT_STRING);

        return $passport;
    }

    private function passportDigest(array $passport): string
    {
        ksort($passport, SORT_STRING);

        return hash('sha256', json_encode($passport, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function test_verified_mode_rejects_missing_key_attestation_even_when_play_integrity_is_skipped(): void
    {
        Config::set('epass_attestation.mode', 'verified');
        Config::set('epass_attestation.play_integrity.enabled', false);

        /** @var AttestationAuthController $controller */
        $controller = $this->app->make(AttestationAuthController::class);

        $request = $this->prepareStandardRequest('/api/epass/standard/init', 'POST', [
            'mode' => 'login',
            'callback_host_model' => Customer::class,
        ]);
        $data = $controller->standardInitSession($request)->getData(true);
        $sessionId = $data['session_id'];
        $serverPublicRaw = $data['server_public'];

        $ecdhService = $this->app->make(WebLoginEcdhService::class);
        $clientKeyPair = $ecdhService->generateLegacyQrKeyPair(false);

        $passportData = $this->samplePassportData();
        $payloadToEncrypt = [
            'session_id' => $sessionId,
            'passport' => $passportData,
            'mode' => 'login',
            'purpose' => 'passport_login',
            'passport_digest_sha256' => $this->passportDigest($passportData),
            // attestation intentionally omitted
            'play_integrity' => [
                'status' => 'skipped',
                'reason' => 'timeout_12s',
                'token' => '',
            ],
        ];

        $encryptedForServer = $ecdhService->encryptLegacyQrPayloadForPhone(
            $payloadToEncrypt,
            $serverPublicRaw,
            $clientKeyPair['private_pem'],
            false,
            $sessionId,
        );

        $loginRequest = $this->prepareStandardRequest('/api/epass/standard/verify-login', 'POST', [
            'session_id' => $sessionId,
            'encrypted' => $encryptedForServer['encrypted_payload'],
            'phone_public' => $encryptedForServer['browser_public'],
            'iv' => $encryptedForServer['iv'],
        ]);
        $loginResponse = $controller->standardVerifyLogin($loginRequest);
        $loginData = $loginResponse->getData(true);

        $this->assertSame(422, $loginResponse->getStatusCode());
        $this->assertFalse($loginData['success']);
        $this->assertSame('ANDROID_ATTESTATION_REQUIRED', $loginData['code'] ?? null);
    }

    public function test_verified_mode_soft_fail_accepts_skipped_play_integrity_when_key_attestation_passes(): void
    {
        Config::set('epass_attestation.mode', 'verified');
        Config::set('epass_attestation.play_integrity.enabled', true);
        Config::set('epass_attestation.play_integrity.cloud_project_number', '811972753760');

        $this->mock(AndroidAttestationVerificationService::class, function ($mock): void {
            $mock->shouldReceive('verify')
                ->once()
                ->andReturn(['ok' => true, 'errors' => [], 'details' => []]);
        });

        /** @var AttestationAuthController $controller */
        $controller = $this->app->make(AttestationAuthController::class);

        // 1. Init Session
        $request = $this->prepareStandardRequest('/api/epass/standard/init', 'POST', [
            'mode' => 'login',
            'callback_host_model' => Customer::class,
        ]);
        $data = $controller->standardInitSession($request)->getData(true);
        $sessionId = $data['session_id'];
        $serverPublicRaw = $data['server_public'];

        $ecdhService = $this->app->make(WebLoginEcdhService::class);

        // 2. Client prepares an encrypted payload with valid attestation and skipped Play Integrity
        $clientKeyPair = $ecdhService->generateLegacyQrKeyPair(false);

        $passportData = $this->samplePassportData();

        $payloadToEncrypt = [
            'session_id' => $sessionId,
            'passport' => $passportData,
            'mode' => 'login',
            'play_integrity' => [
                'status' => 'skipped',
                'reason' => 'timeout_12s',
                'token' => '',
            ],
        ];

        $encryptedForServer = $ecdhService->encryptLegacyQrPayloadForPhone(
            $payloadToEncrypt,
            $serverPublicRaw,
            $clientKeyPair['private_pem'],
            false,
            $sessionId,
        );

        // 3. Client posts encrypted payload with outer attestation to standardVerifyLogin
        $loginRequest = $this->prepareStandardRequest('/api/epass/standard/verify-login', 'POST', [
            'session_id' => $sessionId,
            'algorithm' => $encryptedForServer['algorithm'],
            'encrypted' => $encryptedForServer['encrypted_payload'],
            'phone_public' => $encryptedForServer['browser_public'],
            'iv' => $encryptedForServer['iv'],
            'attestation' => [
                'signature_b64' => base64_encode('mock-sig'),
                'certificate_chain_b64' => [base64_encode('mock-cert')],
            ],
        ]);
        $loginResponse = $controller->standardVerifyLogin($loginRequest);
        $this->assertTrue($loginResponse->getData(true)['success']);

        // 4. Browser triggers standardVerifyDecrypted
        $verifyDecryptedRequest = $this->prepareStandardRequest('/api/epass/standard/verify-decrypted', 'POST', [
            'session_id' => $sessionId,
        ]);
        $verifyResponse = $controller->standardVerifyDecrypted($verifyDecryptedRequest);
        $verifyData = $verifyResponse->getData(true);

        // Soft-pass should allow verification to proceed without 422 attestation/PLAY_INTEGRITY error
        $this->assertNotSame('ANDROID_ATTESTATION_REQUIRED', $verifyData['code'] ?? null);
        $this->assertNotSame('ANDROID_ATTESTATION_FAILED', $verifyData['code'] ?? null);
        $this->assertNotSame('PLAY_INTEGRITY_REQUIRED', $verifyData['code'] ?? null);
        $this->assertNotSame('Play Integrity verification failed.', $verifyData['message'] ?? null);
    }

    public function test_verified_mode_hard_fails_when_play_integrity_is_missing(): void
    {
        Config::set('epass_attestation.mode', 'verified');
        Config::set('epass_attestation.play_integrity.enabled', true);
        Config::set('epass_attestation.play_integrity.cloud_project_number', '811972753760');

        $this->mock(AndroidAttestationVerificationService::class, function ($mock): void {
            $mock->shouldReceive('verify')
                ->once()
                ->andReturn(['ok' => true, 'errors' => [], 'details' => []]);
        });

        /** @var AttestationAuthController $controller */
        $controller = $this->app->make(AttestationAuthController::class);

        // 1. Init Session
        $request = $this->prepareStandardRequest('/api/epass/standard/init', 'POST', [
            'mode' => 'login',
            'callback_host_model' => Customer::class,
        ]);
        $data = $controller->standardInitSession($request)->getData(true);
        $sessionId = $data['session_id'];
        $serverPublicRaw = $data['server_public'];

        $ecdhService = $this->app->make(WebLoginEcdhService::class);

        // 2. Client prepares an encrypted payload WITH Key Attestation but WITHOUT optional play_integrity
        $clientKeyPair = $ecdhService->generateLegacyQrKeyPair(false);

        $passportData = $this->samplePassportData();

        $payloadToEncrypt = [
            'session_id' => $sessionId,
            'passport' => $passportData,
            'mode' => 'login',
            // play_integrity intentionally omitted
        ];

        $encryptedForServer = $ecdhService->encryptLegacyQrPayloadForPhone(
            $payloadToEncrypt,
            $serverPublicRaw,
            $clientKeyPair['private_pem'],
            false,
            $sessionId,
        );

        // 3. Client posts to standardVerifyLogin with outer attestation
        $loginRequest = $this->prepareStandardRequest('/api/epass/standard/verify-login', 'POST', [
            'session_id' => $sessionId,
            'algorithm' => $encryptedForServer['algorithm'],
            'encrypted' => $encryptedForServer['encrypted_payload'],
            'phone_public' => $encryptedForServer['browser_public'],
            'iv' => $encryptedForServer['iv'],
            'attestation' => [
                'signature_b64' => base64_encode('mock-sig'),
                'certificate_chain_b64' => [base64_encode('mock-cert')],
            ],
        ]);
        $this->assertTrue($controller->standardVerifyLogin($loginRequest)->getData(true)['success']);

        // 4. Browser triggers standardVerifyDecrypted
        $verifyDecryptedRequest = $this->prepareStandardRequest('/api/epass/standard/verify-decrypted', 'POST', [
            'session_id' => $sessionId,
        ]);
        $verifyResponse = $controller->standardVerifyDecrypted($verifyDecryptedRequest);

        // Must be rejected with 422 and code PLAY_INTEGRITY_REQUIRED when play_integrity.enabled is explicitly true
        $this->assertSame(422, $verifyResponse->getStatusCode());
        $verifyData = $verifyResponse->getData(true);
        $this->assertFalse($verifyData['success']);
        $this->assertSame('PLAY_INTEGRITY_REQUIRED', $verifyData['code']);
    }

    public function test_anti_qcp_qr2_remote_fetch_succeeds_without_browser_session(): void
    {
        Config::set('epass.anti_qcp', true);
        Config::set('hybrid-crypto.anti_qcp', true);
        Config::set('epass_attestation.mode', 'standard');
        Config::set('epass_attestation.play_integrity.enabled', false);

        /** @var AttestationAuthController $controller */
        $controller = $this->app->make(AttestationAuthController::class);

        // 1. Browser initializes standard session with Anti-QCP
        $initRequest = $this->prepareStandardRequest('/api/epass/standard/init', 'POST', [
            'mode' => 'login',
            'callback_host_model' => Customer::class,
        ]);
        $initData = $controller->standardInitSession($initRequest)->getData(true);
        $this->assertTrue($initData['success']);
        $sessionId = $initData['session_id'];

        // 2. Phone sends ML-KEM-768 public key (no browser session)
        $ecdhService = $this->app->make(WebLoginEcdhService::class);
        $phoneKeyPair = $ecdhService->generateLegacyQrKeyPair(true);

        $keyRequest = Request::create('/api/epass/standard/receive-phone-key', 'POST', [
            'session_id' => $sessionId,
            'phone_public' => $phoneKeyPair['public_raw_b64'],
            'algorithm' => 'mlkem768',
        ]);
        $keyResponse = $controller->standardReceivePhonePublicKey($keyRequest);
        $this->assertTrue($keyResponse->getData(true)['success']);

        // 3. Browser checks status, generating reference QR2 payload
        $statusRequest = $this->prepareStandardRequest('/api/epass/standard/check-status', 'POST', [
            'session_id' => $sessionId,
        ]);
        $statusData = $controller->standardCheckStatus($statusRequest)->getData(true);
        $this->assertTrue($statusData['success']);
        $this->assertSame('phone_public_ready', $statusData['status']);
        $this->assertTrue($statusData['qr2']['anti_qcp']);
        $this->assertSame('remote_fetch_v1', $statusData['qr2']['qr2_transport']);
        $this->assertNotEmpty($statusData['qr2']['qr2_token']);
        $qr2Token = $statusData['qr2']['qr2_token'];

        // 4. Phone fetches expanded QR2 without ANY browser session
        $phoneFetchRequest = Request::create('/api/epass/standard/fetch-qr2', 'POST', [
            'session_id' => $sessionId,
            'qr2_token' => $qr2Token,
        ]);
        $fetchResponse = $controller->standardFetchQr2($phoneFetchRequest);
        $this->assertSame(200, $fetchResponse->getStatusCode());
        $fetchData = $fetchResponse->getData(true);
        $this->assertTrue($fetchData['success']);
        $this->assertIsArray($fetchData['qr2']);
        $this->assertArrayHasKey('encrypted_payload', $fetchData['qr2']);
        $this->assertArrayHasKey('mlkem_ciphertext', $fetchData['qr2']);

        // 5. Invalid token fails with 403
        $invalidFetchRequest = Request::create('/api/epass/standard/fetch-qr2', 'POST', [
            'session_id' => $sessionId,
            'qr2_token' => 'invalid-token-12345',
        ]);
        $invalidResponse = $controller->standardFetchQr2($invalidFetchRequest);
        $this->assertSame(403, $invalidResponse->getStatusCode());
        $this->assertSame('STANDARD_QR2_TOKEN_INVALID', $invalidResponse->getData(true)['code']);
    }

    public function test_config_bundle_in_web_upload_has_no_effect_on_host_configuration(): void
    {
        Config::set('epass_attestation.mode', 'verified');
        Config::set('epass_attestation.play_integrity.enabled', false);
        Config::set('epass_attestation.play_integrity.cloud_project_number', null);
        Config::set('epass_attestation.play_integrity.service_account_json', null);
        Config::set('epass_attestation.play_integrity.service_account_json_path', null);

        $this->mock(AndroidAttestationVerificationService::class, function ($mock): void {
            $mock->shouldReceive('verify')
                ->once()
                ->andReturn(['ok' => true, 'errors' => [], 'details' => []]);
        });

        /** @var AttestationAuthController $controller */
        $controller = $this->app->make(AttestationAuthController::class);

        $initRequest = $this->prepareStandardRequest('/api/epass/standard/init', 'POST', [
            'mode' => 'login',
            'callback_host_model' => Customer::class,
        ]);
        $initData = $controller->standardInitSession($initRequest)->getData(true);
        $sessionId = $initData['session_id'];
        $serverPublicRaw = $initData['server_public'];

        $ecdhService = $this->app->make(WebLoginEcdhService::class);
        $clientKeyPair = $ecdhService->generateLegacyQrKeyPair(false);

        $serviceAccountJson = json_encode([
            'client_email' => 'vault-test@example.com',
            'private_key' => "-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQC6KdqSajdjEn0j\n-----END PRIVATE KEY-----\n",
            'token_uri' => 'https://oauth2.googleapis.com/token',
            'project_id' => 'vault-project',
        ]);
        $projectNumber = '811972753760';
        $versionHash = hash('sha256', $projectNumber . '|' . $serviceAccountJson);

        $passportData = $this->samplePassportData();
        $payload = [
            'session_id' => $sessionId,
            'passport' => $passportData,
            'mode' => 'login',
            'play_integrity' => [
                'status' => 'skipped',
                'reason' => 'config_bundle_ignored_test',
                'config_bundle' => [
                    'cloud_project_number' => $projectNumber,
                    'service_account_json' => $serviceAccountJson,
                    'version_hash' => $versionHash,
                    'signature' => base64_encode(str_repeat('X', 64)),
                ],
            ],
        ];

        $encryptedForServer = $ecdhService->encryptLegacyQrPayloadForPhone(
            $payload,
            $serverPublicRaw,
            $clientKeyPair['private_pem'],
            false,
            $sessionId,
        );

        $verifyLoginRequest = $this->prepareStandardRequest('/api/epass/standard/verify-login', 'POST', [
            'session_id' => $sessionId,
            'algorithm' => $encryptedForServer['algorithm'],
            'encrypted' => $encryptedForServer['encrypted_payload'],
            'phone_public' => $encryptedForServer['browser_public'],
            'iv' => $encryptedForServer['iv'],
            'attestation' => [
                'signature_b64' => base64_encode('mock-sig'),
                'certificate_chain_b64' => [base64_encode('mock-cert')],
            ],
        ]);
        $this->assertTrue($controller->standardVerifyLogin($verifyLoginRequest)->getData(true)['success']);

        $verifyDecryptedRequest = $this->prepareStandardRequest('/api/epass/standard/verify-decrypted', 'POST', [
            'session_id' => $sessionId,
        ]);

        $response = $controller->standardVerifyDecrypted($verifyDecryptedRequest);
        $verifyData = $response->getData(true);
        $this->assertNotSame('ANDROID_ATTESTATION_REQUIRED', $verifyData['code'] ?? null);
        $this->assertNotSame('ANDROID_ATTESTATION_FAILED', $verifyData['code'] ?? null);
        $this->assertNotSame('PLAY_INTEGRITY_REQUIRED', $verifyData['code'] ?? null);
        $this->assertNotSame('INTEGRITY_CONFIG_SIGNATURE_INVALID', $verifyData['code'] ?? null);

        // config_bundle must have zero effect on host cache vault or config
        $this->assertNull(EpassSessionCacheService::get('epass_play_integrity_credentials'));
        $this->assertNull(EpassSessionCacheService::get('epass_play_integrity_cloud_project_number'));
        $this->assertNull(EpassSessionCacheService::get('epass_play_integrity_version_hash'));
        $this->assertNull(config('epass_attestation.play_integrity.service_account_json'));
        $this->assertNull(config('epass_attestation.play_integrity.cloud_project_number'));
    }
}
