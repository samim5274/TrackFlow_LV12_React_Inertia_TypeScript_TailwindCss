<?php

namespace Database\Factories;

use App\Models\BusinessAccount;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Website> */
class WebsiteFactory extends Factory
{
    public function definition(): array
    {
        $domain = 'shop-'.Str::lower(Str::random(8)).'.example';

        return [
            'business_account_id' => fn () => BusinessAccount::query()->value('id') ?? BusinessAccount::create(['name' => 'Default', 'timezone' => 'UTC', 'currency' => 'USD'])->id,
            'public_id' => (string) Str::uuid(),
            'name' => fake()->company(),
            'domain' => $domain,
            'url' => "https://{$domain}",
            'timezone' => 'UTC',
            'currency' => 'USD',
            'ingest_key_hash' => hash('sha256', Str::random(40)),
            'is_active' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Website $w) => $w->domains()->create([
            'host' => $w->domain, 'is_primary' => true, 'verification_token' => Str::random(40),
        ]));
    }

    public function withSecret(string $secret): static
    {
        return $this->state(['ingest_key_hash' => hash('sha256', $secret), 'secret_last_four' => substr($secret, -4)]);
    }

    /** @param array<string, mixed> $config */
    public function tracking(array $config): static
    {
        return $this->state(['tracking_config' => $config]);
    }
}
