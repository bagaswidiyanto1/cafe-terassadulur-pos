<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class ModifierController extends Controller
{
    public function index(Request $request)
    {
        $showArchived = $request->boolean('archived');

        $groups = ModifierGroup::when($showArchived, fn($q) => $q->onlyTrashed())
            ->with('modifiers')
            ->orderBy('name')
            ->get();

        return view('admin.modifiers.index', [
            'groups' => $groups,
            'showArchived' => $showArchived,
        ]);
    }

    public function create()
    {
        return view('admin.modifiers.form', ['group' => new ModifierGroup()]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        DB::transaction(function () use ($data, &$group) {
            $group = ModifierGroup::create([
                'outlet_id' => 1,
                'name' => $data['name'],
                'type' => $data['type'],
                'required' => $data['required'] ? 1 : 0,
            ]);
            foreach ($data['options'] as $o) {
                Modifier::create([
                    'modifier_group_id' => $group->id,
                    'name' => $o['name'],
                    'price' => $o['price'],
                ]);
            }
        });

        logActivity('Tambah Grup', $group->name, null, null, null, [
            'name' => $group->name,
            'type' => $group->type,
            'required' => (bool) $group->required,
            'options' => $data['options'],
        ]);
        return redirect()->route('admin.modifiers.index')->with('ok', 'Grup modifier tersimpan.');
    }

    public function edit(ModifierGroup $modifier)
    {
        $modifier->load('modifiers');
        return view('admin.modifiers.form', ['group' => $modifier]);
    }

    public function update(Request $request, ModifierGroup $modifier)
    {
        $data = $this->validateData($request, $modifier->id);
        $before = [
            'name' => $modifier->name,
            'type' => $modifier->type,
            'required' => (bool) $modifier->required,
            'options' => $modifier->modifiers->map(fn($m) => ['name' => $m->name, 'price' => $m->price])->all(),
        ];

        DB::transaction(function () use ($modifier, $data) {
            $modifier->update([
                'name' => $data['name'],
                'type' => $data['type'],
                'required' => $data['required'] ? 1 : 0,
            ]);
            $modifier->modifiers()->delete();
            foreach ($data['options'] as $o) {
                Modifier::create([
                    'modifier_group_id' => $modifier->id,
                    'name' => $o['name'],
                    'price' => $o['price'],
                ]);
            }
        });

        $modifier->load('modifiers');
        logActivity('Ubah Grup', $modifier->name, null, null, $before, [
            'name' => $modifier->name,
            'type' => $modifier->type,
            'required' => (bool) $modifier->required,
            'options' => $modifier->modifiers->map(fn($m) => ['name' => $m->name, 'price' => $m->price])->all(),
        ]);

        return redirect()->route('admin.modifiers.index')->with('ok', 'Grup modifier diperbarui.');
    }

    public function destroy(ModifierGroup $modifier)
    {
        $modifier->delete();
        logActivity('Arsipkan Grup', $modifier->name);
        return redirect()->route('admin.modifiers.index')->with('ok', 'Grup modifier diarsipkan.');
    }

    public function restore($id)
    {
        $g = ModifierGroup::onlyTrashed()->findOrFail($id);
        $g->restore();
        logActivity('Pulihkan Grup', $g->name);
        return redirect()->route('admin.modifiers.index', ['archived' => 1])->with('ok', 'Grup modifier dipulihkan.');
    }

    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('modifier_groups', 'name')
                    ->where(fn($q) => $q->where('outlet_id', 1)->whereNull('deleted_at'))
                    ->ignore($ignoreId),
            ],
            'type' => ['required', 'in:single,multi'],
            'required' => ['nullable', 'boolean'],
            'options_text' => ['required', 'string'],
        ], [
            'name.unique' => 'Nama grup sudah dipakai.',
        ]);

        // Parse options_text: satu per baris "Nama:Harga"
        $lines = preg_split('/\r\n|\r|\n/', $data['options_text']);
        $options = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $parts = explode(':', $line, 2);
            $name = trim($parts[0]);
            $price = isset($parts[1]) ? (int) preg_replace('/\D/', '', $parts[1]) : 0;
            if ($name === '') continue;
            $options[] = ['name' => $name, 'price' => max(0, $price)];
        }
        if (! $options) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'options_text' => 'Isi minimal satu opsi, contoh: Reguler:0',
            ]);
        }

        $data['options'] = $options;
        $data['required'] = ! empty($data['required']);
        return $data;
    }
}
