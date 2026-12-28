<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class Pin
{
    /** Cari user aktif berdasarkan PIN. */
    public static function findUser(string $pin, ?array $roles = null): ?User
    {
        if (! preg_match('/^\d{4}$/', $pin)) return null;

        $lookup = self::lookup($pin);

        // 1. Jalur cepat: satu query ber-index
        $query = User::where('is_active', true)->where('pin_lookup', $lookup);
        if ($roles) $query->whereIn('role', $roles);
        $user = $query->first();
        if ($user) return $user;

        // 2. Jalur lama, hanya untuk user yang belum punya pin_lookup
        $old = User::where('is_active', true)->whereNull('pin_lookup')->whereNotNull('pin_hash');
        if ($roles) $old->whereIn('role', $roles);

        foreach ($old->get() as $u) {
            if (Hash::check($pin, $u->pin_hash)) {
                $u->forceFill(['pin_lookup' => $lookup])->save(); // isi otomatis untuk berikutnya
                return $u;
            }
        }
        return null;
    }

    public static function lookup(string $pin): string
    {
        return hash_hmac('sha256', $pin, config('app.key'));
    }
}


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


// view/kasir/app
<!doctype html>
<html lang="id" data-theme="dark" x-data="kasirApp()" x-init="init()">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Kasir · Cafe Terassadulur</title>
    @vite(['resources/css/app.css', 'resources/css/kasir.css', 'resources/js/app.js'])

</head>

