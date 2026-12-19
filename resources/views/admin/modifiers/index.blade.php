@extends('layouts.admin')

@section('title', 'Modifier')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Grup Modifier</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox"
                    onchange="location.href='{{ route('admin.modifiers.index') }}' + (this.checked ? '?archived=1' : '')"
                    @checked($showArchived) class="w-5 h-5">
                Tampilkan arsip
            </label>
            <a href="{{ route('admin.modifiers.create') }}" class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Tambah
                Grup</a>
        </div>

        @if (session('ok'))
            <div class="bg-ok-soft text-ok rounded-xl px-4 py-3 font-semibold">{{ session('ok') }}</div>
        @endif

        <div class="bg-surface border border-border rounded-2xl overflow-auto">
            <table class="w-full text-sm">
                <thead class="bg-surface-2 text-text-2">
                    <tr>
                        <th class="text-left p-3">Grup</th>
                        <th class="text-left p-3">Jenis</th>
                        <th class="text-left p-3">Wajib</th>
                        <th class="text-left p-3">Opsi</th>
                        <th class="text-right p-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($groups as $g)
                        <tr class="border-b border-border">
                            <td class="p-3 font-semibold">{{ $g->name }}</td>
                            <td class="p-3">{{ $g->type === 'single' ? 'Pilih 1' : 'Pilih banyak' }}</td>
                            <td class="p-3">{{ $g->required ? 'Ya' : 'Tidak' }}</td>
                            <td class="p-3">
                                {{ $g->modifiers->map(fn($m) => $m->name . ($m->price ? ' (+' . rupiah($m->price) . ')' : ''))->join(', ') }}
                            </td>
                            <td class="p-3 text-right whitespace-nowrap">
                                @if ($g->trashed())
                                    <form action="{{ route('admin.modifiers.restore', $g->id) }}" method="POST"
                                        class="inline">
                                        @csrf
                                        <button
                                            class="px-3 py-1 rounded-lg bg-primary-soft border border-border-strong text-primary font-semibold">Pulihkan</button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.modifiers.edit', $g) }}"
                                        class="px-3 py-1 rounded-lg border border-border text-text-2 font-semibold">Edit</a>
                                    <button onclick="confirmArchive({{ $g->id }}, '{{ $g->name }}')"
                                        class="px-3 py-1 rounded-lg border border-border text-bad font-semibold">Arsipkan</button>
                                    <form id="arc-{{ $g->id }}" action="{{ route('admin.modifiers.destroy', $g) }}"
                                        method="POST" class="hidden">
                                        @csrf @method('DELETE')
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-8 text-center text-text-3">
                                {{ $showArchived ? 'Tidak ada arsip.' : 'Belum ada grup modifier. Tekan “Tambah Grup”.' }}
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
        function confirmArchive(id, name) {
            Swal.fire({
                title: `Arsipkan “${name}”?`,
                text: 'Data tidak dihapus dan bisa dipulihkan lewat filter arsip.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Arsipkan',
                cancelButtonText: 'Batal',
            }).then(r => {
                if (r.isConfirmed) document.getElementById('arc-' + id).submit();
            });
        }
    </script>
@endpush
