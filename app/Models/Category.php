<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasUuid, SoftDeletes;

    protected $fillable = ['outlet_id', 'name'];

    public function menus()
    {
        return $this->hasMany(Menu::class);
    }
}
