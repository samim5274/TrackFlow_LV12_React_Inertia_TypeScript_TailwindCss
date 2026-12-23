<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Installation-wide settings, stored encrypted because some hold private URLs. */
class AppSetting extends Model
{
    public const CREATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'encrypted:array'];

    /** @param array<string, mixed> $defaults @return array<string, mixed> */
    public static function read(string $key, array $defaults = []): array
    {
        return array_replace($defaults, self::query()->find($key)?->value ?? []);
    }

    /** @param array<string, mixed> $value */
    public static function write(string $key, array $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
