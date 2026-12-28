<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OutletSetting;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    /** Daftar bill terbuka (unpaid). */
    public function unpaid()
    {
        $list = Order::where('payment_status', 'unpaid')
            ->with(['creator:id,name', 'items.modifiers'])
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
                    'note' => $i->note,
                    'mods' => $i->modifiers->map(fn($m) => ['n' => $m->name])->values(),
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
            'items'          => $this->resolveItems($request->items),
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
            'items'          => $this->resolveItems($request->items),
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

    /** Nama & harga diambil dari database, bukan dari browser. */
    private function resolveItems(array $items): array
    {
        $menus = Menu::where('outlet_id', 1)
            ->where('is_active', true)
            ->whereIn('id', array_column($items, 'menu_id'))
            ->with('modifierGroups.modifiers')
            ->get()
            ->keyBy('id');

        return array_map(function ($item) use ($menus) {
            $menu = $menus->get($item['menu_id']);
            if (! $menu) {
                $this->reject('Ada menu yang habis atau sudah dihapus. Muat ulang halaman.');
            }

            $ids = collect($item['mods'] ?? [])->pluck('id')->map(fn($id) => (int) $id)->unique();
            $chosen = collect();

            foreach ($menu->modifierGroups as $group) {
                $picked = $group->modifiers->whereIn('id', $ids->all());

                if ($group->required && $picked->isEmpty()) {
                    $this->reject("{$group->name} untuk {$menu->name} wajib dipilih.");
                }
                if ($group->type === 'single' && $picked->count() > 1) {
                    $this->reject("{$group->name} hanya boleh dipilih satu.");
                }
                $chosen = $chosen->concat($picked);
            }

            if ($chosen->count() !== $ids->count()) {
                $this->reject("Pilihan topping {$menu->name} sudah berubah. Muat ulang halaman.");
            }

            return [
                'name'      => $menu->name,
                'price'     => (int) $menu->price,
                'qty'       => (int) $item['qty'],
                'note'      => $item['note'] ?? null,
                'modifiers' => $chosen->map(fn($m) => ['name' => $m->name, 'price' => (int) $m->price])->values()->all(),
            ];
        }, $items);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }

    private function validatePayload(Request $request)
    {
        return Validator::make($request->all(), [
            'pin'              => ['required', 'digits:4'],
            'type'             => ['required', 'in:Dine-in,Takeaway'],
            'who'              => ['nullable', 'string', 'max:80'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.menu_id'  => ['required', 'integer'],
            'items.*.qty'      => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.note'     => ['nullable', 'string', 'max:200'],
            'items.*.mods'     => ['array'],
            'items.*.mods.*.id' => ['required', 'integer'],
        ]);
    }
}
