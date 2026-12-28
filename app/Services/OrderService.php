<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderCounter;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\OutletSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderService
{
    /**
     * Generate nomor order berikutnya untuk outlet & tanggal tertentu.
     * Format: A-001, A-002, dst. Aman dari race condition karena lockForUpdate.
     */
    public function nextNumber(int $outletId, string $businessDate): string
    {
        return DB::transaction(function () use ($outletId, $businessDate) {
            OrderCounter::insertOrIgnore([
                'outlet_id'     => $outletId,
                'business_date' => $businessDate,
                'last_sequence' => 0,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);

            $counter = OrderCounter::where('outlet_id', $outletId)
                ->where('business_date', $businessDate)
                ->lockForUpdate()
                ->first();

            $seq = $counter->last_sequence + 1;

            OrderCounter::where('id', $counter->id)->update([
                'last_sequence' => $seq,
                'updated_at'    => now(),
            ]);

            return 'A-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Preview nomor berikutnya (untuk ditampilkan di form create, disabled).
     * Tidak menaikkan counter.
     */
    public function previewNumber(int $outletId, string $businessDate): string
    {
        $counter = OrderCounter::where('outlet_id', $outletId)
            ->where('business_date', $businessDate)
            ->first();

        $seq = ($counter?->last_sequence ?? 0) + 1;
        return 'A-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Buat order dari payload keranjang kasir.
     *
     * $payload = [
     *   'outlet_id' => 1,
     *   'type' => 'dine-in'|'takeaway',
     *   'customer_name' => 'Meja 3',
     *   'tax_percent' => 0,
     *   'created_by' => user_id,
     *   'items' => [
     *     ['menu_id'=>1,'name'=>'...','price'=>22000,'qty'=>2,'note'=>'',
     *      'modifiers'=>[['name'=>'Large','price'=>5000]]],
     *   ],
     * ]
     */
    public function createOrder(array $payload): Order
    {
        $closeHour    = (int) (OutletSetting::where('outlet_id', $payload['outlet_id'])->value('close_hour') ?? 4);
        $businessDate = now()->subHours($closeHour)->toDateString();

        // Samakan format topping: 'mods' (n/p) dari kasir.js maupun 'modifiers' (name/price)
        $payload['items'] = array_map(function ($item) {
            $mods = ($item['modifiers'] ?? null) ?: ($item['mods'] ?? []);
            $item['modifiers'] = array_map(fn($m) => [
                'name'  => $m['name'] ?? $m['n'],
                'price' => (int) ($m['price'] ?? $m['p'] ?? 0),
            ], $mods);
            return $item;
        }, $payload['items']);

        return DB::transaction(function () use ($payload, $businessDate) {
            $number = $this->nextNumber($payload['outlet_id'], $businessDate);

            $subtotal = 0;
            foreach ($payload['items'] as $item) {
                $modTotal = collect($item['modifiers'] ?? [])->sum('price');
                $subtotal += ($item['price'] + $modTotal) * $item['qty'];
            }
            $tax   = (int) round($subtotal * ($payload['tax_percent'] ?? 0) / 100);
            $total = $subtotal + $tax;

            $order = Order::create([
                'outlet_id'      => $payload['outlet_id'],
                'number'         => $number,
                'business_date'  => $businessDate,
                'type'           => $payload['type'],
                'customer_name'  => $payload['customer_name'] ?? null,
                'subtotal'       => $subtotal,
                'tax'            => $tax,
                'total'          => $total,
                'payment_status' => 'unpaid',
                'bar_status'     => 'new',
                'created_by'     => $payload['created_by'] ?? null,
            ]);

            foreach ($payload['items'] as $item) {
                $modTotal = collect($item['modifiers'] ?? [])->sum('price');
                $lineTotal = ($item['price'] + $modTotal) * $item['qty'];

                $orderItem = OrderItem::create([
                    'order_id'   => $order->id,
                    'name'       => $item['name'],
                    'price'      => $item['price'],
                    'qty'        => $item['qty'],
                    'line_total' => $lineTotal,
                    'note'       => $item['note'] ?? null,
                ]);

                foreach ($item['modifiers'] ?? [] as $m) {
                    OrderItemModifier::create([
                        'order_item_id' => $orderItem->id,
                        'name'          => $m['name'],
                        'price'         => $m['price'] ?? 0,
                    ]);
                }
            }

            return $order->load('items.modifiers');
        });
    }

    /**
     * Proses pembayaran order.
     * $method: tunai | qris | va
     */
    public function pay(Order $order, string $method, ?int $cashReceived, User $settler): Order
    {
        return DB::transaction(function () use ($order, $method, $cashReceived, $settler) {
            $order->update([
                'payment_status' => 'paid',
                'payment_method' => $method,
                'settled_by'     => $settler->id,
                'settled_at'     => now(),
                'cash_received'  => $method === 'tunai' ? $cashReceived : null,
                'change_amount'  => $method === 'tunai' ? max(0, ($cashReceived ?? 0) - $order->total) : null,
            ]);

            return $order->refresh();
        });
    }

    /** Void atau tandai tidak terbayar. */
    public function close(Order $order, string $status, User $user, string $reason): Order
    {
        return DB::transaction(function () use ($order, $status, $user, $reason) {
            $order->update([
                'payment_status' => $status,          // 'void' | 'uncollectible'
                'closed_by'      => $user->id,
                'closed_at'      => now(),
                'close_reason'   => $reason,
            ]);
            return $order->refresh();
        });
    }

    /** Majukan status bar: new -> proc -> done */
    public function advanceBar(Order $order): Order
    {
        $next = match ($order->bar_status) {
            'new'  => 'proc',
            'proc' => 'done',
            default => 'done',
        };
        $order->update([
            'bar_status' => $next,
            'done_at'    => $next === 'done' ? now() : null,
        ]);
        return $order->refresh();
    }
}
