<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

class OutletSetting extends Model
{
    use HasUuid;

    protected $fillable = [
        'outlet_id',
        'tax_percent',
        'qris_enabled',
        'va_enabled',
        'va_prefix',
        'open_hour',
        'close_hour',
        'hours_per_day',
    ];

    protected $casts = [
        'qris_enabled' => 'boolean',
        'va_enabled'   => 'boolean',
        'hours_per_day' => 'array',
    ];

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }
}
