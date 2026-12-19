<?php

namespace App\Http\Middleware;

use App\Models\Order;
use Closure;
use Illuminate\Http\Request;

class ShareAdminData
{
    public function handle(Request $request, Closure $next)
    {
        view()->share('unpaidCount', Order::where('payment_status', 'unpaid')->count());
        return $next($request);
    }
}
