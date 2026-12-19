@extends('layouts.admin')

@section('title', $menu->exists ? 'Edit Menu' : 'Tambah Menu')

@section('content')
    <div class="max-w-2xl">
        <h2 class="text-2xl font-extrabold mb-4">{{ $menu->exists ? 'Edit Menu' : 'Tambah Menu' }}</h2>

        <form method="POST" action="{{ $menu->exists ? route('admin.menus.update', $menu) : route('admin.menus.store') }}"
            class="bg-surface border border-border rounded-2xl p-6 space-y-4">
            @csrf
            @if ($menu->exists)
                @method('PUT')
            @endif

            <div>
                <label class="block text-sm font-semibold mb-1">Nama menu</label>
                <input name="name" value="{{ old('name', $menu->name) }}" required
                    class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                @error('name')
                    <div class="text-bad text-sm mt-1">{{ $message }}</div>
                @enderror
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-semibold mb-1">Kategori</label>
                    <select name="category_id" required
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                        @foreach ($categories as $c)
                            <option value="{{ $c->id }}" @selected(old('category_id', $menu->category_id) == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                    @error('category_id')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Harga (Rp)</label>
                    <input name="price" type="number" min="0" max="9999999"
                        value="{{ old('price', $menu->price ?? 0) }}" required
                        class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2 money">
                    @error('price')
                        <div class="text-bad text-sm mt-1">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold mb-1">Grup modifier</label>
                @php
                    $selected = old('modifier_groups', $menu->exists ? $menu->modifierGroups->pluck('id')->all() : []);
                @endphp
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($modGroups as $g)
                        <label
                            class="flex items-center gap-2 p-2 rounded-xl border border-border bg-surface-2 cursor-pointer">
                            <input type="checkbox" name="modifier_groups[]" value="{{ $g->id }}"
                                @checked(in_array($g->id, $selected)) class="w-4 h-4">
                            <span>{{ $g->name }}</span>
                            <span
                                class="text-xs text-text-2">({{ $g->type === 'single' ? 'pilih 1' : 'pilih banyak' }})</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <label class="flex items-center gap-2">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $menu->exists ? $menu->is_active : true)) class="w-5 h-5">
                <span>Tersedia</span>
            </label>

            <div class="flex gap-2">
                <a href="{{ route('admin.menus.index') }}"
                    class="px-4 py-2 rounded-xl border border-border text-text-2">Batal</a>
                <button class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Simpan</button>
            </div>
        </form>
    </div>
@endsection
