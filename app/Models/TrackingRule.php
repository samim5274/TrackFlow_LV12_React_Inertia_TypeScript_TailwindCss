<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrackingRule extends Model
{
    protected $fillable = [
        'website_id', 'name', 'trigger_type', 'selector', 'url_operator', 'url_value', 'event_name',
        'parameters', 'value', 'currency', 'once_per_page', 'is_enabled', 'priority',
        'url_conditions', 'destinations', 'stop_others',
    ];

    protected $casts = [
        'parameters' => 'array',
        'url_conditions' => 'array',
        'destinations' => 'array',
        'stop_others' => 'boolean',
        'value' => 'float',
        'once_per_page' => 'boolean',
        'is_enabled' => 'boolean',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
