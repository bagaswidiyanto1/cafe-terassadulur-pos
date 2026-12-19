<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\Order;
use Illuminate\Support\Carbon;

class AnalyticsService
{
    /** Default jam buka & tutup jika belum diatur di database */
    public const OPEN_HOUR  = 13;
    public const CLOSE_HOUR = 4; // lewat tengah malam

    /** Ambil jam buka & tutup (sementara hardcode; nanti dari OutletSetting) */
    public function openClose(): array
    {
        $setting = \App\Models\OutletSetting::first();
        $open  = $setting?->open_hour  ?? self::OPEN_HOUR;
        $close = $setting?->close_hour ?? self::CLOSE_HOUR;

        // Validasi agar tidak merusak perhitungan
        if ($open < 0 || $open > 23)   $open  = self::OPEN_HOUR;
        if ($close < 0 || $close > 23) $close = self::CLOSE_HOUR;

        return [(int) $open, (int) $close];
    }

    /**
     * Hitung awal & akhir "hari bisnis" untuk waktu tertentu.
     * Contoh: buka 13:00, tutup 04:00.
     * - Jika sekarang 15:00 → business day = hari ini 13:00 s/d besok 04:00
     * - Jika sekarang 02:00 → business day = kemarin 13:00 s/d hari ini 04:00
     * - Jika sekarang 10:00 → belum buka; masuk business day hari ini (13:00 s/d besok 04:00)
     */
    public function businessDay(?Carbon $at = null): array
    {
        [$openH, $closeH] = $this->openClose();
        $now = $at ? $at->copy() : now();

        // start hari ini jam buka
        $start = $now->copy()->setTime($openH, 0, 0);

        // kalau masih sebelum jam buka (00:00–12:59), berarti masih business day kemarin
        if ($now->lt($start)) {
            // jika sekarang < jam tutup (00:00–03:59) → business day kemarin
            $closeToday = $now->copy()->setTime($closeH, 0, 0);
            if ($now->lt($closeToday)) {
                $start->subDay();
            }
        }

        // end = start + 1 hari, dipotong jam tutup
        $end = $start->copy()->addDay()->setTime($closeH, 0, 0);
        if ($end <= $start) $end = $start->copy()->addDay();

        return [$start, $end];
    }
    /**
     * Tentukan rentang [start, end) berdasarkan kode periode:
     * 1..365 = N hari terakhir (termasuk hari ini), 'custom' = tanggal a..b.
     */
    public function range(string $period, ?string $from = null, ?string $to = null): array
    {
        [$openH, $closeH] = $this->openClose();

        // Khusus "Hari ini" → pakai business day berjalan
        if ($period === '1') {
            return $this->businessDay();
        }

        // "Kustom" → pakai tanggal penuh, tapi geser jam mulai/akhir mengikuti jam buka
        if ($period === 'custom') {
            $start  = $from ? Carbon::parse($from)->setTime($openH, 0, 0)
                : now()->copy()->startOfDay()->setTime($openH, 0, 0)->subDays(30);
            $finish = $to   ? Carbon::parse($to)->setTime($closeH, 0, 0)->addDay()
                : now()->copy()->setTime($closeH, 0, 0)->addDay();
            if ($finish <= $start) $finish = $start->copy()->addDay();
            return [$start, $finish];
        }

        // N hari terakhir → mulai dari awal business day yang lalu, sampai akhir business day sekarang
        $days = max(1, (int) $period);
        [, $end] = $this->businessDay();
        $start   = $end->copy()->subDays($days);

        return [$start, $end];
    }

    /** Label manusiawi periode. */
    public function rangeLabel(string $period, Carbon $start, Carbon $end): string
    {
        if ($period === '1') return 'Hari ini';
        if ($period === 'custom') {
            return $start->translatedFormat('d M Y') . ' – ' . $end->copy()->subDay()->translatedFormat('d M Y');
        }
        return $period . ' hari terakhir';
    }

