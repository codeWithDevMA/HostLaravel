<?php

namespace Tests\Feature;

use Ghazali\EPassPackage\Services\WebLoginEcdhService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Tests\TestCase;

class EpassIpEnforcementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('epass.anti_qcp', false);
        Config::set('hybrid-crypto.anti_qcp', false);
        Config::set('epass_attestation.mode', 'standard');
        Config::set('epass_attestation.play_integrity.enabled', false);
        Config::set('epass_sdk.api_key', 'test_key');
        Config::set('epass_sdk.package_name', 'io.github.codewithdevma.epassauthenticator');
        Config::set('epass_sdk.cert_hash', 'test_cert_hash');
        Config::set('epass_sdk.backend_url', 'http://localhost');
    }

    public function test_browser_ip_pinned_across_start_welcome_init_check_status_and_handoff(): void
    {
        // 1. Browser launches ePass behind loopback Cloudflare tunnel (CF-Connecting-IP honored)
        $startResp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->post('/customer/dashboard', [
                'intent' => 'start',
                'callback_host_model' => 'customer',
            ]);

        $startResp->assertStatus(302);
        $this->assertSame('198.51.100.20', session('epass_browser_ip'));
        $launchUrl = (string) $startResp->headers->get('Location');
        $this->assertStringContainsString('_n=', $launchUrl);

        // 2. Trying to open the launch welcome URL from a DIFFERENT IP returns 403
        $wrongWelcomeResp = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.40'])
            ->get($launchUrl);
        $wrongWelcomeResp->assertStatus(403);

        // 3. Opening welcome from same real IP (via Cloudflare loopback proxy) succeeds
        $okWelcomeResp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->get($launchUrl);
        $okWelcomeResp->assertStatus(200);

        // 4. Init from same real IP binds session cache IP 198.51.100.20
        $initResp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->postJson('/customer/dashboard', [
                'intent' => 'init',
                'mode' => 'login',
                'callback_host_model' => 'customer',
            ]);
        $initResp->assertStatus(200);
        $sessionId = (string) $initResp->json('session_id');
        $this->assertNotEmpty($sessionId);

        // 5. Browser polling check-status from DIFFERENT IP fails with 403 BROWSER_IP_MISMATCH
        $statusMismatchResp = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.40'])
            ->postJson('/customer/dashboard', [
                'intent' => 'check_status',
                'session_id' => $sessionId,
            ]);
        $statusMismatchResp->assertStatus(403)
            ->assertJson(['code' => 'BROWSER_IP_MISMATCH']);

        // 6. Handoff with mismatched browser IP aborts 403
        $handoffResp = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.40'])
            ->get('/customer/dashboard?intent=handoff&token=' . Str::random(64));
        $handoffResp->assertStatus(403);
    }

    public function test_phone_to_browser_always_enforced_and_ignores_untrusted_cf_header(): void
    {
        Config::set('epass.anti_qcp', true);
        Config::set('hybrid-crypto.anti_qcp', true);

        /** @var WebLoginEcdhService $ecdhService */
        $ecdhService = $this->app->make(WebLoginEcdhService::class);
        $phoneKeyPair = $ecdhService->generateLegacyQrKeyPair(true);

        // Init session at 198.51.100.20 (via trusted loopback Cloudflare proxy)
        $initResp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->postJson('/customer/dashboard', [
                'intent' => 'init',
                'mode' => 'login',
                'callback_host_model' => 'customer',
            ]);
        $initResp->assertStatus(200);
        $sessionId = (string) $initResp->json('session_id');
        $this->assertNotEmpty($sessionId);

        // Attacker phone at 198.51.100.99 tries to spoof CF-Connecting-IP -> REJECTED 403 IP_MISMATCH
        $spoofResp = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->postJson('/customer/dashboard', [
                'intent' => 'receive_phone_key',
                'session_id' => $sessionId,
                'phone_public' => $phoneKeyPair['public_raw_b64'],
                'algorithm' => 'mlkem768',
            ]);
        $spoofResp->assertStatus(403)
            ->assertJson(['code' => 'IP_MISMATCH']);

        // Legitimate phone at same network 198.51.100.20 (via loopback Cloudflare proxy) SUCCEEDS
        $legitPhoneResp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->postJson('/customer/dashboard', [
                'intent' => 'receive_phone_key',
                'session_id' => $sessionId,
                'phone_public' => $phoneKeyPair['public_raw_b64'],
                'algorithm' => 'mlkem768',
            ]);
        $legitPhoneResp->assertStatus(200);

        // Check status builds remote-fetch QR2 -> test fetch-qr2 IP match & mismatch
        $statusResp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->postJson('/customer/dashboard', [
                'intent' => 'check_status',
                'session_id' => $sessionId,
            ]);
        $statusResp->assertStatus(200);
        $qr2Token = (string) $statusResp->json('qr2.qr2_token');
        $this->assertNotEmpty($qr2Token);

        $qr2MismatchResp = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->postJson('/customer/dashboard', [
                'intent' => 'fetch_qr2',
                'session_id' => $sessionId,
                'qr2_token' => $qr2Token,
            ]);
        $qr2MismatchResp->assertStatus(403)
            ->assertJson(['code' => 'IP_MISMATCH']);

        $qr2MatchResp = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => '198.51.100.20'])
            ->postJson('/customer/dashboard', [
                'intent' => 'fetch_qr2',
                'session_id' => $sessionId,
                'qr2_token' => $qr2Token,
            ]);
        $qr2MatchResp->assertStatus(200);
    }

    public function test_ipv6_slash_64_prefix_matching_and_mobile_direct_ip_enforcement(): void
    {
        /** @var WebLoginEcdhService $ecdhService */
        $ecdhService = $this->app->make(WebLoginEcdhService::class);
        $phoneKeyPair = $ecdhService->generateLegacyQrKeyPair(false);

        // IPv6 browser at 2001:db8:abcd:12::10 -> phone privacy address in same /64 (2001:db8:abcd:12::99)
        $initResp = $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:abcd:12::10'])
            ->postJson('/customer/dashboard', [
                'intent' => 'init',
                'mode' => 'login',
                'callback_host_model' => 'customer',
            ]);
        $initResp->assertStatus(200);
        $sessionId = (string) $initResp->json('session_id');
        $this->assertNotEmpty($sessionId);

        $differentPrefixResp = $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:abcd:99::10'])
            ->postJson('/customer/dashboard', [
                'intent' => 'receive_phone_key',
                'session_id' => $sessionId,
                'phone_public' => $phoneKeyPair['public_raw_b64'],
                'algorithm' => 'p256',
            ]);
        $differentPrefixResp->assertStatus(403)
            ->assertJson(['code' => 'IP_MISMATCH']);

        $samePrefixResp = $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:abcd:12::99'])
            ->postJson('/customer/dashboard', [
                'intent' => 'receive_phone_key',
                'session_id' => $sessionId,
                'phone_public' => $phoneKeyPair['public_raw_b64'],
                'algorithm' => 'p256',
            ]);
        $samePrefixResp->assertStatus(200);

        // Mobile Direct flow binds client IP on start & rejects mismatched submit/poll IPs
        $startRes = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
            ->postJson('/airport/mode', [
                'intent' => 'mobile_direct_start',
                'action' => 'link',
            ]);
        $startRes->assertStatus(200);
        $flowId = (string) $startRes->json('flow_id');
        $pollSecret = (string) $startRes->json('poll_secret');

        $submitMismatch = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.88'])
            ->postJson('/airport/mode', [
                'intent' => 'mobile_direct_submit',
                'flow_id' => $flowId,
                'encrypted' => 'dummy',
                'public_key' => 'dummy',
                'nonce' => $flowId,
            ]);
        $submitMismatch->assertStatus(403)
            ->assertJson(['code' => 'IP_MISMATCH']);

        $pollMismatch = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.88'])
            ->postJson('/airport/mode', [
                'intent' => 'mobile_direct_poll',
                'flow_id' => $flowId,
                'poll_secret' => $pollSecret,
            ]);
        $pollMismatch->assertStatus(403)
            ->assertJson(['code' => 'BROWSER_IP_MISMATCH']);

        $pollMatch = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
            ->postJson('/airport/mode', [
                'intent' => 'mobile_direct_poll',
                'flow_id' => $flowId,
                'poll_secret' => $pollSecret,
            ]);
        $pollMatch->assertStatus(200)
            ->assertJson(['status' => 'waiting']);
    }
}
