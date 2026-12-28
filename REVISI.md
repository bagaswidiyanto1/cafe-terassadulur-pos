<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(private ReportService $report) {}

    public function index(Request $request)
    {
        $period = $request->get('period', '7');
        $from   = $request->get('from');
        $to     = $request->get('to');

        // Halaman dibuka dulu tanpa hitungan berat.
        // Semua angka dan grafik diisi lewat dashboard/data (AJAX) sambil menampilkan skeleton.
        return view('admin.dashboard', [
            'period'      => $period,
            'periodText'  => $this->report->periodText($period, $from, $to),
            'from'        => $from,
            'to'          => $to,
            'kpi'         => ['omzet' => 0, 'transactions' => 0, 'items_sold' => 0, 'avg_per_tx' => 0, 'unpaid' => 0, 'void' => 0],
            'unpaidTotal' => 0,
        ]);
    }

    /** Endpoint AJAX agar filter periode tidak reload halaman. */
    public function data(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => $this->buildData(
                $request->get('period', '7'),
                $request->get('from'),
                $request->get('to'),
                $request->boolean('fresh') // tombol "Muat ulang" melewati cache
            ),
        ]);
    }

    /**
     * Menu terlaris saja (satu query ringan).
     * Dipanggil saat Top 5/10, tombol Jumlah/Omzet, atau periode sendiri diubah,
     * supaya seluruh dashboard tidak dihitung ulang.
     */
    public function top(Request $request)
    {
        [$start, $end] = $this->report->range(
            $request->get('period', '7'),
            $request->get('from'),
            $request->get('to')
        );

        $limit  = (int) $request->get('limit') === 10 ? 10 : 5;
        $metric = $request->get('metric') === 'v' ? 'v' : 'q';

        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.payment_status', 'paid')
            ->whereBetween('orders.business_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('order_items.name')
            ->selectRaw('order_items.name AS name, SUM(order_items.qty) AS q, SUM(order_items.line_total) AS v')
            ->orderByDesc($metric)
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'q' => (int) $r->q, 'v' => (int) $r->v]);

        return response()->json(['ok' => true, 'data' => $rows]);
    }

    /** Hasil dashboard disimpan 30 detik supaya klik berulang tidak menghitung ulang. */
    private function buildData(string $period, ?string $from, ?string $to, bool $fresh = false): array
    {
        $key = 'dash:' . md5($period . '|' . $from . '|' . $to);
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 30, fn () => $this->compute($period, $from, $to));
    }

    private function compute(string $period, ?string $from, ?string $to): array
    {
        [$start, $end] = $this->report->range($period, $from, $to);
        $len = $start->diffInSeconds($end);
        $prevStart = $start->copy()->subSeconds($len);
        $prevEnd = $start->copy()->subSecond();

        $current  = $this->report->aggregate($start, $end);
        $previous = $this->report->aggregate($prevStart, $prevEnd);
        $series   = $this->report->dailySeries($start, $end);

        // menu terlaris (default ikut periode atas)
        $topItems = collect($current['items'])
            ->map(fn($v, $k) => ['name' => $k, 'q' => $v['q'], 'v' => $v['v']])
            ->sortByDesc('q')->take(5)->values();

        // metode bayar untuk donut
        $methods = [
            ['label' => 'Tunai', 'value' => $current['methods']['tunai'], 'color' => '#D2823D'],
            ['label' => 'QRIS',  'value' => $current['methods']['qris'],  'color' => '#1E7D4F'],
            ['label' => 'VA BCA', 'value' => $current['methods']['va'],    'color' => '#1F6FB5'],
        ];

        // Nama kategori dan crew diambil sekali, bukan satu query per baris
        $catNames = Category::withTrashed()->pluck('name', 'id');
        $crewMap  = User::withTrashed()->get(['id', 'name', 'color'])->keyBy('id');

        // kategori terlaris
        $catList = [];
        foreach ($current['categories'] as $cid => $v) {
            $catList[] = [
                'label' => $catNames[$cid] ?? 'Lainnya',
                'value' => $v['v'],
                'color' => ['#D2823D', '#1E7D4F', '#1F6FB5', '#F2B134', '#C73A2B'][$cid % 5],
            ];
        }
        usort($catList, fn($a, $b) => $b['value'] <=> $a['value']);

        // crew
        $crews = [];
        foreach ($current['crews'] as $uid => $v) {
            $u = $crewMap[$uid] ?? null;
            if (!$u) continue;
            $crews[] = [
                'id' => $u->id,
                'name' => $u->name,
                'color' => $u->color,
                'n' => $v['n'],
                'v' => $v['v'],
            ];
        }
        usort($crews, fn($a, $b) => $b['v'] <=> $a['v']);

        return [
            'period' => $period,
            'periodText' => $this->report->periodText($period, $from, $to),
            'from' => $from,
            'to' => $to,
            'kpi' => [
                'omzet'      => $current['omzet'],
                'transactions' => $current['transactions'],
                'items_sold' => $current['items_sold'],
                'avg_per_tx' => $current['avg_per_tx'],
                'unpaid'     => $current['unpaid_count'],
                'void'       => $current['void_count'],
                'delta_omzet' => $this->report->delta($current['omzet'], $previous['omzet']),
                'delta_tx'   => $this->report->delta($current['transactions'], $previous['transactions']),
                'delta_items' => $this->report->delta($current['items_sold'], $previous['items_sold']),
                'delta_avg'  => $this->report->delta($current['avg_per_tx'], $previous['avg_per_tx']),
            ],
            'series'   => $series,
            'topItems' => $topItems,
            'hourly'   => $current['hourly'],
            'methods'  => $methods,
            'categories' => $catList,
            'crews'    => $crews,
            'unpaidTotal' => Order::where('payment_status', 'unpaid')->sum('total'),
        ];
    }
}


