<?php

namespace Tests\Feature;

use App\Models\BusinessAccount;
use App\Models\EventDelivery;
use App\Models\Integration;
use App\Models\TrackingEvent;
use App\Models\TrackingPixel;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = ['name' => 'Shop', 'url' => 'https://www.Shop.example/path', 'timezone' => 'Asia/Dhaka', 'currency' => 'bdt'];

    /** @return array<string, array{string, string}> */
    public static function pages(): array
    {
        return [
            'overview' => ['/', 'Dashboard'], 'websites' => ['/websites', 'Websites/Index'], 'integrations' => ['/integrations', 'Integrations/Index'],
            'pixels' => ['/pixels', 'Pixels/Index'], 'event manager' => ['/events', 'Events/Manager'], 'logs' => ['/logs', 'Events/Logs'],
            'test events' => ['/test-events', 'TestEvents'], 'mappings' => ['/mappings', 'Mappings'], 'rules' => ['/rules', 'Rules'],
            'analytics' => ['/analytics', 'Analytics'], 'failed' => ['/failed', 'Failed'], 'queue' => ['/queue', 'Queue'],
            'docs' => ['/docs', 'Docs'], 'settings' => ['/settings', 'Settings'],
        ];
    }

    #[DataProvider('pages')]
    public function test_every_section_renders_empty_and_with_data(string $url, string $component): void
    {
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component));

        $this->fakeMeta();
        $site = $this->website();
        $this->pixel($site);
        $this->send();
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component($component));
    }

    public function test_website_can_be_created_updated_toggled_and_deleted(): void
    {
        $this->post('/websites', self::SITE)->assertSessionHasNoErrors();
        $site = Website::with('domains')->sole();
        $secret = session('inertia.flash_data.secret.value');

        $this->assertSame(['www.shop.example', 'BDT'], [$site->domain, $site->currency]);
        $this->assertSame(hash('sha256', $secret), $site->ingest_key_hash);
        $this->assertSame('www.shop.example', $site->domains->sole()->host);
        $this->assertSame(1, BusinessAccount::count());

        $this->post("/websites/{$site->id}/toggle")->assertRedirect();
        $this->post("/websites/{$site->id}/events/toggle", ['event_name' => 'Search'])->assertSessionHasNoErrors();
        // Saving general settings must not switch the site on again or reset tracking options.
        $this->put("/websites/{$site->id}", ['name' => 'Renamed'] + self::SITE)->assertSessionHasNoErrors();
        $site->refresh();
        $this->assertSame(['Renamed', false, ['Search']], [$site->name, $site->is_active, $site->trackingConfig()['disabled_events']]);

        $this->delete("/websites/{$site->id}", ['confirm' => 'wrong'])->assertSessionHasErrors('confirm');
        $this->delete("/websites/{$site->id}", ['confirm' => $site->domain])->assertRedirect('/websites');
        $this->assertDatabaseCount('websites', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'website.deleted']);
    }

    public function test_website_domain_validation(): void
    {
        $this->post('/websites', self::SITE);
        foreach (['not a url', 'https://', 'ftp://shop.example', 'https://exa mple.com', 'https://-bad.example', 'https://www.shop.example/other'] as $url) {
            $this->post('/websites', ['url' => $url] + self::SITE)->assertSessionHasErrors('url');
        }
        $this->post('/websites', ['url' => 'other.example', 'timezone' => 'Mars/One'] + self::SITE)->assertSessionHasErrors('timezone');
        $this->post('/websites', ['url' => 'other.example'] + self::SITE)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('websites', ['url' => 'https://other.example']);
    }

    public function test_keys_can_be_regenerated(): void
    {
        $site = $this->website();
        $old = $site->public_id;

        $this->post("/websites/{$site->id}/secret");
        $this->send()->assertUnauthorized();
        $this->post("/websites/{$site->id}/public-id");
        $this->getJson("/api/v1/sites/{$old}/config")->assertNotFound();
    }

    public function test_nested_resources_must_belong_to_the_website(): void
    {
        $site = $this->website();
        $other = Website::factory()->create();

        $this->delete("/websites/{$site->id}/domains/{$other->domains()->value('id')}")->assertNotFound();
        $this->post('/test-events', ['website_id' => $site->id, 'pixel_id' => $this->pixel($other)->id, 'event_name' => 'Lead'])->assertSessionHasErrors('pixel_id');
    }

    public function test_credentials_are_encrypted_masked_and_kept_when_blank(): void
    {
        $token = 'EAAB-super-secret-token-9876';
        $this->post('/integrations', ['name' => 'Meta', 'platform' => 'meta', 'credentials' => ['access_token' => $token]])->assertSessionHasNoErrors();
        $integration = Integration::sole();

        $raw = DB::table('integration_credentials')->sole();
        $this->assertStringNotContainsString('super-secret', json_encode($raw));
        $this->assertSame($token, $integration->load('credentials')->credential('access_token'));
        foreach (['/integrations', '/pixels', '/settings'] as $url) {
            $this->assertStringNotContainsString('super-secret', $this->get($url)->assertOk()->getContent());
        }
        $this->get('/integrations')->assertInertia(fn ($p) => $p->where('integrations.0.credentials.access_token.masked', '••••••••9876'));

        $this->put("/integrations/{$integration->id}", ['name' => 'Renamed', 'credentials' => ['access_token' => '']])->assertSessionHasNoErrors();
        $this->assertSame($token, $integration->fresh('credentials')->credential('access_token'));
        $this->put("/integrations/{$integration->id}", ['name' => 'Renamed', 'credentials' => ['access_token' => 'rotated-token-5555']]);
        $this->assertSame('rotated-token-5555', $integration->fresh('credentials')->credential('access_token'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'integration.credentials_rotated']);
        $this->assertStringNotContainsString('rotated-token', json_encode(DB::table('audit_logs')->get()));
    }

    public function test_integration_validation(): void
    {
        $this->post('/integrations', ['name' => 'X', 'platform' => 'myspace'])->assertSessionHasErrors('platform');
        $this->post('/integrations', ['name' => 'X', 'platform' => 'meta'])->assertSessionHasErrors('credentials.access_token');
        $this->post('/integrations', ['name' => 'X', 'platform' => 'google_ads', 'credentials' => ['client_id' => 'a', 'client_secret' => 'b', 'refresh_token' => 'c'], 'settings' => ['customer_id' => 'abc']])->assertSessionHasErrors('settings.customer_id');
        $this->post('/integrations', ['name' => 'X', 'platform' => 'webhook', 'credentials' => ['custom_headers' => 'Host: evil']])->assertSessionHasErrors('credentials.custom_headers');
        $this->post('/integrations', ['name' => 'X', 'platform' => 'meta', 'api_version' => '../v1', 'credentials' => ['access_token' => 't']])->assertSessionHasErrors('api_version');
        $this->assertDatabaseCount('integrations', 0);
    }

    public function test_one_platform_can_have_several_accounts_and_pixels_several_websites(): void
    {
        $a = $this->website();
        $b = Website::factory()->create();
        foreach (['One', 'Two'] as $name) {
            $this->post('/integrations', ['name' => $name, 'platform' => 'meta', 'credentials' => ['access_token' => "token-{$name}-123456"]])->assertSessionHasNoErrors();
        }
        [$one, $two] = Integration::orderBy('id')->get();
        $pixel = ['name' => 'P', 'external_id' => '1234567', 'mode' => 'production', 'website_ids' => [$a->id, $b->id]];

        $this->post('/pixels', ['integration_id' => $one->id] + $pixel)->assertSessionHasNoErrors();
        $this->post('/pixels', ['integration_id' => $one->id] + $pixel)->assertSessionHasErrors('external_id');
        $this->post('/pixels', ['integration_id' => $two->id] + $pixel)->assertSessionHasNoErrors();
        $this->assertSame(2, $a->pixels()->count());

        $this->post('/pixels', ['integration_id' => $one->id, 'external_id' => 'abc'] + $pixel)->assertSessionHasErrors('external_id');
        $this->post('/pixels', ['integration_id' => $one->id, 'external_id' => '99999', 'mode' => 'test'] + $pixel)->assertSessionHasErrors('test_event_code');

        $first = TrackingPixel::first();
        $this->put("/pixels/{$first->id}", ['name' => 'New', 'external_id' => '1234567', 'mode' => 'test', 'test_event_code' => 'T1', 'website_ids' => [$b->id]])->assertSessionHasNoErrors();
        $this->assertSame([$b->id], $first->websites()->pluck('websites.id')->all());
        $this->delete("/integrations/{$one->id}")->assertRedirect();
        $this->assertDatabaseCount('tracking_pixels', 1);
    }

    public function test_rules_are_validated_and_delivered_to_the_browser(): void
    {
        $site = $this->website();
        $rule = ['website_id' => $site->id, 'name' => 'Phone', 'trigger_type' => 'click', 'selector' => 'a[href^="tel:"]', 'url_operator' => 'any', 'event_name' => 'Contact', 'parameters' => [['key' => 'method', 'source' => 'static', 'value' => 'phone']]];

        $this->post('/rules', ['selector' => ''] + $rule)->assertSessionHasErrors('selector');
        $this->post('/rules', ['parameters' => [['key' => 'x', 'source' => 'javascript', 'value' => 'alert(1)']]] + $rule)->assertSessionHasErrors('parameters.0.source');
        $this->post('/rules', $rule)->assertSessionHasNoErrors();
        $this->getJson("/api/v1/sites/{$site->public_id}/config")->assertJsonPath('rules.0.event_name', 'Contact');
        $this->put("/rules/{$site->rules()->value('id')}", ['is_enabled' => false] + $rule)->assertSessionHasNoErrors();
        $this->getJson("/api/v1/sites/{$site->public_id}/config")->assertJsonPath('rules', []);
    }

    public function test_mapping_cannot_read_personal_data_or_use_foreign_pixels(): void
    {
        $site = $this->website();
        $foreign = $this->pixel(Website::factory()->create());
        $mapping = ['website_id' => $site->id, 'platform' => 'meta', 'source_event' => 'Lead', 'target_event' => 'Lead', 'conditions' => [], 'parameters' => []];

        $this->post('/mappings', ['tracking_pixel_id' => $foreign->id] + $mapping)->assertSessionHasErrors('tracking_pixel_id');
        $this->post('/mappings', ['parameters' => [['target_key' => 'e', 'source_type' => 'field', 'source_value' => 'user_data.em']]] + $mapping)->assertSessionHasErrors('parameters.0.source_value');
        $this->post('/mappings', ['conditions' => [['field' => 'user_data.em', 'operator' => 'exists', 'value' => null]]] + $mapping)->assertSessionHasErrors('conditions.0.field');
        $this->postJson('/mappings/preview', ['conditions' => [['field' => 'custom_data.value', 'operator' => 'less_than', 'value' => '5']], 'sample' => ['custom_data' => ['value' => 10]]] + $mapping)
            ->assertOk()->assertJsonPath('sent', false);
    }

    public function test_logs_filter_search_and_export_safely(): void
    {
        $site = $this->website();
        TrackingEvent::factory()->for($site)->create(['event_id' => '=cmd|calc', 'event_name' => 'Lead', 'processing_status' => 'failed']);
        $other = TrackingEvent::factory()->for($site)->create(['event_id' => 'keep']);

        $this->get('/logs?status=failed')->assertInertia(fn ($p) => $p->has('events.data', 1)->where('events.data.0.event_name', 'Lead'));
        $this->get('/logs?search=keep')->assertInertia(fn ($p) => $p->has('events.data', 1));
        $this->get('/logs?status=bogus')->assertSessionHasErrors('status');

        $csv = $this->get('/logs/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringNotContainsStringIgnoringCase('buyer@example.com', $csv);
        $this->assertStringNotContainsString('keep', $this->get('/logs/export?status=failed')->assertOk()->streamedContent());

        $this->delete("/logs/{$other->public_id}")->assertRedirect();
        $this->assertDatabaseCount('tracking_events', 1);
    }

    public function test_failures_can_be_dismissed_and_filtered(): void
    {
        $this->pixel($this->website());
        Http::fake(['*' => Http::response(['error' => ['message' => 'Nope', 'code' => 100]], 400)]);
        $this->send();

        $this->get('/failed')->assertInertia(fn ($p) => $p->has('failures.data', 1)->where('summary.0.error_code', '100'));
        $this->post('/failed/dismiss', ['ids' => [DB::table('failed_event_records')->value('id')]]);
        $this->get('/failed')->assertInertia(fn ($p) => $p->has('failures.data', 0));
        $this->get('/failed?state=resolved')->assertInertia(fn ($p) => $p->has('failures.data', 1));
        $this->assertSame('failed', EventDelivery::sole()->status);
    }

    public function test_docs_never_show_a_secret(): void
    {
        $site = $this->website();
        $body = $this->get('/docs')->assertOk()->getContent();
        $this->assertStringContainsString($site->public_id, $body);
        $this->assertStringNotContainsString(self::SECRET, $body);
    }
}
