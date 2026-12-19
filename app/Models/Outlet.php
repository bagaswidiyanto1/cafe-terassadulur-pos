<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Outlet extends Model
{
    use HasUuid;

    protected $fillable = ['name', 'address', 'phone', 'timezone', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
    public function setting(): HasOne
    {
        return $this->hasOne(OutletSetting::class);
    }
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }
    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
