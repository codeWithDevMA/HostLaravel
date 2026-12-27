<?php

namespace Tests\Feature;

use App\Models\User;
use Ghazali\EPassPackage\Models\EpassUser;
use Ghazali\EPassPackage\Support\EpassAuthContext;
use Ghazali\EPassPackage\Support\EpassCallbackContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class EpassPasswordChangeStepUpTest extends TestCase
{
    use RefreshDatabase;
    public function test_assert_step_up_verified_and_has_fresh_step_up(): void
    {
        $session = app('session')->driver();
        $request = Request::create('/test-step-up', 'GET');
        $request->setLaravelSession($session);

        $testUuid = (string) Str::uuid();

        // Initially no verification
        $this->assertFalse(EpassAuthContext::hasFreshStepUp($request, 'verified', $testUuid));

        // Assert step-up verification
        EpassAuthContext::assertStepUpVerified($request, 'verified', $testUuid);

        // Verification must be active and fresh
        $this->assertTrue(EpassAuthContext::hasFreshStepUp($request, 'verified', $testUuid));

        // Verification must fail if expected UUID is different
        $this->assertFalse(EpassAuthContext::hasFreshStepUp($request, 'verified', (string) Str::uuid()));

        // Verification must fail if TTL is negative (expired)
        $this->assertFalse(EpassAuthContext::hasFreshStepUp($request, 'verified', $testUuid, -1));

        // Clear step-up
        EpassAuthContext::clearStepUp($request, 'verified');
        $this->assertFalse(EpassAuthContext::hasFreshStepUp($request, 'verified', $testUuid));
    }

    public function test_has_fresh_step_up_supports_direct_epass_verified_keys(): void
    {
        $session = app('session')->driver();
        $request = Request::create('/test-step-up-keys', 'GET');
        $request->setLaravelSession($session);

        $testUuid = (string) Str::uuid();

        // Simulate direct put of epass_verified_at & epass_verified_epass_uuid
        $session->put([
            'epass_verified_at' => time(),
            'epass_verified_epass_uuid' => $testUuid,
        ]);

        $this->assertTrue(EpassAuthContext::hasFreshStepUp($request, 'verified', $testUuid));
    }

    private function createEligibleDeveloperEpassUser(): EpassUser
    {
        return EpassUser::forceCreate([
            'uuid' => (string) Str::uuid(),
            'surname' => 'GHAZALI',
            'given_names' => 'MOHAMMED',
            'nationality' => 'DZA',
            'gender' => 'M',
            'place_of_birth' => 'TAKHEMARET',
            'birth_date' => '1995-01-01',
            'current_expiry_date' => date('Y-m-d', strtotime('+5 years')),
            'epass_registered_at' => now(),
        ]);
    }

    public function test_developer_dashboard_url_query_cannot_grant_step_up_without_verified_callback(): void
    {
        $epassUser = $this->createEligibleDeveloperEpassUser();
        $epassUuid = (string) $epassUser->getKey();

        $user = User::factory()->create([
            'epass_uuid' => $epassUuid,
        ]);

        $response = $this->actingAs($user, User::hostGuardName())
            ->get("/developer/dashboard?action=verify&epass_uuid={$epassUuid}");

        $response->assertStatus(200);
        $this->assertNull(session('epass_verified_at'));
        $this->assertNull(session('epass_verified_epass_uuid'));
    }

    public function test_developer_dashboard_real_verified_callback_sets_step_up_once_and_reuse_fails(): void
    {
        $epassUser = $this->createEligibleDeveloperEpassUser();
        $epassUuid = (string) $epassUser->getKey();

        $user = User::factory()->create([
            'epass_uuid' => $epassUuid,
        ]);

        // Put a real server-verified callback proof into the session
        $session = app('session')->driver();
        $seedRequest = Request::create('/seed', 'GET');
        $seedRequest->setLaravelSession($session);
        EpassCallbackContext::putVerified($seedRequest, 'verify', $epassUser, 'Passport verified successfully.');

        $firstResponse = $this->actingAs($user, User::hostGuardName())
            ->withSession($session->all())
            ->get('/developer/dashboard');

        $firstResponse->assertStatus(200);
        $this->assertNotNull(session('epass_verified_at'));
        $this->assertSame($epassUuid, session('epass_verified_epass_uuid'));
        $this->assertNull(session('epass_callback_proof'));
        $this->assertNull(session('epass_callback_action'));

        // Clear step-up and attempt to replay/reuse the consumed callback (or query params)
        $this->app['session']->forget([
            'epass_verified_at',
            'epass_verified_epass_uuid',
            'epass_verified_verified_at',
            'epass_verified_verified_epass_uuid',
        ]);

        $reuseResponse = $this->actingAs($user, User::hostGuardName())
            ->get("/developer/dashboard?action=verify&epass_uuid={$epassUuid}");

        $reuseResponse->assertStatus(200);
        $this->assertNull(session('epass_verified_at'));
        $this->assertNull(session('epass_verified_epass_uuid'));
    }

    public function test_developer_dashboard_uses_host_public_key_for_encrypted_password_change_and_updates_password(): void
    {
        config()->set('epass.anti_qcp', true);

        $epassUser = $this->createEligibleDeveloperEpassUser();
        $epassUuid = (string) $epassUser->getKey();

        $user = User::factory()->create([
            'epass_uuid' => $epassUuid,
        ]);

        // Dashboard JS must encrypt change-password payloads using buildHostEncryptedPayload
        $page = $this->actingAs($user, User::hostGuardName())
            ->get('/developer/dashboard');
        $page->assertStatus(200);
        $html = $page->getContent();
        $this->assertStringContainsString('await buildHostEncryptedPayload({', $html);
        $this->assertStringNotContainsString('await buildEpassEncryptedPayload({', $html);

        // Encrypt new password using the host's public key endpoint (/host/auth/public-key)
        $pubResponse = $this->getJson(route('host.auth.public-key'));
        $pubResponse->assertOk();
        $serverPublicB64 = (string) $pubResponse->json('public_key');
        $this->assertNotSame('', $serverPublicB64);

        /** @var \App\Services\MlKemService $mlKem */
        $mlKem = $this->app->make(\App\Services\MlKemService::class);
        $encap = $mlKem->encapsulate($serverPublicB64);
        $sharedSecret = $encap['shared_secret'];
        $aesKey = hash_hkdf('sha256', $sharedSecret, 32, 'web-login-v1|mlkem768', '');
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            json_encode([
                'new_password' => 'NewStrongPass!2026',
                'new_password_confirmation' => 'NewStrongPass!2026',
            ], JSON_THROW_ON_ERROR),
            'aes-256-gcm',
            $aesKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );

        // Assert fresh step-up verification just like verifyWithEpass() does
        $session = app('session')->driver();
        $seedRequest = Request::create('/seed', 'GET');
        $seedRequest->setLaravelSession($session);
        EpassAuthContext::assertStepUpVerified($seedRequest, 'verified', $epassUuid);

        $changeResponse = $this->actingAs($user, User::hostGuardName())
            ->withSession($session->all())
            ->postJson(route('host.account.security.change-password-encrypted'), [
                'algorithm' => 'mlkem768',
                'mlkem_ciphertext' => $encap['ciphertext_b64'],
                'iv' => base64_encode($iv),
                'encrypted' => base64_encode($ciphertext . $tag),
            ]);

        $changeResponse->assertOk()->assertJson([
            'success' => true,
            'message' => 'Password changed successfully.',
        ]);

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewStrongPass!2026', $user->fresh()->password));
    }
}