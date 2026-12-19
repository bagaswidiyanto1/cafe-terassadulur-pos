<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ModifierGroup extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = ['outlet_id', 'name', 'type', 'required'];
    protected $casts = ['required' => 'boolean'];

    public function modifiers()
    {
        return $this->hasMany(Modifier::class);
    }
    public function menus()
    {
        return $this->belongsToMany(Menu::class, 'menu_modifier_group');
    }
}
