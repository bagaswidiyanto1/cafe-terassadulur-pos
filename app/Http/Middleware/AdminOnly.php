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
        // Sesi tanpa 2FA (termasuk cookie "ingat saya" lama) dan akun nonaktif ditolak
        if (! auth()->user()->is_active || $request->session()->get('2fa_ok') !== auth()->id()) {
            Auth::logout();
            return redirect('/admin/login');
        }
        if (! auth()->user()->isManager()) {
            abort(403, 'Akses ditolak.');
        }
        return $next($request);
    }
}
