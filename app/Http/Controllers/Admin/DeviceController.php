<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TrustedDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DeviceController extends Controller
{
    private function ownerOnly(): void
    {
        abort_unless(auth()->user()->role === 'owner', 403, 'Khusus owner.');
    }

    public function index()
    {
        $this->ownerOnly();
        return view('admin.devices', ['devices' => TrustedDevice::whereNull('revoked_at')->latest()->get()]);
    }

    public function store(Request $request)
    {
        $this->ownerOnly();
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $token = Str::random(64);
        TrustedDevice::create([
            'name'       => $data['name'],
            'token_hash' => hash('sha256', $token),
            'created_by' => auth()->id(),
        ]);
        logActivity('Daftarkan perangkat kasir', $data['name']);

        // Keluar dari akun owner supaya panel admin tidak tertinggal di PC kasir
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/kasir')->withCookie(
            cookie('kasir_device', $token, 60 * 24 * 400, '/', null, $request->secure(), true, false, 'Strict')
        );
    }

    public function unlock(TrustedDevice $device)
    {
        $this->ownerOnly();
        $device->forceFill(['pin_locked_at' => null, 'pin_blocks' => 0])->save();
        Cache::forget("pin:dev:{$device->id}:blocked");
        logActivity('Buka kunci PIN', $device->name);
        return back();
    }

    public function revoke(TrustedDevice $device)
    {
        $this->ownerOnly();
        $device->forceFill(['revoked_at' => now()])->save();
        logActivity('Cabut perangkat kasir', $device->name);
        return back();
    }
}
