<?php

namespace Database\Factories;

use App\Models\Integration;
use App\Models\TrackingPixel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrackingPixel> */
class TrackingPixelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'integration_id' => Integration::factory()->platform('meta'),
            'name' => 'Main pixel',
            'external_id' => fake()->unique()->numerify('###############'),
            'mode' => 'production',
            'is_active' => true,
        ];
    }
}
