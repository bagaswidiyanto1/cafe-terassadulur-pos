<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasUuid;

    protected $fillable = [
        'outlet_id',
        'number',
        'business_date',
        'type',
        'customer_name',
        'subtotal',
        'tax',
        'total',
        'payment_status',
        'bar_status',
        'payment_method',
        'source',
        'cash_received',
        'change_amount',
        'created_by',
        'settled_by',
        'settled_at',
        'closed_by',
        'closed_at',
        'close_reason',
        'done_at',
    ];

    protected $casts = [
        'business_date' => 'date',
        'settled_at'    => 'datetime',
        'closed_at'     => 'datetime',
        'done_at'       => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function settler()
    {
        return $this->belongsTo(User::class, 'settled_by');
    }
    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }
}
