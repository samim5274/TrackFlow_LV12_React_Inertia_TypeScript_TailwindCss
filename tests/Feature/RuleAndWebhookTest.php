<?php

namespace Tests\Feature;

use App\Models\EventDelivery;
use App\Models\TrackingPixel;
use App\Models\TrackingRule;
use App\Models\Website;
use App\Services\Websites\RulePreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RuleAndWebhookTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function rule(Website $site, array $extra = []): array
    {
        return ['website_id' => $site->id, 'name' => 'Call', 'trigger_type' => 'click', 'selector' => 'a', 'url_operator' => 'any', 'event_name' => 'Contact', 'priority' => 5, 'is_enabled' => true, ...$extra];
    }

    public function test_a_rule_can_choose_its_destinations(): void
    {
        $this->fakeMeta();
        $site = $this->website();
        $wanted = $this->pixel($site, 'meta', ['external_id' => '1111111111']);
        $this->pixel($site, 'meta', ['external_id' => '2222222222']);
        $foreign = $this->pixel(Website::factory()->create(), 'meta', ['external_id' => '3333333333']);

        $this->post('/rules', $this->rule($site, ['destinations' => [$foreign->id]]))->assertSessionHasErrors('destinations.0');
        $this->post('/rules', $this->rule($site, ['destinations' => [$wanted->id], 'stop_others' => true, 'url_conditions' => [['operator' => 'not_contains', 'value' => '/admin']]]))->assertSessionHasNoErrors();
        $rule = TrackingRule::sole();

        $this->getJson("/api/v1/sites/{$site->public_id}/config")
            ->assertJsonPath('rules.0.url_conditions.0.operator', 'not_contains')->assertJsonPath('rules.0.stop_others', true)
            ->assertJsonMissingPath('rules.0.destinations')->assertJsonMissingPath('rules.0.name');

        $this->collect($site, ['event_name' => 'Contact', 'context' => ['rule_id' => $rule->id]]);
        $this->assertSame([$wanted->id], EventDelivery::pluck('tracking_pixel_id')->all());
        $this->collect($site, ['event_name' => 'Contact', 'event_id' => 'other']);
        $this->assertSame(3, EventDelivery::count());
    }

    public function test_preview_shows_switched_off_rules_only_with_a_valid_token(): void
    {
        $site = $this->website();
        $rule = TrackingRule::create($this->rule($site, ['is_enabled' => false]));
        $url = "/api/v1/sites/{$site->public_id}/config";

        $location = $this->get("/rules/{$rule->id}/preview")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith($site->url.'/#tf-preview=', $location);
        $token = explode('tf-preview=', $location)[1];

        $response = $this->getJson("{$url}?preview={$token}")->assertJson(['preview' => true])->assertJsonPath('rules.0.name', 'Call');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $other = Website::factory()->create();
        foreach ([$url, "{$url}?preview=bad", "{$url}?preview=9999999999.bad", "/api/v1/sites/{$other->public_id}/config?preview={$token}"] as $denied) {
            $this->getJson($denied)->assertOk()->assertJsonMissingPath('preview')->assertJsonCount(0, 'rules');
        }
        $this->travel(61)->minutes();
        $this->assertFalse(app(RulePreview::class)->accepts($site, $token));
    }

    public function test_webhook_method_timeout_and_template(): void
    {
        Http::fake();
        config(['tracking.webhook.unsafe_allowed_hosts' => ['localhost']]);
        $site = $this->website();
        $this->pixel($site, 'webhook', ['external_id' => 'https://localhost/hook', 'settings' => [
            'method' => 'PATCH', 'timeout' => 999,
            'template' => '{"name":"{{event.event_name}}","amount":"{{ event.custom_data.value }}","text":"Order {{event.event_id}} {{event.user_data}}","em":"{{event.user_data.em}}","none":"{{event.custom_data.x}}","fixed":[1,true]}',
        ]]);
        $this->send(['event_id' => 'o-1', 'custom_data' => ['value' => 12.5, 'currency' => 'BDT'], 'user_data' => ['email' => 'a@example.com']]);

        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && $r->data() === [
            'name' => 'Purchase', 'amount' => 12.5, 'text' => 'Order o-1 ', 'em' => hash('sha256', 'a@example.com'), 'none' => null, 'fixed' => [1, true],
        ]);
    }

    public function test_webhook_settings_are_validated(): void
    {
        config(['tracking.webhook.unsafe_allowed_hosts' => ['localhost']]);
        $site = $this->website();
        $hook = $this->pixel($site, 'webhook', ['external_id' => 'https://localhost/hook']);
        $data = ['name' => 'x', 'external_id' => 'https://localhost/hook', 'mode' => 'production'];
        foreach ([['method' => 'GET'], ['timeout' => 31], ['template' => '{bad'], ['template' => '{"a":"{{config.key}}"}'], ['template' => '"text"'], ['other' => 1]] as $settings) {
            $this->put("/pixels/{$hook->id}", [...$data, 'settings' => $settings])->assertSessionHasErrors();
        }
        $this->put("/pixels/{$hook->id}", [...$data, 'settings' => ['method' => 'PUT', 'timeout' => 5, 'template' => '{"a":"{{event.event_name}}"}']])->assertSessionHasNoErrors();
        $this->assertSame('PUT', $hook->refresh()->setting('method'));

        $meta = $this->pixel($site);
        $this->put("/pixels/{$meta->id}", ['name' => 'x', 'external_id' => $meta->external_id, 'mode' => 'production', 'settings' => ['method' => 'PUT']])->assertSessionHasErrors('settings.method');
        $this->assertInstanceOf(TrackingPixel::class, $meta);
    }

    public function test_privacy_settings_are_validated(): void
    {
        $site = $this->website();
        $save = fn (array $config) => $this->put("/websites/{$site->id}", ['name' => $site->name, 'url' => $site->url, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT', 'tracking_config' => $config]);

        foreach ([['excluded_urls' => [['type' => 'regex', 'value' => 'x']]], ['excluded_urls' => [['type' => 'exact', 'value' => '']]], ['allowed_paths' => ['about']], ['allowed_custom_keys' => ['patient_id']], ['consent_banner' => ['privacy_url' => 'javascript:alert(1)']]] as $bad) {
            $save($bad)->assertSessionHasErrors();
        }
        $save(['healthcare_mode' => true, 'excluded_urls' => [['type' => 'prefix', 'value' => '/patient']], 'consent_banner' => ['enabled' => true, 'language' => 'bn']])->assertSessionHasNoErrors();
        $this->assertTrue($site->refresh()->privacy()->healthcare);
        $this->getJson("/api/v1/sites/{$site->public_id}/config")->assertJson(['banner' => ['language' => 'bn']]);
    }
}
