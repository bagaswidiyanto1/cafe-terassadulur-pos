@extends('layouts.admin')

@section('title', $cat->exists ? 'Edit Kategori' : 'Tambah Kategori')

@section('content')
    <div class="max-w-xl">
        <h2 class="text-2xl font-extrabold mb-4">{{ $cat->exists ? 'Edit Kategori' : 'Tambah Kategori' }}</h2>

        <form method="POST"
            action="{{ $cat->exists ? route('admin.categories.update', $cat) : route('admin.categories.store') }}"
            class="bg-surface border border-border rounded-2xl p-6 space-y-4">
            @csrf
            @if ($cat->exists)
                @method('PUT')
            @endif

            <div>
                <label class="block text-sm font-semibold mb-1">Nama kategori</label>
                <input name="name" value="{{ old('name', $cat->name) }}" required
                    class="w-full border border-border rounded-xl bg-surface-2 px-3 py-2">
                @error('name')
                    <div class="text-bad text-sm mt-1">{{ $message }}</div>
                @enderror
            </div>

            <div class="flex gap-2">
                <a href="{{ route('admin.categories.index') }}"
                    class="px-4 py-2 rounded-xl border border-border text-text-2">Batal</a>
                <button class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Simpan</button>
            </div>
        </form>
    </div>
@endsection