//dashboard.blade.php
@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <style>
        @keyframes dash-shimmer {
            0% {
                background-position: 200% 0
            }

            100% {
                background-position: -200% 0
            }
        }

        #dashboard-app.is-loading :is(#kpi-tx, #kpi-avg, #kpi-items, #kpi-unpaid, #top-items, #hourly-chart, #methods-chart, #categories-chart, #crews-list) {
            color: transparent !important;
            border-radius: 12px;
            background: linear-gradient(90deg, var(--color-surface-2) 25%, var(--color-border) 50%, var(--color-surface-2) 75%);
            background-size: 200% 100%;
            animation: dash-shimmer 1.4s linear infinite;
            pointer-events: none;
            user-select: none;
        }

        #dashboard-app.is-loading :is(#hero-omzet, #hero-chart) {
            color: transparent !important;
            border-radius: 12px;
            background: linear-gradient(90deg, rgba(255, 255, 255, .06) 25%, rgba(255, 255, 255, .16) 50%, rgba(255, 255, 255, .06) 75%);
            background-size: 200% 100%;
            animation: dash-shimmer 1.4s linear infinite;
            user-select: none;
        }

        #dashboard-app.is-loading :is(#hero-delta, #kpi-tx-delta, #kpi-avg-delta, #kpi-items-delta, #kpi-void) {
            visibility: hidden;
        }

        @media (prefers-reduced-motion: reduce) {
            #dashboard-app.is-loading * {
                animation: none !important;
            }
        }
    </style>
    <div id="dashboard-app" class="is-loading" data-period="{{ $period }}" data-from="{{ $from }}"
        data-to="{{ $to }}">

        {{-- ===== TOPBAR ===== --}}
        <div class="flex flex-wrap items-center gap-3 mb-4">
            <h2 class="text-2xl font-extrabold flex-1">Dashboard</h2>
            <span class="text-sm text-text-2" id="period-text">{{ $periodText }}</span>
            <button onclick="refreshDashboard()"
                class="px-4 py-2 rounded-xl bg-primary-soft border border-border-strong text-primary font-bold">
                ⟳ Muat ulang
            </button>
        </div>

        <div id="dash-error"
            class="hidden mb-4 flex items-center gap-3 rounded-2xl border border-border-strong bg-surface p-4">
            <span class="flex-1 text-bad font-semibold">Gagal memuat data dashboard.</span>
            <button onclick="refreshDashboard()"
                class="px-4 py-2 rounded-xl bg-primary-soft border border-border-strong text-primary font-bold">Coba
                lagi</button>
        </div>

        {{-- ===== FILTER PERIODE ===== --}}
        <div class="flex flex-wrap items-center gap-2 mb-4" id="period-buttons">
            @foreach (\App\Services\ReportService::PERIODS as $k => $label)
                <button data-k="{{ $k }}"
                    class="px-4 py-2 rounded-full border-2 font-semibold text-sm transition
                     {{ $period === $k ? 'border-primary bg-primary-soft text-primary' : 'border-border bg-surface text-text-2' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
        <div id="custom-range" class="flex flex-wrap items-center gap-2 mb-4 {{ $period === 'c' ? '' : 'hidden' }}">
            <input type="date" id="date-from" value="{{ $from }}"
                class="border border-border rounded-xl bg-surface-2 px-3 py-2">
            <span>s/d</span>
            <input type="date" id="date-to" value="{{ $to }}"
                class="border border-border rounded-xl bg-surface-2 px-3 py-2">
        </div>

        {{-- ===== HERO ===== --}}
        <section class="bg-[#1A110A] text-[#F6EEE4] rounded-3xl p-6 mb-4 border-t-4 border-highlight shadow-lg" hidden>
            <div class="grid gap-4 items-center">
                <div>
                    <div class="font-semibold text-[#CFC0B1]">Omzet · <span id="hero-period">{{ $periodText }}</span>
                    </div>
                    @php
                        $omzet = $kpi['omzet'] ?? 0;
                        $isHuge = $omzet >= 100_000_000;
                    @endphp

                    <div class="text-[clamp(30px,{{ $isHuge ? '3.2vw,38px' : '4.5vw,46px' }})] font-extrabold leading-tight my-2 money"
                        id="hero-omzet">
                        {{ rupiah($kpi['omzet']) }}
                    </div>
                    <div class="flex items-center gap-2">
                        <span id="hero-delta"
                            class="inline-flex items-center rounded-full px-3 py-1 text-sm font-bold"></span>
                        <span class="text-[#CFC0B1] text-sm">vs periode sebelumnya</span>
                    </div>
                </div>
                <div id="hero-chart">
                    <div style="height:230px"></div>
                </div>
            </div>
        </section>

        {{-- ===== KPI CARDS ===== --}}
        <div class="grid gap-3 mb-4" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <div class="text-text-2 text-sm">Transaksi lunas</div>
                <div class="text-3xl font-extrabold leading-tight n" id="kpi-tx">{{ $kpi['transactions'] }}</div>
                <div id="kpi-tx-delta" class="mt-2 inline-flex items-center text-xs font-bold rounded-full px-2 py-1"></div>
            </div>
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <div class="text-text-2 text-sm">Rata-rata per transaksi</div>
                <div class="text-3xl font-extrabold leading-tight money" id="kpi-avg">{{ rupiah($kpi['avg_per_tx']) }}
                </div>
                <div id="kpi-avg-delta" class="mt-2 inline-flex items-center text-xs font-bold rounded-full px-2 py-1">
                </div>
            </div>
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <div class="text-text-2 text-sm">Item terjual</div>
                <div class="text-3xl font-extrabold leading-tight n" id="kpi-items">{{ $kpi['items_sold'] }}</div>
                <div id="kpi-items-delta" class="mt-2 inline-flex items-center text-xs font-bold rounded-full px-2 py-1">
                </div>
            </div>
            <a href="{{ route('admin.bills') }}" class="bg-surface border border-border rounded-2xl p-4 shadow-sm block">
                <div class="text-text-2 text-sm">Bill belum bayar sekarang</div>
                <div class="text-3xl font-extrabold leading-tight money text-warn" id="kpi-unpaid">
                    {{ $kpi['unpaid'] }} · {{ rupiah($unpaidTotal) }}
                </div>
                <div class="text-text-2 text-sm mt-1">
                    <span id="kpi-void">{{ $kpi['void'] }}</span> void/tidak terbayar di periode ini
                </div>
            </a>
        </div>

        {{-- ===== GRID GRAFIK ===== --}}
        <div class="grid gap-3 mb-4" style="grid-template-columns:repeat(auto-fit,minmax(340px,1fr))">
            {{-- Menu terlaris --}}
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <div class="flex items-center gap-2 flex-wrap mb-2">
                    <h3 class="text-lg font-bold flex-1">Menu terlaris</h3>
                    <select id="top-period" class="border border-border rounded-xl bg-surface-2 px-2 py-1 text-sm">
                        <option value="f">Ikuti periode atas</option>
                        @foreach (\App\Services\ReportService::PERIODS as $k => $lbl)
                            @if ($k !== 'c')
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endif
                        @endforeach
                    </select>
                    <select id="top-limit" class="border border-border rounded-xl bg-surface-2 px-2 py-1 text-sm">
                        <option value="5" selected>Top 5</option>
                        <option value="10">Top 10</option>
                    </select>
                </div>
                <div class="flex items-center gap-2 mb-2">
                    <button data-metric="q"
                        class="metric-btn px-3 py-1 rounded-full border-2 border-primary bg-primary-soft text-primary font-semibold text-sm">Jumlah
                        terjual</button>
                    <button data-metric="v"
                        class="metric-btn px-3 py-1 rounded-full border-2 border-border bg-surface text-text-2 font-semibold text-sm">Omzet</button>
                    <span class="text-sm text-text-2 flex-1 text-right" id="top-period-label">{{ $periodText }}</span>
                </div>
                <div id="top-items" style="min-height:260px"></div>
            </div>

            {{-- Jam ramai --}}
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <div class="flex items-center gap-2 mb-2">
                    <h3 class="text-lg font-bold flex-1">Jam ramai</h3>
                    <span class="text-sm text-text-2">transaksi per jam</span>
                </div>
                <div id="hourly-chart">
                    <div style="height:200px"></div>
                </div>
            </div>

            {{-- Metode bayar --}}
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <h3 class="text-lg font-bold mb-2">Metode bayar</h3>
                <div id="methods-chart">
                    <div style="height:150px"></div>
                </div>
            </div>

            {{-- Kategori terlaris --}}
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <h3 class="text-lg font-bold mb-2">Kategori terlaris</h3>
                <div id="categories-chart">
                    <div style="height:150px"></div>
                </div>
            </div>

            {{-- Kinerja crew --}}
            <div class="bg-surface border border-border rounded-2xl p-4 shadow-sm">
                <div class="flex items-center gap-2 mb-2">
                    <h3 class="text-lg font-bold flex-1">Kinerja crew</h3>
                    <span class="text-sm text-text-2">omzet yang diterima</span>
                </div>
                <div id="crews-list" style="min-height:200px"></div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function() {
            const root = document.getElementById('dashboard-app');
            let period = root.dataset.period;
            let from = root.dataset.from;
            let to = root.dataset.to;
            let topMetric = 'q';
            let topPeriod = 'f';
            let topLimit = 5;

            const fmt = (n) => 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
            const short = (n) => {
                n = +n || 0;
                if (n >= 1e9) return (n / 1e9).toFixed(1).replace('.', ',') + ' M';
                if (n >= 1e6) return (n / 1e6).toFixed(n >= 1e7 ? 0 : 1).replace('.', ',') + ' jt';
                if (n >= 1e3) return Math.round(n / 1e3) + ' rb';
                return Math.round(n);
            };

            function deltaPill(v) {
                if (v == null) return '<span class="text-text-2">baru</span>';
                const up = v >= 0;
                const cls = up ? 'bg-ok-soft text-ok' : 'bg-bad-soft text-bad';
                return `<span class="inline-flex items-center text-xs font-bold rounded-full px-2 py-1 ${cls}">${up ? '▲' : '▼'} ${Math.abs(v).toFixed(1)}%</span>`;
            }

            function drawArea(points) {
                const w = 760,
                    h = 230,
                    max = Math.max(1, ...points.map(p => p.value));
                const n = Math.max(1, points.length - 1);
                const coords = points.map((p, i) => [
                    46 + (n > 0 ? (i / n) * (w - 56) : (w - 56) / 2),
                    12 + (h - 42) - (p.value / max) * (h - 42),
                ]);
                const poly = coords.map(c => c.join(',')).join(' ');
                const area =
                    `M${coords[0][0]},${h - 30} L${poly.replace(/ /g, ' L')} L${coords[coords.length - 1][0]},${h - 30} Z`;
                let s = `<svg viewBox="0 0 ${w} ${h}" style="width:100%;height:auto" role="img">`;
                [0, .5, 1].forEach(f => {
                    const y = 12 + (h - 42) - f * (h - 42);
                    s += `<line x1="46" x2="${w - 10}" y1="${y}" y2="${y}" stroke="rgba(255,255,255,.14)"/>`;
                    s +=
                        `<text x="40" y="${y + 4}" text-anchor="end" font-size="13" fill="#CFC0B1">${short(max * f)}</text>`;
                });
                s += `<path d="${area}" fill="#F8C862" opacity=".22"/>`;
                s +=
                    `<polyline points="${poly}" fill="none" stroke="#F8C862" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>`;
                points.forEach((p, i) => {
                    s +=
                        `<circle cx="${coords[i][0]}" cy="${coords[i][1]}" r="5" fill="#F8C862"><title>${p.label}: ${fmt(p.value)} · ${p.count} transaksi</title></circle>`;
                    if (i % Math.max(1, Math.ceil(points.length / 7)) === 0) {
                        s +=
                            `<text x="${coords[i][0]}" y="${h - 8}" text-anchor="middle" font-size="13" fill="#CFC0B1">${p.label}</text>`;
                    }
                });
                return s + '</svg>';
            }

            function drawBars(values, labels) {
                const w = 480,
                    h = 200,
                    max = Math.max(1, ...values),
                    n = Math.max(1, values.length);
                const bw = (w - 34) / n;
                let s = `<svg viewBox="0 0 ${w} ${h}" style="width:100%;height:auto" role="img">`;
                values.forEach((v, i) => {
                    const bh = v / max * (h - 34);
                    s +=
                        `<rect x="${34 + i * bw + 2}" y="${h - 26 - bh}" width="${Math.max(2, bw - 4)}" height="${Math.max(2, bh)}" rx="4" fill="${v === max && v > 0 ? 'var(--color-highlight)' : 'var(--color-primary)'}" opacity="${v ? 1 : .25}"><title>${labels[i]}: ${v} transaksi</title></rect>`;
                    if (i % 3 === 0) s +=
                        `<text x="${34 + i * bw + bw / 2}" y="${h - 8}" text-anchor="middle" font-size="13" fill="var(--color-text-2)">${labels[i]}</text>`;
                });
                s +=
                    `<text x="30" y="14" text-anchor="end" font-size="13" fill="var(--color-text-2)">${max}</text></svg>`;
                return s;
            }

            function drawDonut(items) {
                const total = Math.max(1, items.reduce((a, x) => a + x.value, 0));
                const C = 2 * Math.PI * 42;
                let off = 0,
                    s =
                    `<div class="flex items-center gap-4 flex-nowrap"><svg viewBox="0 0 120 120" style="width:150px;height:150px;flex:none;transform:rotate(-90deg)" role="img"><circle cx="60" cy="60" r="42" fill="none" stroke="var(--color-surface-2)" stroke-width="18"/>`;
                items.forEach(x => {
                    const len = x.value / total * C;
                    s +=
                        `<circle cx="60" cy="60" r="42" fill="none" stroke="${x.color}" stroke-width="18" stroke-dasharray="${len} ${C - len}" stroke-dashoffset="${-off}"><title>${x.label}: ${fmt(x.value)}</title></circle>`;
                    off += len;
                });
                s += `</svg><div class="flex-1 min-w-0">`;
                if (!items.length) s += '<div class="text-sm text-text-2">Belum ada data.</div>';
                items.forEach(x => {
                    s +=
                        `<div class="flex items-center gap-2 min-h-[34px]"><i class="w-3 h-3 rounded-sm shrink-0" style="background:${x.color}"></i><div class="flex-1 min-w-0"><div class="truncate">${x.label}</div><div class="text-xs text-text-2 money">${fmt(x.value)}</div></div><b class="n">${Math.round(x.value / total * 100)}%</b></div>`;
                });
                return s + '</div></div>';
            }

            function renderTopItems(items) {
                const el = document.getElementById('top-items');
                if (!items.length) {
                    el.innerHTML =
                        '<div class="text-center text-text-3 py-10">Belum ada penjualan di periode ini.</div>';
                    return;
                }
                const max = Math.max(1, ...items.map(i => i[topMetric]));
                el.innerHTML = items.map((t, i) => `
      <div class="grid items-center gap-2 min-h-[52px]" style="grid-template-columns:32px 1fr auto">
        <b class="n ${i < 3 ? 'text-primary' : 'text-text-2'}">${i + 1}</b>
        <div>
          <b>${t.name}</b>
          <i class="block h-2.5 rounded-md mt-1" style="width:${Math.max(3, t[topMetric] / max * 100)}%;background:${i === 0 ? 'var(--color-highlight)' : 'var(--color-primary)'}"></i>
        </div>
        <div class="text-right">
          <b class="n">${t.q}×</b>
          <div class="text-xs text-text-2 money">${fmt(t.v)}</div>
        </div>
      </div>`).join('');
            }

            function renderCrews(crews) {
                const el = document.getElementById('crews-list');
                if (!crews.length) {
                    el.innerHTML = '<div class="text-center text-text-3 py-10">Belum ada data.</div>';
                    return;
                }
                const max = Math.max(1, ...crews.map(c => c.v));
                el.innerHTML = crews.map(c => `
      <div class="grid items-center gap-2 min-h-[52px]" style="grid-template-columns:32px 1fr auto">
        <span class="w-8 h-8 rounded-full text-white grid place-items-center font-extrabold text-xs" style="background:${c.color}">${c.name.split(' ').map(x => x[0]).slice(0, 2).join('')}</span>
        <div>
          <b>${c.name}</b>
          <i class="block h-2.5 rounded-md mt-1 bg-primary" style="width:${Math.max(3, c.v / max * 100)}%"></i>
        </div>
        <div class="text-right">
          <b class="money">${fmt(c.v)}</b>
          <div class="text-xs text-text-2">${c.n} transaksi</div>
        </div>
      </div>`).join('');
            }

            let reqId = 0;

            function showError(show) {
                document.getElementById('dash-error').classList.toggle('hidden', !show);
            }

            async function loadData(fresh) {
                const myId = ++reqId;
                root.classList.add('is-loading');
                showError(false);
                try {
                    const params = new URLSearchParams({
                        period,
                        from: from || '',
                        to: to || ''
                    });
                    if (fresh === true) params.set('fresh', '1');
                    const res = await fetch('{{ route('admin.dashboard.data') }}?' + params.toString(), {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        },
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const d = (await res.json()).data;
                    if (myId !== reqId) return; // ada permintaan yang lebih baru

                    document.getElementById('period-text').textContent = d.periodText;
                    document.getElementById('hero-period').textContent = d.periodText;

                    document.getElementById('hero-omzet').textContent = fmt(d.kpi.omzet);
                    document.getElementById('hero-delta').outerHTML =
                        `<span id="hero-delta">${deltaPill(d.kpi.delta_omzet)}</span>`;
                    document.getElementById('hero-chart').innerHTML = drawArea(d.series);

                    document.getElementById('kpi-tx').textContent = d.kpi.transactions;
                    document.getElementById('kpi-tx-delta').innerHTML = deltaPill(d.kpi.delta_tx);
                    document.getElementById('kpi-avg').textContent = fmt(d.kpi.avg_per_tx);
                    document.getElementById('kpi-avg-delta').innerHTML = deltaPill(d.kpi.delta_avg);
                    document.getElementById('kpi-items').textContent = d.kpi.items_sold;
                    document.getElementById('kpi-items-delta').innerHTML = deltaPill(d.kpi.delta_items);
                    document.getElementById('kpi-unpaid').textContent = `${d.kpi.unpaid} · ${fmt(d.unpaidTotal)}`;
                    document.getElementById('kpi-void').textContent = d.kpi.void;

                    document.getElementById('hourly-chart').innerHTML = drawBars(d.hourly, Array.from({
                        length: 24
                    }, (_, h) => h + '.00'));
                    document.getElementById('methods-chart').innerHTML = drawDonut(d.methods);
                    document.getElementById('categories-chart').innerHTML = drawDonut(d.categories);
                    renderCrews(d.crews);

                    // Menu terlaris: ikuti pilihan Top 5/10, metrik, dan periode sendiri
                    if (topPeriod !== 'f' || topLimit !== 5 || topMetric !== 'q') {
                        await loadTop();
                    } else {
                        renderTopItems(d.topItems);
                    }
                } catch (e) {
                    if (myId === reqId) showError(true);
                } finally {
                    if (myId === reqId) root.classList.remove('is-loading');
                }
            }

            // Hanya Menu terlaris (satu query ringan)
            async function loadTop() {
                const own = topPeriod !== 'f';
                const params = new URLSearchParams({
                    period: own ? topPeriod : period,
                    from: own ? '' : (from || ''),
                    to: own ? '' : (to || ''),
                    limit: topLimit,
                    metric: topMetric,
                });
                const res = await fetch('{{ route('admin.dashboard.top') }}?' + params.toString(), {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                });
                if (!res.ok) return;
                renderTopItems((await res.json()).data);
                document.getElementById('top-period-label').textContent = own ?
                    document.getElementById('top-period').selectedOptions[0].textContent :
                    document.getElementById('period-text').textContent;
            }

            // Filter periode
            document.getElementById('period-buttons').addEventListener('click', e => {
                const btn = e.target.closest('button[data-k]');
                if (!btn) return;
                period = btn.dataset.k;
                document.querySelectorAll('#period-buttons button').forEach(b => {
                    b.classList.toggle('border-primary', b.dataset.k === period);
                    b.classList.toggle('bg-primary-soft', b.dataset.k === period);
                    b.classList.toggle('text-primary', b.dataset.k === period);
                    b.classList.toggle('border-border', b.dataset.k !== period);
                    b.classList.toggle('bg-surface', b.dataset.k !== period);
                    b.classList.toggle('text-text-2', b.dataset.k !== period);
                });
                document.getElementById('custom-range').classList.toggle('hidden', period !== 'c');
                if (period !== 'c') loadData();
            });

            document.getElementById('date-from').addEventListener('change', e => {
                from = e.target.value;
                loadData();
            });
            document.getElementById('date-to').addEventListener('change', e => {
                to = e.target.value;
                loadData();
            });

            // Menu terlaris
            document.querySelectorAll('.metric-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    topMetric = btn.dataset.metric;
                    document.querySelectorAll('.metric-btn').forEach(b => {
                        const on = b.dataset.metric === topMetric;
                        b.classList.toggle('border-primary', on);
                        b.classList.toggle('bg-primary-soft', on);
                        b.classList.toggle('text-primary', on);
                        b.classList.toggle('border-border', !on);
                        b.classList.toggle('bg-surface', !on);
                        b.classList.toggle('text-text-2', !on);
                    });
                    loadTop();
                });
            });
            document.getElementById('top-period').addEventListener('change', e => {
                topPeriod = e.target.value;
                loadTop();
            });
            document.getElementById('top-limit').addEventListener('change', e => {
                topLimit = +e.target.value;
                loadTop();
            });

            // Tombol "Muat ulang" (melewati cache) dan muat data pertama kali
            window.refreshDashboard = () => loadData(true);
            loadData();
        })();
    </script>
