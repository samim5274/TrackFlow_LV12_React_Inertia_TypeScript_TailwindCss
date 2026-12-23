<?php

namespace App\Services\Tracking\Adapters;

use App\DTO\ConnectionResult;
use App\DTO\DeliveryResult;
use App\DTO\MappedEvent;
use App\Models\Integration;
use App\Models\TrackingPixel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Google Ads offline and enhanced conversions through the Data Manager API.
 * New integrations cannot use the Google Ads API for this since 15 June 2026.
 * https://developers.google.com/data-manager/api/devguides/events/google-ads/offline/send-events
 */
class GoogleAdsAdapter extends HttpAdapter
{
    private const SOURCES = [
        'website' => 'WEB', 'app' => 'APP', 'physical_store' => 'IN_STORE', 'phone_call' => 'PHONE',
        'chat' => 'MESSAGE', 'business_messaging' => 'MESSAGE',
    ];

    public function key(): string
    {
        return 'google_ads';
    }

    public function label(): string
    {
        return 'Google Ads (Data Manager API)';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'OAuth client ID', 'required' => true, 'help' => 'From the Google Cloud project where the Data Manager API is enabled.'],
            ['key' => 'client_secret', 'label' => 'OAuth client secret', 'required' => true, 'help' => 'Belongs to the same OAuth client.'],
            ['key' => 'refresh_token', 'label' => 'Refresh token', 'required' => true, 'multiline' => true, 'help' => 'Must be authorised for the scope https://www.googleapis.com/auth/datamanager.'],
        ];
    }

    public function settingFields(): array
    {
        return [
            ['key' => 'customer_id', 'label' => 'Google Ads customer ID', 'required' => true, 'placeholder' => '1234567890', 'help' => 'The account that owns the conversion action. Digits only.'],
            ['key' => 'login_customer_id', 'label' => 'Login customer ID', 'required' => false, 'placeholder' => '1234567890', 'help' => 'The manager account, if access is through one.'],
            ['key' => 'quota_project_id', 'label' => 'Quota project ID', 'required' => false, 'placeholder' => 'my-project', 'help' => 'Google Cloud project to bill quota to, if Google asks for one.'],
        ];
    }

    public function pixelField(): array
    {
        return [
            'label' => 'Conversion action ID', 'placeholder' => '987654321', 'pattern' => '/^\d{3,20}$/',
            'help' => 'The action must be of type "Website (Import from clicks)". Add an event mapping to choose which event triggers it.',
            'test' => 'Not needed. In test mode Google validates each event without recording it.',
        ];
    }

    public function targetEvents(): array
    {
        return ['conversion'];
    }

    /** A conversion action stands for one goal, so events must be mapped to it on purpose. */
    public function defaultEventName(string $source): ?string
    {
        return null;
    }

    public function skipReason(MappedEvent $event, TrackingPixel $pixel): ?string
    {
        if (! $pixel->integration->setting('customer_id')) {
            return 'The Google Ads customer ID is missing.';
        }
        if (($event->event->consent['marketing'] ?? null) === false) {
            return 'Ad user data consent was denied.';
        }

        return $this->clickIds($event) === [] && $this->identifiers($event) === []
            ? 'Google needs a click ID (gclid, gbraid, wbraid) or an email or phone number.'
            : null;
    }

    public function payload(MappedEvent $event, TrackingPixel $pixel): array
    {
        $integration = $pixel->integration;
        $consent = ($event->event->consent['marketing'] ?? null) === true
            ? ['adUserData' => 'CONSENT_GRANTED', 'adPersonalization' => 'CONSENT_GRANTED']
            : null;
        $identifiers = $this->identifiers($event);

        return [
            'destinations' => [$this->filled([
                'operatingAccount' => $this->account($integration->setting('customer_id')),
                'loginAccount' => $this->account($integration->setting('login_customer_id') ?: $integration->setting('customer_id')),
                'productDestinationId' => $pixel->external_id,
            ])],
            'encoding' => 'HEX',
            'validateOnly' => $pixel->isTest() || $event->event->is_test,
            'events' => [$this->filled([
                'transactionId' => (string) ($event->customData['order_id'] ?? $event->event->event_id),
                'eventTimestamp' => $event->event->event_time->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'eventSource' => self::SOURCES[$event->event->action_source] ?? 'OTHER',
                'adIdentifiers' => $this->clickIds($event),
                'userData' => $identifiers ? ['userIdentifiers' => $identifiers] : null,
                'consent' => $consent,
                'conversionValue' => isset($event->customData['value']) ? (float) $event->customData['value'] : null,
                'currency' => $event->customData['currency'] ?? null,
            ])],
        ];
    }

    public function send(MappedEvent $event, TrackingPixel $pixel): DeliveryResult
    {
        $payload = $this->payload($event, $pixel);

        return $this->call(
            $pixel->integration,
            fn (string $token) => $this->authorized($pixel->integration, $token)
                ->post("{$this->baseUrl()}/{$pixel->integration->version()}/events:ingest", $payload),
            fn (Response $response, array $body) => DeliveryResult::ok(
                $response->status(), $body, $body['requestId'] ?? null,
                // Ingestion is asynchronous: the final outcome comes from requestStatus:retrieve.
                needsConfirmation: isset($body['requestId']) && ! $payload['validateOnly'],
            ),
        );
    }

    /**
     * Asks Google what became of an accepted request.
     *
     * @return array{status:'pending'|'confirmed'|'rejected', message:string}
     */
    public function confirm(Integration $integration, string $requestId): array
    {
        $result = $this->call(
            $integration,
            fn (string $token) => $this->authorized($integration, $token)
                ->get("{$this->baseUrl()}/{$integration->version()}/requestStatus:retrieve", ['requestId' => $requestId]),
            fn (Response $response, array $body) => DeliveryResult::ok($response->status(), $body),
        );
        if (! $result->success) {
            return ['status' => 'pending', 'message' => (string) $result->errorMessage];
        }

        $destination = $result->body['requestStatusPerDestination'][0] ?? [];
        $reasons = array_column($destination['errorInfo']['errorCounts'] ?? [], 'reason');

        return match ($destination['requestStatus'] ?? '') {
            'SUCCESS' => ['status' => 'confirmed', 'message' => 'Google processed the conversion.'],
            'FAILED', 'PARTIAL_SUCCESS' => ['status' => 'rejected', 'message' => implode(', ', $reasons) ?: 'Google could not process the conversion.'],
            default => ['status' => 'pending', 'message' => 'Google is still processing the conversion.'],
        };
    }

    public function testConnection(Integration $integration, ?TrackingPixel $pixel): ConnectionResult
    {
        if (! $pixel) {
            $token = $this->accessToken($integration, fresh: true);

            return $token instanceof DeliveryResult
                ? new ConnectionResult('failed', (string) $token->errorMessage, $token->body)
                : new ConnectionResult('warning', 'Google accepted the OAuth credentials. Add a conversion action to check account access.');
        }

        $payload = [
            'destinations' => [$this->filled([
                'operatingAccount' => $this->account($integration->setting('customer_id')),
                'loginAccount' => $this->account($integration->setting('login_customer_id') ?: $integration->setting('customer_id')),
                'productDestinationId' => $pixel->external_id,
            ])],
            'encoding' => 'HEX',
            'validateOnly' => true,
            'events' => [[
                'transactionId' => 'trackflow-connection-test',
                'eventTimestamp' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
                'eventSource' => 'WEB',
                'userData' => ['userIdentifiers' => [['emailAddress' => hash('sha256', 'connection-test@example.com')]]],
            ]],
        ];
        $result = $this->call(
            $integration,
            fn (string $token) => $this->authorized($integration, $token)
                ->post("{$this->baseUrl()}/{$integration->version()}/events:ingest", $payload),
            fn (Response $response, array $body) => DeliveryResult::ok($response->status(), $body),
        );

        return $result->success
            ? new ConnectionResult('ok', 'Google validated a sample conversion. Nothing was recorded.', $result->body)
            : new ConnectionResult('failed', (string) $result->errorMessage, $result->body);
    }

    private function call(Integration $integration, \Closure $request, \Closure $onSuccess): DeliveryResult
    {
        $token = $this->accessToken($integration);
        if ($token instanceof DeliveryResult) {
            return $token;
        }

        return $this->deliver($integration, fn () => $request($token), function (Response $response, array $body) use ($integration, $onSuccess) {
            if ($response->successful()) {
                return $onSuccess($response, $body);
            }
            if ($response->status() === 401) {
                Cache::forget($this->tokenKey($integration));
            }

            $error = is_array($body['error'] ?? null) ? $body['error'] : [];
            $details = collect($error['details'] ?? [])->flatMap(fn ($d) => $d['fieldViolations'] ?? [])
                ->map(fn ($v) => trim(($v['field'] ?? '').': '.($v['description'] ?? $v['reason'] ?? ''), ': '))->filter()->implode('; ');

            return DeliveryResult::fail(
                (string) ($error['status'] ?? "http_{$response->status()}"),
                trim(($error['message'] ?? "HTTP {$response->status()}").($details ? " ({$details})" : '')),
                $response->status() === 401 || $this->isTransientStatus($response->status()),
                $response->status(),
                $body,
                $this->retryAfter($response),
            );
        });
    }

    private function authorized(Integration $integration, string $token): PendingRequest
    {
        $project = $integration->setting('quota_project_id');

        return $this->http()->withToken($token)->withHeaders($project ? ['x-goog-user-project' => $project] : []);
    }

    /** Exchanges the refresh token; the short-lived access token is cached encrypted. */
    private function accessToken(Integration $integration, bool $fresh = false): string|DeliveryResult
    {
        $cached = $fresh ? null : Cache::get($this->tokenKey($integration));
        if ($cached) {
            return Crypt::decryptString($cached);
        }

        try {
            $response = $this->http()->asForm()->post(config('tracking.platforms.google_ads.token_url'), [
                'grant_type' => 'refresh_token',
                'client_id' => (string) $integration->credential('client_id'),
                'client_secret' => (string) $integration->credential('client_secret'),
                'refresh_token' => (string) $integration->credential('refresh_token'),
            ]);
        } catch (ConnectionException) {
            return DeliveryResult::fail('connection_error', 'Could not reach the Google sign-in service.', retryable: true);
        }

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token)) {
            return DeliveryResult::fail(
                'oauth_'.($response->json('error') ?: 'error'),
                'Google refused the OAuth credentials: '.($response->json('error_description') ?: $response->json('error') ?: "HTTP {$response->status()}"),
                $this->isTransientStatus($response->status()),
                $response->status(),
            );
        }

        Cache::put($this->tokenKey($integration), Crypt::encryptString($token), max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    private function tokenKey(Integration $integration): string
    {
        return 'google-token:'.hash('sha256', $integration->id.'|'.$integration->credential('client_id').'|'.$integration->credential('refresh_token'));
    }

    /** @return array<string, string>|null */
    private function account(?string $id): ?array
    {
        return $id ? ['accountType' => 'GOOGLE_ADS', 'accountId' => preg_replace('/\D/', '', $id)] : null;
    }

    /** @return array<string, string> */
    private function clickIds(MappedEvent $event): array
    {
        return array_intersect_key($event->userData, array_flip(['gclid', 'gbraid', 'wbraid']));
    }

    /** @return list<array<string, mixed>> */
    private function identifiers(MappedEvent $event): array
    {
        $user = $event->userData;
        $email = isset($user['em']) ? $this->normalizer->hashGoogleEmail($user['em']) : null;
        $phone = isset($user['ph']) ? $this->normalizer->hashE164($user['ph'], $event->phoneCountryCode) : null;
        $ids = [];
        if ($email) {
            $ids[] = ['emailAddress' => $email];
        }
        if ($phone) {
            $ids[] = ['phoneNumber' => $phone];
        }
        // Google accepts an address only when all four parts are present.
        if (isset($user['fn'], $user['ln'], $user['country'], $user['zp']) && ! $this->normalizer->isHashed($user['country']) && ! $this->normalizer->isHashed($user['zp'])) {
            $ids[] = ['address' => [
                'givenName' => $this->normalizer->hashName($user['fn']),
                'familyName' => $this->normalizer->hashName($user['ln']),
                'regionCode' => strtoupper($user['country']),
                'postalCode' => $user['zp'],
            ]];
        }

        return $ids;
    }
}
