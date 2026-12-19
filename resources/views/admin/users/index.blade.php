@extends('layouts.admin')

@section('title', 'Crew & PIN')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Crew & PIN</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox"
                    onchange="location.href='{{ route('admin.users.index') }}' + (this.checked ? '?archived=1' : '')"
                    @checked($showArchived) class="w-5 h-5">
                Tampilkan arsip
            </label>
            <a href="{{ route('admin.users.create') }}" class="px-4 py-2 rounded-xl bg-primary text-on font-bold">Tambah
                Crew</a>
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
                        <th class="text-left p-3">Crew</th>
                        <th class="text-left p-3">Peran</th>
                        <th class="text-left p-3">Email</th>
                        <th class="text-left p-3">PIN</th>
                        <th class="text-left p-3">Status</th>
                        <th class="text-right p-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        <tr class="border-b border-border">
                            <td class="p-3">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="w-9 h-9 rounded-full text-white grid place-items-center font-extrabold text-xs shrink-0"
                                        style="background: {{ $u->color }}">
                                        {{ collect(explode(' ', $u->name))->map(fn($x) => $x[0])->take(2)->implode('') }}
                                    </span>
                                    <b>{{ $u->name }}</b>
                                </div>
                            </td>
                            <td class="p-3">
                                <span class="inline-flex rounded-full px-2 py-1 text-xs font-bold bg-surface-2 text-text-2">
                                    {{ $u->role }}
                                </span>
                            </td>
                            <td class="p-3 text-text-2">{{ $u->email }}</td>
                            <td class="p-3 tracking-widest">●●●●</td>
                            <td class="p-3">
                                @if ($u->trashed())
                                    <span class="text-text-2">Diarsipkan</span>
                                @elseif($u->is_active)
                                    <span
                                        class="inline-flex rounded-full px-2 py-1 text-xs font-bold bg-ok-soft text-ok">Aktif</span>
                                @else
                                    <span
                                        class="inline-flex rounded-full px-2 py-1 text-xs font-bold bg-surface-2 text-text-2">Nonaktif</span>
                                @endif
                            </td>
                            <td class="p-3 text-right whitespace-nowrap">
                                @if ($u->trashed())
                                    <form action="{{ route('admin.users.restore', $u->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button
                                            class="px-3 py-1 rounded-lg bg-primary-soft border border-border-strong text-primary font-semibold">
                                            Pulihkan
                                        </button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.users.edit', $u) }}"
                                        class="px-3 py-1 rounded-lg border border-border text-text-2 font-semibold">Edit</a>
                                    @if ($u->id !== auth()->id())
                                        <button onclick="confirmArchive({{ $u->id }}, '{{ $u->name }}')"
                                            class="px-3 py-1 rounded-lg border border-border text-bad font-semibold">Arsipkan</button>
                                        <form id="arc-{{ $u->id }}" action="{{ route('admin.users.destroy', $u) }}"
                                            method="POST" class="hidden">
                                            @csrf @method('DELETE')
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-8 text-center text-text-3">
                                {{ $showArchived ? 'Tidak ada arsip.' : 'Belum ada crew. Tekan “Tambah Crew”.' }}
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
