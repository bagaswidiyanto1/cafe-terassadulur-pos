<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OutletSetting;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    /** Daftar bill terbuka (unpaid). */
    public function unpaid()
    {
        $list = Order::where('payment_status', 'unpaid')
            ->with(['creator:id,name'])
            ->orderBy('created_at')
            ->get()
            ->map(fn($o) => [
                'uuid'   => $o->uuid,
                'no'     => $o->number,
                't'      => $o->created_at->timestamp * 1000,
                'who'    => $o->customer_name,
                'type'   => $o->type,
                'total'  => $o->total,
                'items'  => $o->items->map(fn($i) => [
                    'q' => $i->qty,
                    'n' => $i->name,
                ])->values(),
            ]);

        return response()->json(['ok' => true, 'data' => $list]);
    }

    /** Simpan order "Bayar Nanti". */
    public function store(Request $request)
    {
        $v = $this->validatePayload($request);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'message' => $v->errors()->first()], 422);
        }

        $user = \App\Support\Pin::findUser($request->pin);
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'PIN salah.'], 403);
        }

        $setting = OutletSetting::where('outlet_id', 1)->first();

        $order = $this->orders->createOrder([
            'outlet_id'      => 1,
            'type'           => $request->type === 'Takeaway' ? 'takeaway' : 'dine-in',
            'customer_name'  => trim($request->who),
            'tax_percent'    => $setting?->tax_percent ?? 0,
            'created_by'     => $user->id,
            'items'          => $request->items,
        ]);

        logActivity('Order dibuat', $order->number, 'Bayar nanti', $user->id);

        return response()->json([
            'ok' => true,
            'data' => ['uuid' => $order->uuid, 'no' => $order->number, 'total' => $order->total],
        ]);
    }

    /** Buat order + langsung bayar (draft). */
    public function storeAndPay(Request $request)
    {
        $v = $this->validatePayload($request);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'message' => $v->errors()->first()], 422);
        }

        $user = \App\Support\Pin::findUser($request->pin);
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'PIN salah.'], 403);
        }

        $setting = OutletSetting::where('outlet_id', 1)->first();

        $order = $this->orders->createOrder([
            'outlet_id'      => 1,
            'type'           => $request->type === 'Takeaway' ? 'takeaway' : 'dine-in',
            'customer_name'  => trim($request->who ?? ''),
            'tax_percent'    => $setting?->tax_percent ?? 0,
            'created_by'     => $user->id,
            'items'          => $request->items,
        ]);

        return response()->json([
            'ok' => true,
            'data' => [
                'uuid' => $order->uuid,
                'no'   => $order->number,
                'total' => $order->total,
                'items' => $order->items->map(fn($i) => ['n' => $i->name, 'q' => $i->qty]),
            ],
        ]);
    }

    private function validatePayload(Request $request)
    {
        return Validator::make($request->all(), [
            'pin'              => ['required', 'digits:4'],
            'type'             => ['required', 'in:Dine-in,Takeaway'],
            'who'              => ['nullable', 'string', 'max:80'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.name'     => ['required', 'string', 'max:100'],
            'items.*.price'    => ['required', 'integer', 'min:0'],
            'items.*.qty'      => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.note'     => ['nullable', 'string', 'max:200'],
            'items.*.mods'     => ['array'],
            'items.*.mods.*.n' => ['required_with:items.*.mods', 'string', 'max:60'],
            'items.*.mods.*.p' => ['required_with:items.*.mods', 'integer', 'min:0'],
        ]);
    }
}
