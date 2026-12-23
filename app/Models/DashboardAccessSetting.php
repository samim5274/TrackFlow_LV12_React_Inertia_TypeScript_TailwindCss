<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DashboardAccessSetting extends Model
{
    public const MODES = ['public', 'lan', 'allowlist'];

    protected $fillable = [
        'mode', 'ip_allowlist', 'access_key_enabled', 'access_key_hash', 'access_key_last_four',
        'accept_website_secret', 'accept_api_keys',
    ];

    protected $hidden = ['access_key_hash'];

    protected $attributes = [
        'mode' => 'lan',
        'access_key_enabled' => false,
        'accept_website_secret' => true,
        'accept_api_keys' => true,
    ];

    protected $casts = [
        'ip_allowlist' => 'array',
        'access_key_enabled' => 'boolean',
        'accept_website_secret' => 'boolean',
        'accept_api_keys' => 'boolean',
    ];

    /** The single settings row, or unsaved defaults. */
    public static function current(): self
    {
        return self::query()->orderBy('id')->first() ?? new self;
    }

    public function effectiveMode(): string
    {
        $forced = config('tracking.dashboard.force_mode');

        return in_array($forced, self::MODES, true) ? $forced : $this->mode;
    }
}
