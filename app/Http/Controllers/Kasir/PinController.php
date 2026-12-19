<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Support\Pin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class PinController extends Controller
{
    public function verify(Request $request)
    {
        $request->validate(['pin' => ['required', 'digits:4']]);

        $key = 'pin:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json([
                'ok' => false,
                'message' => 'Terlalu banyak percobaan PIN. Coba lagi nanti.',
            ], 429);
        }

        $user = Pin::findUser($request->pin);

        if (! $user) {
            RateLimiter::hit($key, 60);
            return response()->json(['ok' => false, 'message' => 'PIN salah.'], 403);
        }

        RateLimiter::clear($key);

        return response()->json([
            'ok' => true,
            'data' => [
                'id'    => $user->id,
                'name'  => $user->name,
                'role'  => $user->role,
                'color' => $user->color,
            ],
        ]);
    }
}
