<?php

namespace App\Services\Tracking\Adapters;

use App\DTO\ConnectionResult;
use App\DTO\DeliveryResult;
use App\DTO\MappedEvent;
use App\Models\Integration;
use App\Models\TrackingPixel;
use App\Services\Security\WebhookUrlGuard;
use App\Services\Tracking\UserDataNormalizer;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

/** Sends events to a customer endpoint, signed and with identifiers hashed. */
class WebhookAdapter extends HttpAdapter
{
    public const METHODS = ['POST', 'PUT', 'PATCH'];

    /** Well inside the job's 60-second limit. */
    public const MAX_TIMEOUT = 30;

    private const RESERVED_HEADERS = ['host', 'content-length', 'content-type', 'transfer-encoding', 'connection', 'cookie', 'x-trackflow-signature', 'x-trackflow-timestamp'];

    public function __construct(UserDataNormalizer $normalizer, private readonly WebhookUrlGuard $guard)
    {
        parent::__construct($normalizer);
    }

    public function key(): string
    {
        return 'webhook';
    }

    public function label(): string
    {
        return 'Custom webhook';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'signing_secret', 'label' => 'Signing secret', 'required' => false, 'help' => 'When set, each request carries an HMAC-SHA256 signature.'],
            ['key' => 'custom_headers', 'label' => 'Custom headers', 'required' => false, 'multiline' => true, 'placeholder' => 'Authorization: Bearer …', 'help' => 'One "Name: value" per line. Stored encrypted.'],
        ];
    }

    public function pixelField(): array
    {
        return [
            'label' => 'Endpoint URL', 'placeholder' => 'https://example.com/hooks/trackflow', 'pattern' => '/^https?:\/\/\S{3,245}$/i',
            'help' => 'Must be a public https address.', 'test' => 'Not needed. Test events carry "test": true.',
        ];
    }

    public function targetEvents(): array
    {
        return config('tracking.allowed_event_names');
    }

    public function defaultEventName(string $source): ?string
    {
        return $source;
    }

    public function skipReason(MappedEvent $event, TrackingPixel $pixel): ?string
    {
        return null;
    }

    public function payload(MappedEvent $event, TrackingPixel $pixel): array
    {
        $click = array_intersect_key($event->userData, array_flip(['client_ip_address', 'client_user_agent', 'fbp', 'fbc', 'ttclid', 'ttp', 'gclid', 'gbraid', 'wbraid', 'sc_click_id', 'sc_cookie1']));

        $payload = [
            'type' => 'trackflow.event',
            'test' => $pixel->isTest() || $event->event->is_test,
            'event' => [
                'id' => $event->event->public_id,
                'event_id' => $event->event->event_id,
                'event_name' => $event->name,
                'event_time' => $event->event->event_time->timestamp,
                'event_source_url' => $event->event->event_source_url,
                'action_source' => $event->event->action_source,
                'source' => $event->event->source,
                'user_data' => (object) [...$this->normalizer->hashedMetaStyle($event->userData, $event->phoneCountryCode), ...$click],
                'custom_data' => (object) $event->customData,
                'context' => (object) ($event->event->context ?? []),
                'consent' => $event->event->consent,
            ],
        ];

        return filled($pixel->setting('template')) ? WebhookTemplate::render($pixel->setting('template'), $payload) : $payload;
    }

    public function send(MappedEvent $event, TrackingPixel $pixel): DeliveryResult
    {
        return $this->post($pixel->integration, $pixel, $this->payload($event, $pixel));
    }

    public function testConnection(Integration $integration, ?TrackingPixel $pixel): ConnectionResult
    {
        if (! $pixel) {
            return new ConnectionResult('warning', 'Add an endpoint to this account, then test again.');
        }
        $result = $this->post($integration, $pixel, ['type' => 'trackflow.ping', 'test' => true]);

        return $result->success
            ? new ConnectionResult('ok', "The endpoint answered HTTP {$result->httpStatus}.")
            : new ConnectionResult('failed', (string) $result->errorMessage);
    }

    /** @return array<string, string> */
    public static function parseHeaders(?string $raw): array
    {
        $headers = [];
        foreach (preg_split('/\R/', (string) $raw) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$name, $value] = array_pad(explode(':', $line, 2), 2, null);
            $name = trim((string) $name);
            if ($value === null || ! preg_match('/^[A-Za-z0-9\-]{1,64}$/', $name) || preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value)) {
                throw new InvalidArgumentException("\"{$name}\" is not a valid header line.");
            }
            if (in_array(strtolower($name), self::RESERVED_HEADERS, true)) {
                throw new InvalidArgumentException("The header {$name} cannot be set.");
            }
            $headers[$name] = trim($value);
        }

        return $headers;
    }

    /** @param array<string, mixed> $payload */
    private function post(Integration $integration, TrackingPixel $pixel, array $payload): DeliveryResult
    {
        $method = in_array($pixel->setting('method'), self::METHODS, true) ? $pixel->setting('method') : 'POST';
        $timeout = min(self::MAX_TIMEOUT, max(1, (int) $pixel->setting('timeout', config('tracking.delivery.timeout'))));

        try {
            // Checked on every send: DNS may change after the endpoint was saved.
            $target = $this->guard->inspect($pixel->external_id);
            $headers = self::parseHeaders($integration->credential('custom_headers'));
        } catch (InvalidArgumentException $e) {
            return DeliveryResult::fail('blocked_endpoint', $e->getMessage());
        }

        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;
        $headers['X-TrackFlow-Timestamp'] = $timestamp;
        if ($secret = $integration->credential('signing_secret')) {
            $headers['X-TrackFlow-Signature'] = 'sha256='.hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
        }

        return $this->deliver(
            $integration,
            fn () => $this->http()->withOptions($target['options'])->withHeaders($headers)->timeout($timeout)->withBody($body, 'application/json')->send($method, $target['url']),
            fn (Response $response, array $parsed) => $response->successful()
                // The reply is not stored: it is arbitrary content from a third party.
                ? DeliveryResult::ok($response->status(), ['http_status' => $response->status()])
                : DeliveryResult::fail("http_{$response->status()}", "The endpoint answered HTTP {$response->status()}.", $this->isTransientStatus($response->status()), $response->status(), [], $this->retryAfter($response)),
        );
    }
}
