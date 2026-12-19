<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportService $report) {}

    public function index()
    {
        return view('admin.reports.index');
    }

    /** Endpoint JSON untuk seluruh tab laporan. */
    public function data(Request $request)
    {
        $tab = $request->get('tab', 'sum');
        $period = $request->get('period', '7');
        $from = $request->get('from');
        $to = $request->get('to');

        [$start, $end] = $this->report->range($period, $from, $to);

        $payload = [
            'tab' => $tab,
            'periodText' => $this->report->periodText($period, $from, $to),
            'from' => $from,
            'to' => $to,
        ];

        switch ($tab) {
            case 'sum':
                $agg = $this->report->aggregate($start, $end);
                $payload['series'] = $this->report->dailySeries($start, $end);
                $payload['rows'] = collect($agg['daily'] ?? [])->map(fn($v, $k) => [
                    'label' => $k,
                    'value' => $v,
                ])->values();
                $payload['kpi'] = [
                    'omzet' => $agg['omzet'],
                    'transactions' => $agg['transactions'],
                    'avg' => $agg['avg_per_tx'],
                ];
                break;

            case 'mn':
                $agg = $this->report->aggregate($start, $end);
                $menuRows = collect($agg['items'])->map(function ($v, $name) {
                    $m = \App\Models\Menu::where('name', $name)->first();
                    return [
                        'name' => $name,
                        'category' => $m?->category_id,
                        'category_name' => optional(\App\Models\Category::find($m?->category_id))->name ?? '-',
                        'q' => $v['q'],
                        'v' => $v['v'],
                    ];
                })->values();
                $payload['rows'] = $menuRows;
                $payload['categories'] = Category::orderBy('name')->get(['id', 'name']);
                break;

            case 'ct':
                $agg = $this->report->aggregate($start, $end);
                $cats = [];
                foreach ($agg['categories'] as $cid => $v) {
                    $cats[] = [
                        'label' => optional(Category::find($cid))->name ?? 'Lainnya',
                        'q' => $v['q'],
                        'v' => $v['v'],
                        'color' => ['#D2823D', '#1E7D4F', '#1F6FB5', '#F2B134', '#C73A2B'][$cid % 5],
                    ];
                }
                usort($cats, fn($a, $b) => $b['v'] <=> $a['v']);
                $payload['rows'] = $cats;
                break;

            case 'mt':
                $agg = $this->report->aggregate($start, $end);
                $map = [
                    'tunai' => ['label' => 'Tunai', 'color' => '#D2823D'],
                    'qris'  => ['label' => 'QRIS', 'color' => '#1E7D4F'],
                    'va'    => ['label' => 'VA BCA', 'color' => '#1F6FB5'],
                ];
                $rows = [];
                foreach ($map as $k => $meta) {
                    $rows[] = [
                        'label' => $meta['label'],
                        'color' => $meta['color'],
                        'n' => $agg['method_counts'][$k],
                        'v' => $agg['methods'][$k],
                    ];
                }
                $payload['rows'] = $rows;
                break;

            case 'cr':
                $agg = $this->report->aggregate($start, $end);
                $rows = [];
                foreach ($agg['crews'] as $uid => $v) {
                    $u = User::find($uid);
                    if (!$u) continue;
                    $rows[] = [
                        'name' => $u->name,
                        'n' => $v['n'],
                        'v' => $v['v'],
                    ];
                }
                usort($rows, fn($a, $b) => $b['v'] <=> $a['v']);
                $payload['rows'] = $rows;
                break;

            case 'jm':
                $agg = $this->report->aggregate($start, $end);
                $matrix = $this->report->heatmap($start, $end);
                $payload['heatmap'] = $matrix;
                $payload['hourly'] = $agg['hourly'];
                $payload['daily'] = collect($matrix)->map(fn($r) => array_sum($r))->all();
                break;

            case 'vd':
                $payload['rows'] = $this->report->closedOrders($start, $end);
                break;
        }

        return response()->json(['ok' => true, 'data' => $payload]);
    }
}