<body>
    {{-- ========== HEADER ========== --}}
    <header>
        <b>☕ Cafe Terassadulur · Kasir</b>
        <button class="tab" :class="tab === 'order' ? 'on' : ''" @click="tab='order';refreshSide()">Order</button>
        <button class="tab" :class="tab === 'unpaid' ? 'on' : ''" @click="tab='unpaid';refreshSide()">
            Belum Bayar <span class="pill wn" x-text="unpaid.length"></span>
        </button>
        <button class="tab" :class="tab === 'bar' ? 'on' : ''" @click="tab='bar';refreshSide()">
            Bar <span class="pill in" x-text="bar.filter(o=>o.st!=='done').length"></span>
        </button>
        <button class="tab"
            @click="document.documentElement.dataset.theme = document.documentElement.dataset.theme==='dark'?'light':'dark'">◐
            Tema</button>
    </header>

    <main x-show="!loading">
        {{-- ========== ORDER ========== --}}
        <div class="ord" x-show="tab==='order'">
            <nav class="rail">
                <button class="chip" :class="cat === 0 ? 'on' : ''" @click="cat=0">Semua</button>
                <template x-for="c in cats" :key="c.id">
                    <button class="chip" :class="cat === c.id ? 'on' : ''" @click="cat=c.id" x-text="c.name"></button>
                </template>
            </nav>
            <section class="mn">
                <input placeholder="Cari menu…" x-model="q">
                <div class="grid">
                    <template x-for="m in filteredMenus" :key="m.id">
                        <button class="card" :class="m.on ? '' : 'off'" @click="tapMenu(m)">
                            <span class="cnt" x-show="menuCount[m.id]" x-text="menuCount[m.id]"></span>
                            <h4 x-text="m.name"></h4>
                            <div class="pr money" x-text="rp(m.price)"></div>
                            <span class="pill bd" x-show="!m.on">Habis</span>
                            <div class="sm" x-show="m.on && m.mods?.length">⚙ Pilih opsi</div>
                        </button>
                    </template>
                </div>
            </section>

            {{-- ===== CART KANAN (desktop & tablet) ===== --}}
            <aside class="cart">
                @include('kasir.partials.cart')
            </aside>
        </div>

        {{-- ===== FLOATING CART BAR (mobile) ===== --}}
        <button class="cart-bar" type="button" x-show="tab==='order'" :disabled="!cart.length"
            @click="cartOpen = true; document.body.classList.add('no-scroll')">
            <div class="cb-info">
                <span class="cb-count"
                    x-text="cart.length ? cart.reduce((a,i)=>a+i.q,0) + ' item' : 'Keranjang kosong'"></span>
                <span class="cb-total money" x-text="rp(total)"></span>
            </div>
            <span class="cb-btn" x-text="cart.length ? 'Lihat Pesanan' : 'Pilih Menu'"></span>
        </button>

        {{-- ===== BOTTOM SHEET KERANJANG (mobile) ===== --}}
        <div class="cart-sheet-backdrop" :class="cartOpen ? 'open' : ''" x-cloak x-show="cartOpen"
            @click="cartOpen = false; document.body.classList.remove('no-scroll')"></div>
        <div class="cart-sheet" :class="cartOpen ? 'open' : ''" x-cloak x-show="cartOpen">
            <div class="cs-head">
                <h3>Pesanan</h3>
                <button class="b g" style="min-height:44px"
                    @click="cartOpen = false; document.body.classList.remove('no-scroll')">✕</button>
            </div>
            <div class="cs-body">
                @include('kasir.partials.cart', ['inSheet' => true])
            </div>
        </div>

        {{-- ========== UNPAID ========== --}}
        <div class="wrap" x-show="tab==='unpaid'">
            <template x-if="!unpaid.length">
                <div class="em">
                    <h2>Tidak ada bill terbuka</h2>Semua pesanan sudah lunas.
                </div>
            </template>
            <template x-for="o in unpaid" :key="o.uuid">
                <div class="tk" style="cursor:default"
                    :style="`border-left:8px solid ${minutesAgo(o.t)>60?'var(--bad)':minutesAgo(o.t)>30?'var(--wn)':'var(--bs)'}`">
                    <div class="row">
                        <span class="no n" x-text="o.no"></span>
                        <span class="pill sw">Belum Bayar</span>
                    </div>
                    <h4 style="margin:6px 0"><span x-text="o.who"></span> <span class="sm"
                            x-text="'· ' + o.type"></span></h4>
                    <div class="sm" x-text="o.items.map(i=>i.q+'× '+i.n).join(', ')"></div>
                    <div class="row" style="margin:10px 0">
                        <span class="pill" :class="minutesAgo(o.t) > 60 ? 'bd' : minutesAgo(o.t) > 30 ? 'wn' : 'in'"
                            x-text="'⏱ ' + ago(o.t)"></span>
                        <b class="money sp" style="text-align:right;font-size:20px" x-text="rp(o.total)"></b>
                    </div>
                    <button class="b p lg" style="width:100%" @click="openPayFor(o)">Bayar</button>
                </div>
            </template>
        </div>

        {{-- ========== BAR ========== --}}
        <div class="kds" x-show="tab==='bar'">
            <template x-for="col in [['new','Baru'],['proc','Diproses'],['done','Selesai']]" :key="col[0]">
                <section>
                    <h2>
                        <span x-text="col[1]"></span>
                        <span class="pill"
                            :class="col[0] === 'new' ? 'in' : col[0] === 'proc' ? 'wn' : 'okp'"
                            x-text="bar.filter(o=>o.st===col[0]).length"></span>
                    </h2>

                    <div class="tk-list">
                        <template x-if="!bar.filter(o=>o.st===col[0]).length">
                            <div class="em" style="padding:24px 8px">Kosong</div>
                        </template>

                        <template x-for="o in bar.filter(o=>o.st===col[0])" :key="o.uuid">
                            <div class="tk" :class="o.st" @click="o.st!=='done' && advanceBar(o)">
                                <div class="row">
                                    <span class="no n" x-text="o.no"></span>
                                    <span class="pill" :class="o.pay === 'paid' ? 'sol' : 'sw'"
                                        x-text="payLabel(o.pay)"></span>
                                    <span class="sp"></span>
                                    <b class="n" style="font-size:18px" x-text="minutesAgo(o.t) + ' mnt'"></b>
                                </div>
                                <div class="sm" style="margin-top:4px">
                                    <span x-text="o.who || '-'"></span> · <span x-text="o.type"></span>
                                </div>

                                <div class="items">
                                    <template x-for="(i, idx) in o.items" :key="idx">
                                        <div>
                                            <div><span x-text="i.q"></span>× <span x-text="i.n"></span></div>
                                            <div class="mod" x-show="i.mods?.length"
                                                x-text="i.mods?.map(m=>m.n).join(', ')"></div>
                                            <div class="mod" x-show="i.note"><i x-text="i.note"></i></div>
                                        </div>
                                    </template>
                                </div>

                                <div class="b lg" style="margin-top:12px;display:grid;place-items:center"
                                    x-show="o.st !== 'done'" :class="o.st === 'new' ? 'p' : 'ok'"
                                    x-text="o.st==='new'?'Mulai Proses':'Tandai Selesai'"></div>
                            </div>
                        </template>
                    </div>
                </section>
            </template>
        </div>
    </main>

    {{-- ========== LOADING ========== --}}
    <div x-show="loading" class="em">Memuat…</div>

    {{-- ========== MODAL MODIFIER ========== --}}
    <div class="sc" x-show="modal==='mod'" x-cloak>
        <template x-if="sh">
            <div class="md">
                <div class="row">
                    <h3 class="sp" style="margin:0" x-text="sh?.m.name"></h3>
                    <button class="b g" @click="modal=null;sh=null">✕</button>
                </div>
                <template x-for="g in sh?.gs" :key="g.id">
                    <div>
                        <h4 style="margin:16px 0 0">
                            <span x-text="g.name"></span>
                            <span class="pill" :class="g.req ? 'wn' : 'in'"
                                x-text="g.req?'Wajib':'Opsional'"></span>
                        </h4>
                        <template x-for="(o, i) in g.opts" :key="i">
                            <div class="opt" :class="sh.sel[g.id].includes(i) ? 'on' : ''"
                                @click="pickMod(g.id, i)">
                                <span style="font-size:22px"
                                    x-text="g.type==='single' ? (sh.sel[g.id].includes(i)?'◉':'○') : (sh.sel[g.id].includes(i)?'☑':'☐')"></span>
                                <span class="sp" x-text="o.n"></span>
                                <span class="money sm" x-text="o.p ? '+'+rp(o.p) : ''"></span>
                            </div>
                        </template>
                    </div>
                </template>
                <input class="fld" style="margin-top:16px" placeholder="Catatan item (opsional)"
                    x-model="sh.note">
                <div class="row" style="margin-top:16px">
                    <div class="st">
                        <button @click="sh.q = Math.max(1, sh.q-1)">−</button>
                        <span class="n" x-text="sh?.q"></span>
                        <button @click="sh.q++">+</button>
                    </div>
                    <button class="b p lg sp" :disabled="!modValid()" @click="addFromModal()">
                        Tambah ke pesanan · <span x-text="rp((sh.m.price + modExtra()) * sh.q)"></span>
                    </button>
                </div>
                <div class="sm" x-show="!modValid()">Pilih opsi wajib dulu.</div>
            </div>
        </template>
    </div>

    {{-- ========== MODAL PIN ========== --}}
    <div class="sc" x-show="modal==='pin'" x-cloak>
        <div class="md" x-show="pin">

            {{-- Tampilan setelah PIN benar --}}
            <div x-show="pin?.ok">
                <div style="text-align:center">
                    <div :style="`width:72px;height:72px;border-radius:50%;background:${pin?.ok?.color};color:#fff;display:grid;place-items:center;font-size:28px;font-weight:800;margin:0 auto 12px`"
                        x-text="(pin?.ok?.name || '').split(' ').map(x=>x[0]).slice(0,2).join('')"></div>
                    <h2 style="margin:0" x-text="pin?.ok?.name"></h2>
                    <p class="sm" x-text="pin?.sub"></p>
                </div>
                <button class="b p lg" style="width:100%" @click="pinConfirm()">Ya, lanjut</button>
                <button class="b g lg" style="width:100%;margin-top:10px"
                    @click="pin.ok=null; pin.buf=''; lastPin=null">Bukan saya</button>
            </div>

            {{-- Tampilan keypad --}}
            <div x-show="!pin?.ok">
                <h3 style="margin:0;font-size:22px" x-text="pin?.title"></h3>
                <div class="sm" x-text="pin?.sub"></div>
                <div class="dots">
                    <template x-for="i in [0,1,2,3]" :key="i">
                        <i :class="i < (pin?.buf?.length || 0) ? 'f' : ''"></i>
                    </template>
                </div>
                <div class="pad">
                    <template x-for="d in [1,2,3,4,5,6,7,8,9]" :key="d">
                        <button class="key" @click="pinPad(d)" x-text="d"></button>
                    </template>
                    <button class="b g" style="height:80px" @click="pinCancel()">Batal</button>
                    <button class="key" @click="pinPad(0)">0</button>
                    <button class="key" @click="pinBack()">⌫</button>
                </div>
            </div>

        </div>
    </div>

    {{-- ========== MODAL PEMBAYARAN ========== --}}
    <div class="sc" x-show="modal==='pay'" x-cloak>
        <div class="md w" x-show="pay">
            <div class="row">
                <h3 class="sp" style="margin:0">Pembayaran <span x-text="pay?.order.no"></span></h3>
                <button class="b g" @click="modal=null">✕</button>
            </div>
            <div class="sm" x-text="pay?.order.who + ' · ' + pay?.order.items.map(i=>i.q+'× '+i.n).join(', ')">
            </div>
            <div class="row" style="margin:8px 0">
                <span class="sp">Total</span>
                <b class="tot money" x-text="rp(pay?.order.total)"></b>
            </div>
            <div class="seg" style="margin:8px 0">
                <button class="mc" :class="pay?.m === 'tunai' ? 'on' : ''" @click="payMethod('tunai')">💵
                    Tunai</button>
                <button class="mc" :class="pay?.m === 'qris' ? 'on' : ''" x-show="setting.qris"
                    @click="payMethod('qris')">▦ QRIS</button>
                <button class="mc" :class="pay?.m === 'va' ? 'on' : ''" x-show="setting.vaon"
                    @click="payMethod('va')">🏦 VA BCA</button>
            </div>

            {{-- Tunai --}}
            <template x-if="pay?.m==='tunai'">
                <div>
                    <div class="seg" style="margin-bottom:8px">
                        <button class="b s lg" @click="payQuick(pay.order.total)">Uang Pas</button>
                        <button class="b s lg" @click="payQuick(50000)">Rp 50.000</button>
                        <button class="b s lg" @click="payQuick(100000)">Rp 100.000</button>
                    </div>
                    <label class="sm">Uang diterima</label>
                    <input class="fld money" type="number" min="0"
                        style="min-height:64px;font-size:30px;font-weight:800;text-align:right" x-model="pay.rec"
                        placeholder="0">
                    <div class="row" style="margin-top:10px">
                        <span class="sp">Kembalian</span>
                        <b class="money" style="font-size:32px" x-text="payChange()"></b>
                    </div>
                </div>
            </template>

            {{-- QRIS --}}
            <template x-if="pay?.m==='qris'">
                <div style="text-align:center">
                    <div class="qr"
                        style="background:#fff;padding:12px;display:grid;place-items:center;margin:12px auto;border-radius:12px">
                        <div style="font-size:64px">▦</div>
                    </div>
                    <span class="pill" :class="pay.qr ? 'sol' : 'in'"
                        x-text="pay.qr?'✔ Lunas':'⏱ Menunggu pembayaran'"></span>
                    <button class="b s lg" style="width:100%;margin-top:10px" x-show="!pay.qr"
                        @click="pay.qr=true">Simulasikan QRIS masuk</button>
                </div>
            </template>

            {{-- VA --}}
            <template x-if="pay?.m==='va'">
                <div>
                    <div class="md" style="background:var(--sk);box-shadow:none;margin-top:8px;padding:16px">
                        <div class="sm">Nomor Virtual Account BCA</div>
                        <div class="money" style="font-size:28px;font-weight:800;letter-spacing:1px"
                            x-text="setting.va + ' ' + pay.rnd"></div>
                        <button class="b g"
                            @click="navigator.clipboard?.writeText(setting.va + pay.rnd); toast('Nomor VA disalin')">Salin
                            nomor</button>
                        <ol class="sm" style="margin:8px 0 0;padding-left:18px">
                            <li>Buka m-BCA / KlikBCA → Transfer → BCA Virtual Account</li>
                            <li>Masukkan nomor VA di atas</li>
                            <li>Pastikan nominal <span x-text="rp(pay?.order.total)"></span> lalu konfirmasi</li>
                        </ol>
                    </div>
                    <div style="text-align:center;margin-top:10px">
                        <span class="pill" :class="pay.va ? 'sol' : 'in'"
                            x-text="pay.va?'✔ Terverifikasi':'⏱ Menunggu verifikasi'"></span>
                    </div>
                    <button class="b s lg" style="width:100%;margin-top:10px" x-show="!pay.va"
                        @click="pay.va=true">Tandai VA sudah masuk (simulasi)</button>
                </div>
            </template>

            <button class="ok b xl" style="width:100%;margin-top:14px"
                :disabled="(pay?.m === 'tunai' && (+pay.rec || 0) < pay.order.total) || (pay?.m==='qris' && !pay.qr) ||
                (pay?.m==='va' && !pay.va)"
                @click="paySubmit()">Terima Pembayaran</button>
        </div>
    </div>

    {{-- ========== TOAST ========== --}}
    <div id="t" :style="`display:${toastMsg?'block':'none'}`" x-text="toastMsg"></div>
