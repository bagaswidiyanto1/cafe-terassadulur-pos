@extends('layouts.admin')

@section('title', $group->exists ? 'Edit Grup Modifier' : 'Tambah Grup Modifier')

@section('content')
    <div class="max-w-2xl">
        <h2 class="text-2xl font-extrabold mb-4">
            {{ $group->exists ? 'Edit Grup Modifier' : 'Tambah Grup Modifier' }}
        </h2>

        <form method="POST"
            action="{{ $group->exists ? route('admin.modifiers.update', $group) : route('admin.modifiers.store') }}"
            class="bg-surface border border-border rounded-2xl p-6 space-y-4">
            @csrf
            @if ($group->exists)
                @method('PUT')
            @endif

            <div>
                <label class="block text-sm font-semibold mb-1">Nama grup</label>
                <input name="name" value="{{ old('name', $group->name) }}" required placeholder="Contoh: Ukuran"
                    class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                @error('name')
                    <div class="text-bad text-sm mt-1">{{ $message }}</div>
                @enderror
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold mb-1">Jenis</label>
                    <select name="type" class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                        <option value="single" @selected(old('type', $group->type) === 'single')>Pilih 1</option>
                        <option value="multi" @selected(old('type', $group->type) === 'multi')>Pilih banyak</option>
                    </select>
                </div>
                <label class="flex items-center gap-2 mt-6">
                    <input type="checkbox" name="required" value="1" @checked(old('required', $group->required)) class="w-5 h-5">
                    <span>Wajib dipilih</span>
                </label>
            </div>

            <div>
                <label class="block text-sm font-semibold mb-1">
                    Opsi — satu per baris, format <code>Nama:Harga</code>
                </label>
                <textarea name="options_text" rows="5" placeholder="Reguler:0&#10;Large:5000"
                    class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2 font-mono text-sm">{{ old('options_text', $group->exists ? $group->modifiers->map(fn($m) => $m->name . ':' . $m->price)->join("\n") : '') }}</textarea>
                @error('options_text')
                    <div class="text-bad text-sm mt-1">{{ $message }}</div>
                @enderror
            </div>

            <div class="flex gap-2">
                <a href="{{ route('admin.modifiers.index') }}"
                    class="px-4 py-2 rounded-xl border border-border text-text-2">Batal</a>
                <button class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Simpan</button>
            </div>
        </form>
    </div>
@endsection
