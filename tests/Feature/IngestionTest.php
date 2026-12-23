<?php

namespace Tests\Feature;

use App\Jobs\ProcessTrackingEvent;
use App\Models\TrackingEvent;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IngestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_browser_event_is_stored_and_queued_without_waiting_for_platforms(): void
    {
        $site = $this->website();

        $this->collect($site)->assertStatus(202)->assertJson(['accepted' => 1, 'results' => [['status' => 'accepted', 'event_id' => 'pv-1']]]);

        $event = TrackingEvent::sole();
        $this->assertSame(['browser', 'queued', $site->id], [$event->source, $event->processing_status, $event->website_id]);
        $this->assertSame('127.0.0.1', $event->user_data['client_ip_address']);
        Queue::assertPushed(ProcessTrackingEvent::class, 1);
        $this->assertNotNull($site->refresh()->last_event_at);
    }

    public function test_browser_cannot_forge_ip_or_choose_credentials(): void
    {
        $site = $this->website();

        $this->collect($site, ['user_data' => ['client_ip_address' => '8.8.8.8', 'access_token' => 'x', 'pixel_id' => '1'], 'pixel_id' => '999', 'access_token' => 'evil']);

        $user = TrackingEvent::sole()->user_data;
        $this->assertSame('127.0.0.1', $user['client_ip_address']);
        $this->assertSame(['client_ip_address', 'client_user_agent'], array_keys($user));
    }

    public function test_browser_event_from_another_domain_is_refused(): void
    {
        $site = $this->website();

        $this->collect($site, server: ['HTTP_ORIGIN' => 'https://evil.example'])->assertForbidden();
        $this->collect($site, server: ['HTTP_ORIGIN' => ''])->assertForbidden();
        $this->collect($site, ['event_source_url' => 'https://evil.example/'])->assertStatus(422)->assertJsonPath('results.0.reason', 'url_not_allowed');
        $this->collect($site, server: ['HTTP_ORIGIN' => "https://{$site->domain}.evil.example"])->assertForbidden();
        $this->assertDatabaseCount('tracking_events', 0);
    }

    public function test_www_and_opted_in_subdomains_are_allowed(): void
    {
        $site = $this->website();

        $this->collect($site, server: ['HTTP_ORIGIN' => "https://www.{$site->domain}"])->assertStatus(202);
        $this->collect($site, ['event_id' => 'x'], ['HTTP_ORIGIN' => "https://a.{$site->domain}"])->assertForbidden();
        $site->domains()->update(['include_subdomains' => true]);
        $this->collect($site, ['event_id' => 'x'], ['HTTP_ORIGIN' => "https://a.{$site->domain}"])->assertStatus(202);
    }

    public function test_verified_domains_can_be_required(): void
    {
        $site = $this->website(['require_verified_domain' => true]);

        $this->collect($site)->assertForbidden();
        $site->domains()->update(['verified_at' => now()]);
        $this->collect($site)->assertStatus(202);
    }

    public function test_unknown_and_inactive_websites_are_refused(): void
    {
        $site = $this->website();
        $site->update(['is_active' => false]);

        $this->collect($site)->assertNotFound();
        $this->send()->assertForbidden();
    }

    public function test_duplicate_events_are_processed_once(): void
    {
        $this->website();

        $this->send()->assertStatus(202)->assertJson(['accepted' => true, 'duplicate' => false]);
        $this->send()->assertStatus(202)->assertJson(['accepted' => true, 'duplicate' => true]);

        $this->assertSame(1, TrackingEvent::sole()->duplicate_count);
        Queue::assertPushed(ProcessTrackingEvent::class, 1);
    }

    public function test_browser_and_server_copies_deduplicate(): void
    {
        $site = $this->website();

        $this->collect($site, ['event_name' => 'Purchase', 'event_id' => 'order-1', 'custom_data' => ['value' => 5, 'currency' => 'USD']])->assertStatus(202);
        $this->send()->assertJson(['duplicate' => true]);
        $this->assertDatabaseCount('tracking_events', 1);
    }

    public function test_same_event_id_is_independent_across_names_and_websites(): void
    {
        $this->website();
        Website::factory()->withSecret('tfsk_other')->create();

        $this->send();
        $this->send(['event_name' => 'Lead'])->assertJson(['duplicate' => false]);
        $this->send(key: 'tfsk_other')->assertJson(['duplicate' => false]);
        $this->assertDatabaseCount('tracking_events', 3);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidEvents(): array
    {
        return [
            'no name' => [['event_name' => ''], 'event_name'],
            'markup in name' => [['event_name' => '<script>'], 'event_name'],
            'no id' => [['event_id' => null], 'event_id'],
            'id with spaces' => [['event_id' => 'a b'], 'event_id'],
            'purchase without value' => [['custom_data' => ['currency' => 'USD']], 'custom_data.value'],
            'negative value' => [['custom_data' => ['value' => -1]], 'custom_data.value'],
            'bad currency' => [['custom_data' => ['value' => 1, 'currency' => 'DOLLAR']], 'custom_data.currency'],
            'script url' => [['event_source_url' => 'javascript:alert(1)'], 'event_source_url'],
            'too old' => [['event_time' => 1_600_000_000], 'event_time'],
            'in the future' => [['event_time' => 4_000_000_000], 'event_time'],
            'unknown action source' => [['action_source' => 'moon'], 'action_source'],
        ];
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('invalidEvents')]
    public function test_invalid_events_are_rejected(array $override, string $field): void
    {
        $this->website();

        $response = $this->send($override)->assertStatus(422);

        $this->assertArrayHasKey($field, $response->json('errors'));
        $this->assertDatabaseCount('tracking_events', 0);
        $this->assertDatabaseHas('tracking_logs', ['stage' => 'validation']);
    }

    public function test_batches_report_each_event_and_are_limited(): void
    {
        $this->website();
        $good = ['event_name' => 'Lead', 'event_id' => 'a'];

        $this->withToken(self::SECRET)->postJson('/api/v1/events', ['events' => [$good, $good, ['event_name' => 'Lead'], 'junk']])
            ->assertStatus(202)->assertJsonPath('accepted', 1)
            ->assertJsonPath('results.*.status', ['accepted', 'duplicate', 'invalid', 'invalid']);
        $this->withToken(self::SECRET)->postJson('/api/v1/events', ['events' => array_fill(0, 21, $good)])->assertStatus(422);
    }

    public function test_personal_data_is_encrypted_and_prohibited_data_is_never_stored(): void
    {
        $this->website();

        $this->send([
            'event_source_url' => 'https://shop.example/thanks?email=a@b.com&token=abc&utm_source=fb#frag',
            'custom_data' => ['value' => 1, 'password' => 'hunter2', 'card_number' => '4111111111111111', 'cvv' => '123', 'note' => '4111 1111 1111 1111', 'contact' => 'me@example.com', 'nested' => ['api_key' => 'k', 'ok' => 'yes']],
        ])->assertStatus(202);

        $row = (array) DB::table('tracking_events')->first();
        $this->assertStringNotContainsStringIgnoringCase('buyer@example.com', json_encode($row));
        $event = TrackingEvent::sole();
        $this->assertSame('Buyer@Example.com', $event->user_data['em']);
        $this->assertEquals(['value' => 1.0, 'note' => '[redacted]', 'contact' => '[redacted]', 'nested' => ['ok' => 'yes'], 'currency' => 'USD'], $event->custom_data);
        $this->assertSame('https://shop.example/thanks?email=redacted&token=redacted&utm_source=fb', $event->event_source_url);
    }

    public function test_consent_is_enforced(): void
    {
        $site = $this->website();
        $this->send(['consent' => ['marketing' => false]])->assertStatus(202)->assertJson(['accepted' => false, 'reason' => 'marketing_consent_denied']);

        $site->update(['tracking_config' => ['consent_mode' => 'opt_in']]);
        $this->send()->assertJson(['reason' => 'consent_required']);
        $this->assertDatabaseCount('tracking_events', 0);
        $this->send(['consent' => ['marketing' => true]])->assertJson(['accepted' => true]);
    }

    public function test_bots_and_disabled_events_are_ignored(): void
    {
        $site = $this->website(['disabled_events' => ['Search']]);

        $this->collect($site, server: ['HTTP_USER_AGENT' => 'Googlebot/2.1'])->assertJsonPath('results.0.reason', 'bot_filtered');
        $this->collect($site, ['event_name' => 'Search'])->assertJsonPath('results.0.reason', 'event_disabled');
        $this->assertDatabaseCount('tracking_events', 0);
    }

    public function test_malformed_and_oversized_bodies_are_refused(): void
    {
        $this->website();

        $this->call('POST', '/api/v1/collect', server: ['CONTENT_TYPE' => 'text/plain'], content: '{nope')->assertStatus(400);
        $this->send(['custom_data' => ['value' => 1, 'x' => str_repeat('a', 70 * 1024)]])->assertStatus(413);
    }

    public function test_rate_limits_apply_to_browsers_and_keys(): void
    {
        config(['tracking.rate_limits.browser_per_ip' => 2, 'tracking.rate_limits.server_per_key' => 2]);
        $site = $this->website();

        foreach (['a', 'b'] as $id) {
            $this->collect($site, ['event_id' => $id])->assertStatus(202);
            $this->send(['event_id' => $id])->assertStatus(202);
        }
        $this->collect($site, ['event_id' => 'c'])->assertStatus(429)->assertHeader('Retry-After');
        $this->send(['event_id' => 'c'])->assertStatus(429);
    }

    public function test_site_config_exposes_nothing_private(): void
    {
        $site = $this->website();
        $this->pixel($site, pixel: ['external_id' => '555000111222']);

        $body = $this->getJson("/api/v1/sites/{$site->public_id}/config")->assertOk()->assertJsonPath('auto.page_view', true)->getContent();

        $this->assertStringNotContainsString('meta-token', $body);
        $this->assertStringNotContainsString('555000111222', $body);
        $this->assertStringNotContainsString($site->ingest_key_hash, $body);
    }

    public function test_cors_allows_the_public_endpoint(): void
    {
        $site = $this->website();
        $this->collect($site)->assertHeader('Access-Control-Allow-Origin', '*');
    }
}