</body>

</html>


// view/kasir/partials/cart
{{-- Isi keranjang: dipakai di aside (desktop) & bottom sheet (mobile) --}}
<div class="row" style="margin-bottom:6px">
    <button class="b g" style="color:var(--bad)" x-show="cart.length" @click="clearCart()">Hapus Semua</button>
</div>

<div class="seg">
    <button class="b" :class="type === 'Dine-in' ? 'p' : 'g'" @click="type='Dine-in'">Dine-in</button>
    <button class="b" :class="type === 'Takeaway' ? 'p' : 'g'" @click="type='Takeaway'">Takeaway</button>
</div>

<input class="fld" placeholder="Nama atau meja (wajib untuk bayar nanti)" x-model="who">

<div class="list">
    <template x-if="!cart.length">
        <div class="em">Belum ada pesanan<br>Tap menu untuk mulai.</div>
    </template>
    <template x-for="(i, x) in cart" :key="i.k">
        <div class="it">
            <div class="row">
                <b class="sp" x-text="i.n"></b>
                <b class="money" x-text="rp((i.p + (i.mods?.reduce((a,m)=>a+(m.p||0),0)||0)) * i.q)"></b>
            </div>
            <div class="sm" x-show="i.mods?.length" x-text="i.mods?.map(m=>m.n).join(', ')"></div>
            <div class="sm" x-show="i.note"><i x-text="i.note"></i></div>
            <div class="st" style="margin-top:6px">
                <button @click="qty(i, -1)" x-text="i.q===1?'🗑':'−'"></button>
                <span class="n" x-text="i.q"></span>
                <button @click="qty(i, 1)">+</button>
            </div>
        </div>
    </template>
