<?php

namespace App\Services\Tracking\Adapters;

use App\DTO\ConnectionResult;
use App\DTO\DeliveryResult;
use App\DTO\MappedEvent;
use App\Models\Integration;
use App\Models\TrackingPixel;
use Illuminate\Http\Client\Response;

/** https://developers.facebook.com/docs/marketing-api/conversions-api */
class MetaCapiAdapter extends HttpAdapter
{
    public const STANDARD_EVENTS = [
        'PageView', 'ViewContent', 'Search', 'AddToCart', 'AddToWishlist', 'InitiateCheckout', 'AddPaymentInfo', 'Purchase',
        'Lead', 'CompleteRegistration', 'Contact', 'Subscribe', 'StartTrial', 'SubmitApplication', 'Schedule',
        'FindLocation', 'CustomizeProduct', 'Donate',
    ];

    /** Documented as temporary, plus the Marketing API throttling codes. */
    private const TRANSIENT_CODES = [1, 2, 4, 17, 32, 341, 368, 613, 80000, 80003, 80004, 80014];

    public function key(): string
    {
        return 'meta';
    }

    public function label(): string
    {
        return 'Meta Conversions API';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'access_token', 'label' => 'Access token', 'required' => true, 'multiline' => true, 'help' => 'Events Manager → Settings → Conversions API → Generate access token.'],
        ];
    }

    public function pixelField(): array
    {
        return [
            'label' => 'Pixel / Dataset ID', 'placeholder' => '123456789012345', 'pattern' => '/^\d{5,25}$/',
            'help' => 'Datasets use the same ID as the pixel they contain.', 'test' => 'Required in test mode. Find it in Events Manager → Test events.',
        ];
    }

    public function targetEvents(): array
    {
        return self::STANDARD_EVENTS;
    }

    /** Meta accepts custom event names, so unknown names pass through unchanged. */
    public function defaultEventName(string $source): ?string
    {
        return $source;
    }

    public function skipReason(MappedEvent $event, TrackingPixel $pixel): ?string
    {
        if ($this->testCodeMissing($pixel, $pixel->isTest() || $event->event->is_test)) {
            return 'Test mode needs a test event code on this pixel.';
        }
        if ($event->event->event_time->lt(now()->subDays(7))) {
            return 'Meta rejects events older than 7 days.';
        }
        if ($event->event->action_source === 'website') {
            if (empty($event->userData['client_user_agent'])) {
                return 'Meta requires client_user_agent for website events.';
            }
            if (! $event->event->event_source_url) {
                return 'Meta requires event_source_url for website events.';
            }
        }
        if ($this->userData($event) === []) {
            return 'Meta requires at least one customer information parameter.';
        }

        return null;
    }

    public function payload(MappedEvent $event, TrackingPixel $pixel): array
    {
        $payload = ['data' => [$this->filled([
            'event_name' => $event->name,
            'event_time' => $event->event->event_time->timestamp,
            'event_id' => $event->event->event_id,
            'action_source' => $event->event->action_source,
            'event_source_url' => $event->event->event_source_url,
            'user_data' => $this->userData($event),
            'custom_data' => $event->customData,
        ])]];

        // Meta still counts events that carry a test code, so it must never leave test mode.
        if ($pixel->isTest() || $event->event->is_test) {
            $payload['test_event_code'] = $pixel->test_event_code;
        }

        return $payload;
    }

    public function send(MappedEvent $event, TrackingPixel $pixel): DeliveryResult
    {
        $integration = $pixel->integration;

        return $this->deliver(
            $integration,
            fn () => $this->http()
                ->withQueryParameters(['access_token' => (string) $integration->credential('access_token')])
                ->post("{$this->baseUrl()}/{$integration->version()}/{$pixel->external_id}/events", $this->payload($event, $pixel)),
            $this->parse(...),
        );
    }

    public function testConnection(Integration $integration, ?TrackingPixel $pixel): ConnectionResult
    {
        if (! $pixel) {
            return new ConnectionResult('warning', 'Add a pixel to this account, then test again.');
        }

        $result = $this->deliver(
            $integration,
            fn () => $this->http()->get("{$this->baseUrl()}/{$integration->version()}/{$pixel->external_id}", [
                'fields' => 'id,name',
                'access_token' => (string) $integration->credential('access_token'),
            ]),
            fn (Response $response, array $body) => isset($body['id'])
                ? DeliveryResult::ok($response->status(), $body)
                : $this->failure($response, $body),
        );

        if ($result->success) {
            return new ConnectionResult('ok', 'Token can access pixel '.($result->body['name'] ?? $pixel->external_id).'.', $result->body);
        }

        // Tokens generated in Events Manager may send events without being allowed to read the pixel.
        return in_array($result->errorCode, ['10', '100', '200'], true)
            ? new ConnectionResult('warning', 'The token cannot read this pixel. It may still be able to send: confirm with a test event. Meta said: '.$result->errorMessage, $result->body)
            : new ConnectionResult('failed', (string) $result->errorMessage, $result->body);
    }

    /** @param array<string, mixed> $body */
    private function parse(Response $response, array $body): DeliveryResult
    {
        if (isset($body['error']) || ! $response->successful()) {
            return $this->failure($response, $body);
        }
        if ((int) ($body['events_received'] ?? 0) < 1) {
            return DeliveryResult::fail('no_events_received', 'Meta answered without accepting the event.', status: $response->status(), body: $body, requestId: $body['fbtrace_id'] ?? null);
        }

        return DeliveryResult::ok($response->status(), $body, $body['fbtrace_id'] ?? null);
    }

    /** @param array<string, mixed> $body */
    private function failure(Response $response, array $body): DeliveryResult
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = (int) ($error['code'] ?? 0);
        $message = implode(' — ', array_filter([$error['message'] ?? "HTTP {$response->status()}", $error['error_user_title'] ?? null, $error['error_user_msg'] ?? null]));
        if ($code === 100 && (int) ($error['error_subcode'] ?? 0) === 33) {
            $message = 'This token has no access to the pixel, or the pixel ID is wrong. Generate the token in Events Manager under this pixel\'s own Conversions API settings. Meta said: '.$message;
        }

        return DeliveryResult::fail(
            $code ? (string) $code : "http_{$response->status()}",
            $message,
            ($error['is_transient'] ?? false) === true || in_array($code, self::TRANSIENT_CODES, true) || ($code === 0 && $this->isTransientStatus($response->status())),
            $response->status(),
            $body,
            $this->retryAfter($response),
            $error['fbtrace_id'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    private function userData(MappedEvent $event): array
    {
        $user = array_map(fn (string $hash) => [$hash], $this->normalizer->hashedMetaStyle($event->userData, $event->phoneCountryCode));

        // Documented as "do not hash".
        foreach (['client_ip_address', 'client_user_agent', 'fbp', 'fbc'] as $key) {
            if (! empty($event->userData[$key])) {
                $user[$key] = $event->userData[$key];
            }
        }

        return $user;
    }
}
