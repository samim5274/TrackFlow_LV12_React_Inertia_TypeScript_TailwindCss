<?php

namespace Tests\Feature;

use App\Jobs\DeliverTrackingEvent;
use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsService;
use App\Services\Tracking\DeliveryService;
use App\Services\Tracking\EventActions;
use App\Services\Tracking\EventProcessor;
use App\Services\Tracking\UserDataNormalizer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** One test per confirmed finding in docs/audit/SST_AUDIT_REPORT_BN.md. */
class AuditFindingsTest extends TestCase
{
    use RefreshDatabase;

    private function delivery(array $attributes = [], array $event = []): EventDelivery
    {
        $website = $this->website();
        $pixel = $this->pixel($website);
        $model = TrackingEvent::factory()->create(['website_id' => $website->id, 'processing_status' => 'processing', 'processed_at' => now(), ...$event]);

        return EventDelivery::create([
            'tracking_event_id' => $model->id, 'tracking_pixel_id' => $pixel->id, 'integration_id' => $pixel->integration_id,
            'website_id' => $website->id, 'provider' => 'meta', 'status' => 'pending', ...$attributes,
        ]);
    }

    public function test_f01_timestamps_are_stored_in_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
    }

    public function test_f02_a_long_worker_outage_does_not_flood_the_queue(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $pending = $this->delivery();
        $retrying = $this->delivery(['status' => 'retrying', 'next_retry_at' => now()]);

        $this->travel(2)->hours();
        foreach (range(1, 10) as $i) {
            $this->artisan('trackflow:sweep');
            $this->travel(1)->minutes();
        }

        foreach ([$pending, $retrying] as $delivery) {
            $this->assertCount(1, Queue::pushed(DeliverTrackingEvent::class, fn ($job) => $job->deliveryId === $delivery->id));
        }
    }

    public function test_f03_a_leftover_job_does_not_skip_the_retry_delay(): void
    {
        $this->fakeMeta();
        $delivery = $this->delivery(['status' => 'retrying', 'next_retry_at' => now()->addMinutes(10)]);

        app(DeliveryService::class)->attempt($delivery->id);

        Http::assertNothingSent();
        $this->assertSame('retrying', $delivery->refresh()->status);
    }

    public function test_f04_a_delivery_that_keeps_crashing_the_worker_stops(): void
    {
        $this->fakeMeta();
        $delivery = $this->delivery(['attempts' => config('tracking.delivery.max_attempts')]);

        app(DeliveryService::class)->attempt($delivery->id);

        Http::assertNothingSent();
        $this->assertSame('failed', $delivery->refresh()->status);
        $this->assertSame('worker_interrupted', $delivery->error_code);
    }

    public function test_f05_consent_is_checked_again_before_sending(): void
    {
        $this->fakeMeta();
        $delivery = $this->delivery();
        $website = $delivery->website;
        $website->update(['tracking_config' => ['consent_mode' => 'opt_in']]);

        app(DeliveryService::class)->attempt($delivery->id);
        $this->assertSame('skipped', $delivery->refresh()->status);

        $event = $delivery->event->refresh();
        app(EventActions::class)->replay($event->load('website'));
        app(EventProcessor::class)->process($event->id);
        Http::assertNothingSent();
    }

    public function test_f06_a_later_server_copy_completes_the_identity_of_a_waiting_event(): void
    {
        Queue::fake();
        $website = $this->website();
        $this->collect($website, ['event_name' => 'Lead', 'event_id' => 'x-1', 'user_data' => ['fbp' => 'fb.1.1.2']])->assertStatus(202);
        $this->send(['event_name' => 'Lead', 'event_id' => 'x-1', 'user_data' => ['email' => 'buyer@example.com', 'fbp' => 'other']])->assertJson(['duplicate' => true]);

        $event = TrackingEvent::sole();
        $this->assertSame('buyer@example.com', $event->user_data['em']);
        $this->assertSame('fb.1.1.2', $event->user_data['fbp']);

        // Not once it has been sent, and never from the public endpoint.
        $event->update(['processing_status' => 'delivered']);
        $this->send(['event_name' => 'Lead', 'event_id' => 'x-1', 'user_data' => ['phone' => '01712345678']]);
        $this->assertArrayNotHasKey('ph', $event->refresh()->user_data);
        $this->send(['event_name' => 'Lead', 'event_id' => 'x-2', 'user_data' => ['external_id' => '7']]);
        $this->collect($website, ['event_name' => 'Lead', 'event_id' => 'x-2', 'user_data' => ['email' => 'forged@example.com', 'fbp' => 'fb.1.3.4']]);
        $second = TrackingEvent::where('event_id', 'x-2')->sole();
        $this->assertArrayNotHasKey('em', $second->user_data);
        $this->assertSame('fb.1.3.4', $second->user_data['fbp']);
    }

    public function test_f07_bangla_digits_in_phone_numbers(): void
    {
        $normalizer = app(UserDataNormalizer::class);

        $this->assertSame('8801712345678', $normalizer->phoneDigits('০১৭১২-৩৪৫৬৭৮', '880'));
        $this->assertSame('8801712345678', $normalizer->phoneDigits('+880 (0)1712 345678', '880'));
        $this->assertSame('8801712345678', $normalizer->phoneDigits('01712345678', '880'));
        $this->assertSame(hash('sha256', 'রহিম'), $normalizer->hashedMetaStyle(['fn' => ' রহিম '], '880')['fn']);
    }

    public function test_f08_a_proxy_that_only_sends_other_headers_is_not_local(): void
    {
        foreach (['CF-Connecting-IP', 'X-Real-IP', 'Via', 'X-Forwarded-Host', 'X-Forwarded-Proto'] as $header) {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/', [$header => 'example.com'])->assertForbidden();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/', ['X-Real-IP' => ''])->assertOk();
    }

    public function test_f09_identity_cleanup_also_covers_platform_responses(): void
    {
        $delivery = $this->delivery(
            ['status' => 'failed', 'request_payload' => ['a' => 1], 'response_body' => ['echo' => 'x']],
            ['processing_status' => 'failed', 'received_at' => now()->subDays(40), 'context' => ['title' => 'Private', 'referrer' => 'https://a.example/', 'client_id' => 'c1', 'utm' => ['source' => 'x']]],
        );
        $this->artisan('trackflow:prune');

        $delivery->refresh();
        $this->assertNull($delivery->request_payload);
        $this->assertNull($delivery->response_body);
        $this->assertNull($delivery->event->user_data);
        $this->assertSame(['utm' => ['source' => 'x']], $delivery->event->context);
    }

    public function test_f10_retention_of_one_website_does_not_freeze_another(): void
    {
        $short = $this->website();
        $short->update(['retention_settings' => ['events_days' => 5]]);
        $long = Website::factory()->create();
        foreach ([$short, $long] as $site) {
            TrackingEvent::factory()->create(['website_id' => $site->id, 'processing_status' => 'queued', 'received_at' => now()->subDays(10)]);
        }
        $this->artisan('trackflow:prune');

        // A late delivery on the other website must still reach its totals.
        $event = $long->events()->sole();
        app(EventProcessor::class)->process($event->id);
        $day = now()->subDays(10)->toDateString();
        $analytics = app(AnalyticsService::class);
        $report = $analytics->report($analytics->filters(['from' => $day, 'to' => $day, 'website_id' => $long->id]));
        $this->assertSame(0, $report['kpis']['pending']);
        $this->assertSame(1, $report['kpis']['total']);
        $old = $analytics->report($analytics->filters(['from' => $day, 'to' => $day, 'website_id' => $short->id]));
        $this->assertSame(1, $old['kpis']['total']);
    }

    public function test_f11_pruning_runs_at_night_in_the_reporting_timezone(): void
    {
        config(['tracking.reporting_timezone' => 'Asia/Dhaka']);
        $schedule = new Schedule;
        $this->app->instance(Schedule::class, $schedule);
        Facade::clearResolvedInstance(Schedule::class);
        require base_path('routes/console.php');

        $prune = collect($schedule->events())->first(fn ($e) => str_contains((string) $e->command, 'trackflow:prune'));
        $this->assertSame('03:10', $prune->nextRunDate()->setTimezone('Asia/Dhaka')->format('H:i'));
    }

    public function test_f12_database_errors_are_logged_without_values(): void
    {
        $path = storage_path('logs/audit-f12.log');
        @unlink($path);
        config(['logging.channels.f12' => ['driver' => 'single', 'path' => $path], 'logging.default' => 'f12']);
        try {
            DB::table('nope')->where('email', 'patient@example.com')->get();
        } catch (\Throwable $e) {
            report($e);
        }
        $log = (string) file_get_contents($path);
        @unlink($path);
        $this->assertStringContainsString('nope', $log);
        $this->assertStringNotContainsString('patient@example.com', $log);
    }

    public function test_f13_a_time_in_milliseconds_is_explained(): void
    {
        $this->website();
        $this->send(['event_time' => now()->getTimestampMs()])->assertStatus(422)
            ->assertJsonPath('errors.event_time.0', 'The event time must be in seconds, not milliseconds.');
    }
}
