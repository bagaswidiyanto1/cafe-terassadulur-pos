@extends('layouts.admin')

@section('title', 'Menu')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Menu</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox"
                    onchange="location.href='{{ route('admin.menus.index') }}' + (this.checked ? '?archived=1' : '')"
                    @checked($showArchived) class="w-5 h-5">
                Tampilkan arsip
            </label>
            <a href="{{ route('admin.menus.create') }}" class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Tambah
                Menu</a>
        </div>

        @if (session('ok'))
            <div class="bg-ok-soft text-ok rounded-xl px-4 py-3 font-semibold">{{ session('ok') }}</div>
        @endif

        <div class="bg-surface border border-border rounded-2xl overflow-auto">
            <table class="w-full text-sm">
                <thead class="bg-surface-2 text-text-2">
                    <tr>
                        <th class="text-left p-3">Menu</th>
                        <th class="text-left p-3">Kategori</th>
                        <th class="text-right p-3">Harga</th>
                        <th class="text-left p-3">Modifier</th>
                        <th class="text-left p-3">Tersedia</th>
                        <th class="text-right p-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($menus as $m)
                        <tr class="border-b border-border">
                            <td class="p-3 font-semibold">{{ $m->name }}</td>
                            <td class="p-3">{{ $m->category?->name ?? '-' }}</td>
                            <td class="p-3 text-right money">{{ rupiah($m->price) }}</td>
                            <td class="p-3">{{ $m->modifierGroups->pluck('name')->join(', ') ?: '-' }}</td>
                            <td class="p-3">
                                @if ($m->trashed())
                                    <span class="text-text-2">-</span>
                                @else
                                    <button type="button" onclick="toggleMenu('{{ $m->uuid }}', this)"
                                        data-active="{{ $m->is_active ? 1 : 0 }}"
                                        class="px-3 py-1 rounded-lg font-semibold text-xs border
                               {{ $m->is_active ? 'bg-primary-soft border-border-strong text-primary' : 'border-border text-text-2' }}">
                                        {{ $m->is_active ? 'Tersedia' : 'Habis' }}
                                    </button>
                                @endif
                            </td>
                            <td class="p-3 text-right whitespace-nowrap">
                                @if ($m->trashed())
                                    <form action="{{ route('admin.menus.restore', $m->uuid) }}" method="POST"
                                        class="inline">
                                        @csrf
                                        <button
                                            class="px-3 py-1 rounded-lg bg-primary-soft border border-border-strong text-primary font-semibold">Pulihkan</button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.menus.edit', $m) }}"
                                        class="px-3 py-1 rounded-lg border border-border text-text-2 font-semibold">Edit</a>
                                    <button onclick="confirmArchive('{{ $m->uuid }}', '{{ $m->name }}')"
                                        class="px-3 py-1 rounded-lg border border-border text-bad font-semibold">Arsipkan</button>
                                    <form id="arc-{{ $m->uuid }}" action="{{ route('admin.menus.destroy', $m) }}"
                                        method="POST" class="hidden">
                                        @csrf @method('DELETE')
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-8 text-center text-text-3">
                                {{ $showArchived ? 'Tidak ada arsip.' : 'Belum ada menu. Tekan “Tambah Menu”.' }}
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
        async function toggleMenu(uuid, btn) {
            const active = btn.dataset.active === '1';
            const res = await fetch(`/admin/menus/${uuid}/toggle`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
            });
            const json = await res.json();
            if (!json.ok) return;

            const now = json.data.is_active;
            btn.dataset.active = now ? '1' : '0';
            btn.textContent = now ? 'Tersedia' : 'Habis';
            btn.className = 'px-3 py-1 rounded-lg font-semibold text-xs border ' +
                (now ? 'bg-primary-soft border-border-strong text-primary' : 'border-border text-text-2');
        }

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
