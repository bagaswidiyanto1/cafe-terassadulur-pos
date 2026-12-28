<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderCounter;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\OutletSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrderSampleSeeder extends Seeder
{
    /** Jam => bobot. 24-27 artinya 00.00-03.59 keesokan harinya. */
    private const HOURS = [
        13 => 4,
        14 => 4,
        15 => 5,
        16 => 6,
        17 => 7,
        18 => 9,
        19 => 22,
        20 => 24,
        21 => 24,
        22 => 20,
        23 => 8,
        24 => 5,
        25 => 3,
        26 => 2,
        27 => 1,
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->error('Seeder data dummy tidak boleh dijalankan di production.');
            return;
        }
        if (Order::count() > 1000) {
            $this->command->error('Sudah ada lebih dari 1000 order, seeder dibatalkan supaya tidak dobel.');
            return;
        }

        $outletId = 1;
        $taxRate = (float) (OutletSetting::where('outlet_id', $outletId)->value('tax_percent') ?? 0);
        $menus = Menu::where('outlet_id', $outletId)->where('is_active', true)
            ->with('modifierGroups.modifiers')->get();
        $staff = User::where('is_active', true)->whereIn('role', ['kasir', 'manager', 'owner'])->get();

        if ($menus->isEmpty() || $staff->isEmpty()) {
            $this->command->error('Jalankan DatabaseSeeder dulu (menu dan user belum ada).');
            return;
        }

        $now = now();
        $today = $now->copy()->subHours(4)->startOfDay(); // hari bisnis, tutup jam 04.00
        $total = 0;

        for ($day = Carbon::create(2026, 12, 1); $day->lte($today); $day->addDay()) {
            // Jumat dan Sabtu lebih ramai
            $count = ($day->isFriday() || $day->isSaturday()) ? rand(160, 200) : rand(90, 140);

            $times = [];
            for ($n = 0; $n < $count; $n++) {
                $at = $day->copy()->addHours($this->weighted(self::HOURS))
                    ->addMinutes(rand(0, 59))->addSeconds(rand(0, 59));
                if ($at->lte($now)) $times[] = $at;
            }
            if (! $times) continue;
            sort($times);

            DB::transaction(function () use ($times, $day, $now, $outletId, $taxRate, $menus, $staff, &$total) {
                $date = $day->toDateString();
                $seq = (int) OrderCounter::where('outlet_id', $outletId)
                    ->where('business_date', $date)->value('last_sequence');

                foreach ($times as $at) {
                    $this->makeOrder($at, $date, ++$seq, $now, $outletId, $taxRate, $menus, $staff);
                    $total++;
                }

                OrderCounter::updateOrInsert(
                    ['outlet_id' => $outletId, 'business_date' => $date],
                    ['last_sequence' => $seq, 'created_at' => now(), 'updated_at' => now()]
                );
            });

            $this->command->info($day->format('d M') . ': ' . count($times) . ' order');
        }

        $this->command->info("Selesai, total {$total} order.");
    }

    private function makeOrder($at, string $date, int $seq, $now, int $outletId, float $taxRate, $menus, $staff): void
    {
        $lines = [];
        $subtotal = 0;

        for ($i = $this->weighted([1 => 40, 2 => 35, 3 => 17, 4 => 8]); $i > 0; $i--) {
            $menu = $menus->random();
            $mods = [];

            foreach ($menu->modifierGroups as $group) {
                $opts = $group->modifiers;
                if ($opts->isEmpty()) continue;

                if ($group->type === 'single') {
                    if (! $group->required && rand(1, 100) > 50) continue;
                    // Opsi pertama (gratis) lebih sering dipilih
                    $mods[] = rand(1, 100) <= 65 ? $opts->first() : $opts->random();
                } else {
                    foreach ($opts as $opt) {
                        if (rand(1, 100) <= 25) $mods[] = $opt;
                    }
                }
            }

            $qty = $this->weighted([1 => 80, 2 => 16, 3 => 4]);
            $lineTotal = ($menu->price + collect($mods)->sum('price')) * $qty;
            $subtotal += $lineTotal;
            $lines[] = [$menu, $mods, $qty, $lineTotal];
        }

        $tax = (int) round($subtotal * $taxRate / 100);
        $grand = $subtotal + $tax;
        $age = $at->diffInMinutes($now, true);
        $isToday = $date === $now->copy()->subHours(4)->toDateString();

        // Belum bayar hanya untuk order hari ini yang masih baru
        $status = ($isToday && $age < 90 && rand(1, 100) <= 40)
            ? 'unpaid'
            : $this->weighted(['paid' => 970, 'void' => 20, 'uncollectible' => 10]);

        $bar = $age < 8 ? 'new' : ($age < 20 ? 'proc' : 'done');
        $doneAt = $bar === 'done' ? $at->copy()->addMinutes(rand(5, 18)) : null;
        $paid = $status === 'paid';
        $closed = in_array($status, ['void', 'uncollectible']);
        $method = $paid ? $this->weighted(['tunai' => 55, 'qris' => 35, 'va' => 10]) : null;
        $cash = $method === 'tunai'
            ? (rand(1, 100) <= 40 ? $grand : (int) ceil($grand / 50000) * 50000)
            : null;
        $settledAt = $paid ? $at->copy()->addMinutes(rand(0, 3))->min($now) : null;
        $user = $staff->random();

        Carbon::setTestNow($at); // supaya created_at dan updated_at ikut jam order

        $order = Order::forceCreate([
            'outlet_id'      => $outletId,
            'number'         => 'A-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'business_date'  => $date,
            'type'           => rand(1, 100) <= 75 ? 'dine-in' : 'takeaway',
            'customer_name'  => rand(1, 100) <= 60 ? 'Meja ' . rand(1, 15) : null,
            'subtotal'       => $subtotal,
            'tax'            => $tax,
            'total'          => $grand,
            'payment_status' => $status,
            'payment_method' => $method,
            'cash_received'  => $cash,
            'change_amount'  => $cash !== null ? $cash - $grand : null,
            'settled_by'     => $paid ? $user->id : null,
            'settled_at'     => $settledAt,
            'closed_by'      => $closed ? $user->id : null,
            'closed_at'      => $closed ? $at->copy()->addMinutes(rand(5, 30))->min($now) : null,
            'close_reason'   => $closed ? ($status === 'void' ? 'Salah input' : 'Pelanggan pergi') : null,
            'bar_status'     => $bar,
            'done_at'        => $doneAt,
            'created_by'     => $user->id,
        ]);

        foreach ($lines as [$menu, $mods, $qty, $lineTotal]) {
            $item = OrderItem::forceCreate([
                'order_id'   => $order->id,
                'name'       => $menu->name,
                'price'      => $menu->price,
                'qty'        => $qty,
                'line_total' => $lineTotal,
            ]);

            foreach ($mods as $m) {
                OrderItemModifier::forceCreate([
                    'order_item_id' => $item->id,
                    'name'          => $m->name,
                    'price'         => $m->price,
                ]);
            }
        }

        Carbon::setTestNow();
    }

    /** Pilih key secara acak sesuai bobot. */
    private function weighted(array $weights): int|string
    {
        $r = rand(1, array_sum($weights));
        foreach ($weights as $key => $w) {
            if (($r -= $w) <= 0) return $key;
        }
        return array_key_first($weights);
    }
}
