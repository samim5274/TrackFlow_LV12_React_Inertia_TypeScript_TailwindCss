<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'website_id', 'user_id', 'user_name', 'action', 'subject_type', 'subject_id', 'subject_label', 'ip_address', 'user_agent', 'changes',
    ];

    protected $casts = ['changes' => 'array'];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
