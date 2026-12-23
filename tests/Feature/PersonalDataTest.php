<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\EventDelivery;
use App\Models\TrackingEvent;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonalDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_persons_data_is_found_and_deleted_and_nobody_elses(): void
    {
        $this->fakeMeta();
        $site = $this->website(['default_phone_country_code' => '880']);
        $this->pixel($site);
        $this->collect($site, ['event_id' => 'visit', 'context' => ['client_id' => 'browser-1']]);
        $this->send(['event_id' => 'e1', 'user_data' => ['email' => ' Rahim@Example.com', 'phone' => '01712345678'], 'context' => ['client_id' => 'browser-1']]);
        $this->send(['event_id' => 'e2', 'user_data' => ['phone' => '+880 1712-345678']]);
        $this->send(['event_id' => 'e3', 'user_data' => ['email' => hash('sha256', 'rahim@example.com')]]);
        $this->send(['event_id' => 'other', 'user_data' => ['email' => 'karim@example.com'], 'context' => ['client_id' => 'browser-1']]);

        $this->postJson('/privacy/search', ['email' => 'rahim@example.com'])->assertOk()->assertJson(['events' => 2, 'linked' => 1, 'websites' => [$site->name => 3], 'sent_to' => ['meta']]);
        $this->postJson('/privacy/search', ['phone' => '০১৭১২৩৪৫৬৭৮'])->assertJson(['events' => 2]);
        $this->postJson('/privacy/search', ['email' => 'nobody@example.com'])->assertJson(['events' => 0, 'linked' => 0]);
        $this->postJson('/privacy/search', [])->assertStatus(422);

        $this->delete('/privacy', ['email' => 'RAHIM@example.com', 'phone' => '01712345678'])->assertRedirect();
        $this->assertSame(['other'], TrackingEvent::pluck('event_id')->all());
        $this->assertSame(1, EventDelivery::count());
        $this->assertSame([TrackingEvent::sole()->id], DB::table('tracking_logs')->whereNotNull('tracking_event_id')->distinct()->pluck('tracking_event_id')->all());
        $this->assertStringNotContainsStringIgnoringCase('rahim', AuditLog::all()->toJson());
        $this->assertStringNotContainsString('1712', AuditLog::all()->toJson());
    }

    public function test_events_from_before_the_index_can_be_indexed(): void
    {
        TrackingEvent::factory()->count(2)->create(); // Written without the index, like an old row.
        $this->get('/privacy')->assertInertia(fn ($page) => $page->where('unindexed', true));
        $this->artisan('trackflow:index-identities')->expectsOutputToContain('2 events indexed')->assertSuccessful();
        $this->get('/privacy')->assertInertia(fn ($page) => $page->where('unindexed', false));
        $this->postJson('/privacy/search', ['email' => 'buyer@example.com'])->assertJson(['events' => 2]);

        // The stored value is not the hash that platforms receive.
        $this->assertNotSame(hash('sha256', 'buyer@example.com'), TrackingEvent::first()->email_index);
        config(['tracking.identity_index_key' => 'another-key']);
        $this->postJson('/privacy/search', ['email' => 'buyer@example.com'])->assertJson(['events' => 0]);
        $this->artisan('trackflow:index-identities --all');
        $this->postJson('/privacy/search', ['email' => 'buyer@example.com'])->assertJson(['events' => 2]);
    }

    public function test_the_quality_page_counts_without_personal_data(): void
    {
        $site = $this->website();
        $this->send(['event_id' => 'a', 'event_source_url' => null, 'custom_data' => ['value' => 5]]);
        $this->send(['event_id' => 'a']);
        $this->send(['event_id' => 'b', 'custom_data' => ['value' => 5, 'currency' => 'BDT']]);
        $this->collect($site);

        $response = $this->get('/quality')->assertOk()->assertInertia(fn ($page) => $page->has('rows', 2)
            ->where('rows.0.event', 'Purchase')->where('rows.0.total', 2)->where('rows.0.duplicates', 1)->where('rows.0.duplicate_rate', 33)
            ->where('rows.0.match.em', 100)->where('rows.0.match.fbp', 0)->where('rows.0.server_rate', 100)
            // The website's default currency was filled in on arrival.
            ->where('rows.0.issues', [['missing_url', 50]]));
        $this->assertStringNotContainsStringIgnoringCase('buyer@example.com', $response->getContent());
        $this->get('/quality?website_id=999')->assertInertia(fn ($page) => $page->has('rows', 0));
    }

    public function test_a_website_can_report_in_its_own_timezone(): void
    {
        config(['tracking.reporting_timezone' => 'UTC']);
        $this->travelTo('2026-12-20 12:00:00');
        $site = $this->website();
        // 01:30 on 15 December in Dhaka.
        TrackingEvent::factory()->create(['website_id' => $site->id, 'received_at' => '2026-12-14 19:30:00', 'processing_status' => 'delivered']);
        $day = function (string $date) use ($site) {
            $analytics = app(AnalyticsService::class);

            return $analytics->report($analytics->filters(['from' => $date, 'to' => $date, 'website_id' => $site->id]))['kpis']['total'];
        };
        $this->assertSame([1, 0], [$day('2026-12-14'), $day('2026-12-15')]);

        $save = fn (array $data) => $this->put("/websites/{$site->id}", $data + ['name' => $site->name, 'url' => $site->url, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT'])->assertSessionHasNoErrors();
        $save(['tracking_config' => ['report_in_own_timezone' => true]]);
        $this->assertSame([0, 1], [$day('2026-12-14'), $day('2026-12-15')]);
        $this->get("/logs?website_id={$site->id}&from=2026-12-15&to=2026-12-15")->assertInertia(fn ($page) => $page->has('events.data', 1));

        // Deleted raw events: the old totals stay, whatever the timezone.
        DB::table('analytics_site_days')->where('website_id', $site->id)->where('date', '<=', '2026-12-15')->update(['is_frozen' => true]);
        TrackingEvent::query()->delete();
        $save(['timezone' => 'America/New_York']);
        $this->artisan('trackflow:aggregate --rebuild='.$site->id)->assertSuccessful();
        $this->assertSame(1, $day('2026-12-15'));
    }
}
