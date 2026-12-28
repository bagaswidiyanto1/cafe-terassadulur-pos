@extends('layouts.admin')

@section('title', 'Perangkat Kasir')

@section('content')
    <div class="max-w-3xl">
        <h1 class="text-2xl font-extrabold mb-1">Perangkat Kasir</h1>
        <p class="text-text-2 mb-5">Hanya perangkat di daftar ini yang bisa membuka layar kasir.</p>

        <form method="post" action="{{ route('admin.devices.store') }}" class="rounded-2xl bg-surface-2 p-4 mb-6">
            @csrf
            <label for="name" class="block font-semibold mb-2">Daftarkan perangkat yang sedang dipakai</label>
            <div class="flex flex-wrap gap-2">
                <input id="name" name="name" maxlength="60" required placeholder="Contoh: PC Kasir"
                    class="flex-1 min-w-0 rounded-xl px-4 py-3 bg-transparent border border-current/20">
                <button class="rounded-xl px-5 py-3 font-bold bg-primary text-white  cursor-pointer">Jadikan perangkat
                    kasir</button>
            </div>
            <p class="text-sm text-text-2 mt-2">Setelah didaftarkan, akun owner otomatis keluar.</p>
            @error('name')
                <p class="text-bad text-sm mt-1">{{ $message }}</p>
            @enderror
        </form>

        @forelse ($devices as $d)
            <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-surface-2 p-4 mb-3">
                <div class="flex-1 min-w-0">
                    <b>{{ $d->name }}</b>
                    <span
                        class="ml-2 rounded-full px-2 py-1 text-xs font-bold {{ $d->pin_locked_at ? 'bg-bad-soft text-bad' : 'bg-ok-soft text-ok' }}">
                        {{ $d->pin_locked_at ? 'PIN terkunci' : 'Aktif' }}
                    </span>
                    <div class="text-sm text-text-2">Terakhir dipakai:
                        {{ $d->last_used_at?->diffForHumans() ?? 'belum pernah' }}</div>
                </div>
                @if ($d->pin_locked_at)
                    <form method="post" action="{{ route('admin.devices.unlock', $d) }}">
                        @csrf
                        <button class="rounded-xl px-4 py-2 font-semibold bg-primary text-white  cursor-pointer">Buka
                            kunci</button>
                    </form>
                @endif
                <form method="post" action="{{ route('admin.devices.revoke', $d) }}"
                    onsubmit="return confirm('Cabut akses perangkat ini?')">
                    @csrf
                    <button class="rounded-xl px-4 py-2 font-semibold text-bad hover:underline  cursor-pointer">Cabut
                        akses</button>
                </form>
            </div>
        @empty
            <p class="text-text-2">Belum ada perangkat terdaftar.</p>
        @endforelse
    </div>
@endsection