</div>

<div class="row sm" x-show="setting.tax>0">
    <span class="sp">Pajak <span x-text="setting.tax"></span>%</span>
    <span class="money" x-text="rp(taxAmount)"></span>
</div>
<div class="row">
    <span class="sp">Total</span>
    <span class="tot money" x-text="rp(total)"></span>
</div>

<button class="b p xl" style="width:100%" :disabled="!cart.length" @click="saveOrder(true)">
    Bayar Sekarang · <span x-text="rp(total)"></span>
</button>
<button class="b s lg" style="width:100%;margin-top:10px" :disabled="!cart.length || !who.trim()"
    @click="saveOrder(false)">
    Simpan (Bayar Nanti)
</button>
<div class="sm" style="margin-top:6px" x-show="cart.length && !who.trim()">
    Isi nama atau meja dulu untuk bayar nanti.
</div>


// kasir.js
// State & aksi layar kasir. Semua data dari API /kasir/api/*
import Swal from "sweetalert2";

const rp = (n) => "Rp " + Math.round(n || 0).toLocaleString("id-ID");

export function kasirApp() {
    return {
        // ===== state =====
        loading: true,
        tab: "order", // order | unpaid | bar
        cats: [],
        menus: [],
        setting: { tax: 0, qris: true, vaon: true, va: "8077" },
        cat: 0,
        q: "",
        cart: [],
        cartOpen: false,
        type: "Dine-in",
        who: "",
        unpaid: [],
        bar: [],
        modal: null, // 'mod' | 'pay' | 'pin' | null
        pin: {
            buf: "",
            fail: 0,
            lockUntil: 0,
            title: "",
            sub: "",
            cb: null,
            ok: null,
        },
        sh: null, // state modifier sheet
        pay: null, // state payment modal
        toastMsg: "",
        toastTimer: null,

        // ===== init =====
        async init() {
            await this.loadCatalog();
            await this.refreshSide();
            setInterval(() => {
                if (!document.hidden && !this.modal) this.refreshSide();
            }, 15000);
        },

        async api(url, method = "GET", body = null) {
            try {
                const { data } = await window.axios({
                    url,
                    method,
                    data: body,
                });
                return data;
            } catch (e) {
                const msg = e.response?.data?.message || "Terjadi kesalahan.";
                this.toast(msg);
                throw e;
            }
        },

        async loadCatalog() {
            const r = await this.api("/kasir/api/catalog");
            this.cats = r.data.cats;
            this.menus = r.data.menus;
            this.setting = r.data.setting;
            this.loading = false;
        },

        async refreshSide() {
            if (this.refreshing) return;
            this.refreshing = true;
            try {
                const [u, b] = await Promise.all([
                    this.api("/kasir/api/unpaid").catch(() => null),
                    this.api("/kasir/api/bar").catch(() => null),
                ]);
                if (u) this.unpaid = u.data;
                if (b) this.bar = b.data;
            } finally {
                this.refreshing = false;
            }
        },

        // ===== util =====
        rp,
        esc(s) {
            return String(s ?? "").replace(
                /[&<>"]/g,
                (c) =>
                    ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[
                        c
                    ],
            );
        },
        toast(m) {
            this.toastMsg = m;
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => (this.toastMsg = ""), 3000);
        },
        ago(ms) {
            const m = Math.floor((Date.now() - ms) / 60000);
            return m < 1
                ? "baru saja"
                : m < 60
                  ? m + " menit"
                  : Math.floor(m / 60) + " jam " + (m % 60) + " menit";
        },

        // ===== menu & keranjang =====
        get filteredMenus() {
            const q = this.q.toLowerCase();
            return this.menus.filter(
                (m) =>
                    (!this.cat || m.cat === this.cat) &&
                    m.name.toLowerCase().includes(q),
            );
        },
        get menuCount() {
            const c = {};
            this.cart.forEach((i) => (c[i.mid] = (c[i.mid] || 0) + i.q));
            return c;
        },
        get subtotal() {
            return this.cart.reduce(
                (a, i) =>
                    a +
                    (i.p + (i.mods?.reduce((x, m) => x + (m.p || 0), 0) || 0)) *
                        i.q,
                0,
            );
        },
        get taxAmount() {
            return Math.round((this.subtotal * (this.setting.tax || 0)) / 100);
        },
        get total() {
            return this.subtotal + this.taxAmount;
        },

        tapMenu(m) {
            if (!m.on) return this.toast("Menu ini sedang habis");
            if (!m.mods?.length) return this.putItem(m, [], "", 1);
            this.sh = {
                m,
                gs: m.mods,
                sel: Object.fromEntries(
                    m.mods.map((g) => [
                        g.id,
                        g.type === "single" && g.req ? [0] : [],
                    ]),
                ),
                q: 1,
                note: "",
            };
            this.modal = "mod";
        },
        pickMod(gid, idx) {
            const g = this.sh.gs.find((x) => x.id === gid);
            const s = this.sh.sel[gid];
            const k = s.indexOf(idx);
            if (g.type === "single") this.sh.sel[gid] = [idx];
            else k < 0 ? s.push(idx) : s.splice(k, 1);
        },
        modValid() {
            return this.sh?.gs.every((g) => !g.req || this.sh.sel[g.id].length);
        },
        modExtra() {
            return this.sh
                ? this.sh.gs.reduce(
                      (a, g) =>
                          a +
                          this.sh.sel[g.id].reduce(
                              (x, i) => x + (g.opts[i].p || 0),
                              0,
                          ),
                      0,
                  )
                : 0;
        },
        addFromModal() {
            const { m, gs, sel, q, note } = this.sh;
            const mods = [];
            gs.forEach((g) =>
                sel[g.id].forEach((i) =>
                    mods.push({ n: g.opts[i].n, p: g.opts[i].p || 0 }),
                ),
            );
            this.putItem(m, mods, note, q);
            this.modal = null;
            this.sh = null;
        },
        putItem(m, mods, note, q) {
            const key =
                m.id +
                "|" +
                mods.map((x) => x.n).join(",") +
                "|" +
                (note || "");
            const found = this.cart.find((i) => i.k === key);
            if (found) found.q += q;
            else
                this.cart.push({
                    k: key,
                    mid: m.id,
                    n: m.name,
                    p: m.price,
                    mods,
                    note,
                    q,
                });
        },
        qty(i, d) {
            i.q += d;
            if (i.q < 1) this.cart.splice(this.cart.indexOf(i), 1);
        },
        clearCart() {
            Swal.fire({
                title: "Hapus semua item?",
                text: "Semua pesanan di keranjang akan dihapus.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Ya, hapus",
                cancelButtonText: "Batal",
            }).then((r) => {
                if (r.isConfirmed) this.cart = [];
            });
        },

        // ===== simpan order =====
        openPin(title, sub, cb, needRoles = null) {
            this.pin = {
                buf: "",
                fail: 0,
                lockUntil: 0,
                title,
                sub,
                cb,
                ok: null,
                needRoles,
            };
            this.modal = "pin";
        },
        pinPad(d) {
            if (
                this.pin.busy ||
                Date.now() < this.pin.lockUntil ||
                this.pin.buf.length >= 4
            )
                return;
            this.pin.buf += d;
            if (this.pin.buf.length === 4) this.verifyPin();
        },
        pinBack() {
            this.pin.buf = this.pin.buf.slice(0, -1);
        },
        async verifyPin() {
            try {
                const r = await this.api("/kasir/api/pin/verify", "POST", {
                    pin: this.pin.buf,
                });
                if (
                    this.pin.needRoles &&
                    !this.pin.needRoles.includes(r.data.role)
                ) {
                    throw {
                        response: {
                            data: { message: "PIN ini tidak punya izin." },
                        },
                    };
                }
                this.pin.ok = r.data;
                this.lastPin = this.pin.buf;
            } catch (e) {
                this.pin.buf = "";
                this.pin.fail++;
                if (this.pin.fail >= 5) {
                    this.pin.lockUntil = Date.now() + 60000;
                    this.pin.fail = 0;
                    this.toast("Terlalu banyak salah. Tunggu 60 detik.");
                }
            }
        },

        pinConfirm() {
            const cb = this.pin?.cb;
            const u = this.pin?.ok;
            this.modal = null;
            this.pin = {
                buf: "",
                fail: 0,
                lockUntil: 0,
                title: "",
                sub: "",
                cb: null,
                ok: null,
            };
            if (typeof cb === "function") cb(u);
        },

        pinCancel() {
            this.modal = null;
            this.pin = {
                buf: "",
                fail: 0,
                lockUntil: 0,
                title: "",
                sub: "",
                cb: null,
                ok: null,
            };
        },

        async saveOrder(payNow) {
            const who = this.who.trim();
            if (!this.cart.length) return;
            if (!payNow && !who)
                return this.toast("Isi nama atau meja dulu untuk bayar nanti.");

            this.openPin(
                "PIN pembuat order",
                "Order akan dikirim atas nama ini",
                async () => {
                    const payload = {
                        type: this.type,
                        who,
                        pin: this.lastPin,
                        items: this.cart.map((i) => ({
                            name: i.n,
                            price: i.p,
                            qty: i.q,
                            note: i.note || "",
                            mods: i.mods || [],
                        })),
                    };

                    try {
                        const r = await this.api(
                            payNow
                                ? "/kasir/api/orders/now"
                                : "/kasir/api/orders",
                            "POST",
                            payload,
                        );

                        if (!payNow) {
                            this.toast(`Order ${r.data.no} dikirim ke bar.`);
                            // Langsung tambahkan ke daftar unpaid agar tab Belum Bayar terisi
                            this.unpaid = [
                                ...this.unpaid,
                                {
                                    uuid: r.data.uuid,
                                    no: r.data.no,
                                    t: Date.now(),
                                    who,
                                    type: this.type,
                                    total: r.data.total,
                                    items: this.cart.map((i) => ({
                                        q: i.q,
                                        n: i.n,
                                    })),
                                },
                            ];
                            this.toast(`Order ${r.data.no} dikirim ke bar.`);
                            this.cart = [];
                            this.who = "";
                            this.cartOpen = false;
                            document.body.classList.remove("no-scroll");
                            this.tab = "unpaid";
                            await this.refreshSide();
                        } else {
                            this.pay = {
                                order: {
                                    uuid: r.data.uuid,
                                    no: r.data.no,
                                    total: r.data.total,
                                    items: r.data.items,
                                    who,
                                },
                                m: "tunai",
                                rec: "",
                                qr: false,
                                va: false,
                                rnd: String(
                                    Math.floor(Math.random() * 1e11),
                                ).padStart(11, "0"),
                            };
                            this.modal = "pay";
                        }
                    } catch (e) {
                        /* toast sudah dari api() */
                    }
                },
            );
        },

        openPayFor(o) {
            this.openPin(
                "PIN penerima pembayaran",
                "Pembayaran diterima oleh orang ini",
                () => {
                    this.pay = {
                        order: {
                            uuid: o.uuid,
                            no: o.no,
                            total: o.total,
                            items: o.items,
                            who: o.who,
                        },
                        m: "tunai",
                        rec: "",
                        qr: false,
                        va: false,
                        rnd: String(Math.floor(Math.random() * 1e11)).padStart(
                            11,
                            "0",
                        ),
                    };
                    this.modal = "pay";
                },
                ["kasir", "manager", "owner", "operator"],
            );
        },

        async paySubmit() {
            const p = this.pay;
            const body = { method: p.m, pin: this.lastPin };
            if (p.m === "tunai") body.cash = +p.rec || 0;
            try {
                const r = await this.api(
                    `/kasir/api/orders/${p.order.uuid}/pay`,
                    "POST",
                    body,
                );
                this.modal = null;
                Swal.fire({
                    icon: "success",
                    title: p.order.no,
                    html: `<b>Pembayaran lunas</b><br>${
                        p.m === "tunai"
                            ? `Kembalian <b>${this.rp(r.data.change)}</b><br>`
                            : ""
                    }Diterima oleh ${this.esc(r.data.by)}`,
                    confirmButtonText: "Order Baru",
                }).then(async () => {
                    this.pay = null;
                    this.cart = [];
                    this.who = "";
                    this.cartOpen = false;
                    document.body.classList.remove("no-scroll");
                    await this.refreshSide();
                });
            } catch (e) {
                /* toast */
            }
        },
        payMethod(m) {
            this.pay.m = m;
        },
        payQuick(n) {
            this.pay.rec = n;
        },
        payChange() {
            const p = this.pay;
            const rec = +p.rec || 0;
            const d = rec - p.order.total;
            return rec
                ? d >= 0
                    ? this.rp(d)
                    : "Uang kurang " + this.rp(-d)
                : "–";
        },

        // ===== bar =====
        async advanceBar(o) {
            const before = o.st;
            o.st = before === "new" ? "proc" : "done";
            if (o.st === "done") o.t_done = Date.now();
            try {
                await this.api(`/kasir/api/orders/${o.uuid}/bar`, "POST");
            } catch (e) {
                o.st = before;
            }
        },

        // ===== helpers utk UI =====
        statusLabel(st) {
            return { new: "Baru", proc: "Diproses", done: "Selesai" }[st];
        },
        statusColor(st) {
            return { new: "in", proc: "wn", done: "okp" }[st];
        },
        payLabel(p) {
            return p === "paid" ? "Lunas" : "Belum Bayar";
        },
        payColor(p) {
            return p === "paid" ? "sol" : "sw";
        },
        minutesAgo(ms) {
            return Math.floor((Date.now() - ms) / 60000);
        },
    };
}
