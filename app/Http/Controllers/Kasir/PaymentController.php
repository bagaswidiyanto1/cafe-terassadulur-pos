<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function pay(Request $request, Order $order)
    {
        $request->validate([
            'method' => ['required', 'in:tunai,qris,va'],
            'pin'    => ['required', 'digits:4'],
            'cash'   => ['nullable', 'integer', 'min:0'],
        ]);

        if ($order->payment_status !== 'unpaid') {
            return response()->json(['ok' => false, 'message' => 'Order sudah dibayar atau ditutup.'], 422);
        }

        $user = \App\Support\Pin::findUser($request->pin, ['kasir', 'manager', 'owner', 'operator']);
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'PIN salah atau tidak punya izin.'], 403);
        }

        $cash = $request->method === 'tunai' ? (int) $request->cash : null;
        if ($request->method === 'tunai' && $cash < $order->total) {
            return response()->json(['ok' => false, 'message' => 'Uang tunai kurang.'], 422);
        }

        $order = $this->orders->pay($order, $request->method, $cash, $user);
        logActivity('Pembayaran lunas', $order->number, strtoupper($request->method), $user->id);

        return response()->json([
            'ok' => true,
            'data' => [
                'uuid'   => $order->uuid,
                'no'     => $order->number,
                'total'  => $order->total,
                'paid'   => true,
                'change' => $order->change_amount,
                'by'     => $user->name,
            ],
        ]);
    }
}
