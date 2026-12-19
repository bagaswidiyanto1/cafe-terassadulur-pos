<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $showArchived = $request->boolean('archived');

        $cats = Category::when($showArchived, fn($q) => $q->onlyTrashed())
            ->orderBy('name')
            ->withCount(['menus' => fn($q) => $q->withoutTrashed()])
            ->get();

        return view('admin.categories.index', [
            'cats' => $cats,
            'showArchived' => $showArchived,
        ]);
    }

    public function create()
    {
        return view('admin.categories.form', ['cat' => new Category()]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $cat = Category::create(['outlet_id' => 1, 'name' => $data['name']]);

        logActivity(
            'Tambah Kategori',
            $cat->name,
            null,
            null,
            null,                                        // before
            ['id' => $cat->id, 'name' => $cat->name]     // after
        );

        return redirect()->route('admin.categories.index')->with('ok', 'Kategori tersimpan.');
    }

    public function edit(Category $category)
    {
        return view('admin.categories.form', ['cat' => $category]);
    }

    public function update(Request $request, Category $category)
    {
        $data = $this->validateData($request, $category->id);
        $before = ['name' => $category->name];
        $category->update(['name' => $data['name']]);
        $after = ['name' => $category->name];

        logActivity('Ubah Kategori', $category->name, null, null, $before, $after);
        return redirect()->route('admin.categories.index')->with('ok', 'Kategori diperbarui.');
    }

    public function destroy(Category $category)
    {
        if ($category->menus()->withoutTrashed()->exists()) {
            return back()->withErrors(['name' => 'Kategori masih berisi menu. Pindahkan dulu.']);
        }
        $before = ['name' => $category->name];
        $category->delete();
        logActivity('Arsipkan Kategori', $category->name, null, null, $before, ['deleted_at' => $category->deleted_at?->toDateTimeString()]);
        return redirect()->route('admin.categories.index')->with('ok', 'Kategori diarsipkan.');
    }

    public function restore($id)
    {
        $cat = Category::onlyTrashed()->findOrFail($id);
        $before = ['deleted_at' => $cat->deleted_at?->toDateTimeString()];
        $cat->restore();
        logActivity('Pulihkan Kategori', $cat->name, null, null, $before, ['name' => $cat->name, 'deleted_at' => null]);
        return redirect()->route('admin.categories.index', ['archived' => 1])->with('ok', 'Kategori dipulihkan.');
    }


    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('categories', 'name')
                    ->where(fn($q) => $q->where('outlet_id', 1)->whereNull('deleted_at'))
                    ->ignore($ignoreId),
            ],
        ], [
            'name.unique' => 'Nama kategori sudah dipakai.',
        ]);
    }
}
