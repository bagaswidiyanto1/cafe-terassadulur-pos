<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private ReportService $report) {}

    public function index(Request $request)
    {
        $period = $request->get('period', '7');
        $from   = $request->get('from');
        $to     = $request->get('to');

        $data = $this->buildData($period, $from, $to);

        return view('admin.dashboard', $data);
    }

    /** Endpoint AJAX agar filter periode tidak reload halaman. */
    public function data(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => $this->buildData($request->get('period', '7'), $request->get('from'), $request->get('to')),
        ]);
    }

    private function buildData(string $period, ?string $from, ?string $to): array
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

        // kategori terlaris
        $catList = [];
        foreach ($current['categories'] as $cid => $v) {
            $catList[] = [
                'label' => optional(Category::find($cid))->name ?? 'Lainnya',
                'value' => $v['v'],
                'color' => ['#D2823D', '#1E7D4F', '#1F6FB5', '#F2B134', '#C73A2B'][$cid % 5],
            ];
        }
        usort($catList, fn($a, $b) => $b['value'] <=> $a['value']);

        // crew
        $crews = [];
        foreach ($current['crews'] as $uid => $v) {
            $u = User::find($uid);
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
