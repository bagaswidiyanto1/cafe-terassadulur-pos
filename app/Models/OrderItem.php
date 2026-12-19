<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasUuid;

    protected $fillable = ['order_id', 'name', 'price', 'qty', 'line_total', 'note'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
    public function modifiers()
    {
        return $this->hasMany(OrderItemModifier::class);
    }
}