    /** Pecah rentang menjadi bucket (jam/hari/minggu/bulan) untuk grafik area. */
    public function buckets(Carbon $start, Carbon $end): array
    {
        $days = $start->diffInDays($end);
        $res = [];

        if ($days <= 1) {
            for ($h = 0; $h < 24; $h++) {
                $s = $start->copy()->addHours($h);
                $res[] = ['start' => $s, 'end' => $s->copy()->addHour(), 'label' => $h . '.00'];
            }
        } elseif ($days <= 31) {
            for ($d = $start->copy(); $d < $end; $d->addDay()) {
                $label = $days <= 7
                    ? $d->translatedFormat('D j')
                    : $d->translatedFormat('j M');
                $res[] = ['start' => $d->copy(), 'end' => $d->copy()->addDay(), 'label' => $label];
            }
        } elseif ($days <= 186) {
            for ($d = $start->copy(); $d < $end; $d->addWeek()) {
                $res[] = ['start' => $d->copy(), 'end' => $d->copy()->addWeek()->min($end), 'label' => $d->translatedFormat('j M')];
            }
        } else {
            $cursor = $start->copy()->startOfMonth();
            while ($cursor < $end) {
                $next = $cursor->copy()->addMonth()->startOfMonth();
                $res[] = ['start' => $cursor->copy(), 'end' => $next->copy(), 'label' => $cursor->translatedFormat('M y')];
                $cursor = $next;
            }
        }

        return $res;
    }

    /**
     * Agregasi penuh untuk rentang [start, end).
     * Hanya order berstatus 'paid' yang dihitung omzetnya; 'void'/'uncollectible' dihitung terpisah.
     */
    public function aggregate(Carbon $start, Carbon $end): array
    {
        $orders = Order::with(['items.modifiers'])
            ->where('payment_status', 'paid')
            ->whereBetween('settled_at', [$start, $end])
            ->get();

        $buckets = $this->buckets($start, $end);
        $series  = array_map(fn($b) => ['label' => $b['label'], 'value' => 0, 'count' => 0], $buckets);

        $omzet = 0;
        $trx = 0;
        $qty = 0;
        $methods = ['tunai' => 0, 'qris' => 0, 'va' => 0];
        $methodCount = ['tunai' => 0, 'qris' => 0, 'va' => 0];
        $items = [];      // name => ['qty'=>, 'value'=>]
        $crew  = [];      // user_id => ['name'=>, 'value'=>, 'count'=>]
        $hourly = array_fill(0, 24, 0);

        foreach ($orders as $o) {
            $omzet += $o->total;
            $trx++;
            $t = $o->settled_at;

            $idx = $this->findBucket($buckets, $t);
            if ($idx !== null) {
                $series[$idx]['value'] += $o->total;
                $series[$idx]['count'] += 1;
            }

            if ($o->payment_method) {
                $methods[$o->payment_method]     += $o->total;
                $methodCount[$o->payment_method] += 1;
            }

            $hourly[(int) $t->format('G')]++;

            if ($o->settled_by) {
                $crew[$o->settled_by] ??= ['name' => $o->settler?->name ?? '-', 'value' => 0, 'count' => 0];
                $crew[$o->settled_by]['value'] += $o->total;
                $crew[$o->settled_by]['count'] += 1;
            }

            foreach ($o->items as $it) {
                $qty += $it->qty;
                $items[$it->name] ??= ['qty' => 0, 'value' => 0];
                $items[$it->name]['qty']   += $it->qty;
                $items[$it->name]['value'] += $it->line_total;
            }
        }

        // Kategori dari menu yang masih ada di DB (snapshot nama item)
        $menuCat = Menu::with('category:id,name')->get()->keyBy('name');
        $catAgg = [];
        foreach ($items as $name => $v) {
            $catName = $menuCat[$name]->category->name ?? 'Lainnya';
            $catAgg[$catName] ??= ['qty' => 0, 'value' => 0];
            $catAgg[$catName]['qty']   += $v['qty'];
            $catAgg[$catName]['value'] += $v['value'];
        }

        $voids = Order::whereIn('payment_status', ['void', 'uncollectible'])
            ->whereBetween('created_at', [$start, $end])->count();

        return [
            'omzet'        => $omzet,
            'transactions' => $trx,
            'items_sold'   => $qty,
            'avg'          => $trx ? (int) round($omzet / $trx) : 0,
            'series'       => $series,
            'methods'      => $methods,
            'method_count' => $methodCount,
            'items'        => $items,
            'categories'   => $catAgg,
            'crew'         => $crew,
            'hourly'       => $hourly,
            'voids'        => $voids,
        ];
    }

    private function findBucket(array $buckets, Carbon $t): ?int
    {
        foreach ($buckets as $i => $b) {
            if ($t >= $b['start'] && $t < $b['end']) return $i;
        }
        return null;
    }
}
