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
