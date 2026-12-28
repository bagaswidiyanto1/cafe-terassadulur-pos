<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class AdminLoginController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login:' . strtolower($data['email']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return back()->withErrors(['email' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik."]);
        }

        // Cek password saja, BELUM login. Login terjadi setelah kode 2FA benar.
        $user = User::where('email', $data['email'])->where('is_active', true)->first();

        if (! $user || ! Auth::validate($data) || ! $user->isManager()) {
            RateLimiter::hit($key, 60);
            return back()->withErrors(['email' => 'Email atau password salah.'])->onlyInput('email');
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('2fa', ['id' => $user->id, 'until' => time() + 300]);

        return redirect('/admin/2fa');
    }

    public function logout(Request $request)
    {
        logActivity('Logout admin', Auth::user()?->email);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/admin/login');
    }
}
