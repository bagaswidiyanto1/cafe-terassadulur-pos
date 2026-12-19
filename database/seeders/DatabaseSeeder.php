<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Outlet;
use App\Models\OutletSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $outlet = Outlet::create([
            'name' => 'Cafe Terassadulur',
            'address' => 'Jl. Contoh No. 1',
            'phone' => '0812-0000-0000',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        OutletSetting::create([
            'outlet_id'    => $outlet->id,
            'tax_percent'  => 0,
            'qris_enabled' => true,
            'va_enabled'   => true,
            'va_prefix'    => '8077',
        ]);

        // === Crew contoh ===
        $crew = [
            ['name' => 'Dimas Pratama', 'role' => 'owner',    'pin' => '7531', 'color' => '#6B5646', 'email' => 'admin@cafe.local'],
            ['name' => 'Citra Dewi',    'role' => 'manager',  'pin' => '8642', 'color' => '#1E7D4F', 'email' => 'citra@cafe.local'],
            ['name' => 'Ayu Lestari',   'role' => 'kasir',    'pin' => '2468', 'color' => '#8F4612', 'email' => 'ayu@cafe.local'],
            ['name' => 'Budi Santoso',  'role' => 'operator', 'pin' => '1357', 'color' => '#1F6FB5', 'email' => 'budi@cafe.local'],
        ];

        foreach ($crew as $c) {
            User::create([
                'outlet_id' => $outlet->id,
                'name'      => $c['name'],
                'color'     => $c['color'],
                'role'      => $c['role'],
                'email'     => $c['email'],
                'password'  => Hash::make('password'),
                'pin_hash'  => Hash::make($c['pin']),
                'is_active' => true,
            ]);
        }

        // === Kategori ===
        $kopi    = Category::create(['outlet_id' => $outlet->id, 'name' => 'Kopi']);
        $nonKopi = Category::create(['outlet_id' => $outlet->id, 'name' => 'Non-Kopi']);
        $makanan = Category::create(['outlet_id' => $outlet->id, 'name' => 'Makanan']);

        // === Modifier groups ===
        $ukuran = ModifierGroup::create(['outlet_id' => $outlet->id, 'name' => 'Ukuran', 'type' => 'single', 'required' => true]);
        Modifier::create(['modifier_group_id' => $ukuran->id, 'name' => 'Reguler', 'price' => 0]);
        Modifier::create(['modifier_group_id' => $ukuran->id, 'name' => 'Large', 'price' => 5000]);

        $gula = ModifierGroup::create(['outlet_id' => $outlet->id, 'name' => 'Gula', 'type' => 'single', 'required' => false]);
        Modifier::create(['modifier_group_id' => $gula->id, 'name' => 'Normal', 'price' => 0]);
        Modifier::create(['modifier_group_id' => $gula->id, 'name' => 'Less sugar', 'price' => 0]);
        Modifier::create(['modifier_group_id' => $gula->id, 'name' => 'No sugar', 'price' => 0]);

        $topping = ModifierGroup::create(['outlet_id' => $outlet->id, 'name' => 'Topping', 'type' => 'multi', 'required' => false]);
        Modifier::create(['modifier_group_id' => $topping->id, 'name' => 'Boba', 'price' => 4000]);
        Modifier::create(['modifier_group_id' => $topping->id, 'name' => 'Cream', 'price' => 3000]);

        // === Menu ===
        $menus = [
            [$kopi->id,    'Es Kopi Susu Aren',  22000, [$ukuran->id, $gula->id], true],
            [$kopi->id,    'Americano',          18000, [$ukuran->id], true],
            [$kopi->id,    'Latte Panas',        24000, [$ukuran->id, $gula->id], true],
            [$nonKopi->id, 'Matcha Latte',       26000, [$ukuran->id, $topping->id], true],
            [$nonKopi->id, 'Teh Tarik',          16000, [$gula->id], true],
            [$makanan->id, 'Roti Bakar Coklat',  20000, [], true],
            [$makanan->id, 'Kentang Goreng',     18000, [], true],
            [$makanan->id, 'Croissant',          22000, [], false],
        ];

        foreach ($menus as [$catId, $name, $price, $mods, $active]) {
            $menu = Menu::create([
                'outlet_id'   => $outlet->id,
                'category_id' => $catId,
                'name'        => $name,
                'price'       => $price,
                'is_active'   => $active,
            ]);
            $menu->modifierGroups()->sync($mods);
        }
    }
}
