<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Menu;
use App\Models\OutletSetting;

class CatalogController extends Controller
{
    public function index()
    {
        $outletId = 1; // single-outlet untuk sekarang; bisa dikembangkan multi-outlet
        $setting  = OutletSetting::where('outlet_id', $outletId)->first();

        $categories = Category::where('outlet_id', $outletId)
            ->orderBy('name')
            ->get(['id', 'name']);

        $menus = Menu::where('outlet_id', $outletId)
            ->with(['category:id,name', 'modifierGroups.modifiers'])
            ->orderBy('name')
            ->get()
            ->map(fn($m) => [
                'id'       => $m->id,
                'name'     => $m->name,
                'price'    => $m->price,
                'cat'      => $m->category_id,
                'cat_name' => $m->category?->name,
                'on'       => $m->is_active,
                'mods'     => $m->modifierGroups->map(fn($g) => [
                    'id'       => $g->id,
                    'name'     => $g->name,
                    'type'     => $g->type,
                    'req'      => $g->required,
                    'opts'     => $g->modifiers->map(fn($o) => [
                        'id' => $o->id,
                        'n' => $o->name,
                        'p' => $o->price,
                    ])->values(),
                ])->values(),
            ]);

        return response()->json([
            'ok' => true,
            'data' => [
                'outlet'   => ['id' => $outletId, 'name' => $setting?->outlet?->name ?? 'Cafe'],
                'setting'  => [
                    'tax'   => $setting?->tax_percent ?? 0,
                    'qris'  => (bool) ($setting?->qris_enabled ?? true),
                    'vaon'  => (bool) ($setting?->va_enabled ?? true),
                    'va'    => $setting?->va_prefix ?? '8077',
                ],
                'cats'     => $categories,
                'menus'    => $menus,
            ],
        ]);
    }
}
