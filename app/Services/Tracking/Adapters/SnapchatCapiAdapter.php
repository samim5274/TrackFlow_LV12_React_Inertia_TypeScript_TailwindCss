<?php

namespace App\Services\Tracking\Adapters;

use App\DTO\ConnectionResult;
use App\DTO\DeliveryResult;
use App\DTO\MappedEvent;
use App\Models\Integration;
use App\Models\TrackingPixel;
use Illuminate\Http\Client\Response;

/** https://developers.snap.com/api/marketing-api/Conversions-API */
class SnapchatCapiAdapter extends HttpAdapter
{
    private const MAP = [
        'PageView' => 'PAGE_VIEW', 'ViewContent' => 'VIEW_CONTENT', 'Search' => 'SEARCH', 'AddToCart' => 'ADD_CART',
        'AddToWishlist' => 'ADD_TO_WISHLIST', 'InitiateCheckout' => 'START_CHECKOUT', 'AddPaymentInfo' => 'ADD_BILLING',
        'Purchase' => 'PURCHASE', 'Lead' => 'SIGN_UP', 'CompleteRegistration' => 'SIGN_UP', 'Subscribe' => 'SUBSCRIBE',
    ];

    private const EVENTS = [
        'PAGE_VIEW', 'VIEW_CONTENT', 'SEARCH', 'ADD_CART', 'ADD_TO_WISHLIST', 'START_CHECKOUT', 'ADD_BILLING', 'PURCHASE',
        'SIGN_UP', 'SUBSCRIBE', 'START_TRIAL', 'LOGIN', 'SHARE', 'RESERVE', 'SAVE', 'LIST_VIEW',
        'CUSTOM_EVENT_1', 'CUSTOM_EVENT_2', 'CUSTOM_EVENT_3', 'CUSTOM_EVENT_4', 'CUSTOM_EVENT_5',
    ];

    public function key(): string
    {
        return 'snapchat';
    }

    public function label(): string
    {
        return 'Snapchat Conversions API';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'access_token', 'label' => 'Conversions API token', 'required' => true, 'multiline' => true, 'help' => 'Ads Manager → Business Details → Conversions API Tokens. Requires an organisation admin.'],
        ];
    }

    public function pixelField(): array
    {
        return [
            'label' => 'Snap Pixel ID', 'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', 'pattern' => '/^[A-Za-z0-9\-]{8,64}$/',
            'help' => 'The pixel must belong to the same organisation as the token.', 'test' => 'Required in test mode. Test events are not processed by Snapchat.',
        ];
    }

    public function targetEvents(): array
    {
        return self::EVENTS;
    }

    public function defaultEventName(string $source): ?string
    {
        return self::MAP[$source] ?? (in_array($source, self::EVENTS, true) ? $source : null);
    }

    public function skipReason(MappedEvent $event, TrackingPixel $pixel): ?string
    {
        $user = $this->userData($event);

        return match (true) {
            $this->testCodeMissing($pixel, $pixel->isTest() || $event->event->is_test) => 'Test mode needs a test event code on this pixel.',
            ! in_array($event->name, self::EVENTS, true) => "{$event->name} is not a Snapchat event name. Map it to one, such as CUSTOM_EVENT_1.",
            $event->event->event_time->lt(now()->subDays(7)) => 'Snapchat rejects events older than 7 days.',
            $event->event->action_source === 'app' => 'Snapchat app events need device data that TrackFlow does not collect.',
            ! $event->event->event_source_url => 'Snapchat requires event_source_url.',
            ! isset($user['em']) && ! isset($user['ph']) && ! isset($user['client_ip_address'], $user['client_user_agent']) => 'Snapchat requires an email, a phone, or both IP address and user agent.',
            $event->name === 'PURCHASE' && ! isset($event->customData['value'], $event->customData['currency']) => 'Snapchat purchases require value and currency.',
            default => null,
        };
    }

    public function payload(MappedEvent $event, TrackingPixel $pixel): array
    {
        $payload = ['data' => [$this->filled([
            'event_name' => $event->name,
            'event_time' => $event->event->event_time->getTimestampMs(),
            'event_id' => $event->event->event_id,
            'action_source' => $event->event->action_source === 'website' ? 'WEB' : 'OFFLINE',
            'event_source_url' => $event->event->event_source_url,
            'user_data' => $this->userData($event),
            'custom_data' => $event->customData,
        ])]];

        if ($pixel->isTest() || $event->event->is_test) {
            $payload['test_event_code'] = $pixel->test_event_code;
        }

        return $payload;
    }

    public function send(MappedEvent $event, TrackingPixel $pixel): DeliveryResult
    {
        return $this->post($pixel->integration, "{$pixel->external_id}/events", $this->payload($event, $pixel));
    }

    /** Uses the documented validate endpoint, which processes nothing. */
    public function testConnection(Integration $integration, ?TrackingPixel $pixel): ConnectionResult
    {
        if (! $pixel) {
            return new ConnectionResult('warning', 'Add a pixel to this account, then test again.');
        }

        $result = $this->post($integration, "{$pixel->external_id}/events/validate", ['data' => [[
            'event_name' => 'PAGE_VIEW',
            'event_time' => now()->getTimestampMs(),
            'event_id' => 'trackflow-connection-test',
            'action_source' => 'WEB',
            'event_source_url' => 'https://example.com/',
            'user_data' => ['client_ip_address' => '203.0.113.10', 'client_user_agent' => 'TrackFlow connection test'],
        ]]]);

        return $result->success
            ? new ConnectionResult('ok', 'Snapchat validated a sample event. Nothing was recorded.', $result->body)
            : new ConnectionResult('failed', (string) $result->errorMessage, $result->body);
    }

    /** @param array<string, mixed> $payload */
    private function post(Integration $integration, string $path, array $payload): DeliveryResult
    {
        return $this->deliver(
            $integration,
            fn () => $this->http()
                ->withQueryParameters(['access_token' => (string) $integration->credential('access_token')])
                ->post("{$this->baseUrl()}/{$integration->version()}/{$path}", $payload),
            function (Response $response, array $body) {
                $status = strtoupper((string) ($body['status'] ?? ''));
                if ($response->successful() && in_array($status, ['VALID', 'OK', 'SUCCESS'], true)) {
                    return DeliveryResult::ok($response->status(), $body);
                }

                return DeliveryResult::fail(
                    $response->successful() ? 'rejected' : "http_{$response->status()}",
                    (string) ($body['reason'] ?? $body['message'] ?? $body['error_message'] ?? "Snapchat rejected the event (HTTP {$response->status()})."),
                    $this->isTransientStatus($response->status()),
                    $response->status(),
                    $body,
                    $this->retryAfter($response),
                );
            },
        );
    }

    /** @return array<string, mixed> */
    private function userData(MappedEvent $event): array
    {
        $user = $this->normalizer->hashedMetaStyle($event->userData, $event->phoneCountryCode);
        unset($user['db']);
        foreach (['client_ip_address', 'client_user_agent', 'sc_click_id', 'sc_cookie1'] as $key) {
            if (! empty($event->userData[$key])) {
                $user[$key] = $event->userData[$key];
            }
        }

        return $user;
    }
}
