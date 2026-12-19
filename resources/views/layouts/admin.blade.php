<!doctype html>
<html lang="id" class="dark">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/admin.js'])
    {{-- jQuery + DataTables via CDN (hanya untuk tabel admin) --}}
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.tailwindcss.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
</head>

<body class="min-h-screen flex text-text">

    {{-- SIDEBAR --}}
    <aside class="w-64 shrink-0 bg-sidebar text-sidebar-text p-4 sticky top-0 h-screen overflow-auto hidden md:block">
        <b class="block text-white text-xl font-extrabold px-3 pb-4">☕ {{ $outletName ?? 'Cafe Terassadulur' }} ·
            Admin</b>

        @php
            $nav = [
                ['admin.dashboard', 'Dashboard', 'dash'],
                ['admin.reports', 'Laporan', 'rep'],
                ['admin.orders', 'Pesanan', 'ord'],
                ['admin.bills', 'Bill Terbuka', 'bill'],
                ['admin.menus.index', 'Menu', 'menus'],
                ['admin.categories.index', 'Kategori', 'cats'],
                ['admin.modifiers.index', 'Modifier', 'mods'],
                ['admin.users.index', 'Crew & PIN', 'users'],
                ['admin.settings', 'Pengaturan', 'set'],
                ['admin.logs', 'Log Aktivitas', 'log'],
            ];
        @endphp

        @foreach ($nav as [$route, $label, $key])
            <a href="{{ route($route) }}"
                class="block px-4 py-3 rounded-xl font-semibold border-l-4 mb-0.5 transition
                {{ request()->routeIs(str_replace('.index', '', $route) . '*') ? 'bg-primary/20 border-highlight text-white' : 'border-transparent hover:bg-white/5' }}">
                {{ $label }}
                @if ($key === 'bill' && ($unpaidCount ?? 0) > 0)
                    <span
                        class="ml-1 inline-flex items-center justify-center rounded-full text-xs font-bold px-2 py-0.5 bg-warn-soft text-warn">{{ $unpaidCount }}</span>
                @endif
            </a>
        @endforeach

        <a href="{{ route('kasir') }}" target="_blank" class="block px-4 py-3 text-highlight font-semibold">Buka Layar
            Kasir ↗</a>
        <button onclick="toggleTheme()" class="w-full text-left px-4 py-3 rounded-xl font-semibold hover:bg-white/5">
            <span id="theme-label">◐ Tema: Otomatis</span>
        </button>
    </aside>

    {{-- MAIN --}}
    <main class="flex-1 min-w-0">
        {{-- TOPBAR --}}
        <div class="md:hidden flex items-center justify-between bg-sidebar text-sidebar-text p-3 sticky top-0 z-10">
            <b>☕ Admin</b>
            <div class="flex gap-2">
                <a href="{{ route('admin.dashboard') }}" class="px-2 py-1 rounded bg-white/10">Dashboard</a>
                <a href="{{ route('kasir') }}" class="px-2 py-1 rounded bg-white/10">Kasir ↗</a>
            </div>
        </div>

        <div class="p-6">
            @yield('content')
        </div>
    </main>

    <script>
        window.dtLangId = {
            search: "Cari:",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "Menampilkan _START_–_END_ dari _TOTAL_ data",
            infoEmpty: "Tidak ada data",
            infoFiltered: "(difilter dari _MAX_ total)",
            zeroRecords: "Data tidak ditemukan",
            emptyTable: "Belum ada data",
            paginate: {
                first: "Awal",
                last: "Akhir",
                next: "›",
                previous: "‹"
            }
        };
    </script>
    @stack('scripts')
</body>

</html>
