<?php

namespace App\Services\Tracking\Adapters;

use App\DTO\ConnectionResult;
use App\DTO\DeliveryResult;
use App\DTO\MappedEvent;
use App\Models\Integration;
use App\Models\TrackingPixel;
use Illuminate\Http\Client\Response;

/**
 * TikTok Events API 2.0. The official reference is rendered by JavaScript and could
 * not be read while this was written; see docs/integrations/TIKTOK.md for what still
 * needs a live check.
 */
class TikTokEventsAdapter extends HttpAdapter
{
    private const MAP = [
        'PageView' => 'Pageview', 'ViewContent' => 'ViewContent', 'Search' => 'Search', 'AddToCart' => 'AddToCart',
        'AddToWishlist' => 'AddToWishlist', 'InitiateCheckout' => 'InitiateCheckout', 'AddPaymentInfo' => 'AddPaymentInfo',
        'Purchase' => 'Purchase', 'Lead' => 'SubmitForm', 'CompleteRegistration' => 'CompleteRegistration',
        'Contact' => 'Contact', 'Subscribe' => 'Subscribe', 'SubmitApplication' => 'SubmitApplication',
        'StartTrial' => 'StartTrial', 'Schedule' => 'Schedule', 'FindLocation' => 'FindLocation', 'CustomizeProduct' => 'CustomizeProduct',
    ];

    public function key(): string
    {
        return 'tiktok';
    }

