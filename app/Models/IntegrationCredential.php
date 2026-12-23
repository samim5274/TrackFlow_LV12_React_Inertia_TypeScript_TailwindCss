<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationCredential extends Model
{
    protected $fillable = ['integration_id', 'key', 'value', 'last_four', 'rotated_at'];

    protected $hidden = ['value'];

    protected $casts = ['value' => 'encrypted', 'rotated_at' => 'datetime'];

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }
}
