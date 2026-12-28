<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasUuid, Notifiable, SoftDeletes;

    protected $fillable = [
        'outlet_id',
        'name',
        'color',
        'role',
        'email',
        'password',
        'pin_hash',
        'is_active',
    ];

    protected $hidden = ['password', 'pin_hash', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $casts = [
        'is_active' => 'boolean',
        'email_verified_at' => 'datetime',
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
    ];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }
    public function isManager(): bool
    {
        return in_array($this->role, ['manager', 'owner']);
    }
}
