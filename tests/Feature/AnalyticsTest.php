<?php

namespace Tests\Feature;

use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Analytics\AnalyticsService;
use App\Services\RetentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function report(array $input = []): array
    {
        $service = app(AnalyticsService::class);

        return $service->report($service->filters($input));
    }

    /** @param array<string, string> $platforms @param array<string, mixed> $event */
    private function event(Website $site, string $status, array $platforms = [], array $event = []): TrackingEvent
    {
        $model = TrackingEvent::factory()->for($site)->create(['processing_status' => $status] + $event);
        foreach ($platforms as $platform => $state) {
            EventDelivery::create(['tracking_event_id' => $model->id, 'website_id' => $site->id, 'provider' => $platform, 'status' => $state, 'attempts' => 1]);
        }

        return $model;
    }

    public function test_an_empty_platform_reports_zeroes(): void
    {
        $report = $this->report();
        $this->assertSame([0, null], [$report['kpis']['total'], $report['kpis']['delivery_rate']]);
        $this->assertCount(7, $report['over_time']);
    }

    public function test_totals_match_the_stored_events(): void
    {
        $site = $this->website();
        $other = Website::factory()->create();
        $this->event($site, 'delivered', ['meta' => 'delivered', 'tiktok' => 'delivered']);
        $this->event($site, 'partial', ['meta' => 'delivered', 'tiktok' => 'failed'], ['source' => 'server']);
        $this->event($site, 'queued', [], ['event_name' => 'PageView', 'is_conversion' => false]);
        $this->event($site, 'delivered', ['meta' => 'delivered'], ['received_at' => now()->subDays(2)]);
        $this->event($site, 'delivered', ['meta' => 'delivered'], ['received_at' => now()->subDays(8)]);
        $this->event($site, 'delivered', ['meta' => 'delivered'], ['is_test' => true]);
        $this->event($other, 'failed', ['meta' => 'failed']);

        $k = $this->report()['kpis'];
        $this->assertSame([5, 4, 1, 2, 2, 1, 4], [$k['total'], $k['browser'], $k['server'], $k['delivered'], $k['failed'], $k['pending'], $k['conversions']]);
        $this->assertSame(66.7, $k['delivery_rate']);
        $this->assertSame(1, $this->report()['previous']['total']);
        $this->assertSame(4, $this->report(['website_id' => $site->id])['kpis']['total']);
        $this->assertSame(1, $this->report(['event_name' => 'PageView'])['kpis']['total']);

        $tiktok = $this->report(['platform' => 'tiktok']);
        $this->assertSame([2, 50.0], [$tiktok['kpis']['total'], $tiktok['kpis']['delivery_rate']]);
    }

    public function test_days_follow_the_reporting_timezone(): void
    {
        config(['tracking.reporting_timezone' => 'Asia/Dhaka']);
        $this->travelTo('2026-03-10 12:00:00');
        $this->event($this->website(), 'delivered', [], ['received_at' => '2026-03-09 19:00:00']); // 01:00 on the 10th in Dhaka

        $days = collect($this->report()['over_time'])->pluck('total', 'date');
        $this->assertSame([0, 1], [$days['2026-03-09'], $days['2026-03-10']]);
    }

    public function test_late_results_update_an_old_day(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site);
        $event = $this->event($site, 'failed', [], ['received_at' => now()->subDays(4), 'event_time' => now()->subDays(4)]);
        $this->assertSame(1, $this->report()['kpis']['failed']);

        $this->post("/logs/{$event->public_id}/replay")->assertRedirect();

        $k = $this->report()['kpis'];
        $this->assertSame([0, 1], [$k['failed'], $k['delivered']]);
    }

    public function test_retention_erases_identities_then_events_but_keeps_totals(): void
    {
        $site = $this->website();
        $site->update(['retention_settings' => ['events_days' => 60, 'pii_days' => 10, 'logs_days' => 10]]);
        $keep = $this->event($site, 'delivered');
        $identity = $this->event($site, 'delivered', ['meta' => 'delivered'], ['received_at' => now()->subDays(20)]);
        $identity->deliveries()->update(['request_payload' => '{"a":1}']);
        $gone = $this->event($site, 'delivered', [], ['received_at' => now()->subDays(80)]);

        $result = app(RetentionService::class)->prune();

        $this->assertSame([1, 1], [$result['events'], $result['identities']]);
        $this->assertNotNull($keep->refresh()->user_data);
        $this->assertNull($identity->refresh()->user_data);
        $this->assertNull($identity->deliveries()->first()->request_payload);
        $this->assertModelMissing($gone);

        $day = now()->subDays(80)->toDateString();
        $this->assertSame(1, $this->report(['from' => $day, 'to' => $day])['kpis']['total']);
    }

    public function test_reports_over_a_year_are_refused(): void
    {
        $this->get('/analytics?from=2024-01-01&to=2026-01-01')->assertSessionHasErrors('to');
    }
}
