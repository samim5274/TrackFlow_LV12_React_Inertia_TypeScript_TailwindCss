<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Integration extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'platform', 'api_version', 'settings', 'is_active', 'last_connection_status',
        'last_connection_message', 'last_connection_at', 'last_success_at', 'last_error_at', 'last_error',
    ];

    protected $casts = [
        'settings' => 'array',
        'is_active' => 'boolean',
        'last_connection_at' => 'datetime',
        'last_success_at' => 'datetime',
        'last_error_at' => 'datetime',
    ];

    public function credentials(): HasMany
    {
        return $this->hasMany(IntegrationCredential::class);
    }

    public function pixels(): HasMany
    {
        return $this->hasMany(TrackingPixel::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(EventDelivery::class);
    }

    public function credential(string $key): ?string
    {
        return $this->credentials->firstWhere('key', $key)?->value;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /** Made by trackflow:demo. Nothing is ever sent to it. */
    public function isDemo(): bool
    {
        return (bool) $this->setting('demo');
    }

    public function version(): ?string
    {
        return $this->api_version ?: config("tracking.platforms.{$this->platform}.api_version");
    }

    /** @return list<string> Decrypted values, for scrubbing only. */
    public function secretValues(): array
    {
        return $this->credentials->pluck('value')->filter()->values()->all();
    }
}
