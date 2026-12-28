<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Yajra\DataTables\Facades\DataTables;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index()
    {
        return view('admin.orders.index');
    }

    /** Endpoint DataTables (Yajra) */
    public function datatable(Request $request)
    {
        $q = Order::with(['creator:id,name', 'settler:id,name'])
            ->select('orders.*');

        if ($request->filled('status') && $request->status !== 'all') {
            $q->where('payment_status', $request->status);
        }

        return DataTables::eloquent($q)
            ->addIndexColumn()
            ->editColumn('created_at', fn($o) => $o->created_at->translatedFormat('d M Y H:i'))
            ->addColumn('who', fn($o) => e($o->customer_name ?: '-'))
            ->addColumn('total_fmt', fn($o) => '<span class="money">' . rupiah($o->total) . '</span>')
            ->addColumn('pay_badge', function ($o) {
                $map = [
                    'paid' => ['Lunas', 'bg-ok-soft text-ok'],
                    'unpaid' => ['Belum Bayar', 'bg-warn-soft text-warn'],
                    'void' => ['Void / Refund', 'bg-bad-soft text-bad'],
                    'uncollectible' => ['Tidak Terbayar', 'bg-surface-2 text-text-2'],
                ];
                [$lbl, $cls] = $map[$o->payment_status] ?? ['-', 'bg-surface-2 text-text-2'];
                return '<span class="inline-flex rounded-full px-2 py-1 text-xs font-bold ' . $cls . '">' . $lbl . '</span>';
            })
            ->addColumn('kitchen', function ($o) {
                $map = [
                    'new' => ['Baru', 'bg-info-soft text-info'],
                    'proc' => ['Diproses', 'bg-warn-soft text-warn'],
                    'done' => ['Selesai', 'bg-ok-soft text-ok'],
                ];
                [$lbl, $cls] = $map[$o->bar_status] ?? ['-', 'bg-surface-2 text-text-2'];
                return '<span class="inline-flex rounded-full px-2 py-1 text-xs font-bold ' . $cls . '">' . $lbl . '</span>';
            })
            ->addColumn('created_by_name', fn($o) => e($o->creator?->name ?? '-'))
            ->addColumn('settled_by_name', fn($o) => e($o->settler?->name ?? '-'))
            ->addColumn('action', fn($o) => '<button onclick="openDetail(\'' . $o->uuid . '\')" class="text-primary font-semibold hover:underline">Detail</button>')
            ->rawColumns(['total_fmt', 'pay_badge', 'kitchen', 'action'])
            ->toJson();
    }

    /** Detail order (JSON untuk modal) */
    public function show(string $uuid)
    {
        $o = Order::with(['items.modifiers', 'creator', 'settler', 'closer'])
            ->where('uuid', $uuid)->firstOrFail();

        return response()->json([
            'ok' => true,
            'data' => [
                'uuid' => $o->uuid,
                'no' => $o->number,
                't' => $o->created_at->timestamp * 1000,
                'who' => $o->customer_name,
                'type' => $o->type,
                'subtotal' => $o->subtotal,
                'tax' => $o->tax,
                'total' => $o->total,
                'payment_status' => $o->payment_status,
                'bar_status' => $o->bar_status,
                'payment_method' => $o->payment_method,
                'cash_received' => $o->cash_received,
                'change_amount' => $o->change_amount,
                'created_by' => $o->creator?->name,
                'settled_by' => $o->settler?->name,
                'settled_at' => $o->settled_at?->timestamp * 1000,
                'closed_by' => $o->closer?->name,
                'closed_at' => $o->closed_at?->timestamp * 1000,
                'close_reason' => $o->close_reason,
                'done_at' => $o->done_at?->timestamp * 1000,
                'items' => $o->items->map(fn($i) => [
                    'n' => $i->name,
                    'q' => $i->qty,
                    'p' => $i->price,
                    'line_total' => $i->line_total,
                    'note' => $i->note,
                    'mods' => $i->modifiers->map(fn($m) => ['n' => $m->name, 'p' => $m->price])->values(),
                ]),
            ],
        ]);
    }

    /** Void atau Tandai Tidak Terbayar (wajib PIN Manager/Owner) */
    public function close(Request $request, string $uuid)
    {
        $request->validate([
            'status' => ['required', 'in:void,uncollectible'],
            'reason' => ['required', 'string', 'max:200'],
            'pin' => ['required', 'digits:4'],
        ]);

        $o = Order::where('uuid', $uuid)->firstOrFail();

        if (in_array($o->payment_status, ['void', 'uncollectible'])) {
            return response()->json(['ok' => false, 'message' => 'Order sudah ditutup.'], 422);
        }

        // Cari user Manager/Owner dengan PIN cocok
        $user = null;
        foreach (\App\Models\User::where('is_active', true)->whereIn('role', ['manager', 'owner'])->get() as $u) {
            if ($u->pin_hash && Hash::check($request->pin, $u->pin_hash)) {
                $user = $u;
                break;
            }
        }
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'PIN salah atau tidak punya izin.'], 403);
        }

        $before = ['payment_status' => $o->payment_status, 'closed_by' => null, 'close_reason' => null];
        $o = $this->orders->close($o, $request->status, $user, $request->reason);

        logActivity(
            $request->status === 'void' ? 'Void Order' : 'Tandai tidak terbayar',
            $o->number,
            $request->reason,
            $user->id,
            $before,
            ['payment_status' => $o->payment_status, 'closed_by' => $user->id, 'close_reason' => $request->reason]
        );

        return response()->json(['ok' => true, 'data' => ['uuid' => $o->uuid, 'status' => $o->payment_status]]);
    }

    private function itemsForService(Request $request): array
    {
        return collect($request->items)->map(fn($i) => [
            'name'      => $i['name'],
            'price'     => $i['price'],
            'qty'       => $i['qty'],
            'note'      => $i['note'] ?? null,
            'modifiers' => collect($i['mods'] ?? [])->map(fn($m) => [
                'name'  => $m['n'],
                'price' => $m['p'],
            ])->all(),
        ])->all();
    }
}
