@extends('layouts.admin')

@section('title', 'Pengaturan')

@section('content')
    <div class="max-w-4xl space-y-4">

        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Pengaturan</h2>
        </div>

        @if (session('ok'))
            <div class="bg-ok-soft text-ok rounded-xl px-4 py-3 font-semibold">{{ session('ok') }}</div>
        @endif
        @error('sample')
            <div class="bg-bad-soft text-bad rounded-xl px-4 py-3 font-semibold">{{ $message }}</div>
        @enderror

        <form method="POST" action="{{ route('admin.settings.update') }}" class="grid gap-4 md:grid-cols-2">
            @csrf

            {{-- Outlet --}}
            <div class="bg-surface border border-border rounded-2xl p-5 space-y-4">
                <h3 class="text-lg font-bold">Outlet & pajak</h3>

                <div>
                    <label class="block text-sm font-semibold mb-1">Nama outlet</label>
                    <input name="name" value="{{ old('name', $outlet->name) }}" required
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                    @error('name')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold mb-1">Alamat</label>
                    <input name="address" value="{{ old('address', $outlet->address) }}"
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                </div>

                <div>
                    <label class="block text-sm font-semibold mb-1">Telepon</label>
                    <input name="phone" value="{{ old('phone', $outlet->phone) }}"
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                </div>

                <div>
                    <label class="block text-sm font-semibold mb-1">Pajak (%)</label>
                    <input name="tax_percent" type="number" min="0" max="100"
                        value="{{ old('tax_percent', $setting->tax_percent) }}" required
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2 money">
                    @error('tax_percent')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Pembayaran --}}
            <div class="bg-surface border border-border rounded-2xl p-5 space-y-4">
                <h3 class="text-lg font-bold">Metode pembayaran</h3>

                <label class="flex items-center gap-2 p-2 rounded-xl border border-border bg-surface-2">
                    <input type="checkbox" checked disabled class="w-5 h-5">
                    <span class="font-semibold">Tunai (selalu aktif)</span>
                </label>

                <label class="flex items-center gap-2 p-2 rounded-xl border border-border bg-surface-2">
                    <input type="checkbox" name="qris_enabled" value="1" @checked(old('qris_enabled', $setting->qris_enabled)) class="w-5 h-5">
                    <span>QRIS dinamis</span>
                </label>

                <label class="flex items-center gap-2 p-2 rounded-xl border border-border bg-surface-2">
                    <input type="checkbox" name="va_enabled" value="1" @checked(old('va_enabled', $setting->va_enabled)) class="w-5 h-5">
                    <span>Virtual Account BCA</span>
                </label>

                <div>
                    <label class="block text-sm font-semibold mb-1">Awalan nomor VA BCA</label>
                    <input name="va_prefix" value="{{ old('va_prefix', $setting->va_prefix) }}" inputmode="numeric"
                        maxlength="6" class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2 money">
                    @error('va_prefix')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="md:col-span-2 flex gap-2">
                <button class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Simpan Pengaturan</button>
            </div>
        </form>

        {{-- Data contoh --}}
        <div class="bg-surface border border-border rounded-2xl p-5">
            <h3 class="text-lg font-bold mb-1">Data Contoh (12 bulan)</h3>
            <p class="text-sm text-text-2 mb-3">
                Isi data contoh 12 bulan untuk melihat grafik & laporan. Data ditandai <b>source=sample</b> sehingga dapat
                dihapus tanpa menyentuh transaksi nyata.
            </p>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.settings.sample') }}">
                    @csrf
                    <button class="px-4 py-2 rounded-xl bg-primary-soft border border-border-strong text-primary font-bold">
                        Isi Data Contoh
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.settings.sample.delete') }}"
                    onsubmit="return confirm('Hapus semua order contoh?')">
                    @csrf
                    <button class="px-4 py-2 rounded-xl border border-border text-text-2 font-semibold">
                        Hapus Data Contoh
                    </button>
                </form>
            </div>
        </div>
    </div>
@endsection
