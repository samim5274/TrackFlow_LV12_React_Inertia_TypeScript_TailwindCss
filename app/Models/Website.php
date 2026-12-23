<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Website extends Model
{
    use HasFactory;

    public const TRACKING_DEFAULTS = [
        'auto_page_view' => true,
        'spa_tracking' => true,
        'auto_forms' => false,
        'auto_clicks' => false,
        'auto_product_view' => false,
        'cookies' => true,
        'consent_mode' => 'none',
        'bot_filter' => true,
        'require_verified_domain' => false,
        'default_phone_country_code' => null,
        'meta_pixel_bridge' => false,
        'disabled_events' => [],
    ];

    public const ATTRIBUTION_DEFAULTS = [
        'model' => 'last_touch',
        'window_days' => 30,
        'capture_utm' => true,
        'capture_click_ids' => true,
    ];

    protected $fillable = [
        'business_account_id', 'public_id', 'name', 'domain', 'url', 'description',
        'timezone', 'currency', 'ingest_key_hash', 'secret_last_four', 'secret_rotated_at',
        'is_active', 'attribution_settings', 'retention_settings', 'tracking_config', 'last_event_at',
    ];

    protected $hidden = ['ingest_key_hash'];

    protected $casts = [
        'is_active' => 'boolean',
        'attribution_settings' => 'array',
        'retention_settings' => 'array',
        'tracking_config' => 'array',
        'secret_rotated_at' => 'datetime',
        'last_event_at' => 'datetime',
    ];

    public function businessAccount(): BelongsTo
    {
        return $this->belongsTo(BusinessAccount::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(WebsiteDomain::class);
    }

    public function pixels(): BelongsToMany
    {
        return $this->belongsToMany(TrackingPixel::class, 'tracking_pixel_website');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TrackingEvent::class);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(EventMapping::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(TrackingRule::class);
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    /** @return array<string, mixed> */
    public function trackingConfig(): array
    {
        return array_replace(self::TRACKING_DEFAULTS, $this->tracking_config ?? []);
    }

    /** @return array<string, mixed> */
    public function attribution(): array
    {
        return array_replace(self::ATTRIBUTION_DEFAULTS, $this->attribution_settings ?? []);
    }

    /** @return array{events_days:int, pii_days:int, logs_days:int} */
    public function retention(): array
    {
        return array_replace([
            'events_days' => config('tracking.retention_days'),
            'pii_days' => config('tracking.pii_retention_days'),
            'logs_days' => config('tracking.log_retention_days'),
        ], array_filter($this->retention_settings ?? []));
    }
}
