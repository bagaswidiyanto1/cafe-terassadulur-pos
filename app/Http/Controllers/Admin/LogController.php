<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class LogController extends Controller
{
    public function index()
    {
        return view('admin.logs.index');
    }

    public function datatable(Request $request)
    {
        $q = ActivityLog::with('user:id,name')->select('activity_logs.*');

        if ($request->filled('action') && $request->action !== 'all') {
            $q->where('action', $request->action);
        }

        return DataTables::eloquent($q)
            ->addIndexColumn()
            ->editColumn('created_at', fn($l) => $l->created_at->translatedFormat('d M Y H:i'))
            ->addColumn('user_name', fn($l) => e($l->user?->name ?? 'Sistem'))
            ->editColumn('action', fn($l) => '<span class="inline-flex rounded-full px-2 py-1 text-xs font-bold bg-surface-2 text-text-2">' . e($l->action) . '</span>')
            ->editColumn('subject', fn($l) => e($l->subject ?: '-'))
            ->editColumn('reason', fn($l) => e($l->reason ?: '-'))
            ->addColumn('diff', function ($l) {
                if (!$l->before && !$l->after) return '<span class="text-text-3">-</span>';

                $before = $l->before ?? [];
                $after  = $l->after ?? [];
                $keys   = array_unique(array_merge(array_keys($before), array_keys($after)));

                $rows = '';
                foreach ($keys as $k) {
                    $b = $before[$k] ?? null;
                    $a = $after[$k] ?? null;
                    if ($b === $a) continue;

                    $bv = is_array($b) ? json_encode($b) : var_export($b, true);
                    $av = is_array($a) ? json_encode($a) : var_export($a, true);

                    $rows .= '<div class="flex gap-2 text-xs py-0.5">'
                        . '<span class="font-semibold text-text-2 w-28 shrink-0">' . e($k) . '</span>'
                        . '<span class="text-bad line-through">' . e($bv ?? '—') . '</span>'
                        . '<span class="text-text-3">→</span>'
                        . '<span class="text-ok font-semibold">' . e($av ?? '—') . '</span>'
                        . '</div>';
                }
                if ($rows === '') return '<span class="text-text-3">tidak ada perubahan field</span>';

                return '<details class="text-sm"><summary class="cursor-pointer text-primary font-semibold">Lihat perubahan</summary><div class="mt-1">' . $rows . '</div></details>';
            })
            ->rawColumns(['action', 'diff'])
            ->toJson();
    }
}
