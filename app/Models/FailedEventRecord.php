<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FailedEventRecord extends Model
{
    protected $fillable = [
        'website_id', 'tracking_event_id', 'event_delivery_id', 'provider', 'error_code', 'error_message',
        'is_retryable', 'attempts', 'failed_at', 'resolved_at', 'resolution',
    ];

    protected $casts = ['is_retryable' => 'boolean', 'failed_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TrackingEvent::class, 'tracking_event_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(EventDelivery::class, 'event_delivery_id');
    }
}
