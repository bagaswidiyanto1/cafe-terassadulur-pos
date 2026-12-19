@extends('layouts.admin')

@section('title', $isEdit ? 'Edit Crew' : 'Tambah Crew')

@section('content')
    <div class="max-w-2xl">
        <h2 class="text-2xl font-extrabold mb-4">
            {{ $isEdit ? 'Edit Crew' : 'Tambah Crew' }}
        </h2>

        <form method="POST" action="{{ $isEdit ? route('admin.users.update', $user) : route('admin.users.store') }}"
            class="bg-surface border border-border rounded-2xl p-6 space-y-4">
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            {{-- Nama --}}
            <div>
                <label class="block text-sm font-semibold mb-1">Nama</label>
                <input name="name" value="{{ old('name', $user->name) }}" required
                    class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                @error('name')
                    <div class="text-bad text-sm mt-1">{{ $message }}</div>
                @enderror
            </div>

            {{-- Role + Email --}}
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold mb-1">Peran</label>
                    <select name="role" class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                        @foreach (['operator' => 'Operator', 'kasir' => 'Kasir', 'manager' => 'Manager', 'owner' => 'Owner'] as $val => $lbl)
                            <option value="{{ $val }}" @selected(old('role', $user->role) === $val)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                    @error('role')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Email</label>
                    <input name="email" type="email" value="{{ old('email', $user->email) }}" required
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                    @error('email')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Password + PIN --}}
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold mb-1">
                        Password {{ $isEdit ? '(kosongkan jika tidak diubah)' : '' }}
                    </label>
                    <input name="password" type="password" minlength="6" {{ $isEdit ? '' : 'required' }}
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                    @error('password')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">
                        PIN 4 angka {{ $isEdit ? '(kosongkan jika tidak diubah)' : '' }}
                    </label>
                    <input name="pin" inputmode="numeric" maxlength="4" {{ $isEdit ? '' : 'required' }}
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2 tracking-[0.4em] text-center">
                    @error('pin')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            {{-- Warna --}}
            <div>
                <label class="block text-sm font-semibold mb-1">Warna avatar</label>
                <div class="flex flex-wrap gap-2">
                    @foreach ($colors as $c)
                        <label class="cursor-pointer">
                            <input type="radio" name="color" value="{{ $c }}" class="peer sr-only"
                                @checked(old('color', $user->color ?? $colors[0]) === $c)>
                            <span
                                class="w-9 h-9 rounded-full grid place-items-center border-2 border-transparent peer-checked:border-highlight"
                                style="background: {{ $c }}"></span>
                        </label>
                    @endforeach
                </div>
                @error('color')
                    <div class="text-bad text-sm mt-1">{{ $message }}</div>
                @enderror
            </div>

            {{-- Aktif --}}
            <label class="flex items-center gap-2">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $isEdit ? $user->is_active : true)) class="w-5 h-5">
                <span>Aktif</span>
            </label>

            <div class="flex gap-2">
                <a href="{{ route('admin.users.index') }}"
                    class="px-4 py-2 rounded-xl border border-border text-text-2">Batal</a>
                <button class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Simpan</button>
            </div>
        </form>
    </div>
@endsection
