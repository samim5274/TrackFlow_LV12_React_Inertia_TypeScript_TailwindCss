<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventMapping extends Model
{
    protected $fillable = [
        'website_id', 'tracking_pixel_id', 'platform', 'source_event', 'target_event', 'conditions', 'is_enabled', 'priority',
    ];

    protected $casts = ['conditions' => 'array', 'is_enabled' => 'boolean'];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function pixel(): BelongsTo
    {
        return $this->belongsTo(TrackingPixel::class, 'tracking_pixel_id');
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(EventParameter::class)->orderBy('position');
    }
}
