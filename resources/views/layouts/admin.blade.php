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
    <script>
        // Dijalankan sebelum halaman digambar supaya sidebar tidak "melompat"
        try {
            if (localStorage.getItem('adm-sidebar') === 'mini') document.documentElement.classList.add('side-mini');
        } catch (e) {}
    </script>
    <style>
        .adm-side {
            width: 16rem;
            flex: none;
            display: flex;
            flex-direction: column;
            overflow: hidden auto;
            padding: 1rem .75rem;
        }

        .adm-side>* {
            flex: none;
        }

        .adm-side svg,
        .adm-btn svg {
            width: 1.25rem;
            height: 1.25rem;
            flex: none;
        }

        .adm-head {
            display: flex;
            align-items: center;
            gap: .5rem;
            margin-bottom: .75rem;
        }

        .adm-link {
            display: flex;
            align-items: center;
            gap: .75rem;
            position: relative;
        }

        .adm-btn {
            display: inline-grid;
            place-items: center;
            width: 2.5rem;
            height: 2.5rem;
            flex: none;
            border-radius: .75rem;
            cursor: pointer;
        }

        .adm-mini-only {
            display: none;
        }

        .adm-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 40;
            background: rgb(0 0 0 / .55);
        }

        /* Desktop: bisa diciutkan jadi ikon saja */
        @media (min-width: 768px) {
            .adm-mobile-only {
                display: none !important;
            }

            .adm-side {
                position: sticky;
                top: 0;
                height: 100vh;
                transition: width .2s ease;
            }

            .side-mini .adm-side {
                width: 5rem;
            }

            .side-mini .adm-head {
                flex-direction: column;
            }

            .side-mini .adm-label {
                position: absolute;
                width: 1px;
                height: 1px;
                overflow: hidden;
                clip-path: inset(50%);
                white-space: nowrap;
            }

            .side-mini .adm-link {
                justify-content: center;
                padding-left: 0;
                padding-right: 0;
            }

            .side-mini .adm-mini-only {
                display: block;
            }

            .side-mini .adm-badge {
                position: absolute;
                top: 0;
                right: 0;
                margin: 0;
            }

            .side-mini #side-toggle svg {
                transform: scaleX(-1);
            }
        }

        /* Mobile: laci geser dari kiri */
        @media (max-width: 767.98px) {
            .adm-desktop-only {
                display: none !important;
            }

            .adm-side {
                position: fixed;
                top: 0;
                left: 0;
                z-index: 50;
                width: min(18rem, 85vw);
                height: 100dvh;
                transform: translateX(-100%);
                visibility: hidden;
                transition: transform .2s ease, visibility 0s linear .2s;
            }

            .nav-open {
                overflow: hidden;
            }

            .nav-open .adm-side {
                transform: none;
                visibility: visible;
                transition: transform .2s ease;
            }

            .nav-open .adm-backdrop {
                display: block;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .adm-side {
                transition: none !important;
            }
        }
    </style>
</head>

<body class="min-h-screen flex text-text">

    {{-- Ikon & menu --}}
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
        if (auth()->user()->isOwner()) {
            array_splice($nav, 8, 0, [['admin.devices.index', 'Perangkat Kasir', 'dev']]);
        }
        $icons = [
            'dash' =>
                '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
            'rep' => '<path d="M3 3v18h18M8 17v-5M13 17V7M18 17v-8"/>',
            'ord' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6"/>',
            'bill' =>
                '<path d="M5 3v18l2.5-1.5L10 21l2-1.5 2 1.5 2.5-1.5L19 21V3l-2.5 1.5L14 3l-2 1.5L10 3 7.5 4.5zM9 9h6M9 13h6"/>',
            'menus' => '<path d="M4 8h13v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM17 9h1a3 3 0 0 1 0 6h-1M8 2v3M12 2v3"/>',
            'cats' =>
                '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><circle cx="17.5" cy="17.5" r="3.5"/>',
            'mods' =>
                '<path d="M4 6h10M18 6h2M4 12h2M10 12h10M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="8" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
            'users' =>
                '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M18 14.5a7 7 0 0 1 4 6.5"/>',
            'dev' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 21h8M12 16v5"/>',
            'set' =>
                '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
            'log' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'kasir' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
            'theme' => '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor"/>',
            'out' => '<path d="M12 3v9M6.3 7a8 8 0 1 0 11.4 0"/>',
            'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
            'panel' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18M16 9l-3 3 3 3"/>',
        ];
        $icon = fn(
            string $k,
        ) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' .
            $icons[$k] .
            '</svg>';
    @endphp


    <div class="adm-backdrop" id="adm-backdrop"></div>

    {{-- SIDEBAR --}}
    <aside id="adm-side" class="adm-side bg-sidebar text-sidebar-text">
        <div class="adm-head">
            <b class="adm-label flex-1 min-w-0 text-white text-lg font-extrabold px-2">☕
                {{ $outletName ?? 'Cafe Terassadulur' }} · Admin</b>
            <b class="adm-mini-only text-xl" aria-hidden="true">☕</b>
            <button type="button" id="side-toggle" class="adm-btn adm-desktop-only hover:bg-white/10"
                aria-controls="adm-side">{!! $icon('panel') !!}</button>
            <button type="button" id="nav-close" class="adm-btn adm-mobile-only hover:bg-white/10"
                aria-label="Tutup menu">{!! $icon('close') !!}</button>
        </div>

        @foreach ($nav as [$route, $label, $key])
            <a href="{{ route($route) }}" title="{{ $label }}"
                class="adm-link px-4 py-3 rounded-xl font-semibold border-l-4 mb-0.5 transition
                {{ request()->routeIs(str_replace('.index', '', $route) . '*') ? 'bg-primary/20 border-highlight text-white' : 'border-transparent hover:bg-white/5' }}">
                {!! $icon($key) !!}
                <span class="adm-label">{{ $label }}</span>
                @if ($key === 'bill' && ($unpaidCount ?? 0) > 0)
                    <span
                        class="adm-badge inline-flex items-center justify-center rounded-full text-xs font-bold px-2 py-0.5 bg-warn-soft text-warn">{{ $unpaidCount }}</span>
                @endif
            </a>
        @endforeach

        <a href="{{ route('kasir') }}" target="_blank" title="Buka Layar Kasir"
            class="adm-link px-4 py-3 text-highlight font-semibold">
            {!! $icon('kasir') !!} <span class="adm-label">Buka Layar Kasir</span>
        </a>
        <button type="button" onclick="toggleTheme()" title="Ganti tema"
            class="adm-link w-full text-left px-4 py-3 rounded-xl font-semibold hover:bg-white/5 cursor-pointer">
            <span class="adm-mini-only">{!! $icon('theme') !!}</span>
            <span class="adm-label"><span id="theme-label">◐ Tema: Otomatis</span></span>
        </button>
        <form method="POST" action="{{ route('admin.logout') }}" class="mt-3 pt-3 border-t border-white/10"
            onsubmit="return confirm('Keluar dari panel admin?')">
            @csrf
            <button title="Keluar"
                class="adm-link w-full text-left px-4 py-3 rounded-xl font-semibold text-bad hover:bg-white/5 cursor-pointer">
                {!! $icon('out') !!} <span class="adm-label">Keluar</span>
            </button>
        </form>
    </aside>

    {{-- MAIN --}}
    <main class="flex-1 min-w-0" id="adm-main">
        {{-- TOPBAR (mobile) --}}
        <div class="adm-mobile-only flex items-center gap-2 bg-sidebar text-sidebar-text p-2 sticky top-0 z-10">
            <button type="button" id="nav-open" class="adm-btn hover:bg-white/10" aria-label="Buka menu"
                aria-controls="adm-side" aria-expanded="false">{!! $icon('menu') !!}</button>
            <b class="flex-1 min-w-0 truncate">@yield('title', 'Admin')</b>
            <a href="{{ route('kasir') }}" class="px-3 py-2 rounded-lg bg-white/10">Kasir ↗</a>
        </div>

        <div class="p-4 md:p-6">
            @yield('content')
        </div>
    </main>

    <script>
        (function() {
            const html = document.documentElement;
            const body = document.body;
            const main = document.getElementById('adm-main');
            const openBtn = document.getElementById('nav-open');
            const closeBtn = document.getElementById('nav-close');
            const miniBtn = document.getElementById('side-toggle');

            function setNav(open, restoreFocus) {
                body.classList.toggle('nav-open', open);
                openBtn.setAttribute('aria-expanded', open);
                main.inert = open; // fokus keyboard tetap di dalam menu
                if (open) closeBtn.focus();
                else if (restoreFocus) openBtn.focus();
            }
            openBtn.addEventListener('click', () => setNav(true));
            closeBtn.addEventListener('click', () => setNav(false, true));
            document.getElementById('adm-backdrop').addEventListener('click', () => setNav(false, true));
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape' && body.classList.contains('nav-open')) setNav(false, true);
            });
            window.matchMedia('(min-width: 768px)').addEventListener('change', () => setNav(false));

            function syncMini() {
                const mini = html.classList.contains('side-mini');
                const text = mini ? 'Lebarkan sidebar' : 'Kecilkan sidebar';
                miniBtn.title = text;
                miniBtn.setAttribute('aria-label', text);
                miniBtn.setAttribute('aria-expanded', !mini);
            }
            miniBtn.addEventListener('click', () => {
                const mini = html.classList.toggle('side-mini');
                try {
                    localStorage.setItem('adm-sidebar', mini ? 'mini' : 'full');
                } catch (e) {}
                syncMini();
                // Setelah lebar berubah, hitung ulang kolom DataTables
                setTimeout(() => {
                    const $ = window.jQuery;
                    if (!$ || !$.fn.dataTable) return;
                    const tables = $.fn.dataTable.tables({
                        visible: true,
                        api: true
                    });
                    tables.columns.adjust();
                    if (tables.responsive) tables.responsive.recalc();
                }, 250);
            });
            syncMini();
        })();
    </script>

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
