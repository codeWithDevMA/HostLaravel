<?php

namespace Tests\Feature;

use App\Models\AirportTraveler;
use App\Models\User;
use App\Services\WebLoginEcdhService;
use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\EPassPackage\Services\AndroidAttestationVerificationService;
use Ghazali\EPassPackage\Services\EpassSessionCacheService;
use Ghazali\EPassPackage\Services\PlayIntegrityVerificationService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Tests\TestCase;
use Vendor\HybridCrypto\HybridCryptoManager;

class AirportModeTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('AIRPORT_GATE_ALLOWED_IPS');
        unset($_ENV['AIRPORT_GATE_ALLOWED_IPS'], $_SERVER['AIRPORT_GATE_ALLOWED_IPS']);
        parent::tearDown();
    }

    public function test_guest_can_access_airport_mode_directly_without_login_or_registration(): void
    {
        $response = $this->get('/airport/mode');

        $response->assertStatus(200);
        $response->assertSee('You can travel just with ePass authenticator rather than a paper passport');
        $response->assertSee('FastGate Airport Terminal');
        $response->assertSee('Airport Gate Check-In QR');
        $response->assertSee('EPGATE:');
        $response->assertDontSee('Start Linking');
        $response->assertDontSee('Link ePass');
    }

    public function test_authenticated_user_can_also_access_airport_mode(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'web')->get('/airport/mode');
        $response->assertStatus(200);
        $response->assertSee('Airport Gate Check-In QR');
        $response->assertSee('EPGATE:');
        $response->assertDontSee('Start Linking');
        $response->assertDontSee('Link ePass');
    }

    public function test_gate_token_lifecycle_via_shared_profile_link_passport_endpoint(): void
    {
        Config::set('epass.anti_qcp', false);
        Config::set('hybrid-crypto.anti_qcp', false);

        // 1. /airport/mode renders EPGATE:<48-hex> token
        $pageResponse = $this->get('/airport/mode');
        $pageResponse->assertStatus(200);

        preg_match('/EPGATE:([0-9a-f]{48})/', $pageResponse->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $rawToken = $matches[1];

        $traveler = AirportTraveler::query()
            ->where('gate_token_hash', hash('sha256', $rawToken))
            ->firstOrFail();
        $this->assertSame(AirportTraveler::GATE_STATUS_ISSUED, $traveler->gate_token_status);

        // 2. Traveler phone claims the Gate token (issued -> claimed + IP pinned)
        $claimResponse = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->postJson('/api/airport/gate-token/claim', ['cement_token' => $rawToken]);

        $claimResponse->assertStatus(200)->assertJson(['success' => true]);
        $claimSecret = (string) $claimResponse->json('claim_secret');
        $this->assertNotEmpty($claimSecret);

        $traveler->refresh();
        $this->assertSame(AirportTraveler::GATE_STATUS_CLAIMED, $traveler->gate_token_status);
        $this->assertSame('198.51.100.77', $traveler->gate_claimed_ip);

        // 3. Second phone cannot reuse the claimed Gate QR
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.44'])
            ->postJson('/api/airport/gate-token/claim', ['cement_token' => $rawToken])
            ->assertStatus(409)
            ->assertJson(['code' => 'GATE_TOKEN_ALREADY_CLAIMED']);

        // 4. Create verified EpassUser + completion_grant encrypted to /host/auth/public-key
        $epassUser = EpassUser::create([
            'uuid' => (string) Str::uuid(),
            'surname' => 'CEMENT',
            'given_names' => 'TRAVELER',
            'nationality' => 'DZA',
            'gender' => 'M',
            'current_document_number_lookup' => 'P99887766',
        ]);

        $grant = Str::random(64);
        EpassSessionCacheService::put('epass_mobile_direct_grant_' . hash('sha256', $grant), [
            'action' => 'link',
            'epass_uuid' => (string) $epassUser->uuid,
        ], 300);

        $serverPubB64 = $this->app->make(WebLoginEcdhService::class)->getServerPublicKeyBase64();
        $encryptedEnvelope = $this->encryptHostEnvelope($serverPubB64, [
            'completion_grant' => $grant,
        ]);

        // 5. Same shared /api/auth/profile/link-passport endpoint enforces IP pinning
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->withHeaders([
                'Authorization' => 'Bearer ' . $claimSecret,
                'X-Callback-Host-Model' => 'airport',
            ])
            ->postJson('/api/auth/profile/link-passport', $encryptedEnvelope)
            ->assertStatus(403)
            ->assertJson(['code' => 'IP_MISMATCH']);

        // Same-IP call completes linking and transitions traveler token to `linked`
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->withHeaders([
                'Authorization' => 'Bearer ' . $claimSecret,
                'X-Callback-Host-Model' => 'airport',
            ])
            ->postJson('/api/auth/profile/link-passport', $encryptedEnvelope)
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $traveler->refresh();
        $this->assertSame((string) $epassUser->uuid, $traveler->epass_uuid);
        $this->assertTrue((bool) $traveler->biometrics_verified);
        $this->assertSame('CEMENT', $traveler->surname);
        $this->assertSame(AirportTraveler::GATE_STATUS_LINKED, $traveler->gate_token_status);

        // Token stays `linked` while agent pulls visas
        $this->withSession(['airport_active_traveler_id' => $traveler->id])
            ->postJson('/airport/traveler/visas')
            ->assertStatus(200);
        $this->assertSame(AirportTraveler::GATE_STATUS_LINKED, $traveler->fresh()->gate_token_status);

        // 6. Agent clicks Finish -> Gate token is revoked
        $this->withSession(['airport_active_traveler_id' => $traveler->id])
            ->postJson('/airport/traveler/finish')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'status' => 'ready_for_onboarding']);

        $traveler->refresh();
        $this->assertSame(AirportTraveler::GATE_STATUS_REVOKED, $traveler->gate_token_status);
        $this->assertNull($traveler->gate_token_hash);
        $this->assertNull($traveler->gate_claim_secret_hash);
    }

    public function test_mobile_link_passport_supports_multiple_airport_travelers_same_passport(): void
    {
        Config::set('epass.anti_qcp', false);
        Config::set('hybrid-crypto.anti_qcp', false);

        $epassUser = EpassUser::create([
            'uuid' => (string) Str::uuid(),
            'surname' => 'REPEAT',
            'given_names' => 'PASSENGER',
            'nationality' => 'DZA',
            'gender' => 'M',
            'current_document_number_lookup' => 'M77889900',
        ]);

        // Pre-existing traveler already linked with the same epass_uuid
        AirportTraveler::create([
            'epass_uuid' => $epassUser->uuid,
            'biometrics_verified' => true,
            'onboarding_status' => 'boarded',
        ]);

        $pageResponse = $this->get('/airport/mode');
        preg_match('/EPGATE:([0-9a-f]{48})/', $pageResponse->getContent(), $matches);
        $rawToken = $matches[1];

        $claimResp = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.88'])
            ->postJson('/api/airport/gate-token/claim', ['cement_token' => $rawToken]);
        $claimSecret = (string) $claimResp->json('claim_secret');

        $grant = Str::random(64);
        EpassSessionCacheService::put('epass_mobile_direct_grant_' . hash('sha256', $grant), [
            'action' => 'link',
            'epass_uuid' => (string) $epassUser->uuid,
        ], 300);

        $serverPubB64 = $this->app->make(WebLoginEcdhService::class)->getServerPublicKeyBase64();
        $envelope = $this->encryptHostEnvelope($serverPubB64, ['completion_grant' => $grant]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.88'])
            ->withHeaders([
                'Authorization' => 'Bearer ' . $claimSecret,
                'X-Callback-Host-Model' => 'airport',
            ])
            ->postJson('/api/auth/profile/link-passport', $envelope)
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertSame(2, AirportTraveler::where('epass_uuid', $epassUser->uuid)->count());
    }

    public function test_refresh_and_reset_immediately_revoke_previous_gate_tokens(): void
    {
        $firstPage = $this->get('/airport/mode');
        preg_match('/EPGATE:([0-9a-f]{48})/', $firstPage->getContent(), $firstMatches);
        $firstRaw = $firstMatches[1];

        $refresh = $this->postJson('/airport/gate-token/refresh');
        $refresh->assertStatus(200)->assertJson(['success' => true]);
        $secondPayload = (string) $refresh->json('qr_payload');
        $this->assertStringStartsWith('EPGATE:', $secondPayload);
        $secondRaw = substr($secondPayload, 7);
        $this->assertNotSame($firstRaw, $secondRaw);

        // Old token was overwritten & no longer valid -> 404
        $this->postJson('/api/airport/gate-token/claim', ['cement_token' => $firstRaw])
            ->assertStatus(404);

        // Resetting traveler revokes its active token (nulled out -> 404)
        $this->post('/airport/traveler/reset')->assertRedirect(route('airport.mode'));
        $this->postJson('/api/airport/gate-token/claim', ['cement_token' => $secondRaw])
            ->assertStatus(404);
    }

    public function test_optional_airport_terminal_ip_firewall_allows_mobile_apis(): void
    {
        putenv('AIRPORT_GATE_ALLOWED_IPS=203.0.113.10/32');
        $_ENV['AIRPORT_GATE_ALLOWED_IPS'] = '203.0.113.10/32';
        $_SERVER['AIRPORT_GATE_ALLOWED_IPS'] = '203.0.113.10/32';

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
            ->get('/airport/mode')
            ->assertStatus(403);

        $allowed = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->get('/airport/mode');
        $allowed->assertStatus(200);
        preg_match('/EPGATE:([0-9a-f]{48})/', $allowed->getContent(), $matches);
        $raw = $matches[1];

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
            ->postJson('/api/airport/gate-token/claim', ['cement_token' => $raw])
            ->assertStatus(200);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
            ->postJson('/airport/mode', [
                'intent' => 'mobile_direct_start',
                'action' => 'link',
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_airport_mode_has_tolerance_with_multiple_accounts_linking_same_passport(): void
    {
        $epassUser = EpassUser::create([
            'uuid' => (string) Str::uuid(),
            'surname' => 'GHAZALI',
            'given_names' => 'DEV',
            'nationality' => 'DZA',
            'gender' => 'M',
            'current_document_number_lookup' => 'N12345678',
        ]);

        $response1 = $this->get('/airport/mode?action=link&epass_uuid=' . $epassUser->uuid);
        $response1->assertStatus(200);

        $traveler1 = AirportTraveler::latest('id')->first();
        $this->assertNotNull($traveler1);
        $this->assertEquals($epassUser->uuid, $traveler1->epass_uuid);
        $this->assertTrue($traveler1->biometrics_verified);

        $user2 = User::factory()->create();
        $response2 = $this->actingAs($user2, 'web')
            ->get('/airport/mode?action=link&epass_uuid=' . $epassUser->uuid);
        $response2->assertStatus(200);

        $traveler2 = AirportTraveler::where('user_id', $user2->id)->latest('id')->first();
        $this->assertNotNull($traveler2);
        $this->assertEquals($epassUser->uuid, $traveler2->epass_uuid);
        $this->assertTrue($traveler2->biometrics_verified);
    }

    public function test_pull_visas_returns_moon_visa(): void
    {
        $epassUser = EpassUser::create(['uuid' => (string) Str::uuid(), 'surname' => 'TRAVELER', 'given_names' => 'LUNAR']);
        $traveler = AirportTraveler::create(['epass_uuid' => $epassUser->uuid, 'biometrics_verified' => true]);

        $response = $this->withSession(['airport_active_traveler_id' => $traveler->id])
            ->postJson('/airport/traveler/visas');
        $response->assertStatus(200)->assertJson(['success' => true])->assertJsonFragment(['country' => 'Moon']);
        $this->assertTrue($traveler->fresh()->visas_pulled);
    }

    public function test_finish_onboarding_marks_traveler_ready(): void
    {
        $epassUser = EpassUser::create(['uuid' => (string) Str::uuid(), 'surname' => 'ASTRONAUT', 'given_names' => 'NEIL']);
        $traveler = AirportTraveler::create(['epass_uuid' => $epassUser->uuid, 'biometrics_verified' => true]);

        $response = $this->withSession(['airport_active_traveler_id' => $traveler->id])
            ->postJson('/airport/traveler/finish');
        $response->assertStatus(200)->assertJson(['success' => true, 'status' => 'ready_for_onboarding']);

        $traveler->refresh();
        $this->assertEquals('ready_for_onboarding', $traveler->onboarding_status);
        $this->assertNotNull($traveler->onboarding_ready_at);
    }

    public function test_sod_verification_endpoint(): void
    {
        $epassUser = EpassUser::create(['uuid' => (string) Str::uuid(), 'surname' => 'TRAVELER']);
        $traveler = AirportTraveler::create(['epass_uuid' => $epassUser->uuid, 'biometrics_verified' => true]);

        $response = $this->withSession(['airport_active_traveler_id' => $traveler->id])
            ->postJson('/airport/passport/verify-sod');
        $this->assertTrue(in_array($response->status(), [200, 422], true));
        $this->assertArrayHasKey('status', $response->json());
    }

    public function test_visiting_airport_mode_does_not_hijack_customer_session_or_registration(): void
    {
        $this->get('/airport/mode')->assertStatus(200);
        $this->assertNotEquals('airport', session('epass_callback_host_model'));

        $this->withSession(['epass_callback_host_model' => 'airport'])->get('/customer/register');
        $this->assertNotEquals('airport', session('epass_callback_host_model'));
    }

    public function test_verified_mode_mobile_link_issues_completion_grant_and_links_airport_traveler(): void
    {
        Config::set('epass_attestation.mode', 'verified');
        Config::set('epass_airport.mode', false);
        Config::set('epass.anti_qcp', false);
        Config::set('hybrid-crypto.anti_qcp', false);

        $this->mock(AndroidAttestationVerificationService::class, function ($mock): void {
            $mock->shouldReceive('verify')
                ->once()
                ->andReturn(['ok' => true, 'errors' => [], 'details' => []]);
        });
        $this->mock(PlayIntegrityVerificationService::class, function ($mock): void {
            $mock->shouldReceive('verify')
                ->once()
                ->andReturn(['ok' => true, 'errors' => [], 'details' => []]);
        });

        $phoneIp = '198.51.100.77';

        // 1. Airport desk renders unencrypted EPGATE token
        $page = $this->get('/airport/mode');
        $page->assertStatus(200);
        preg_match('/EPGATE:[0-9a-f]{48}/', $page->getContent(), $matches);
        $this->assertNotEmpty($matches);
        $rawToken = substr($matches[0], strlen('EPGATE:'));

        // 2. Traveler phone claims Gate QR from $phoneIp
        $claimResponse = $this->withServerVariables(['REMOTE_ADDR' => $phoneIp])
            ->postJson('/api/airport/gate-token/claim', ['cement_token' => $rawToken]);
        $claimResponse->assertStatus(200)->assertJson(['success' => true]);
        $claimSecret = (string) $claimResponse->json('claim_secret');
        $this->assertNotSame('', $claimSecret);

        // 3. Flutter client starts verified-mode challenge for epass_link from $phoneIp
        $challengeResponse = $this->withServerVariables(['REMOTE_ADDR' => $phoneIp])
            ->postJson('/airport/mode', [
                'intent' => 'challenge',
                'purpose' => 'epass_link',
                'callback_host_model' => 'airport',
            ]);
        $challengeResponse->assertStatus(200)->assertJson(['success' => true]);
        $challenge = $challengeResponse->json('challenge');
        $this->assertIsArray($challenge);
        $sessionId = (string) ($challenge['session_id'] ?? '');
        $this->assertNotSame('', $sessionId);

        // 4. Build verified passport + attestation + Play Integrity payload matching Flutter's verify flow
        $passport = [
            'birth_date' => '1990-05-14',
            'document_number' => 'P55667788',
            'expiry_date' => '2032-05-14',
            'gender' => 'M',
            'given_names' => 'VERIFIED',
            'image_Hash' => hash('sha256', 'mock-verified-biometric-face'),
            'issuing_country' => 'DZA',
            'nationality' => 'DZA',
            'place_of_birth' => 'ALGIERS',
            'surname' => 'TRAVELER',
        ];
        ksort($passport);
        $passportDigest = hash('sha256', json_encode($passport, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $innerPayload = [
            'session_id' => $sessionId,
            'purpose' => 'epass_link',
            'passport' => $passport,
            'passport_digest_sha256' => $passportDigest,
            'attestation' => [
                'certificate_chain_b64' => [base64_encode('mock-cert')],
                'signature_b64' => base64_encode('mock-sig'),
            ],
            'play_integrity' => [
                'status' => 'ok',
                'token' => 'mock-integrity-token',
            ],
        ];

        $crypto = app('hybrid-crypto');
        $receiverPublicKey = $crypto->publicKey(HybridCryptoManager::ALGORITHM_P256);
        $encrypted = $crypto->encryptData($innerPayload, $sessionId, $receiverPublicKey);
        $rawEncrypted = base64_decode((string) $encrypted['encrypted'], true);
        $this->assertNotFalse($rawEncrypted);
        $tag = substr($rawEncrypted, -16);
        $ciphertext = substr($rawEncrypted, 0, -16);

        $verifyBody = [
            'intent' => 'verify',
            'callback_host_model' => 'airport',
            'issue_completion_grant' => '1',
            'session_id' => $sessionId,
            'phone_public_b64' => (string) $encrypted['public_key'],
            'algorithm' => (string) $encrypted['algorithm'],
            'iv_b64' => (string) $encrypted['iv'],
            'ciphertext_b64' => base64_encode($ciphertext),
            'tag_b64' => base64_encode($tag),
        ];

        // 5. Wrong IP must be rejected before verification or grant issuance
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->postJson('/airport/mode', $verifyBody)
            ->assertStatus(403)
            ->assertJson(['code' => 'IP_MISMATCH']);

        // 6. Matching phone IP verifies and returns a one-time completion_grant
        $verifyResponse = $this->withServerVariables(['REMOTE_ADDR' => $phoneIp])
            ->postJson('/airport/mode', $verifyBody);
        $verifyResponse->assertStatus(200)->assertJson(['success' => true]);
        $grant = (string) $verifyResponse->json('completion_grant');
        $epassUuid = (string) $verifyResponse->json('epass_uuid');
        $this->assertNotSame('', $grant);
        $this->assertNotSame('', $epassUuid);

        // 7. Complete mobile linking via shared host /api/auth/profile/link-passport using the completion_grant
        $serverPubB64 = $this->app->make(WebLoginEcdhService::class)->getServerPublicKeyBase64();
        $hostEncrypted = $this->encryptHostEnvelope($serverPubB64, ['completion_grant' => $grant]);

        $linkResponse = $this->withServerVariables(['REMOTE_ADDR' => $phoneIp])
            ->withHeaders([
                'Authorization' => 'Bearer ' . $claimSecret,
                'X-Callback-Host-Model' => 'airport',
            ])
            ->postJson('/api/auth/profile/link-passport', $hostEncrypted);

        $linkResponse->assertStatus(200)->assertJson(['success' => true]);

        $traveler = AirportTraveler::where('gate_token_hash', hash('sha256', $rawToken))->firstOrFail();
        $this->assertSame(AirportTraveler::GATE_STATUS_LINKED, $traveler->gate_token_status);
        $this->assertSame($epassUuid, $traveler->epass_uuid);
        $this->assertTrue((bool) $traveler->biometrics_verified);
        $this->assertSame('TRAVELER', $traveler->surname);
        $this->assertSame('VERIFIED', $traveler->given_names);
    }

    private function encryptHostEnvelope(string $serverDerBase64, array $payload): array
    {
        $serverPem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(preg_replace('/\s+/', '', $serverDerBase64) ?? '', 64, "\n")
            . "-----END PUBLIC KEY-----\n";
        $serverKey = openssl_pkey_get_public($serverPem);
        $this->assertNotFalse($serverKey);

        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $phpOpensslCnf = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf';
        $appOpensslCnf = storage_path('app/openssl.cnf');
        if (is_file($phpOpensslCnf)) {
            $options['config'] = $phpOpensslCnf;
        } elseif (is_file($appOpensslCnf)) {
            $options['config'] = $appOpensslCnf;
        }

        $clientKey = openssl_pkey_new($options);
        $this->assertNotFalse($clientKey);
        $clientDetails = openssl_pkey_get_details($clientKey);
        $clientPubClean = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $clientDetails['key']);

        $sharedSecret = openssl_pkey_derive($serverKey, $clientKey, 32);
        $this->assertNotFalse($sharedSecret);

        $aesKey = hash_hkdf('sha256', $sharedSecret, 32, 'web-login-v1|p256', '');
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            json_encode($payload, JSON_THROW_ON_ERROR),
            'aes-256-gcm',
            $aesKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );

        return [
            'encrypted' => base64_encode($ciphertext . $tag),
            'iv' => base64_encode($iv),
            'gcmNonce' => base64_encode($iv),
            'algorithm' => 'p256',
            'client_public' => (string) $clientPubClean,
        ];
    }
}
