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


<?php

use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Kasir\CatalogController;
use App\Http\Controllers\Kasir\OrderController as KasirOrderController;
use App\Http\Controllers\Kasir\PaymentController;
use App\Http\Controllers\Kasir\BarController;
use App\Http\Controllers\Kasir\PinController;

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\BillController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ModifierController;
use App\Http\Controllers\Admin\CrewController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\LogController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// ==== Root ====
Route::redirect('/', '/kasir');


// ==== Kasir ====
Route::view('/kasir', 'kasir.app')->name('kasir');

Route::prefix('kasir/api')->middleware(['web'])->group(function () {
    Route::get('/catalog', [CatalogController::class, 'index']);
    Route::get('/unpaid',  [KasirOrderController::class, 'unpaid']);
    Route::get('/bar',     [BarController::class, 'index']);

    Route::post('/orders',     [KasirOrderController::class, 'store']);
    Route::post('/orders/now', [KasirOrderController::class, 'storeAndPay']);

    Route::post('/orders/{order:uuid}/pay', [PaymentController::class, 'pay']);
    Route::post('/orders/{order:uuid}/bar', [BarController::class, 'advance']);

    Route::post('/pin/verify', [PinController::class, 'verify']);
});

// ==== Auth Admin ====
Route::get('/admin/login',  [AdminLoginController::class, 'show'])->name('admin.login');
Route::post('/admin/login', [AdminLoginController::class, 'login'])->middleware('throttle:10,1');
Route::post('/admin/logout', [AdminLoginController::class, 'logout'])->middleware('auth')->name('admin.logout');

