<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TrackingEvent extends Model
{
    use HasFactory;

    /** Events that report money. */
    public const VALUE_EVENTS = ['Purchase', 'Subscribe'];

    public const PENDING = ['stored', 'queued', 'processing'];

    public const STATUSES = ['stored', 'queued', 'processing', 'delivered', 'partial', 'failed', 'processed'];

    /** Keep milliseconds so processing duration is meaningful. */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'website_id', 'event_id', 'event_name', 'event_time', 'event_source_url', 'action_source',
        'source', 'user_data', 'user_keys', 'email_index', 'phone_index', 'custom_data', 'context', 'consent', 'payload_hash', 'processing_status',
        'is_test', 'is_conversion', 'duplicate_count', 'received_at', 'validated_at', 'queued_at',
        'processed_at', 'completed_at',
    ];

    protected $hidden = ['user_data', 'payload_hash', 'email_index', 'phone_index'];

    protected $casts = [
        'event_time' => 'datetime',
        'user_data' => 'encrypted:array',
        'custom_data' => 'array',
        'context' => 'array',
        'consent' => 'array',
        'is_test' => 'boolean',
        'is_conversion' => 'boolean',
        'received_at' => 'datetime',
        'validated_at' => 'datetime',
        'queued_at' => 'datetime',
        'processed_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $event) {
            $event->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(EventDelivery::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TrackingLog::class);
    }

    public function durationMs(): ?int
    {
        return $this->completed_at && $this->received_at
            ? (int) abs($this->received_at->diffInMilliseconds($this->completed_at))
            : null;
    }
}
