<?php

namespace App\Services\Tracking;

use App\DTO\ConnectionResult;
use App\Models\Integration;
use App\Models\TrackingPixel;
use App\Services\AuditLogger;
use App\Support\SensitiveData;
use Illuminate\Support\Facades\DB;
use Throwable;

class IntegrationService
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly CircuitBreaker $breaker,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Integration
    {
        return DB::transaction(function () use ($data) {
            $integration = Integration::create([
                'name' => $data['name'],
                'platform' => $data['platform'],
                'api_version' => $data['api_version'] ?? null,
                'settings' => array_filter($data['settings'] ?? []) ?: null,
                'is_active' => $data['is_active'] ?? true,
            ]);
            $this->storeCredentials($integration, $data['credentials'] ?? []);
            $this->audit->log('integration.created', $integration, ['platform' => $integration->platform]);

            return $integration;
        });
    }

    /** Blank credentials are left unchanged. @param array<string, mixed> $data */
    public function update(Integration $integration, array $data): void
    {
        DB::transaction(function () use ($integration, $data) {
            $integration->fill([
                'name' => $data['name'],
                'api_version' => $data['api_version'] ?? null,
                'settings' => array_filter([...$data['settings'] ?? [], 'demo' => $integration->isDemo()]) ?: null,
                'is_active' => $data['is_active'] ?? $integration->is_active,
            ]);
            $changed = array_keys($integration->getDirty());
            $integration->save();
            $rotated = $this->storeCredentials($integration, $data['credentials'] ?? []);
            $this->audit->log($rotated ? 'integration.credentials_rotated' : 'integration.updated', $integration, array_filter(['fields' => $changed, 'credentials' => $rotated]));
        });
    }

    public function test(Integration $integration, ?TrackingPixel $pixel = null): ConnectionResult
    {
        $integration->load('credentials');
        $pixel ??= $integration->pixels()->orderByDesc('is_active')->orderBy('id')->first();
        $pixel?->setRelation('integration', $integration);

        try {
            $result = $integration->isDemo()
                ? new ConnectionResult('warning', 'This is a demo account. Nothing is sent.')
                : $this->registry->for($integration->platform)->testConnection($integration, $pixel);
        } catch (Throwable $e) {
            report($e);
            $result = new ConnectionResult('failed', SensitiveData::scrub($e->getMessage(), $integration->secretValues()));
        }

        $integration->update([
            'last_connection_status' => $result->status,
            'last_connection_message' => mb_substr($result->message, 0, 2000),
            'last_connection_at' => now(),
        ]);
        if ($result->status === 'ok') {
            $this->breaker->success($integration);
        }
        $this->audit->log('integration.tested', $integration, ['result' => $result->status]);

        return $result;
    }

    /**
     * @param  array<string, string|null>  $credentials
     * @return list<string> Keys that were stored.
     */
    private function storeCredentials(Integration $integration, array $credentials): array
    {
        $allowed = array_column($this->registry->for($integration->platform)->credentialFields(), 'key');
        $stored = [];

        foreach ($credentials as $key => $value) {
            $value = trim((string) $value);
            if ($value === '' || ! in_array($key, $allowed, true)) {
                continue;
            }
            $exists = $integration->credentials()->where('key', $key)->exists();
            $integration->credentials()->updateOrCreate(['key' => $key], [
                'value' => $value,
                // Short values would be mostly revealed by their last four characters.
                'last_four' => strlen($value) >= 12 && $key !== 'custom_headers' ? substr($value, -4) : null,
                'rotated_at' => $exists ? now() : null,
            ]);
            $stored[] = $key;
        }
        $integration->unsetRelation('credentials');

        return $stored;
    }
}
