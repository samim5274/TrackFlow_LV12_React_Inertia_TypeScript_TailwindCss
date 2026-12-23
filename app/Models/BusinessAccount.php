<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessAccount extends Model
{
    protected $fillable = ['name', 'timezone', 'currency', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }
}