// ==== Panel Admin ====
Route::prefix('admin')->middleware(['admin.only'])->name('admin.')->group(function () {
    Route::redirect('/', '/admin/dashboard');
    Route::get('/dashboard',      [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');

    Route::get('/reports',      [ReportController::class, 'index'])->name('reports');
    Route::get('/reports/data', [ReportController::class, 'data'])->name('reports.data');

    Route::get('/orders',                   [AdminOrderController::class, 'index'])->name('orders');
    Route::get('/orders/datatable',         [AdminOrderController::class, 'datatable'])->name('orders.dt');
    Route::get('/orders/{order:uuid}',      [AdminOrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order:uuid}/close', [AdminOrderController::class, 'close'])->name('orders.close');

    Route::get('/bills', [BillController::class, 'index'])->name('bills');

    Route::resource('menus', MenuController::class)->except(['show'])->names('menus');
    Route::post('/menus/{menu:uuid}/restore', [MenuController::class, 'restore'])->name('menus.restore');
    Route::post('/menus/{menu:uuid}/toggle',  [MenuController::class, 'toggle'])->name('menus.toggle');

    Route::resource('categories', CategoryController::class)->except(['show'])->names('categories');
    Route::post('/categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');

    Route::resource('modifiers', ModifierController::class)->except(['show'])->names('modifiers');
    Route::post('/modifiers/{modifier}/restore', [ModifierController::class, 'restore'])->name('modifiers.restore');

    Route::resource('users', CrewController::class)->except(['show'])->names('users');
    Route::post('/users/{user}/restore', [CrewController::class, 'restore'])->name('users.restore');

    Route::get('/settings',  [SettingController::class, 'index'])->name('settings');
    Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
    Route::post('/settings/sample',        [SettingController::class, 'generateSample'])->name('settings.sample');
    Route::post('/settings/sample/delete', [SettingController::class, 'deleteSample'])->name('settings.sample.delete');

    Route::get('/logs',          [LogController::class, 'index'])->name('logs');
    Route::get('/logs/datatable', [LogController::class, 'datatable'])->name('logs.dt');
});



[x-cloak] { display: none !important; }

:root,
[data-theme="light"] {
  --pg: #FAF6F0; --cd: #fff; --sk: #F3ECE2; --bd: #E6DCCD; --bs: #CDBDA7;
  --tx: #2A1E16; --ts: #66564A; --tc: #7A6B5F; --on: #fff;
  --pr: #AD5A18; --ph: #8F4612; --ps: #FBF3EA; --hl: #F2B134;
  --ok: #1E7D4F; --okb: #E3F4EA; --wn: #B45309; --wnb: #FEF0D6;
  --bad: #C73A2B; --badb: #FDE6E2; --in: #1F6FB5; --inb: #E1EEF9;
  --s1: 0 1px 2px rgba(58,36,18,.08);
  --s3: 0 12px 32px rgba(58,36,18,.18);
  --sc: rgba(26,17,10,.55);
  --fr: #8F4612;
}

[data-theme="dark"] {
  --pg: #17110C; --cd: #231A13; --sk: #120D09; --bd: #43342A; --bs: #5C493B;
  --tx: #F6EEE4; --ts: #C9B9A8; --tc: #A8977F; --on: #1A110A;
  --pr: #D2823D; --ph: #DFA467; --ps: #3A2616; --hl: #F2B134;
  --ok: #4CC28A; --okb: #12301F; --wn: #F2B134; --wnb: #3A2A0C;
  --bad: #FF8070; --badb: #3E1814; --in: #6DB3EE; --inb: #12283B;
  --s1: 0 1px 2px rgba(0,0,0,.4);
  --s3: 0 12px 32px rgba(0,0,0,.6);
  --sc: rgba(0,0,0,.65);
  --fr: #EBC79B;
}

* { box-sizing: border-box; }

body {
  margin: 0;
  background: var(--pg);
  color: var(--tx);
  font: 400 16px/1.5 "Plus Jakarta Sans", Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
}

button, input { font: inherit; color: inherit; }
.n, .money { font-variant-numeric: tabular-nums; }
:focus-visible { outline: 3px solid var(--fr); outline-offset: 2px; }

/* ===== HEADER ===== */
header {
  height: 64px;
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 0 16px;
  background: #1A110A;
  color: #F6EEE4;
  position: sticky;
  top: 0;
  z-index: 5;
}
header b { font-size: 20px; font-weight: 800; margin-right: auto; }

.tab, .b {
  min-height: 48px;
  border-radius: 12px;
  border: 1px solid transparent;
  font-weight: 700;
  font-size: 15px;
  cursor: pointer;
  padding: 0 12px;
  transition: transform .08s;
  display: flex;
  justify-content: center;
  align-items: center;
  
}
.tab { background: transparent; color: #E8DFD6; }
.tab.on {
  background: rgba(210,130,61,.25);
  color: #fff;
  box-shadow: inset 0 -3px #F2B134;
}
.b:active, .card:active, .key:active { transform: scale(.97); }

.p { background: var(--pr); color: var(--on); }
.p:hover { background: var(--ph); }
.s { background: var(--ps); border-color: var(--bs); color: var(--pr); }
.g { background: transparent; border-color: var(--bd); color: var(--ts); }
.ok { 
  background: #1E7D4F; 
  color: #fff; 
  display: flex;
  justify-content: center;
  align-items: center;
}
.d { background: #C73A2B; color: #fff; }
.b:disabled {
  background: var(--sk); color: var(--tc); border-color: var(--bd);
  cursor: not-allowed; transform: none;
}
.xl { min-height: 64px; font-size: 20px; }
.lg { min-height: 56px; }

.pill {
  display: inline-flex; align-items: center; gap: 6px;
  min-height: 28px; padding: 0 12px; border-radius: 99px;
  font-size: 14px; font-weight: 700;
}
.in { background: var(--inb); color: var(--in); }
.wn { background: var(--wnb); color: var(--wn); }
.okp { background: var(--okb); color: var(--ok); }
.bd { background: var(--badb); color: var(--bad); }
.sol { background: #1E7D4F; color: #fff; }
.sw { background: #B45309; color: #fff; }

/* ===== ORDER (default desktop) ===== */
.ord {
  display: grid;
  grid-template-columns: 112px 1fr 400px;
  height: calc(100vh - 64px);
}
.rail {
  background: var(--sk);
  padding: 12px 8px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  overflow: auto;
}
.chip {
  min-height: 56px;
  border-radius: 12px;
  border: 0;
  background: transparent;
  font-weight: 600;
  font-size: 14px;
  cursor: pointer;
  color: var(--ts);
}
.chip.on {
  background: var(--ps);
  color: var(--pr);
  box-shadow: inset 3px 0 var(--pr);
}
.mn { padding: 16px; overflow: auto; }
.mn input, .fld {
  width: 100%;
  min-height: 52px;
  border-radius: 12px;
  border: 1px solid var(--bd);
  background: var(--sk);
  padding: 0 14px;
}
.grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(168px, 1fr));
  gap: 12px;
  margin-top: 12px;
}
.card {
  position: relative;
  text-align: left;
  background: var(--cd);
  border: 1px solid var(--bd);
  border-radius: 16px;
  box-shadow: var(--s1);
  padding: 12px;
  cursor: pointer;
  min-height: 112px;
}
.card h4 { margin: 0 0 6px; font-size: 17px; line-height: 1.3; }
.card .pr { font-weight: 700; font-size: 18px; color: var(--pr); }
.card.off { opacity: .5; cursor: not-allowed; }
.cnt {
  position: absolute; top: 8px; right: 8px;
  background: var(--hl); color: #1A110A;
  border-radius: 99px; min-width: 28px; height: 28px;
  display: grid; place-items: center; font-weight: 800; font-size: 14px;
}
.cart {
  background: var(--cd);
  border-left: 1px solid var(--bd);
  padding: 16px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  overflow: auto;
}
.cart .list { flex: 1; min-height: 80px; overflow: auto; }

.row { display: flex; gap: 8px; align-items: center; }
.sp { flex: 1; }
.it { padding: 10px 0; border-bottom: 1px solid var(--bd); }
.sm { font-size: 14px; color: var(--ts); }

.st {
  display: inline-flex; align-items: center;
  border: 1px solid var(--bs); border-radius: 12px; overflow: hidden;
}
.st button {
  width: 48px; height: 48px; border: 0;
  background: var(--sk); font-size: 22px; cursor: pointer;
}
.st span { min-width: 36px; text-align: center; font-weight: 700; }

.tot { font-size: 36px; font-weight: 800; line-height: 1.1; }
.seg { display: flex; gap: 6px; }
.seg button { flex: 1; }

/* ===== MODAL & KEYPAD ===== */
.sc {
  position: fixed; inset: 0; background: var(--sc);
  display: grid; place-items: center; z-index: 100; padding: 12px;
}
.md {
  background: var(--cd); border-radius: 24px; box-shadow: var(--s3);
  padding: 24px; width: min(480px, 100%); max-height: 94vh; overflow: auto;
}
.md.w { width: min(560px, 100%); }

.key {
  height: 80px; border-radius: 20px;
  border: 1px solid var(--bd); background: var(--sk);
  font-size: 32px; font-weight: 700; cursor: pointer;
}
.pad {
  display: grid; grid-template-columns: repeat(3, 1fr);
  gap: 12px; margin-top: 12px;
}
.dots {
  display: flex; gap: 16px; justify-content: center; margin: 16px 0 4px;
}
.dots i {
  width: 20px; height: 20px; border-radius: 50%;
  border: 2px solid var(--bs);
}
.dots i.f { background: var(--pr); border-color: var(--pr); }
.shake { animation: sh .24s 2; }
@keyframes sh { 50% { transform: translateX(8px); } }

.opt {
  display: flex; align-items: center; gap: 12px;
  min-height: 56px; padding: 0 12px;
  border: 1px solid var(--bd); border-radius: 12px;
  margin-top: 8px; cursor: pointer;
}
.opt.on { background: var(--ps); border-color: var(--pr); }

/* ===== PAPAN BAR / KDS (default 3 kolom fixed) ===== */
.kds {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
  padding: 16px;
  height: calc(100vh - 64px);
  box-sizing: border-box;
}
.kds > section {
  display: flex;
  flex-direction: column;
  min-height: 0;
  background: var(--sk);
  border-radius: 16px;
  border: 1px solid var(--bd);
  padding: 12px;
}
.kds > section > h2 {
  margin: 0 0 8px;
  font-size: 18px;
  display: flex;
  align-items: center;
  gap: 8px;
  flex: none;
}
.kds > section > .tk-list {
  flex: 1;
  overflow-y: auto;
  padding-right: 4px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.tk {
  background: var(--cd);
  border: 2px solid var(--bd);
  border-radius: 16px;
  padding: 14px;
  cursor: pointer;
  flex: none;
}
.tk.new { border-color: var(--in); }
.tk.proc { border-color: var(--wn); }
.tk.done { border-color: var(--ok); cursor: default; opacity: .85; }
.no { font-size: 28px; font-weight: 800; line-height: 1; }

.tk .items {
  margin-top: 8px;
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 18px;
  font-weight: 700;
}
.tk .items .sm { font-weight: 500; color: var(--ts); font-size: 14px; }
.mod {
  border-left: 3px solid var(--hl);
  padding-left: 8px;
  font-size: 14px;
  font-weight: 600;
  color: var(--ts);
}

/* ===== BELUM BAYAR ===== */
.wrap {
  padding: 16px;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
  gap: 12px;
  align-content: start;
  max-height: calc(100vh - 64px);
  overflow-y: auto;
}
.bar { width: 6px; border-radius: 6px; }

/* ===== PEMBAYARAN ===== */
.mc {
  min-height: 96px;
  border: 2px solid var(--bd);
  background: var(--cd);
  border-radius: 16px;
  font-weight: 700;
  cursor: pointer;
  padding: 8px;
}
.mc.on { border-color: var(--pr); background: var(--ps); }
.qr {
  width: 240px; height: 240px; background: #fff;
  padding: 12px; border-radius: 12px; margin: 12px auto; display: block;
}

/* ===== TOAST & EMPTY ===== */
#t {
  position: fixed; bottom: 16px; left: 50%; transform: translateX(-50%);
  background: var(--tx); color: var(--pg);
  padding: 14px 20px; border-radius: 12px;
  z-index: 50; box-shadow: var(--s3);
  display: none; font-weight: 600;
}
.big {
  font-size: 64px; font-weight: 800;
  text-align: center; line-height: 1; color: var(--pr);
}
.em { text-align: center; color: var(--tc); padding: 40px 12px; }

/* =====================================================================
   TABLET & MOBILE
   Fokus utama: tablet lanskap (768px–1279px) tetap 3 kolom Bar & Order
   nyaman. Tablet portrait / mobile (≤767px) menumpuk 1 kolom.
   ===================================================================== */

/* Tablet lanskap: rail sedikit lebih ramping, keranjang sedikit lebih kecil
   tapi tetap tampil berdampingan agar kasir cepat. */
@media (max-width: 1279px) and (min-width: 768px) {
  .ord {
    grid-template-columns: 96px 1fr 340px;
  }
  .grid {
    grid-template-columns: repeat(auto-fill, minmax(148px, 1fr));
    gap: 10px;
  }
  .mn { padding: 12px; }
  .cart { padding: 12px; }
  .tot { font-size: 30px; }

  .kds {
    gap: 10px;
    padding: 10px;
  }
  .kds > section { padding: 10px; }
  .tk { padding: 12px; }
  .no { font-size: 24px; }
  .tk .items { font-size: 16px; }
  .key { height: 72px; font-size: 28px; }
}

/* Tablet portrait & mobile: tumpuk 1 kolom */
@media (max-width: 767px) {
  header {
    flex-wrap: wrap;
    height: auto;
    padding: 8px 12px;
  }
  header b { width: 100%; font-size: 18px; }

  /* Order */
  .ord {
    grid-template-columns: 1fr;
    height: auto;
  }
  .rail {
    flex-direction: row;
    overflow-x: auto;
    padding: 8px;
    gap: 6px;
  }
  .rail .chip {
    flex: none;
    min-height: 44px;
    padding: 0 14px;
  }
  .mn { padding: 12px; }
  .grid {
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 10px;
  }
  .card { min-height: 100px; padding: 10px; }
  .card h4 { font-size: 15px; }
  .cart {
    border-left: 0;
    border-top: 1px solid var(--bd);
    padding: 12px;
  }
  .tot { font-size: 28px; }

  /* Bar: 1 kolom vertikal, scroll halaman biasa */
  .kds {
    grid-template-columns: 1fr;
    height: auto;
    gap: 12px;
    padding: 12px;
  }
  .kds > section { max-height: none; }
  .kds > section > .tk-list {
    overflow: visible;
    max-height: none;
  }

  /* Belum Bayar */
  .wrap {
    max-height: none;
    overflow: visible;
    grid-template-columns: 1fr;
    padding: 12px;
  }

  /* Modal & keypad lebih pas di layar kecil */
  .md { padding: 18px; border-radius: 20px; }
  .key { height: 64px; font-size: 26px; }
  .mc { min-height: 80px; }
  .big { font-size: 48px; }
}

/* Tablet kecil / landscape pendek: pastikan tinggi papan bar tidak terlalu
   sempit saat address bar browser muncul. */
@media (max-height: 600px) and (min-width: 768px) {
  .kds { height: calc(100vh - 64px); }
  .ord { height: calc(100vh - 64px); }
}

@media (prefers-reduced-motion: reduce) {
  * { animation: none !important; transition: none !important; }
}

/* =====================================================================
   MOBILE CART BAR + BOTTOM SHEET  (hanya < 768px)
   ===================================================================== */
.cart-bar,
.cart-sheet-backdrop,
.cart-sheet {
  display: none;
}

@media (max-width: 767px) {
  /* Sembunyikan cart kolom kanan di mobile */
  .ord .cart {
    display: none;
  }

  /* Tambah ruang bawah agar konten tidak tertutup cart-bar */
  .ord {
    padding-bottom: 92px;
  }

  /* ===== FLOATING CART BAR ===== */
  .cart-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 15;
    padding: 10px 14px calc(10px + env(safe-area-inset-bottom, 0px));
    background: var(--cd);
    border-top: 1px solid var(--bd);
    box-shadow: 0 -6px 18px rgba(0, 0, 0, .25);
    color: var(--tx);
  }
  .cart-bar .cb-info {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
  }
  .cart-bar .cb-count {
    font-size: 13px;
    color: var(--ts);
    font-weight: 600;
  }
  .cart-bar .cb-total {
    font-size: 20px;
    font-weight: 800;
    line-height: 1.1;
  }
  .cart-bar .cb-btn {
    min-height: 52px;
    padding: 0 18px;
    border-radius: 14px;
    background: var(--pr);
    color: var(--on);
    font-weight: 800;
    font-size: 15px;
    border: 0;
    cursor: pointer;
    white-space: nowrap;
    display: flex;
    justify-content: center;
    align-items: center;
  }
  .cart-bar .cb-btn:disabled {
    background: var(--sk);
    color: var(--tc);
    cursor: not-allowed;
  }

  /* ===== BOTTOM SHEET ===== */
  .cart-sheet-backdrop {
    display: block;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, .55);
    z-index: 40;
    opacity: 0;
    transition: opacity .2s ease;
  }
  .cart-sheet-backdrop.open {
    opacity: 1;
  }

  .cart-sheet {
    display: flex;
    flex-direction: column;
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 45;
    background: var(--cd);
    color: var(--tx);
    border-radius: 22px 22px 0 0;
    box-shadow: 0 -12px 32px rgba(0, 0, 0, .45);
    max-height: 90vh;
    transform: translateY(100%);
    transition: transform .22s ease;
    padding-bottom: env(safe-area-inset-bottom, 0px);
  }
  .cart-sheet.open {
    transform: translateY(0);
  }

  .cart-sheet .cs-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 16px 10px;
    border-bottom: 1px solid var(--bd);
    flex: none;
  }
  .cart-sheet .cs-head h3 {
    margin: 0;
    font-size: 20px;
    font-weight: 800;
    flex: 1;
  }
  .cart-sheet .cs-body {
    flex: 1;
    overflow: auto;
    padding: 12px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  .cart-sheet .cs-foot {
    flex: none;
    padding: 12px 16px 14px;
    border-top: 1px solid var(--bd);
    background: var(--cd);
  }

  /* Saat sheet terbuka, kunci scroll body */
  body.no-scroll {
    overflow: hidden;
  }
}
