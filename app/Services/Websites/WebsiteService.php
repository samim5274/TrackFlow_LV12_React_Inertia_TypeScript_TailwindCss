<?php

namespace App\Services\Websites;

use App\Models\ApiKey;
use App\Models\BusinessAccount;
use App\Models\Website;
use App\Models\WebsiteDomain;
use App\Services\Analytics\AnalyticsAggregator;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebsiteService
{
    public function __construct(private readonly AuditLogger $audit, private readonly AnalyticsAggregator $analytics) {}

    /** @param array<string, mixed> $data @return array{0:Website, 1:string} The website and its secret, shown once. */
    public function create(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $account = BusinessAccount::query()->orderBy('id')->first()
                ?? BusinessAccount::create(['name' => 'Default', 'timezone' => $data['timezone'], 'currency' => $data['currency']]);
            $secret = self::newSecret('tfsk_');
            $website = Website::create([
                ...$this->attributes($data),
                'business_account_id' => $account->id,
                'public_id' => (string) Str::uuid(),
                'ingest_key_hash' => hash('sha256', $secret),
                'secret_last_four' => substr($secret, -4),
                'secret_rotated_at' => now(),
            ]);
            $this->addDomain($website, $website->domain, primary: true);
            $this->audit->log('website.created', $website, websiteId: $website->id);

            return [$website, $secret];
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Website $website, array $data): void
    {
        DB::transaction(function () use ($website, $data) {
            // Settings that were not sent keep their value.
            $website->fill(array_intersect_key($this->attributes($data), $data + ['domain' => true]));
            $changed = array_keys($website->getDirty());
            $days = $this->analytics->timezone($website->fresh());
            $website->save();
            if ($this->analytics->timezone($website) !== $days) {
                // Day boundaries moved, so its reports are recalculated from the raw events.
                $this->analytics->rebuild($website, $days);
            }

            if (in_array('domain', $changed, true)) {
                $website->domains()->update(['is_primary' => false]);
                $this->addDomain($website, $website->domain, primary: true);
            }
            $this->audit->log('website.updated', $website, ['fields' => $changed], $website->id);
        });
    }

    public function regenerateSecret(Website $website): string
    {
        $secret = self::newSecret('tfsk_');
        $website->update(['ingest_key_hash' => hash('sha256', $secret), 'secret_last_four' => substr($secret, -4), 'secret_rotated_at' => now()]);
        $this->audit->log('website.secret_regenerated', $website, websiteId: $website->id);

        return $secret;
    }

    public function regeneratePublicId(Website $website): void
    {
        $website->update(['public_id' => (string) Str::uuid()]);
        $this->audit->log('website.public_id_regenerated', $website, websiteId: $website->id);
    }

    public function addDomain(Website $website, string $host, bool $subdomains = false, bool $primary = false): WebsiteDomain
    {
        $domain = $website->domains()->firstOrNew(['host' => $host]);
        $domain->verification_token ??= Str::random(40);
        $domain->include_subdomains = $domain->include_subdomains || $subdomains;
        $domain->is_primary = $domain->is_primary || $primary;
        $domain->save();

        return $domain;
    }

    /** @param list<string> $abilities @return array{0:ApiKey, 1:string} */
    public function createApiKey(Website $website, string $name, array $abilities, ?string $expiresAt): array
    {
        $plain = self::newSecret('tfak_');
        $key = $website->apiKeys()->create([
            'name' => $name,
            'key_hash' => hash('sha256', $plain),
            'last_four' => substr($plain, -4),
            'abilities' => array_values($abilities),
            'expires_at' => $expiresAt,
        ]);
        $this->audit->log('api_key.created', $key, ['abilities' => $abilities], $website->id);

        return [$key, $plain];
    }

    public static function newSecret(string $prefix): string
    {
        return $prefix.Str::random(48);
    }

    /** Reduces a URL or host name to a lowercase host, or null when it is not one. */
    public static function host(string $value): ?string
    {
        $value = strtolower(trim($value));
        $host = parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST);
        if (! is_string($host)) {
            return null;
        }
        $host = rtrim($host, '.');
        if (function_exists('idn_to_ascii') && preg_match('/[^\x00-\x7F]/', $host)) {
            $host = idn_to_ascii($host) ?: '';
        }

        return $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)
            || preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9\-]{0,61}[a-z0-9]$/', $host)
            ? $host : null;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'url' => $data['url'],
            'domain' => self::host($data['url']),
            'description' => $data['description'] ?? null,
            'timezone' => $data['timezone'],
            'currency' => strtoupper($data['currency']),
            'is_active' => $data['is_active'] ?? true,
            'attribution_settings' => $data['attribution_settings'] ?? null,
            'retention_settings' => array_filter($data['retention_settings'] ?? []) ?: null,
            'tracking_config' => $data['tracking_config'] ?? null,
        ];
    }
}
