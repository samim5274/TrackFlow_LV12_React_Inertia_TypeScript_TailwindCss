<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EventDelivery extends Model
{
    public const OPEN = ['pending', 'processing', 'retrying'];

    protected $fillable = [
        'tracking_event_id', 'tracking_pixel_id', 'integration_id', 'website_id', 'provider', 'mapped_event_name',
        'status', 'is_test', 'http_status', 'request_payload', 'response_body', 'error_code', 'last_error',
        'attempts', 'duration_ms', 'platform_request_id', 'confirmation_status', 'last_attempt_at',
        'next_retry_at', 'delivered_at',
    ];

    protected $casts = [
        'is_test' => 'boolean',
        'request_payload' => 'array',
        'response_body' => 'array',
        'delivered_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'next_retry_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(TrackingEvent::class, 'tracking_event_id');
    }

    public function pixel(): BelongsTo
    {
        return $this->belongsTo(TrackingPixel::class, 'tracking_pixel_id');
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function failure(): HasOne
    {
        return $this->hasOne(FailedEventRecord::class);
    }
}
