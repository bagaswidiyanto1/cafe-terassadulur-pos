<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Menu;
use App\Models\ModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MenuController extends Controller
{
    public function index(Request $request)
    {
        $showArchived = $request->boolean('archived');

        $menus = Menu::when($showArchived, fn($q) => $q->onlyTrashed())
            ->with('category:id,name')
            ->orderBy('name')
            ->get();

        return view('admin.menus.index', [
            'menus' => $menus,
            'showArchived' => $showArchived,
        ]);
    }

    public function create()
    {
        return view('admin.menus.form', [
            'menu' => new Menu(['is_active' => true]),
            'categories' => Category::orderBy('name')->get(),
            'modGroups' => ModifierGroup::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $menu = Menu::create([
            'outlet_id' => 1,
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'price' => $data['price'],
            'is_active' => $request->boolean('is_active'),
        ]);
        $menu->modifierGroups()->sync($data['modifier_groups'] ?? []);

        logActivity('Tambah Menu', $menu->name, null, null, null, [
            'name' => $menu->name,
            'category_id' => $menu->category_id,
            'price' => $menu->price,
            'is_active' => $menu->is_active,
            'modifier_groups' => $menu->modifierGroups->pluck('id')->all(),
        ]);
        return redirect()->route('admin.menus.index')->with('ok', 'Menu tersimpan.');
    }

    public function edit(Menu $menu)
    {
        return view('admin.menus.form', [
            'menu' => $menu,
            'categories' => Category::orderBy('name')->get(),
            'modGroups' => ModifierGroup::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Menu $menu)
    {
        $data = $this->validateData($request, $menu->id);
        $before = [
            'name' => $menu->name,
            'category_id' => $menu->category_id,
            'price' => $menu->price,
            'is_active' => $menu->is_active,
            'modifier_groups' => $menu->modifierGroups->pluck('id')->all(),
        ];

        $menu->update([
            'category_id' => $data['category_id'],
            'name' => $data['name'],
            'price' => $data['price'],
            'is_active' => $request->boolean('is_active'),
        ]);
        $menu->modifierGroups()->sync($data['modifier_groups'] ?? []);

        $after = [
            'name' => $menu->name,
            'category_id' => $menu->category_id,
            'price' => $menu->price,
            'is_active' => $menu->is_active,
            'modifier_groups' => $menu->modifierGroups()->pluck('modifier_group_id')->all(),
        ];
        logActivity('Ubah Menu', $menu->name, null, null, $before, $after);

        return redirect()->route('admin.menus.index')->with('ok', 'Menu diperbarui.');
    }

    public function destroy(Menu $menu)
    {
        $before = ['name' => $menu->name, 'is_active' => $menu->is_active];
        $menu->delete();
        logActivity('Arsipkan Menu', $menu->name, null, null, $before, ['deleted_at' => $menu->deleted_at?->toDateTimeString()]);
        return redirect()->route('admin.menus.index')->with('ok', 'Menu diarsipkan.');
    }

    public function restore($id)
    {
        $menu = Menu::onlyTrashed()->findOrFail($id);
        $before = ['deleted_at' => $menu->deleted_at?->toDateTimeString()];
        $menu->restore();
        logActivity('Pulihkan Menu', $menu->name, null, null, $before, ['name' => $menu->name, 'deleted_at' => null]);
        return redirect()->route('admin.menus.index', ['archived' => 1])->with('ok', 'Menu dipulihkan.');
    }

    public function toggle(string $uuid)
    {
        $menu = Menu::where('uuid', $uuid)->firstOrFail();
        $before = ['is_active' => $menu->is_active];
        $menu->update(['is_active' => ! $menu->is_active]);
        $after = ['is_active' => $menu->is_active];

        logActivity($menu->is_active ? 'Menu tersedia' : 'Menu ditandai habis', $menu->name, null, null, $before, $after);
        return response()->json(['ok' => true, 'data' => ['is_active' => $menu->is_active]]);
    }

    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('menus', 'name')
                    ->where(fn($q) => $q->where('outlet_id', 1)->whereNull('deleted_at'))
                    ->ignore($ignoreId),
            ],
            'category_id' => ['required', 'exists:categories,id'],
            'price' => ['required', 'integer', 'min:0', 'max:9999999'],
            'modifier_groups' => ['array'],
            'modifier_groups.*' => ['exists:modifier_groups,id'],
        ], [
            'name.unique' => 'Nama menu sudah dipakai.',
            'price.integer' => 'Harga harus angka bulat.',
        ]);
    }
}
