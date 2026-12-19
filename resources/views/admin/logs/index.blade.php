@extends('layouts.admin')

@section('title', 'Log Aktivitas')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-2xl font-extrabold flex-1">Log Aktivitas</h2>
            <select id="filter-action" class="border border-border rounded-xl bg-surface-2 px-3 py-2 no-print">
                <option value="all">Semua aksi</option>
                <option value="Login admin">Login admin</option>
                <option value="Logout admin">Logout admin</option>
                <option value="Tambah Menu">Tambah Menu</option>
                <option value="Ubah Menu">Ubah Menu</option>
                <option value="Arsipkan Menu">Arsipkan Menu</option>
                <option value="Pulihkan Menu">Pulihkan Menu</option>
                <option value="Tambah Kategori">Tambah Kategori</option>
                <option value="Ubah Kategori">Ubah Kategori</option>
                <option value="Arsipkan Kategori">Arsipkan Kategori</option>
                <option value="Pulihkan Kategori">Pulihkan Kategori</option>
                <option value="Tambah Grup">Tambah Grup</option>
                <option value="Ubah Grup">Ubah Grup</option>
                <option value="Arsipkan Grup">Arsipkan Grup</option>
                <option value="Pulihkan Grup">Pulihkan Grup</option>
                <option value="Tambah Crew">Tambah Crew</option>
                <option value="Ubah Crew">Ubah Crew</option>
                <option value="Arsipkan Crew">Arsipkan Crew</option>
                <option value="Pulihkan Crew">Pulihkan Crew</option>
                <option value="Ubah pengaturan">Ubah pengaturan</option>
                <option value="Isi data contoh">Isi data contoh</option>
                <option value="Hapus data contoh">Hapus data contoh</option>
                <option value="Order dibuat">Order dibuat</option>
                <option value="Pembayaran lunas">Pembayaran lunas</option>
                <option value="Void Order">Void Order</option>
                <option value="Tandai tidak terbayar">Tandai tidak terbayar</option>
            </select>
        </div>

        <div class="bg-surface border border-border rounded-2xl p-4 overflow-auto">
            <table id="tbl-logs" class="w-full text-left text-sm display" style="width:100%">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Waktu</th>
                        <th>Pelaku</th>
                        <th>Aksi</th>
                        <th>Objek</th>
                        <th>Alasan / detail</th>
                        <th>Perubahan</th>
                    </tr>
                </thead>
            </table>
        </div>

        <p class="text-sm text-text-2">Log tidak bisa diedit atau dihapus dari aplikasi.</p>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const table = $('#tbl-logs').DataTable({
                processing: true,
                serverSide: true,
                responsive: true,
                ajax: {
                    url: '{{ route('admin.logs.dt') }}',
                    data: (d) => {
                        d.action = $('#filter-action').val();
                    },
                },
                columns: [{
                        data: 'DT_RowIndex',
                        orderable: false,
                        searchable: false,
                        width: '40px'
                    },
                    {
                        data: 'created_at',
                        name: 'created_at'
                    },
                    {
                        data: 'user_name',
                        name: 'user.name'
                    },
                    {
                        data: 'action',
                        name: 'action'
                    },
                    {
                        data: 'subject',
                        name: 'subject'
                    },
                    {
                        data: 'reason',
                        name: 'reason'
                    },
                    {
                        data: 'diff',
                        orderable: false,
                        searchable: false
                    },
                ],
                language: window.dtLangId,
                order: [
                    [1, 'desc']
                ],
            });

            $('#filter-action').on('change', () => table.ajax.reload());
        });
    </script>
@endpush
