<?php

namespace Database\Factories;

use App\Models\Integration;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Integration> */
class IntegrationFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->company(), 'platform' => 'meta', 'is_active' => true];
    }

    /** @param array<string, string>|null $credentials @param array<string, string> $settings */
    public function platform(string $platform, ?array $credentials = null, array $settings = []): static
    {
        $credentials ??= $platform === 'webhook' ? [] : ['access_token' => "{$platform}-token-1234567890"];

        return $this->state(['platform' => $platform, 'settings' => $settings ?: null])
            ->afterCreating(function (Integration $integration) use ($credentials) {
                foreach ($credentials as $key => $value) {
                    $integration->credentials()->create(['key' => $key, 'value' => $value, 'last_four' => substr($value, -4)]);
                }
            });
    }
}
