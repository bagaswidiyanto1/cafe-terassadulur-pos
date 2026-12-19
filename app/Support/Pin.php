<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class Pin
{
    /** Cari user aktif berdasarkan PIN. */
    public static function findUser(string $pin, ?array $roles = null): ?User
    {
        if (! preg_match('/^\d{4}$/', $pin)) return null;

        $query = User::where('is_active', true)->whereNotNull('pin_hash');
        if ($roles) $query->whereIn('role', $roles);

        foreach ($query->get() as $user) {
            if (Hash::check($pin, $user->pin_hash)) {
                return $user;
            }
        }
        return null;
    }
}