@endpush


<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /** Daftar preset periode untuk tombol filter. */
    public const PERIODS = [
        '1' => 'Hari ini',
        '2' => '2 Hari',
        '3' => '3 Hari',
        '4' => '4 Hari',
        '5' => '5 Hari',
        '6' => '6 Hari',
        '7' => '7 Hari',
        '30' => 'Sebulan',
        '90' => '3 Bulan',
        '180' => '6 Bulan',
        '365' => 'Setahun',
        'c' => 'Kustom',
    ];

    /**
     * Cafe tutup jam 04.00, jadi order pukul 00.00-03.59 masuk hari bisnis kemarin.
     * Samakan dengan OrderService dan OrderSampleSeeder (subHours(4)).
     */
    private const CLOSE_HOUR = 4;

    /** Hari bisnis saat ini (jam 00:00). */
    public function businessToday(): Carbon
    {
        return now()->subHours(self::CLOSE_HOUR)->startOfDay();
    }

    /** Rentang [start, end] dari pilihan periode, dihitung per hari bisnis. */
    public function range(string $key, ?string $from = null, ?string $to = null): array
    {
        if ($key === 'c' && $from && $to) {
            return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
        }

        $days  = max(1, (int) ($key ?: 7));
        $today = $this->businessToday();

        // "Hari ini" = 1 hari, "7 Hari" = hari ini + 6 hari sebelumnya
        return [$today->copy()->subDays($days - 1)->startOfDay(), $today->copy()->endOfDay()];
    }

    /** Label teks untuk periode. */
    public function periodText(string $key, ?string $from, ?string $to): string
    {
        if ($key === '1') return 'Hari ini';
        if ($key === 'c' && $from && $to) {
            return Carbon::parse($from)->translatedFormat('d M Y') . ' – ' . Carbon::parse($to)->translatedFormat('d M Y');
        }
        return $key . ' hari terakhir';
    }

    /** Query dasar: order LUNAS pada rentang hari bisnis (memakai kolom business_date). */
    private function paidOrders(Carbon $start, Carbon $end, bool $includeSample = true): Builder
    {
        return DB::table('orders')
            ->where('orders.payment_status', 'paid')
            ->whereBetween('orders.business_date', [$start->toDateString(), $end->toDateString()])
            ->when(! $includeSample, fn($q) => $q->where(
                fn($w) => $w->whereNull('orders.source')->orWhere('orders.source', '!=', 'sample')
            ));
    }

    /**
     * Agregasi lengkap untuk dashboard & laporan.
     * Semua dihitung di MySQL (satu query per bagian), bukan di PHP.
     * Bentuk array keluaran sama dengan versi lama.
     */
    public function aggregate(Carbon $start, Carbon $end, bool $includeSample = true): array
    {
        $from = $start->toDateString();
        $to   = $end->toDateString();

        // 1. Omzet dan jumlah transaksi
        $kpi = $this->paidOrders($start, $end, $includeSample)
            ->selectRaw('COUNT(*) AS trx, COALESCE(SUM(orders.total), 0) AS omzet')
            ->first();
        $transactions = (int) $kpi->trx;
        $omzet        = (int) $kpi->omzet;

        // 2. Metode bayar
        $methods      = ['tunai' => 0, 'qris' => 0, 'va' => 0];
        $methodCounts = ['tunai' => 0, 'qris' => 0, 'va' => 0];
        $rows = $this->paidOrders($start, $end, $includeSample)
            ->whereNotNull('orders.payment_method')
            ->selectRaw('orders.payment_method AS m, COUNT(*) AS n, SUM(orders.total) AS v')
            ->groupBy('orders.payment_method')
            ->get();
        foreach ($rows as $r) {
            if (isset($methods[$r->m])) {
                $methods[$r->m]      = (int) $r->v;
                $methodCounts[$r->m] = (int) $r->n;
            }
        }

        // 3. Per jam (jam order dibuat)
        $hourly = array_fill(0, 24, 0);
        $rows = $this->paidOrders($start, $end, $includeSample)
            ->selectRaw('HOUR(orders.created_at) AS h, COUNT(*) AS n')
            ->groupBy('h')
            ->get();
        foreach ($rows as $r) {
            $hourly[(int) $r->h] = (int) $r->n;
        }

        // 4. Per hari bisnis
        $daily = [];
        $rows = $this->paidOrders($start, $end, $includeSample)
            ->selectRaw('orders.business_date AS d, SUM(orders.total) AS v')
            ->groupBy('orders.business_date')
            ->orderBy('d')
            ->get();
        foreach ($rows as $r) {
            $daily[(string) $r->d] = (int) $r->v;
        }

        // 5. Per crew (penerima pembayaran)
        $crews = [];
        $rows = $this->paidOrders($start, $end, $includeSample)
            ->whereNotNull('orders.settled_by')
            ->selectRaw('orders.settled_by AS uid, COUNT(*) AS n, SUM(orders.total) AS v')
            ->groupBy('orders.settled_by')
            ->get();
        foreach ($rows as $r) {
            $crews[(int) $r->uid] = ['n' => (int) $r->n, 'v' => (int) $r->v];
        }

        // 6. Per menu (line_total = (harga + modifier) x qty, sudah dihitung saat order dibuat)
        $items     = [];
        $itemsSold = 0;
        $rows = $this->paidOrders($start, $end, $includeSample)
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->selectRaw('order_items.name AS name, SUM(order_items.qty) AS q, SUM(order_items.line_total) AS v')
            ->groupBy('order_items.name')
            ->get();
        foreach ($rows as $r) {
            $items[$r->name] = ['q' => (int) $r->q, 'v' => (int) $r->v];
            $itemsSold += (int) $r->q;
        }

        // 7. Per kategori (order_items hanya menyimpan nama menu, jadi dicocokkan lewat nama)
        $categories = [];
        $menuCats = DB::table('menus')
            ->selectRaw('name, MIN(category_id) AS category_id')
            ->whereNotNull('category_id')
            ->groupBy('name');
        $rows = $this->paidOrders($start, $end, $includeSample)
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->joinSub($menuCats, 'm', 'm.name', '=', 'order_items.name')
            ->selectRaw('m.category_id AS cid, SUM(order_items.qty) AS q, SUM(order_items.line_total) AS v')
            ->groupBy('m.category_id')
            ->get();
        foreach ($rows as $r) {
            $categories[(int) $r->cid] = ['q' => (int) $r->q, 'v' => (int) $r->v];
        }

        // 8. Bill belum bayar, serta void dan tidak terbayar, pada rentang yang sama
        $unpaid = DB::table('orders')
            ->where('payment_status', 'unpaid')
            ->whereBetween('business_date', [$from, $to])
            ->count();
        $voidCount = DB::table('orders')
            ->whereIn('payment_status', ['void', 'uncollectible'])
            ->whereBetween('business_date', [$from, $to])
            ->count();

        return [
            'omzet'         => $omzet,
            'transactions'  => $transactions,
            'items_sold'    => $itemsSold,
            'avg_per_tx'    => $transactions ? $omzet / $transactions : 0,
            'unpaid_count'  => $unpaid,
            'void_count'    => $voidCount,
            'methods'       => $methods,
            'method_counts' => $methodCounts,
            'hourly'        => $hourly,
            'daily'         => $daily,
            'items'         => $items,
            'crews'         => $crews,
            'categories'    => $categories,
        ];
    }

    /** Bucket tanggal & total omzet per hari bisnis (untuk area chart). */
    public function dailySeries(Carbon $start, Carbon $end): array
    {
        $buckets = [];
        $cursor  = $start->copy()->startOfDay();
        $last    = $end->copy()->startOfDay();

        while ($cursor->lte($last)) {
            $buckets[$cursor->format('Y-m-d')] = [
                'label' => $cursor->translatedFormat('D j'),
                'value' => 0,
                'count' => 0,
            ];
            $cursor->addDay();
        }

        $rows = $this->paidOrders($start, $end)
            ->selectRaw('orders.business_date AS d, COUNT(*) AS n, SUM(orders.total) AS v')
            ->groupBy('orders.business_date')
            ->get();

        foreach ($rows as $r) {
            $k = (string) $r->d;
            if (isset($buckets[$k])) {
                $buckets[$k]['value'] = (int) $r->v;
                $buckets[$k]['count'] = (int) $r->n;
            }
        }

        return array_values($buckets);
    }

    /** Persentase perubahan (null = tidak ada data pembanding). */
    public function delta($current, $previous): ?float
    {
        if ($previous == 0) return null;
        return (($current - $previous) / $previous) * 100;
    }

    /**
     * Matriks hari x jam untuk heatmap. Hari mengikuti hari bisnis
     * (order jam 01.00 Sabtu dini hari dihitung sebagai Jumat malam). 0 = Minggu.
     */
    public function heatmap(Carbon $start, Carbon $end): array
    {
        $matrix = array_fill(0, 7, array_fill(0, 24, 0));

        $rows = $this->paidOrders($start, $end)
            ->selectRaw('DAYOFWEEK(orders.business_date) - 1 AS dow, HOUR(orders.created_at) AS h, COUNT(*) AS n')
            ->groupBy('dow', 'h')
            ->get();

        foreach ($rows as $r) {
            $matrix[(int) $r->dow][(int) $r->h] = (int) $r->n;
        }
        return $matrix;
    }

    /** Daftar order void / tidak terbayar pada rentang (maksimal 500 terbaru). */
    public function closedOrders(Carbon $start, Carbon $end): array
    {
        return Order::with(['closer:id,name'])
            ->whereIn('payment_status', ['void', 'uncollectible'])
            ->whereBetween('business_date', [$start->toDateString(), $end->toDateString()])
            ->orderByDesc('created_at')
            ->limit(500)
            ->get()
            ->map(fn($o) => [
                'uuid'   => $o->uuid,
                'no'     => $o->number,
                't'      => $o->created_at->timestamp * 1000,
                'who'    => $o->customer_name,
                'total'  => $o->total,
                'status' => $o->payment_status,
                'by'     => $o->closer?->name ?? '-',
                'reason' => $o->close_reason ?? '',
            ])->all();
    }
}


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
            if (auth()->user()->isOwner()) {
                array_splice($nav, 8, 0, [['admin.devices.index', 'Perangkat Kasir', 'dev']]);
            }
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
        <form method="POST" action="{{ route('admin.logout') }}" class="mt-3 pt-3 border-t border-white/10"
            onsubmit="return confirm('Keluar dari panel admin?')">
            @csrf
            <button
                class="w-full text-left px-4 py-3 rounded-xl font-semibold text-bad hover:bg-white/5  cursor-pointer">
                ⏻ Keluar
            </button>
        </form>
    </aside>

    {{-- MAIN --}}
    <main class="flex-1 min-w-0">
        {{-- TOPBAR --}}
        <div class="md:hidden flex items-center justify-between bg-sidebar text-sidebar-text p-3 sticky top-0 z-10">
            <b>☕ Admin</b>
            <div class="flex gap-2">
                <a href="{{ route('admin.dashboard') }}" class="px-2 py-1 rounded bg-white/10">Dashboard</a>
                @if (auth()->user()->isOwner())
                    <a href="{{ route('admin.devices.index') }}" class="px-2 py-1 rounded bg-white/10">Perangkat</a>
                @endif
                <a href="{{ route('kasir') }}" class="px-2 py-1 rounded bg-white/10">Kasir ↗</a>
                <form method="POST" action="{{ route('admin.logout') }}"
                    onsubmit="return confirm('Keluar dari panel admin?')">
                    @csrf
                    <button class="px-2 py-1 rounded bg-white/10 cursor-pointer">Keluar</button>
                </form>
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
