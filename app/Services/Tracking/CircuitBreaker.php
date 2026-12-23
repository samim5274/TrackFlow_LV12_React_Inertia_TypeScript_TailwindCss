<?php

namespace App\Services\Tracking;

use App\Models\Integration;
use Illuminate\Support\Facades\Cache;

/** Pauses an integration after repeated transient failures. */
class CircuitBreaker
{
    /** Seconds until the circuit closes, or 0 when requests may go out. */
    public function remaining(Integration $integration): int
    {
        return max(0, (int) Cache::get($this->key($integration, 'open'), 0) - now()->timestamp);
    }

    public function success(Integration $integration): void
    {
        Cache::forget($this->key($integration, 'failures'));
        Cache::forget($this->key($integration, 'open'));
    }

    public function failure(Integration $integration): void
    {
        $key = $this->key($integration, 'failures');
        Cache::add($key, 0, 600);

        if ((int) Cache::increment($key) >= config('tracking.circuit_breaker.threshold')) {
            $cooldown = config('tracking.circuit_breaker.cooldown');
            Cache::put($this->key($integration, 'open'), now()->timestamp + $cooldown, $cooldown);
            Cache::forget($key);
        }
    }

    private function key(Integration $integration, string $suffix): string
    {
        return "breaker:{$integration->id}:{$suffix}";
    }
}
