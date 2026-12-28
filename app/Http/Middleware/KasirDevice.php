<?php

namespace App\Http\Middleware;

use App\Models\TrustedDevice;
use Closure;
use Illuminate\Http\Request;

class KasirDevice
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->cookie('kasir_device');
        $device = is_string($token)
            ? TrustedDevice::where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first()
            : null;

        if (! $device) {
            return $request->is('kasir/api/*')
                ? response()->json(['ok' => false, 'message' => 'Perangkat belum diizinkan.'], 403)
                : response()->view('kasir.unregistered', [], 403);
        }

        if (! $device->last_used_at || $device->last_used_at->lt(now()->subMinutes(5))) {
            $device->forceFill(['last_used_at' => now()])->save();
        }
        $request->attributes->set('kasir_device', $device);

        return $next($request);
    }
}