    public function label(): string
    {
        return 'TikTok Events API';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'access_token', 'label' => 'Access token', 'required' => true, 'multiline' => true, 'help' => 'TikTok Events Manager → your pixel → Settings → Events API → Generate access token.'],
        ];
    }

    public function pixelField(): array
    {
        return [
            'label' => 'Pixel code', 'placeholder' => 'C1ABCDEFGHIJKLMNOPQR', 'pattern' => '/^[A-Za-z0-9]{8,40}$/',
            'help' => 'Shown under the pixel name in Events Manager.', 'test' => 'Required in test mode. Find it in Events Manager → Test events.',
        ];
    }

    public function targetEvents(): array
    {
        return [...array_values(self::MAP), 'Download', 'ApplicationApproval'];
    }

    public function defaultEventName(string $source): ?string
    {
        return self::MAP[$source] ?? $source;
    }

    public function skipReason(MappedEvent $event, TrackingPixel $pixel): ?string
    {
        $user = $event->userData;

        return match (true) {
            $this->testCodeMissing($pixel, $pixel->isTest() || $event->event->is_test) => 'Test mode needs a test event code on this pixel.',
            $event->event->action_source !== 'website' => 'This pixel receives website events only.',
            ! $event->event->event_source_url => 'TikTok web events need a page URL.',
            ! array_intersect_key($user, array_flip(['em', 'ph', 'external_id', 'ttclid', 'ttp', 'client_ip_address'])) => 'TikTok needs at least one user identifier.',
            default => null,
        };
    }

    public function payload(MappedEvent $event, TrackingPixel $pixel): array
    {
        $user = $event->userData;
        $payload = [
            'event_source' => 'web',
            'event_source_id' => $pixel->external_id,
            'data' => [$this->filled([
                'event' => $event->name,
                'event_time' => $event->event->event_time->timestamp,
                'event_id' => $event->event->event_id,
                'user' => $this->filled([
                    'email' => isset($user['em']) ? $this->normalizer->hashEmail($user['em']) : null,
                    'phone' => isset($user['ph']) ? $this->normalizer->hashE164($user['ph'], $event->phoneCountryCode) : null,
                    'external_id' => isset($user['external_id']) ? $this->normalizer->hashPlain($user['external_id']) : null,
                    'ttclid' => $user['ttclid'] ?? null,
                    'ttp' => $user['ttp'] ?? null,
                    'ip' => $user['client_ip_address'] ?? null,
                    'user_agent' => $user['client_user_agent'] ?? null,
                ]),
                'page' => $this->filled([
                    'url' => $event->event->event_source_url,
                    'referrer' => $event->event->context['referrer'] ?? null,
                ]),
                'properties' => $this->properties($event->customData),
            ])],
        ];

        if ($pixel->isTest() || $event->event->is_test) {
            $payload['test_event_code'] = $pixel->test_event_code;
        }

        return $payload;
    }

    public function send(MappedEvent $event, TrackingPixel $pixel): DeliveryResult
    {
        return $this->post($pixel->integration, $this->payload($event, $pixel));
    }

    /** TikTok has no dry-run call, so a check is only possible with a test event code. */
    public function testConnection(Integration $integration, ?TrackingPixel $pixel): ConnectionResult
    {
        if (! $pixel?->test_event_code) {
            return new ConnectionResult('warning', 'Add a pixel with a test event code. TikTok credentials can only be checked by sending a test event.');
        }

        $result = $this->post($integration, [
            'event_source' => 'web',
            'event_source_id' => $pixel->external_id,
            'test_event_code' => $pixel->test_event_code,
            'data' => [[
                'event' => 'ViewContent',
                'event_time' => now()->timestamp,
                'event_id' => 'trackflow-connection-test-'.now()->timestamp,
                'user' => ['ip' => '203.0.113.10', 'user_agent' => 'TrackFlow connection test'],
                'page' => ['url' => 'https://example.com/'],
            ]],
        ]);

        return $result->success
            ? new ConnectionResult('ok', 'TikTok accepted a test event. Look for it under Test events.', $result->body)
            : new ConnectionResult('failed', (string) $result->errorMessage, $result->body);
    }

    /** @param array<string, mixed> $payload */
    private function post(Integration $integration, array $payload): DeliveryResult
    {
        return $this->deliver(
            $integration,
            fn () => $this->http()
                ->withHeaders(['Access-Token' => (string) $integration->credential('access_token')])
                ->post("{$this->baseUrl()}/open_api/{$integration->version()}/event/track/", $payload),
            function (Response $response, array $body) {
                // TikTok reports errors in "code" with HTTP 200.
                $code = $body['code'] ?? null;
                if ($response->successful() && $code === 0) {
                    return DeliveryResult::ok($response->status(), $body, $body['request_id'] ?? null);
                }

                return DeliveryResult::fail(
                    $code !== null ? (string) $code : "http_{$response->status()}",
                    (string) ($body['message'] ?? "TikTok rejected the event (HTTP {$response->status()})."),
                    $code === 40100 || ($code >= 50000 && $code < 60000) || $this->isTransientStatus($response->status()),
                    $response->status(),
                    $body,
                    $this->retryAfter($response),
                    $body['request_id'] ?? null,
                );
            },
        );
    }

    /**
     * Converts the Meta-style fields used by the SDK into TikTok's.
     *
     * @param  array<string, mixed>  $custom
     * @return array<string, mixed>
     */
    private function properties(array $custom): array
    {
        $contents = array_map(fn (array $item) => $this->filled([
            'content_id' => isset($item['id']) || isset($item['content_id']) ? (string) ($item['content_id'] ?? $item['id']) : null,
            'content_name' => $item['content_name'] ?? $item['name'] ?? null,
            'content_category' => $item['content_category'] ?? null,
            'price' => isset($item['price']) || isset($item['item_price']) ? (float) ($item['price'] ?? $item['item_price']) : null,
            'quantity' => isset($item['quantity']) ? (int) $item['quantity'] : null,
        ]), array_values(array_filter((array) ($custom['contents'] ?? []), 'is_array')));

        if ($contents === [] && ! empty($custom['content_ids'])) {
            $contents = array_map(fn ($id) => ['content_id' => (string) $id], array_values(array_filter((array) $custom['content_ids'], 'is_scalar')));
        }

        return $this->filled([
            ...array_diff_key($custom, array_flip(['contents', 'content_ids', 'search_string', 'num_items'])),
            'contents' => $contents,
            'query' => $custom['search_string'] ?? $custom['query'] ?? null,
        ]);
    }
}
