@extends('layouts.admin')

@section('title', 'Kategori')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Kategori</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox"
                    onchange="location.href='{{ route('admin.categories.index') }}' + (this.checked ? '?archived=1' : '')"
                    @checked($showArchived) class="w-5 h-5">
                Tampilkan arsip
            </label>
            <a href="{{ route('admin.categories.create') }}" class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Tambah
                Kategori</a>
        </div>

        @if (session('ok'))
            <div class="bg-ok-soft text-ok rounded-xl px-4 py-3 font-semibold">{{ session('ok') }}</div>
        @endif
        @error('name')
            <div class="bg-bad-soft text-bad rounded-xl px-4 py-3 font-semibold">{{ $message }}</div>
        @enderror

        <div class="bg-surface border border-border rounded-2xl overflow-auto">
            <table class="w-full text-sm">
                <thead class="bg-surface-2 text-text-2">
                    <tr>
                        <th class="text-left p-3">Nama</th>
                        <th class="text-right p-3">Jumlah menu</th>
                        <th class="text-right p-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cats as $c)
                        <tr class="border-b border-border">
                            <td class="p-3 font-semibold">{{ $c->name }}</td>
                            <td class="p-3 text-right n">{{ $c->menus_count }}</td>
                            <td class="p-3 text-right whitespace-nowrap">
                                @if ($c->trashed())
                                    <form action="{{ route('admin.categories.restore', $c->id) }}" method="POST"
                                        class="inline">
                                        @csrf
                                        <button
                                            class="px-3 py-1 rounded-lg bg-primary-soft border border-border-strong text-primary font-semibold">Pulihkan</button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.categories.edit', $c) }}"
                                        class="px-3 py-1 rounded-lg border border-border text-text-2 font-semibold">Edit</a>
                                    <button onclick="confirmArchive('{{ $c->uuid }}', '{{ $c->name }}')"
                                        class="px-3 py-1 rounded-lg border border-border text-bad font-semibold">Arsipkan</button>
                                    <form id="arc-{{ $c->uuid }}"
                                        action="{{ route('admin.categories.destroy', $c) }}" method="POST" class="hidden">
                                        @csrf @method('DELETE')
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="p-8 text-center text-text-3">
                                {{ $showArchived ? 'Tidak ada arsip.' : 'Belum ada kategori. Tekan “Tambah Kategori”.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function confirmArchive(uuid, name) {
            Swal.fire({
                title: `Arsipkan “${name}”?`,
                text: 'Data tidak dihapus dan bisa dipulihkan lewat filter arsip.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Arsipkan',
                cancelButtonText: 'Batal',
            }).then(r => {
                if (r.isConfirmed) document.getElementById('arc-' + uuid).submit();
            });
        }
    </script>
@endpush
