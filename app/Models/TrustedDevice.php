<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrustedDevice extends Model
{
    protected $guarded = ['id'];
    protected $casts = [
        'pin_blocks_date' => 'date',
        'pin_locked_at'   => 'datetime',
        'last_used_at'    => 'datetime',
        'revoked_at'      => 'datetime',
    ];
}
