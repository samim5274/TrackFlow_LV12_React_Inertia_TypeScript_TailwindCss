<?php

namespace Database\Factories;

use App\Models\TrackingEvent;
use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TrackingEvent> */
class TrackingEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'website_id' => Website::factory(),
            'event_id' => (string) Str::uuid(),
            'event_name' => 'Purchase',
            'event_time' => now(),
            'event_source_url' => 'https://shop.example/thanks',
            'action_source' => 'website',
            'source' => 'browser',
            'user_data' => ['em' => 'Buyer@Example.com ', 'client_ip_address' => '203.0.113.7', 'client_user_agent' => 'Mozilla/5.0'],
            'custom_data' => ['value' => 100.0, 'currency' => 'USD', 'order_id' => 'A-1'],
            'payload_hash' => str_repeat('a', 64),
            'processing_status' => 'stored',
            'is_conversion' => true,
            'received_at' => now(),
            'validated_at' => now(),
        ];
    }
}
