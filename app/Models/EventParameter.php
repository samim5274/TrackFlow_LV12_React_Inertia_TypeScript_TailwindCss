<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventParameter extends Model
{
    protected $fillable = ['event_mapping_id', 'target_key', 'source_type', 'source_value', 'position'];
}
