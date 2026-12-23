<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Someone who signs in to the dashboard. A row without a role is not an account. */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = ['owner', 'admin', 'viewer'];

    protected $fillable = ['name', 'email', 'password', 'locale'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** @param Builder<User> $query */
    public function scopeAccounts(Builder $query): void
    {
        $query->whereNotNull('role');
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    public function canManage(): bool
    {
        return in_array($this->role, ['owner', 'admin'], true);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** Login is used from the moment the first account exists. */
    public static function loginRequired(): bool
    {
        return self::query()->accounts()->exists();
    }

    public function isLastOwner(): bool
    {
        return $this->isOwner() && $this->is_active
            && self::query()->where('role', 'owner')->where('is_active', true)->whereKeyNot($this->id)->doesntExist();
    }
}
