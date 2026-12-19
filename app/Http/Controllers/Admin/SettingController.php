<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderCounter;
use App\Models\Outlet;
use App\Models\OutletSetting;
use App\Models\Product;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        $outlet  = Outlet::firstOrFail();
        $setting = OutletSetting::firstOrCreate(
            ['outlet_id' => $outlet->id],
            ['tax_percent' => 0, 'qris_enabled' => true, 'va_enabled' => true, 'va_prefix' => '8077']
        );

        return view('admin.settings.index', [
            'outlet' => $outlet,
            'setting' => $setting,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:30'],
            'tax_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'va_prefix' => ['required', 'digits_between:3,6'],
            'qris_enabled' => ['nullable', 'boolean'],
            'va_enabled' => ['nullable', 'boolean'],
        ], [
            'va_prefix.digits_between' => 'Awalan VA harus 3–6 angka.',
        ]);

        $outlet  = Outlet::firstOrFail();
        $setting = OutletSetting::where('outlet_id', $outlet->id)->firstOrFail();

        $before = [
            'name' => $outlet->name,
            'address' => $outlet->address,
            'phone' => $outlet->phone,
            'tax_percent' => $setting->tax_percent,
            'qris_enabled' => $setting->qris_enabled,
            'va_enabled' => $setting->va_enabled,
            'va_prefix' => $setting->va_prefix,
        ];

        $outlet->update([
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
        ]);

        $setting->update([
            'tax_percent' => $data['tax_percent'],
            'qris_enabled' => $request->boolean('qris_enabled'),
            'va_enabled' => $request->boolean('va_enabled'),
            'va_prefix' => $data['va_prefix'],
        ]);

        $after = [
            'name' => $outlet->name,
            'address' => $outlet->address,
            'phone' => $outlet->phone,
            'tax_percent' => $setting->tax_percent,
            'qris_enabled' => $setting->qris_enabled,
            'va_enabled' => $setting->va_enabled,
            'va_prefix' => $setting->va_prefix,
        ];

        logActivity('Ubah pengaturan', 'Pembayaran & outlet', null, null, $before, $after);
        return redirect()->route('admin.settings')->with('ok', 'Pengaturan tersimpan.');
    }

    /**
     * Isi data contoh 12 bulan ke tabel orders. Order ditandai source='sample'
     * supaya bisa dihapus kembali tanpa menyentuh transaksi nyata.
     */
    public function generateSample()
    {
        $menus = \App\Models\Menu::with('category')->get();
        if ($menus->isEmpty()) {
            return back()->withErrors(['sample' => 'Belum ada menu untuk dijadikan contoh. Tambah menu dulu.']);
        }

        $users = \App\Models\User::where('is_active', true)->get();
        if ($users->isEmpty()) {
            return back()->withErrors(['sample' => 'Belum ada crew aktif.']);
        }

        // Opsional: hapus sample lama agar tidak double
        \App\Models\Order::where('source', 'sample')->delete();

        $hourWeights = [0, 0, 0, 0, 0, 0, 0, 0, 1, 2, 3, 3, 4, 4, 3, 3, 3, 4, 5, 5, 4, 3, 2, 1];
        $dayWeights = [1.1, 0.9, 0.9, 1.0, 1.0, 1.2, 1.4];

        $rand = function (array $w) {
            $total = array_sum($w);
            $r = mt_rand() / mt_getrandmax() * $total;
            foreach ($w as $i => $weight) {
                $r -= $weight;
                if ($r <= 0) return $i;
            }
            return array_key_last($w);
        };

        $now = now();
        $created = 0;

        \Illuminate\Support\Facades\DB::transaction(function () use ($menus, $users, $hourWeights, $dayWeights, $rand, $now, &$created) {
            for ($d = 364; $d >= 0; $d--) {
                $day = $now->copy()->subDays($d);
                $dow = (int) $day->dayOfWeekIso % 7;
                $base = (int) round((6 + (365 - $d) / 365 * 5) * $dayWeights[$dow]);
                $count = max(1, $base + mt_rand(-2, 3));

                for ($i = 0; $i < $count; $i++) {
                    $hour = $rand($hourWeights);
                    $ts = $day->copy()->setTime($hour, mt_rand(0, 59), mt_rand(0, 59));
                    if ($ts->isFuture()) continue;

                    $items = [];
                    $qtyItems = mt_rand(1, 3);
                    $subtotal = 0;

                    for ($j = 0; $j < $qtyItems; $j++) {
                        $m = $menus->random();
                        $qty = mt_rand(1, 2);
                        $lineTotal = $m->price * $qty;

                        $items[] = [
                            'name' => $m->name,
                            'price' => $m->price,
                            'qty' => $qty,
                            'line_total' => $lineTotal,
                            'note' => null,
                        ];
                        $subtotal += $lineTotal;
                    }

                    $tax = 0;
                    $total = $subtotal + $tax;
                    $u = $users->random();
                    $payer = $users->random();
                    $method = ['tunai', 'qris', 'va'][$rand([45, 40, 15])];

                    $order = \App\Models\Order::create([
                        'outlet_id' => 1,
                        'number' => 'S-' . str_pad((string) ($created + 1), 6, '0', STR_PAD_LEFT),
                        'business_date' => $ts->toDateString(),
                        'type' => mt_rand(0, 10) < 7 ? 'dine-in' : 'takeaway',
                        'customer_name' => ['Meja 1', 'Meja 2', 'Meja 3', 'Meja 5', 'Rani', 'Dewi', 'Andi'][mt_rand(0, 6)],
                        'subtotal' => $subtotal,
                        'tax' => $tax,
                        'total' => $total,
                        'payment_status' => 'paid',
                        'bar_status' => 'done',
                        'payment_method' => $method,
                        'source' => 'sample',
                        'cash_received' => $method === 'tunai' ? (int) (ceil($total / 5000) * 5000) : null,
                        'change_amount' => $method === 'tunai' ? ((int) (ceil($total / 5000) * 5000) - $total) : null,
                        'created_by' => $u->id,
                        'settled_by' => $payer->id,
                        'settled_at' => $ts,
                        'done_at' => $ts->copy()->addMinutes(mt_rand(4, 15)),
                        'created_at' => $ts,
                        'updated_at' => $ts,
                    ]);

                    foreach ($items as $it) {
                        $order->items()->create($it);
                    }

                    $created++;
                }
            }
        });

        logActivity('Isi data contoh', $created . ' order', '12 bulan');
        return redirect()->route('admin.settings')->with('ok', "{$created} order contoh dibuat.");
    }

    public function deleteSample()
    {
        $deleted = \App\Models\Order::where('source', 'sample')->delete();
        logActivity('Hapus data contoh', '');
        return redirect()->route('admin.settings')->with('ok', "{$deleted} order contoh dihapus.");
    }
}
