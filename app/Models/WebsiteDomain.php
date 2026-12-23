<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteDomain extends Model
{
    protected $fillable = [
        'website_id', 'host', 'include_subdomains', 'is_primary', 'verification_token',
        'verification_method', 'verified_at', 'last_checked_at', 'last_error',
    ];

    protected $casts = [
        'include_subdomains' => 'boolean',
        'is_primary' => 'boolean',
        'verified_at' => 'datetime',
        'last_checked_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /** "www" and the bare domain are treated as the same site. */
    public function matches(string $host): bool
    {
        $strip = fn (string $h) => preg_replace('/^www\./', '', strtolower(rtrim($h, '.')));
        $own = $strip($this->host);
        $given = $strip($host);

        return $given === $own || ($this->include_subdomains && str_ends_with($given, '.'.$own));
    }
}
