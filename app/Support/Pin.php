<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class Pin
{
    private const MAX_FAILS = 3;
    private const BLOCK_SECONDS = 300; // 5 menit

    /** Cari user aktif berdasarkan PIN. */
    public static function findUser(string $pin, ?array $roles = null): ?User
    {
        $device = request()->attributes->get('kasir_device');
        if ($device?->pin_locked_at) self::locked();
        $key = $device ? "pin:dev:{$device->id}" : 'pin:ip:' . request()->ip();
        $until = (int) Cache::get($key . ':blocked', 0);
        if ($until > time()) self::blocked($until - time());

        $user = self::match($pin, $roles);
        if ($user) return $user;

        RateLimiter::hit($key, self::BLOCK_SECONDS);
        if (RateLimiter::attempts($key) >= self::MAX_FAILS) {
            Cache::put($key . ':blocked', time() + self::BLOCK_SECONDS, self::BLOCK_SECONDS);
            RateLimiter::clear($key);

            if ($device) {
                $count = $device->pin_blocks_date?->isToday() ? $device->pin_blocks + 1 : 1;
                $device->forceFill([
                    'pin_blocks'      => $count,
                    'pin_blocks_date' => today(),
                    'pin_locked_at'   => $count >= 3 ? now() : null,
                ])->save();

                if ($count >= 3) {
                    logActivity('PIN terkunci', $device->name);
                    self::locked();
                }
            }
            self::blocked(self::BLOCK_SECONDS);
        }
        return null;
    }

    private static function locked(): never
    {
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => 'PIN terkunci. Hubungi owner untuk membukanya.',
        ], 423));
    }

    private static function blocked(int $seconds): never
    {
        $menit = (int) ceil($seconds / 60);
        throw new HttpResponseException(response()->json([
            'ok' => false,
            'message' => "PIN diblokir karena 3x salah. Coba lagi dalam {$menit} menit.",
        ], 429));
    }

    private static function match(string $pin, ?array $roles): ?User
    {
        if (! preg_match('/^\d{4}$/', $pin)) return null;

        $lookup = self::lookup($pin);

        // 1. Jalur cepat: satu query ber-index
        $query = User::where('is_active', true)->where('pin_lookup', $lookup);
        if ($roles) $query->whereIn('role', $roles);
        $user = $query->first();
        if ($user) return $user;

        // 2. Jalur lama, hanya untuk user yang belum punya pin_lookup
        $old = User::where('is_active', true)->whereNull('pin_lookup')->whereNotNull('pin_hash');
        if ($roles) $old->whereIn('role', $roles);

        foreach ($old->get() as $u) {
            if (Hash::check($pin, $u->pin_hash)) {
                $u->forceFill(['pin_lookup' => $lookup])->save(); // isi otomatis untuk berikutnya
                return $u;
            }
        }
        return null;
    }

    public static function lookup(string $pin): string
    {
        return hash_hmac('sha256', $pin, config('app.key'));
    }
}
