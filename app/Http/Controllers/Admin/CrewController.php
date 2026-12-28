<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Pin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class CrewController extends Controller
{
    private const COLORS = [
        '#8F4612',
        '#1F6FB5',
        '#1E7D4F',
        '#6B5646',
        '#C73A2B',
        '#7A3E9D',
        '#0E7C86',
        '#D2823D',
    ];

    public function index(Request $request)
    {
        $showArchived = $request->boolean('archived');

        $users = User::when($showArchived, fn($q) => $q->onlyTrashed())
            ->orderByRaw("FIELD(role,'owner','manager','kasir','operator')")
            ->orderBy('name')
            ->get();

        return view('admin.users.index', [
            'users' => $users,
            'showArchived' => $showArchived,
        ]);
    }

    public function create()
    {
        return view('admin.users.form', [
            'user' => new User(['role' => 'kasir', 'is_active' => true]),
            'colors' => self::COLORS,
            'isEdit' => false,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $user = User::create([
            'outlet_id' => 1,
            'name' => $data['name'],
            'role' => $data['role'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'pin_hash'   => Hash::make($data['pin']),
            'pin_lookup' => Pin::lookup($data['pin']),
            'color' => $data['color'],
            'is_active' => $request->boolean('is_active'),
        ]);

        logActivity('Tambah Crew', $user->name . ' (' . $user->role . ')', null, null, null, [
            'name' => $user->name,
            'role' => $user->role,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'color' => $user->color,
        ]);
        return redirect()->route('admin.users.index')->with('ok', 'Crew tersimpan.');
    }

    public function edit(User $user)
    {
        return view('admin.users.form', [
            'user' => $user,
            'colors' => self::COLORS,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validateData($request, $user);
        $before = [
            'name' => $user->name,
            'role' => $user->role,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'color' => $user->color,
        ];

        $payload = [
            'name' => $data['name'],
            'role' => $data['role'],
            'email' => $data['email'],
            'color' => $data['color'],
            'is_active' => $request->boolean('is_active'),
        ];
        if (! empty($data['password'])) $payload['password'] = Hash::make($data['password']);

        if (! empty($data['pin'])) {
            $payload['pin_hash']   = Hash::make($data['pin']);
            $payload['pin_lookup'] = Pin::lookup($data['pin']);
        }

        $user->update($payload);

        $after = [
            'name' => $user->name,
            'role' => $user->role,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'color' => $user->color,
        ];
        if (! empty($data['pin'])) $after['pin_changed'] = true;
        if (! empty($data['password'])) $after['password_changed'] = true;

        logActivity('Ubah Crew', $user->name, null, null, $before, $after);
        return redirect()->route('admin.users.index')->with('ok', 'Crew diperbarui.');
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['name' => 'Tidak bisa mengarsipkan akun sendiri.']);
        }
        if ($user->role === 'owner' && User::where('role', 'owner')->where('is_active', true)->count() <= 1) {
            return back()->withErrors(['name' => 'Harus ada minimal satu Owner.']);
        }

        $user->delete();
        logActivity('Arsipkan Crew', $user->name);
        return redirect()->route('admin.users.index')->with('ok', 'Crew diarsipkan.');
    }

    public function restore($id)
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $user->restore();
        $dipakai = $user->pin_lookup && User::where('is_active', true)
            ->where('id', '!=', $user->id)->where('pin_lookup', $user->pin_lookup)->exists();
        if ($dipakai) {
            $user->forceFill(['pin_hash' => null, 'pin_lookup' => null])->save();
            return redirect()->route('admin.users.index', ['archived' => 1])
                ->with('ok', 'Crew dipulihkan. PIN lamanya sudah dipakai orang lain, atur PIN baru.');
        }
        logActivity('Pulihkan Crew', $user->name);
        return redirect()->route('admin.users.index', ['archived' => 1])->with('ok', 'Crew dipulihkan.');
    }

    /**
     * Validasi input crew.
     * Aturan PIN: 4 digit, tidak mudah ditebak, unik di antara crew aktif (selain dirinya).
     */
    private function validateData(Request $request, ?User $ignore = null): array
    {
        $isEdit = $ignore !== null;

        $rules = [
            'name' => [
                'required',
                'string',
                'max:60',
                Rule::unique('users', 'name')
                    ->where(fn($q) => $q->where('outlet_id', 1)->whereNull('deleted_at'))
                    ->ignore($ignore?->id),
            ],
            'role' => ['required', 'in:operator,kasir,manager,owner'],
            'email' => [
                'required',
                'email',
                'max:120',
                Rule::unique('users', 'email')->ignore($ignore?->id),
            ],
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_active' => ['nullable', 'boolean'],
            'password' => [$isEdit ? 'nullable' : 'required', 'string', 'min:6', 'max:100'],
            'pin' => [$isEdit ? 'nullable' : 'required', 'digits:4'],
        ];

        $messages = [
            'name.unique' => 'Nama sudah dipakai.',
            'email.unique' => 'Email sudah dipakai.',
            'pin.digits' => 'PIN harus 4 angka.',
            'password.min' => 'Password minimal 6 karakter.',
        ];

        $data = $request->validate($rules, $messages);

        // PIN tidak boleh mudah ditebak
        if (! empty($data['pin'])) {
            if (in_array($data['pin'], ['0000', '1111', '1234', '4321', '2222', '3333'], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'pin' => 'PIN terlalu mudah ditebak. Pilih kombinasi lain.',
                ]);
            }

            // Cek bentrok PIN dengan crew lain (aktif)
            $bentrok = User::where('is_active', true)
                ->when($ignore, fn($q) => $q->where('id', '!=', $ignore->id))
                ->where('pin_lookup', Pin::lookup($data['pin']))
                ->exists();

            // Sementara: crew lama yang belum punya pin_lookup dicek dengan cara lama
            if (! $bentrok) {
                $legacy = User::where('is_active', true)->whereNull('pin_lookup')->whereNotNull('pin_hash')
                    ->when($ignore, fn($q) => $q->where('id', '!=', $ignore->id))->get();
                foreach ($legacy as $u) {
                    if (Hash::check($data['pin'], $u->pin_hash)) {
                        $bentrok = true;
                        break;
                    }
                }
            }

            if ($bentrok) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'pin' => 'PIN ini sudah dipakai crew lain.',
                ]);
            }
        } else {
            unset($data['pin']);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        return $data;
    }
}
