<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderCounter extends Model
{
    protected $fillable = ['outlet_id', 'business_date', 'last_sequence'];
    protected $casts = ['business_date' => 'date'];
}
