<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    /** User yang passwordnya sudah benar tapi belum memasukkan kode. */
    private function pending(Request $request): ?User
    {
        $p = $request->session()->get('2fa');
        if (! $p || $p['until'] < time()) return null;
        return User::where('is_active', true)->find($p['id']);
    }

    public function show(Request $request, Google2FA $g2fa)
    {
        $user = $this->pending($request);
        if (! $user) return redirect('/admin/login');

        if ($user->two_factor_secret) return view('auth.2fa', ['qr' => null, 'secret' => null]);

        // Aktivasi pertama: secret disimpan di session sampai kodenya terbukti benar
        $secret = $request->session()->get('2fa_secret') ?? $g2fa->generateSecretKey();
        $request->session()->put('2fa_secret', $secret);
        $url = $g2fa->getQRCodeUrl('Cafe Terassadulur', $user->email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd()));

        return view('auth.2fa', ['qr' => $writer->writeString($url), 'secret' => $secret]);
    }

    public function verify(Request $request, Google2FA $g2fa)
    {
        $user = $this->pending($request);
        if (! $user) return redirect('/admin/login');

        $code = preg_replace('/\s+/', '', (string) $request->input('code'));
        $key = '2fa:' . $user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['code' => 'Terlalu banyak salah. Coba lagi 15 menit lagi.']);
        }

        $setup = ! $user->two_factor_secret;
        $secret = $setup ? $request->session()->get('2fa_secret') : $user->two_factor_secret;
        if (! $secret) return redirect('/admin/2fa');

        $ok = false;
        if (preg_match('/^\d{6}$/', $code)) {
            // Kode yang sudah dipakai tidak bisa dipakai lagi
            $step = $g2fa->verifyKeyNewer($secret, $code, $user->two_factor_last_step ?? 0);
            if ($step !== false) {
                $user->forceFill(['two_factor_last_step' => $step]);
                $ok = true;
            }
        } elseif (! $setup) {
            // Kode cadangan, sekali pakai
            $codes = $user->two_factor_recovery_codes ?? [];
            $i = array_search(hash('sha256', strtoupper($code)), $codes, true);
            if ($i !== false) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)]);
                $ok = true;
            }
        }

        if (! $ok) {
            RateLimiter::hit($key, 900);
            return back()->withErrors(['code' => 'Kode salah.']);
        }
        RateLimiter::clear($key);

        $recovery = [];
        if ($setup) {
            $recovery = collect(range(1, 8))->map(fn() => strtoupper(Str::random(10)))->all();
            $user->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_recovery_codes' => array_map(fn($c) => hash('sha256', $c), $recovery),
            ]);
        }
        $user->save();

        Auth::login($user); // tanpa "ingat saya"
        $request->session()->forget(['2fa', '2fa_secret']);
        $request->session()->regenerate();
        $request->session()->put('2fa_ok', $user->id);
        logActivity('Login admin', $user->email);

        return $setup
            ? view('auth.recovery', ['codes' => $recovery])
            : redirect()->intended('/admin/dashboard');
    }
}
