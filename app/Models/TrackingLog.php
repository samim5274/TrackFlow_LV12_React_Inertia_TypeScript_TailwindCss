<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrackingLog extends Model
{
    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['website_id', 'tracking_event_id', 'event_delivery_id', 'level', 'stage', 'message', 'context'];

    protected $casts = ['context' => 'array'];
}
