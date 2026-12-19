<?php

namespace App\Services;

use App\Models\Order;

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

    /** Rentang [start, end] dari pilihan periode. */
    public function range(string $key, ?string $from = null, ?string $to = null): array
    {
        $now = now();
        if ($key === 'c' && $from && $to) {
            $a = \Carbon\Carbon::parse($from)->startOfDay();
            $b = \Carbon\Carbon::parse($to)->endOfDay();
            return [$a, $b];
        }
        $days = (int) ($key ?: 7);
        return [$now->copy()->subDays($days)->startOfDay(), $now->copy()->endOfDay()];
    }

    /** Label teks untuk periode. */
    public function periodText(string $key, ?string $from, ?string $to): string
    {
        if ($key === '1') return 'Hari ini';
        if ($key === 'c' && $from && $to) {
            return \Carbon\Carbon::parse($from)->translatedFormat('d M Y') . ' – ' . \Carbon\Carbon::parse($to)->translatedFormat('d M Y');
        }
        return $key . ' hari terakhir';
    }

    /**
     * Agregasi lengkap untuk dashboard & laporan.
     * Mengembalikan array dengan semua metrik.
     */
    public function aggregate(\Carbon\Carbon $start, \Carbon\Carbon $end, bool $includeSample = true): array
    {
        $orders = Order::with('items.modifiers')
            ->where('payment_status', '!=', 'void')
            ->when(! $includeSample, fn($q) => $q->where('source', '!=', 'sample'))
            ->whereBetween('created_at', [$start, $end])
            ->get();

        $paidOrders = $orders->where('payment_status', 'paid');
        $omzet = $paidOrders->sum('total');
        $transactions = $paidOrders->count();
        $itemsSold = 0;
        $items = [];
        $cats = [];
        $methods = ['tunai' => 0, 'qris' => 0, 'va' => 0];
        $methodCounts = ['tunai' => 0, 'qris' => 0, 'va' => 0];
        $hourly = array_fill(0, 24, 0);
        $daily = [];
        $crews = [];

        foreach ($paidOrders as $o) {
            if ($o->payment_method) {
                $methods[$o->payment_method] += $o->total;
                $methodCounts[$o->payment_method]++;
            }
            $hourly[$o->created_at->hour]++;
            $dayKey = $o->created_at->format('Y-m-d');
            $daily[$dayKey] = ($daily[$dayKey] ?? 0) + $o->total;
            if ($o->settled_by) {
                $crews[$o->settled_by] = $crews[$o->settled_by] ?? ['n' => 0, 'v' => 0];
                $crews[$o->settled_by]['n']++;
                $crews[$o->settled_by]['v'] += $o->total;
            }
            foreach ($o->items as $it) {
                $line = $it->price * $it->qty + $it->modifiers->sum('price') * $it->qty;
                $items[$it->name] = $items[$it->name] ?? ['q' => 0, 'v' => 0];
                $items[$it->name]['q'] += $it->qty;
                $items[$it->name]['v'] += $line;
                $itemsSold += $it->qty;
            }
        }

        $unpaid = Order::where('payment_status', 'unpaid')
            ->whereBetween('created_at', [$start, $end])->count();
        $voidCount = $orders->whereIn('payment_status', ['void', 'uncollectible'])->count();

        $categories = [];
        foreach ($paidOrders as $o) {
            foreach ($o->items as $it) {
                $cat = \App\Models\Menu::where('name', $it->name)->first()?->category_id;
                if (!$cat) continue;
                $categories[$cat] = $categories[$cat] ?? ['q' => 0, 'v' => 0];
                $line = $it->price * $it->qty + $it->modifiers->sum('price') * $it->qty;
                $categories[$cat]['q'] += $it->qty;
                $categories[$cat]['v'] += $line;
            }
        }

        return [
            'omzet' => $omzet,
            'transactions' => $transactions,
            'items_sold' => $itemsSold,
            'avg_per_tx' => $transactions ? $omzet / $transactions : 0,
            'unpaid_count' => $unpaid,
            'void_count' => $voidCount,
            'methods' => $methods,
            'method_counts' => $methodCounts,
            'hourly' => $hourly,
            'daily' => $daily,
            'items' => $items,
            'crews' => $crews,
            'categories' => $categories,
        ];
    }

    /** Buat bucket tanggal & total omzet per hari (untuk area chart). */
    public function dailySeries(\Carbon\Carbon $start, \Carbon\Carbon $end): array
    {
        $days = $start->diffInDays($end) + 1;
        $buckets = [];

        for ($d = 0; $d < $days; $d++) {
            $date = $start->copy()->addDays($d);
            $buckets[$date->format('Y-m-d')] = [
                'label' => $date->translatedFormat('D j'),
                'value' => 0,
                'count' => 0,
            ];
        }

        $orders = Order::where('payment_status', 'paid')
            ->whereBetween('created_at', [$start, $end])
            ->get(['total', 'created_at']);

        foreach ($orders as $o) {
            $k = $o->created_at->format('Y-m-d');
            if (isset($buckets[$k])) {
                $buckets[$k]['value'] += $o->total;
                $buckets[$k]['count']++;
            }
        }

        return array_values($buckets);
    }

    /** Hitung persentase perubahan (null = tidak ada data pembanding). */
    public function delta($current, $previous): ?float
    {
        if ($previous == 0) return $current == 0 ? null : null;
        return (($current - $previous) / $previous) * 100;
    }


    /** Agregasi matriks hari × jam untuk heatmap. */
    public function heatmap(\Carbon\Carbon $start, \Carbon\Carbon $end): array
    {
        $matrix = array_fill(0, 7, array_fill(0, 24, 0));
        $orders = Order::where('payment_status', 'paid')
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at']);

        foreach ($orders as $o) {
            $matrix[$o->created_at->dayOfWeek][$o->created_at->hour]++;
        }
        return $matrix;
    }

    /** Daftar order void / uncollectible pada rentang. */
    public function closedOrders(\Carbon\Carbon $start, \Carbon\Carbon $end): array
    {
        return Order::with(['closer:id,name'])
            ->whereIn('payment_status', ['void', 'uncollectible'])
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn($o) => [
                'uuid' => $o->uuid,
                'no' => $o->number,
                't' => $o->created_at->timestamp * 1000,
                'who' => $o->customer_name,
                'total' => $o->total,
                'status' => $o->payment_status,
                'by' => $o->closer?->name ?? '-',
                'reason' => $o->close_reason ?? '',
            ])->all();
    }
}
