<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class OrderItemModifier extends Model
{
    use HasUuid;

    protected $fillable = ['order_item_id', 'name', 'price'];

    public function item()
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
