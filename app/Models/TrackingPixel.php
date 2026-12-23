<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A pixel, dataset, conversion action or endpoint that receives events. */
class TrackingPixel extends Model
{
    use HasFactory;

    protected $fillable = [
        'integration_id', 'name', 'external_id', 'test_event_code', 'mode', 'settings', 'is_active', 'last_event_at',
    ];

    protected $hidden = ['test_event_code'];

    protected $casts = [
        'test_event_code' => 'encrypted',
        'settings' => 'array',
        'is_active' => 'boolean',
        'last_event_at' => 'datetime',
    ];

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function websites(): BelongsToMany
    {
        return $this->belongsToMany(Website::class, 'tracking_pixel_website');
    }

    public function isTest(): bool
    {
        return $this->mode === 'test';
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }
}
