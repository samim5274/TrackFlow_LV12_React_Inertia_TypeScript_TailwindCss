<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Services\Operations\Alerts;
use App\Services\Operations\BackupFile;
use App\Services\Operations\BackupService;
use App\Services\QueueMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    private const HOOK = 'https://localhost/alert/secret-path';

    private function running(): void
    {
        config(['queue.default' => 'database']);
        Cache::put(QueueMonitor::WORKER_KEY, now()->timestamp);
        Cache::put(QueueMonitor::SCHEDULER_KEY, now()->timestamp);
    }

    /** @param array<string, mixed> $settings */
    private function alertsOn(array $settings = []): void
    {
        config(['tracking.webhook.unsafe_allowed_hosts' => ['localhost']]);
        AppSetting::write('alerts', $settings + ['enabled' => true, 'emails' => ['ops@example.com'], 'webhook_url' => self::HOOK] + Alerts::DEFAULTS);
    }

    /** @return list<string> */
    private function mail(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage()->getSubject()."\n".$m->getOriginalMessage()->getTextBody())->all();
    }

    public function test_a_stopped_worker_is_reported_once_then_again_after_the_cooldown_then_resolved(): void
    {
        Http::fake();
        Queue::fake();
        $this->running();
        $this->alertsOn();
        $alerts = app(Alerts::class);
        $this->assertSame(['new' => [], 'resolved' => []], $alerts->run());

        Cache::forget(QueueMonitor::WORKER_KEY);
        $this->assertCount(1, $alerts->run()['new']);
        $this->assertSame([], $alerts->run()['new']);
        $this->assertCount(1, $this->mail());
        $this->assertStringContainsString('worker is not running', $this->mail()[0]);
        Http::assertSent(fn ($r) => $r->url() === self::HOOK && str_contains($r['text'], 'worker'));
        Queue::assertNothingPushed();

        $this->travel(7)->hours();
        Cache::put(QueueMonitor::SCHEDULER_KEY, now()->timestamp);
        $this->assertCount(1, $alerts->run()['new']);

        $this->running();
        $this->assertCount(1, $alerts->run()['resolved']);
        $this->assertStringContainsString('Resolved', $this->mail()[2]);
        $this->assertDatabaseCount('alert_states', 0);
        $this->assertSame([], $alerts->run()['resolved']);
    }

    public function test_an_alert_that_could_not_be_sent_is_tried_again(): void
    {
        Http::fakeSequence()->push('', 500)->push('');
        $this->running();
        Cache::forget(QueueMonitor::WORKER_KEY);
        $this->alertsOn(['emails' => []]);

        $this->assertSame([], app(Alerts::class)->run()['new']);
        $this->assertCount(1, app(Alerts::class)->run()['new']);
    }

    public function test_delivery_problems_quiet_websites_and_crashed_jobs(): void
    {
        Http::fake();
        $this->running();
        $this->alertsOn();
        $site = $this->website();
        $pixel = $this->pixel($site);
        foreach (range(1, 12) as $i) {
            $event = TrackingEvent::factory()->create(['website_id' => $site->id, 'processing_status' => 'failed', 'received_at' => now()->subDay()->subHour(), 'user_data' => ['em' => 'patient@example.com']]);
            EventDelivery::create(['tracking_event_id' => $event->id, 'tracking_pixel_id' => $pixel->id, 'integration_id' => $pixel->integration_id, 'website_id' => $site->id, 'provider' => 'meta',
                'status' => $i > 6 ? 'failed' : 'delivered', 'error_code' => $i > 6 ? '190' : null, 'last_error' => $i > 6 ? 'patient@example.com' : null, 'last_attempt_at' => now()->subMinutes(5)]);
            foreach ([2, 3] as $day) {
                TrackingEvent::factory()->create(['website_id' => $site->id, 'processing_status' => 'delivered', 'received_at' => now()->subDays($day)->subHour()]);
            }
        }
        foreach (range(1, 40) as $i) {
            TrackingEvent::factory()->create(['website_id' => $site->id, 'processing_status' => 'delivered', 'received_at' => now()->subDays(4)->subHour()]);
        }
        DB::table('failed_jobs')->insert(['uuid' => 'u', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $text = implode("\n", app(Alerts::class)->run()['new']);
        $this->assertStringContainsString('50% of deliveries failed', $text);
        $this->assertStringContainsString('refused the access token', $text);
        $this->assertStringContainsString("{$site->name} has sent no events for 6 hours", $text);
        $this->assertStringContainsString('1 background jobs crashed', $text);
        $this->assertStringNotContainsString('patient', implode('', $this->mail()));

        $pixel->integration->update(['last_success_at' => now()]);
        $this->collect($site)->assertStatus(202);
        $resolved = implode("\n", app(Alerts::class)->run()['resolved']);
        $this->assertStringContainsString('refused the access token', $resolved);
        $this->assertStringContainsString('has sent no events', $resolved);
    }

    public function test_alert_settings(): void
    {
        config(['tracking.webhook.unsafe_allowed_hosts' => ['localhost']]);
        $data = ['enabled' => true, 'emails' => [], 'cooldown_hours' => 6, 'failure_rate' => 30, 'quiet_hours' => 6];
        $this->put('/settings/alerts', $data)->assertSessionHasErrors('emails');
        $this->put('/settings/alerts', [...$data, 'webhook_url' => 'https://127.0.0.1/x'])->assertSessionHasErrors('webhook_url');
        $this->put('/settings/alerts', [...$data, 'webhook_url' => self::HOOK])->assertSessionHasNoErrors();
        $this->put('/settings/alerts', [...$data, 'failure_rate' => 40])->assertSessionHasNoErrors();
        $this->assertSame([self::HOOK, 40], [Alerts::settings()['webhook_url'], Alerts::settings()['failure_rate']]);

        $this->assertStringNotContainsString('secret-path', $this->get('/settings')->assertOk()->getContent());
        $this->assertStringNotContainsString('secret-path', json_encode(DB::table('app_settings')->get()).json_encode(DB::table('audit_logs')->get()));
    }

    public function test_the_health_endpoint(): void
    {
        $this->getJson('/api/v1/health')->assertNotFound();
        config(['tracking.health.token' => 'health-token']);
        $this->getJson('/api/v1/health')->assertUnauthorized();
        $this->withToken('wrong')->getJson('/api/v1/health')->assertUnauthorized();

        $this->running();
        $this->withToken('health-token')->getJson('/api/v1/health')->assertOk()->assertJson(['status' => 'ok', 'checks' => ['database' => true, 'cache' => true, 'worker' => true, 'scheduler' => true, 'backlog' => true]]);
        TrackingEvent::factory()->create(['processing_status' => 'queued', 'received_at' => now()->subMinutes(20)]);
        Cache::forget(QueueMonitor::WORKER_KEY);
        $this->withToken('health-token')->getJson('/api/v1/health')->assertStatus(503)->assertJson(['checks' => ['worker' => false, 'backlog' => false], 'oldest_waiting_minutes' => 20]);
    }

    public function test_backups_are_encrypted_checked_and_pruned(): void
    {
        $dir = storage_path('framework/testing/backups');
        File::deleteDirectory($dir);
        config(['tracking.backup.path' => $dir]);
        $this->artisan('trackflow:backup')->expectsOutputToContain('TRACKFLOW_BACKUP_KEY')->assertFailed();
        $this->assertNotNull(AppSetting::read('backup')['error']);

        config(['tracking.backup.key' => base64_encode(random_bytes(32))]);
        File::ensureDirectoryExists($dir);
        foreach (['trackflow-20200101-000000.sql.gz.enc', 'pre-trackflow.sql'] as $old) {
            touch("{$dir}/{$old}", now()->subYear()->timestamp);
        }
        if (DB::getDriverName() === 'sqlite') {
            // SQLite cannot copy itself inside the transaction that wraps each test.
            touch("{$dir}/source.sqlite");
            config(['database.connections.source' => ['driver' => 'sqlite', 'database' => "{$dir}/source.sqlite"], 'tracking.backup.connection' => 'source']);
            DB::connection('source')->statement('create table tracking_events (id integer)');
        }
        $service = app(BackupService::class);
        $path = $service->create();

        $this->assertFileDoesNotExist("{$dir}/trackflow-20200101-000000.sql.gz.enc");
        $this->assertFileExists("{$dir}/pre-trackflow.sql");
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        $this->assertSame([], glob("{$dir}/*.part"));
        $this->assertStringNotContainsString('CREATE TABLE', file_get_contents($path));
        $this->assertNull(AppSetting::read('backup')['error']);

        $service->decrypt($path, "{$dir}/restored");
        $this->assertStringContainsString('tracking_events', file_get_contents("{$dir}/restored"));

        // Damage, a missing end and another key are all noticed.
        $bytes = file_get_contents($path);
        foreach (['flipped' => substr_replace($bytes, chr(ord($bytes[200]) ^ 1), 200, 1), 'cut' => substr($bytes, 0, -40)] as $name => $broken) {
            file_put_contents("{$dir}/{$name}", $broken);
            $this->artisan('trackflow:backup', ['--verify' => "{$dir}/{$name}"])->assertFailed();
        }
        $this->artisan('trackflow:backup', ['--verify' => $path])->assertSuccessful();
        config(['tracking.backup.key' => base64_encode(random_bytes(32))]);
        $this->artisan('trackflow:backup', ['--verify' => $path])->assertFailed();

        config(['tracking.backup.path' => public_path('build')]);
        $this->artisan('trackflow:backup')->expectsOutputToContain('must not be stored under public/')->assertFailed();
        File::deleteDirectory($dir);
    }

    public function test_large_backup_streams_survive_a_round_trip(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tfb');
        unlink($path);
        $key = random_bytes(32);
        $data = random_bytes(300_000);
        BackupFile::write($path, $key, str_split($data, 70_001));
        $this->assertTrue($data === implode('', iterator_to_array(BackupFile::read($path, $key), false)));
        unlink($path);
        $this->expectException(RuntimeException::class);
        iterator_to_array(BackupFile::read($path, $key));
    }
}
