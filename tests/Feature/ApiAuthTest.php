<?php

namespace Tests\Feature;

use App\Models\DashboardAccessSetting;
use App\Models\TrackingEvent;
use App\Models\Website;
use App\Services\Websites\WebsiteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_missing_and_wrong_keys_are_refused(): void
    {
        $site = $this->website();

        $this->postJson('/api/v1/events', [])->assertUnauthorized();
        $this->send(key: 'wrong')->assertUnauthorized();
        $this->send(key: $site->public_id)->assertUnauthorized();
        $this->send(key: $site->ingest_key_hash)->assertUnauthorized();
        $this->assertDatabaseCount('tracking_events', 0);
    }

    public function test_api_keys_are_limited_to_their_abilities_and_can_be_revoked(): void
    {
        $site = $this->website();
        [$key, $plain] = app(WebsiteService::class)->createApiKey($site, 'Backend', ['events:write'], null);
        $this->assertDatabaseMissing('api_keys', ['key_hash' => $plain]);

        $this->send(key: $plain)->assertStatus(202);
        $this->withToken($plain)->getJson('/api/v1/stats')->assertForbidden();
        $this->assertNotNull($key->refresh()->last_used_at);

        $this->delete("/websites/{$site->id}/api-keys/{$key->id}")->assertRedirect();
        $this->send(['event_id' => 'b'], $plain)->assertUnauthorized();
    }

    public function test_expired_keys_and_disabled_auth_methods_are_refused(): void
    {
        $site = $this->website();
        [$key, $plain] = app(WebsiteService::class)->createApiKey($site, 'Old', ['events:write'], null);
        $key->update(['expires_at' => now()->subMinute()]);
        $this->send(key: $plain)->assertUnauthorized();

        DashboardAccessSetting::create(['accept_website_secret' => false]);
        $this->send()->assertUnauthorized();
    }

    public function test_a_key_only_reads_its_own_website(): void
    {
        $this->website();
        $other = Website::factory()->create();
        TrackingEvent::factory()->for($other)->create(['event_id' => 'private']);

        $this->withToken(self::SECRET)->getJson('/api/v1/events/private')->assertNotFound();
        $this->withToken(self::SECRET)->getJson('/api/v1/stats')->assertOk()->assertJsonPath('data.totals.total', 0);
    }

    public function test_the_website_cannot_be_chosen_by_the_payload(): void
    {
        $site = $this->website();
        $other = Website::factory()->create();

        $this->send(['website_id' => $other->id, 'site_id' => $other->public_id])->assertStatus(202);
        $this->assertSame($site->id, TrackingEvent::sole()->website_id);
    }

    public function test_legacy_endpoint_still_works(): void
    {
        $site = $this->website();
        $other = Website::factory()->create();
        $body = ['event_name' => 'Lead', 'event_id' => 'l-1'];

        $this->postJson("/api/v1/track/{$site->public_id}", $body, ['X-Tracking-Key' => self::SECRET])->assertStatus(202);
        $this->postJson("/api/v1/track/{$other->public_id}", $body, ['X-Tracking-Key' => self::SECRET])->assertUnauthorized();
    }

    public function test_status_endpoint_reports_the_event(): void
    {
        $this->website();
        $this->send();
        $this->withToken(self::SECRET)->getJson('/api/v1/events/order-1')->assertOk()
            ->assertJsonPath('data.0.status', 'queued')->assertJsonMissing(['em' => 'Buyer@Example.com']);
    }
}
