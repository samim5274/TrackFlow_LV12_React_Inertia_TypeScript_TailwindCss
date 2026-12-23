<?php

namespace Tests\Feature;

use App\Jobs\DeliverTrackingEvent;
use App\Jobs\ProcessTrackingEvent;
use App\Models\EventDelivery;
use App\Models\FailedEventRecord;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Tracking\DeliveryService;
use App\Services\Tracking\EventActions;
use App\Services\Tracking\EventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_event_travels_from_the_api_to_the_platform(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $pixel = $this->pixel($site);

        $this->send()->assertStatus(202);

        $event = TrackingEvent::sole();
        $delivery = EventDelivery::sole();
        $this->assertSame('delivered', $event->processing_status);
        $this->assertSame(['delivered', 1, 200, 'trace-1'], [$delivery->status, $delivery->attempts, $delivery->http_status, $delivery->platform_request_id]);
        $this->assertNotNull($event->completed_at);
        $this->assertNotNull($pixel->refresh()->last_event_at);
        $this->assertNotNull($pixel->integration->last_success_at);
        Http::assertSentCount(1);
    }

    public function test_events_only_reach_pixels_of_their_own_website(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site, pixel: ['external_id' => '11111']);
        $this->pixel(Website::factory()->create(), pixel: ['external_id' => '22222']);

        $this->send();

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/11111/events'));
    }

    public function test_one_failing_platform_does_not_affect_the_others(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 400),
            'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK', 'request_id' => 'tt-1']),
        ]);
        $site = $this->website();
        $this->pixel($site);
        $this->pixel($site, 'tiktok', ['external_id' => 'C1ABCDEFGH']);

        $this->send();

        $this->assertSame('partial', TrackingEvent::sole()->processing_status);
        $failure = FailedEventRecord::sole();
        $this->assertSame(['meta', '190', false], [$failure->provider, $failure->error_code, $failure->is_retryable]);
        $this->assertStringContainsString('Invalid OAuth access token', $failure->error_message);
    }

    public function test_http_200_with_an_error_body_is_not_success(): void
    {
        Http::fake(['*' => Http::sequence()->push(['code' => 40001, 'message' => 'Bad token'], 200)->push(['events_received' => 0], 200)]);
        $site = $this->website();
        $this->pixel($site, 'tiktok', ['external_id' => 'C1ABCDEFGH']);
        $this->send();
        $site->pixels()->detach();
        $this->pixel($site);
        $this->send(['event_id' => 'order-2']);

        $this->assertSame(['failed', 'failed'], EventDelivery::pluck('status')->all());
    }

    public function test_transient_failures_are_retried_with_backoff_until_exhausted(): void
    {
        config(['queue.default' => 'database', 'tracking.delivery.max_attempts' => 3]);
        Queue::fake();
        Http::fake(['*' => Http::response('upstream down', 503)]);
        $site = $this->website();
        $this->pixel($site);
        $event = TrackingEvent::factory()->for($site)->create();
        app(EventProcessor::class)->process($event->id);
        $delivery = EventDelivery::sole();
        $deliveries = app(DeliveryService::class);

        $deliveries->attempt($delivery->id);
        $delivery->refresh();
        $this->assertSame(['retrying', 1], [$delivery->status, $delivery->attempts]);
        $this->assertTrue($delivery->next_retry_at->between(now()->addSeconds(25), now()->addSeconds(40)));
        Queue::assertPushed(DeliverTrackingEvent::class, fn ($job) => $job->delay >= 30);

        $this->travelTo($delivery->next_retry_at);
        $deliveries->attempt($delivery->id);
        $this->assertTrue($delivery->refresh()->next_retry_at->gt(now()->addSeconds(110)), 'Backoff grows.');
        $this->travelTo($delivery->next_retry_at);
        $deliveries->attempt($delivery->id);
        $this->assertSame(['failed', 3], [$delivery->refresh()->status, $delivery->attempts]);
        $this->assertTrue(FailedEventRecord::sole()->is_retryable);
        $this->assertSame('failed', $event->refresh()->processing_status);

        $deliveries->attempt($delivery->id);
        Http::assertSentCount(3);
    }

    public function test_connection_errors_retry_and_never_leak_the_token(): void
    {
        Http::fake(fn ($request) => throw new ConnectionException('cURL error 28 for '.$request->url()));
        $site = $this->website();
        $this->pixel($site);

        $this->send();

        $delivery = EventDelivery::sole();
        $this->assertSame(['retrying', 'connection_error'], [$delivery->status, $delivery->error_code]);
        foreach (['event_deliveries', 'tracking_logs', 'integrations', 'failed_event_records'] as $table) {
            $this->assertStringNotContainsString('meta-token-1234567890', json_encode(DB::table($table)->get()), $table);
        }
    }

    public function test_retry_after_is_respected(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '900'])]);
        $site = $this->website();
        $this->pixel($site);
        $this->send();

        $this->assertTrue(EventDelivery::sole()->next_retry_at->between(now()->addSeconds(890), now()->addSeconds(910)));
    }

    public function test_circuit_opens_after_repeated_failures_without_using_attempts(): void
    {
        config(['tracking.circuit_breaker.threshold' => 2]);
        Http::fake(['*' => Http::response('', 500)]);
        $site = $this->website();
        $this->pixel($site);

        foreach (['a', 'b', 'c'] as $id) {
            $this->send(['event_id' => $id]);
        }

        Http::assertSentCount(2);
        $paused = EventDelivery::latest('id')->first();
        $this->assertSame(['retrying', 0], [$paused->status, $paused->attempts]);
    }

    public function test_the_sweeper_runs_due_retries_and_recovers_lost_events(): void
    {
        Http::fake(['*' => Http::sequence()->push('', 503)->push(['events_received' => 1])->push(['events_received' => 1])]);
        $site = $this->website();
        $this->pixel($site);
        $this->send();
        TrackingEvent::factory()->for($site)->create(['received_at' => now()]);

        $this->artisan('trackflow:sweep')->assertSuccessful();
        $this->assertSame(['processing', 'stored'], TrackingEvent::orderBy('id')->pluck('processing_status')->all());

        $this->travel(5)->minutes();
        $this->artisan('trackflow:sweep')->assertSuccessful();
        $this->assertSame(['delivered', 'delivered'], TrackingEvent::orderBy('id')->pluck('processing_status')->all());
    }

    public function test_jobs_are_idempotent(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site);
        $this->send();

        ProcessTrackingEvent::dispatchSync(TrackingEvent::sole()->id);
        DeliverTrackingEvent::dispatchSync(EventDelivery::sole()->id);

        Http::assertSentCount(1);
        $this->assertDatabaseCount('event_deliveries', 1);
    }

    public function test_manual_retry_resolves_the_failure(): void
    {
        Http::fake(['*' => Http::sequence()->push(['error' => ['message' => 'Bad', 'code' => 190]], 400)->push(['events_received' => 1])]);
        $site = $this->website();
        $this->pixel($site);
        $this->send();

        $this->post('/failed/retry', ['ids' => [FailedEventRecord::sole()->id]])->assertRedirect();

        $this->assertSame('delivered', TrackingEvent::sole()->processing_status);
        $this->assertSame('delivered', FailedEventRecord::sole()->resolution);
    }

    public function test_replay_sends_again_with_the_same_event_id(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site);
        $this->send();

        $this->assertTrue(app(EventActions::class)->replay(TrackingEvent::with('website')->sole()));

        Http::assertSentCount(2);
        $this->assertSame(['order-1'], Http::recorded()->map(fn ($pair) => $pair[0]['data'][0]['event_id'])->unique()->values()->all());
        $this->assertSame('delivered', TrackingEvent::sole()->processing_status);
    }

    public function test_disabled_pixels_receive_nothing(): void
    {
        $site = $this->website();
        $this->pixel($site, pixel: ['is_active' => false]);
        $this->send();

        $this->assertSame('processed', TrackingEvent::sole()->processing_status);
        $this->assertDatabaseCount('event_deliveries', 0);
    }

    public function test_mappings_rename_filter_and_add_parameters(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site);
        $this->post('/mappings', [
            'website_id' => $site->id, 'platform' => 'meta', 'tracking_pixel_id' => null, 'source_event' => 'Purchase', 'target_event' => 'BigOrder', 'is_enabled' => true, 'priority' => 1,
            'conditions' => [['field' => 'custom_data.value', 'operator' => 'greater_than', 'value' => '500']],
            'parameters' => [['target_key' => 'order_ref', 'source_type' => 'field', 'source_value' => 'custom_data.order_id'], ['target_key' => 'tier', 'source_type' => 'static', 'source_value' => 'gold']],
        ])->assertSessionHasNoErrors();

        $this->send();
        Http::assertNothingSent();

        $this->send(['event_id' => 'big', 'custom_data' => ['value' => 900, 'order_id' => 'Z-9']]);
        Http::assertSent(fn ($r) => $r['data'][0]['event_name'] === 'BigOrder' && $r['data'][0]['custom_data']['order_ref'] === 'Z-9' && $r['data'][0]['custom_data']['tier'] === 'gold');
    }

    public function test_pixel_mapping_replaces_the_platform_mapping_and_can_block(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $a = $this->pixel($site, pixel: ['external_id' => '11111']);
        $this->pixel($site, pixel: ['external_id' => '22222']);
        $site->mappings()->create(['platform' => 'meta', 'source_event' => 'Purchase', 'target_event' => 'General', 'is_enabled' => true, 'priority' => 1]);
        $site->mappings()->create(['platform' => 'meta', 'tracking_pixel_id' => $a->id, 'source_event' => 'Purchase', 'target_event' => 'X', 'is_enabled' => false, 'priority' => 9]);

        $this->send();

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/22222/') && $r['data'][0]['event_name'] === 'General');
    }

    public function test_events_with_no_queue_stay_stored_for_the_sweeper(): void
    {
        config(['queue.default' => 'broken', 'queue.connections.broken' => ['driver' => 'nope']]);
        $this->website();

        $this->send()->assertStatus(202)->assertJson(['accepted' => true]);
        $this->assertSame('stored', TrackingEvent::sole()->processing_status);
    }
}
