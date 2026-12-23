<?php

namespace Tests\Feature;

use App\Models\DashboardAccessSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DoctorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_development_computer_gets_warnings_but_a_live_server_fails(): void
    {
        config(['app.debug' => true, 'app.url' => 'http://localhost']);
        $this->artisan('trackflow:doctor')->expectsOutputToContain('WARN')->assertSuccessful();
        $this->artisan('trackflow:doctor --production')->expectsOutputToContain('Set APP_DEBUG=false')->assertFailed();
    }

    public function test_an_open_dashboard_without_login_always_fails(): void
    {
        config(['tracking.dashboard.force_mode' => null]);
        DashboardAccessSetting::current()->fill(['mode' => 'public'])->save();
        $this->artisan('trackflow:doctor')->expectsOutputToContain('no owner account')->assertFailed();
    }

    public function test_it_never_prints_a_secret(): void
    {
        config(['tracking.backup.key' => base64_encode(str_repeat('k', 32)), 'tracking.health.token' => 'health-secret', 'database.connections.sqlite.password' => 'db-secret']);
        $this->artisan('trackflow:doctor')->doesntExpectOutputToContain('health-secret')->doesntExpectOutputToContain('db-secret')
            ->doesntExpectOutputToContain(config('app.key'))->doesntExpectOutputToContain(base64_encode(str_repeat('k', 32)));
    }

    public function test_log_files_hold_no_personal_data_or_tokens(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'tf-log');
        foreach (['single' => [], 'json' => ['driver' => 'single']] as $channel => $change) {
            file_put_contents($file, '');
            config(["logging.channels.{$channel}" => [...config("logging.channels.{$channel}"), ...$change, 'path' => $file]]);
            Log::forgetChannel($channel);
            Log::channel($channel)->error('Refused rahim@example.com, +8801712345678', ['exception' => new \RuntimeException('Bearer EAABsbCS1234567890 for 01712-345678'), 'order' => 1712345678]);
            $line = file_get_contents($file);
            $this->assertStringContainsString('[email]', $line);
            $this->assertStringContainsString('1712345678', $line, 'an order number is not a phone number');
            foreach (['rahim', '8801712345678', '01712-345678', 'EAABsbCS'] as $secret) {
                $this->assertStringNotContainsString($secret, $line, $channel);
            }
            if ($channel === 'json') {
                $this->assertSame('ERROR', json_decode($line, true, flags: JSON_THROW_ON_ERROR)['level_name']);
            }
        }
        unlink($file);
    }
}
