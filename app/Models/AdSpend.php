<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdSpend extends Model
{
    public const PLATFORMS = ['meta', 'google_ads', 'tiktok', 'snapchat', 'other'];

    protected $table = 'ad_spend';

    protected $fillable = ['website_id', 'date', 'platform', 'campaign', 'currency', 'amount'];

    /** @return BelongsTo<Website, $this> */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
