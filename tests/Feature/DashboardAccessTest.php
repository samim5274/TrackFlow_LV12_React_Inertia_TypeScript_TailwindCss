<?php

namespace Tests\Feature;

use App\Models\DashboardAccessSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_IP = '203.0.113.50';

    /** @param array<string, string> $headers */
    private function visit(string $ip, array $headers = [], string $path = '/')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($path, $headers);
    }

    public function test_lan_only_is_the_default(): void
    {
        $this->visit('192.168.1.20')->assertOk();
        $this->visit(self::PUBLIC_IP)->assertForbidden();
        $this->visit(self::PUBLIC_IP, path: '/settings')->assertForbidden();
    }

    public function test_forwarded_headers_from_untrusted_peers_are_refused(): void
    {
        $this->visit('127.0.0.1', ['X-Forwarded-For' => '10.0.0.1'])->assertForbidden();
        $this->visit(self::PUBLIC_IP, ['X-Forwarded-For' => '127.0.0.1'])->assertForbidden();
    }

    public function test_allowlist_mode(): void
    {
        DashboardAccessSetting::create(['mode' => 'allowlist', 'ip_allowlist' => ['203.0.113.0/24']]);

        $this->visit(self::PUBLIC_IP)->assertOk();
        $this->visit('127.0.0.1')->assertForbidden();
    }

    public function test_public_mode_with_access_key(): void
    {
        $this->post('/settings/access-key')->assertRedirect();
        $key = session('inertia.flash_data.secret.value');
        $this->assertStringStartsWith('tfdk_', $key);
        $this->assertStringNotContainsString($key, DashboardAccessSetting::sole()->access_key_hash);
        $this->put('/settings/access', ['mode' => 'public', 'ip_allowlist' => [], 'access_key_enabled' => true, 'accept_website_secret' => true, 'accept_api_keys' => true])->assertSessionHasNoErrors();
        $this->get('/')->assertOk();

        $this->flushSession();
        $this->get('/')->assertRedirect('/access');
        $this->getJson('/logs/x')->assertUnauthorized();
        $this->post('/access', ['access_key' => 'nope'])->assertSessionHasErrors('access_key');
        $this->get('/')->assertRedirect('/access');
        $this->post('/access', ['access_key' => $key])->assertRedirect('/');
        $this->get('/')->assertOk();

        // Rotating the key ends other sessions.
        DashboardAccessSetting::sole()->update(['access_key_hash' => 'rotated']);
        $this->get('/')->assertRedirect('/access');
    }

    public function test_access_key_guesses_are_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/access', ['access_key' => "guess{$i}"])->assertRedirect();
        }
        $this->post('/access', ['access_key' => 'guess6'])->assertStatus(429);
    }

    public function test_settings_that_would_lock_you_out_are_refused(): void
    {
        $base = ['access_key_enabled' => false, 'accept_website_secret' => true, 'accept_api_keys' => true];

        $this->put('/settings/access', ['mode' => 'allowlist', 'ip_allowlist' => ['203.0.113.1']] + $base)->assertSessionHasErrors('mode');
        $this->put('/settings/access', ['mode' => 'allowlist', 'ip_allowlist' => ['not-an-ip']] + $base)->assertSessionHasErrors('ip_allowlist.0');
        $this->put('/settings/access', ['mode' => 'lan', 'ip_allowlist' => [], 'access_key_enabled' => true] + $base)->assertSessionHasErrors('access_key_enabled');
        $this->assertDatabaseCount('dashboard_access_settings', 0);
    }

    public function test_console_and_environment_recover_access(): void
    {
        DashboardAccessSetting::create(['mode' => 'allowlist', 'ip_allowlist' => ['203.0.113.1'], 'access_key_enabled' => true, 'access_key_hash' => 'x']);
        $this->get('/')->assertForbidden();

        $this->artisan('trackflow:access lan --disable-key')->assertSuccessful();
        $this->get('/')->assertOk();

        config(['tracking.dashboard.force_mode' => 'public']);
        $this->visit(self::PUBLIC_IP)->assertOk();
    }

    public function test_the_tracking_api_is_reachable_regardless_of_dashboard_access(): void
    {
        $site = $this->website();
        $this->withServerVariables(['REMOTE_ADDR' => self::PUBLIC_IP]);
        $this->getJson("/api/v1/sites/{$site->public_id}/config")->assertOk();
    }

    public function test_security_headers_are_present(): void
    {
        $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options');
    }
}
