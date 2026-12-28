<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;

class BarController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index()
    {
        $setting = \App\Models\OutletSetting::first();
        $closeHour = (int) ($setting?->close_hour ?? 4);
        $openHour  = (int) ($setting?->open_hour ?? 13);
        $now = now();
        $businessStart = $now->copy()->setTime($openHour, 0, 0);
        if ($now->lt($now->copy()->setTime($closeHour, 0, 0))) {
            $businessStart->subDay(); // masih lewat tengah malam, ikut hari bisnis kemarin
        }
        $businessEnd = $businessStart->copy()->addDay()->setTime($closeHour, 0, 0);

        $base = Order::where('payment_status', '!=', 'void')
            ->where(function ($q) use ($businessStart, $businessEnd) {
                $q->where(function ($q2) use ($businessStart, $businessEnd) {
                    $q2->whereIn('bar_status', ['new', 'proc'])
                        ->whereBetween('created_at', [$businessStart, $businessEnd]);
                })->orWhere(function ($q2) use ($businessStart, $businessEnd) {
                    $q2->where('bar_status', 'done')
                        ->whereNotNull('done_at')
                        ->whereBetween('done_at', [$businessStart, $businessEnd]);
                });
            })
            ->with('items.modifiers');

        // Ambil maksimal 30 tiket terbaru untuk done, sisanya tetap bisa dilihat di Admin
        $active = (clone $base)->whereIn('bar_status', ['new', 'proc'])->orderBy('created_at')->get();
        $done   = (clone $base)->where('bar_status', 'done')->orderByDesc('done_at')->limit(12)->get();

        $list = $active->concat($done)->map(fn($o) => [
            'uuid'   => $o->uuid,
            'no'     => $o->number,
            'st'     => $o->bar_status,
            'pay'    => $o->payment_status,
            't'      => $o->created_at->timestamp * 1000,
            't_done' => $o->done_at?->timestamp * 1000,
            'who'    => $o->customer_name,
            'type'   => $o->type,
            'tax'    => $o->tax,
            'total'  => $o->total,
            'items' => $o->items->map(fn($i) => [
                'q'    => $i->qty,
                'n'    => $i->name,
                'p'    => $i->price * $i->qty, // harga asli menu
                'note' => $i->note,
                'mods' => $i->modifiers->map(fn($m) => ['n' => $m->name, 'p' => $m->price * $i->qty])->values(),
            ])->values(),
        ]);

        return response()->json(['ok' => true, 'data' => $list]);
    }

    public function advance(Order $order)
    {
        $order = $this->orders->advanceBar($order);
        logActivity('Status bar: ' . $order->bar_status, $order->number);

        return response()->json([
            'ok' => true,
            'data' => ['uuid' => $order->uuid, 'st' => $order->bar_status],
        ]);
    }
}
