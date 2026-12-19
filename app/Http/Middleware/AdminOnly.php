<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AdminOnly
{
    public function handle(Request $request, Closure $next)
    {
        if (! auth()->check()) {
            return redirect('/admin/login');
        }
        if (! auth()->user()->isManager()) {
            abort(403, 'Akses ditolak.');
        }
        return $next($request);
    }
}
