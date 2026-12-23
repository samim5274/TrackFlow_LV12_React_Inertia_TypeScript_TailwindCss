<?php

namespace Tests;

use App\Models\Integration;
use App\Models\TrackingPixel;
use App\Models\Website;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected const SECRET = 'tfsk_test-secret-key-0123456789';

    protected const BROWSER = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/140 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        // No test may reach a real platform.
        Http::preventStrayRequests();
        $this->withoutVite();
    }

    /** @param array<string, mixed> $config */
    protected function website(array $config = []): Website
    {
        return Website::factory()->withSecret(self::SECRET)->tracking($config)->create();
    }

    /** @param array<string, mixed> $pixel @param array<string, string>|null $credentials @param array<string, string> $settings */
    protected function pixel(Website $website, string $platform = 'meta', array $pixel = [], ?array $credentials = null, array $settings = []): TrackingPixel
    {
        $integration = Integration::factory()->platform($platform, $credentials, $settings)->create();
        $model = TrackingPixel::factory()->for($integration)->create($pixel);
        $model->websites()->attach($website);

        return $model;
    }

    /** @param array<string, mixed> $event */
    protected function send(array $event = [], string $key = self::SECRET): TestResponse
    {
        return $this->withToken($key)->postJson('/api/v1/events', $event + [
            'event_name' => 'Purchase', 'event_id' => 'order-1', 'event_source_url' => 'https://shop.example/thanks',
            'user_data' => ['email' => 'Buyer@Example.com ', 'client_ip_address' => '203.0.113.7', 'client_user_agent' => 'Mozilla/5.0'],
            'custom_data' => ['value' => 100, 'currency' => 'usd', 'order_id' => 'A-1'],
        ]);
    }

    /** Posts like tracker.js does: JSON sent as text/plain. @param array<string, mixed> $event @param array<string, string> $server */
    protected function collect(Website $website, array $event = [], array $server = []): TestResponse
    {
        return $this->call('POST', '/api/v1/collect', server: $server + [
            'CONTENT_TYPE' => 'text/plain', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => $website->url, 'HTTP_USER_AGENT' => self::BROWSER,
        ], content: json_encode(['site_id' => $website->public_id, 'events' => [$event + [
            'event_name' => 'PageView', 'event_id' => 'pv-1', 'event_source_url' => $website->url.'/',
        ]]]));
    }

    protected function fakeMeta(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'trace-1'])]);
    }
}
