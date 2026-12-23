<?php

namespace App\Services\Tracking\Adapters;

use App\DTO\DeliveryResult;
use App\Models\Integration;
use App\Models\TrackingPixel;
use App\Services\Tracking\ProviderAdapter;
use App\Services\Tracking\UserDataNormalizer;
use App\Support\SensitiveData;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Shared HTTP behaviour: timeouts, no redirects, failure classification, scrubbing. */
abstract class HttpAdapter implements ProviderAdapter
{
    public function __construct(protected readonly UserDataNormalizer $normalizer) {}

    public function settingFields(): array
    {
        return [];
    }

    protected function http(): PendingRequest
    {
        return Http::connectTimeout(config('tracking.delivery.connect_timeout'))
            ->timeout(config('tracking.delivery.timeout'))
            ->withoutRedirecting()
            ->acceptJson();
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config("tracking.platforms.{$this->key()}.base_url"), '/');
    }

    /**
     * @param  Closure(): Response  $request
     * @param  Closure(Response, array<string, mixed>): DeliveryResult  $parse
     */
    protected function deliver(Integration $integration, Closure $request, Closure $parse): DeliveryResult
    {
        $secrets = $integration->secretValues();

        try {
            $response = $request();
        } catch (ConnectionException $e) {
            return DeliveryResult::fail('connection_error', SensitiveData::scrub($e->getMessage(), $secrets), retryable: true);
        }

        $body = SensitiveData::scrubArray($this->body($response), $secrets);

        return $parse($response, $body);
    }

    /** @return array<string, mixed> */
    protected function body(Response $response): array
    {
        $json = $response->json();

        return is_array($json) ? $json : ['raw' => mb_substr($response->body(), 0, 1000)];
    }

    protected function isTransientStatus(int $status): bool
    {
        return $status === 408 || $status === 425 || $status === 429 || $status >= 500;
    }

    protected function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        return is_numeric($header) ? min(max((int) $header, 1), 7200) : null;
    }

    protected function testCodeMissing(TrackingPixel $pixel, bool $isTest): bool
    {
        return $isTest && ! $pixel->test_event_code;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    protected function filled(array $data): array
    {
        return array_filter($data, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }
}
