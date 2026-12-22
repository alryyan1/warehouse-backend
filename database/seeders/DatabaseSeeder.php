<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::create([
            'name' => 'مدير النظام',
            'username' => 'admin',
            'password' => 'password',
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'موظف مخزن',
            'username' => 'staff',
            'password' => 'password',
            'role' => 'staff',
        ]);

        $main = Warehouse::create(['name' => 'المخزن الرئيسي', 'location' => 'المقر الرئيسي']);
        $branch = Warehouse::create(['name' => 'مخزن الفرع', 'location' => 'الفرع']);

        $items = [
            ['name' => 'كرتون مياه (Water Carton)', 'unit' => 'كرتون', 'cost_price' => 15],
            ['name' => 'زيت طبخ 1 لتر (Cooking Oil 1L)', 'unit' => 'قطعة', 'cost_price' => 8],
            ['name' => 'أرز 5 كجم (Rice 5kg)', 'unit' => 'كيس', 'cost_price' => 25],
        ];

        foreach ($items as $itemData) {
            $item = Item::create($itemData);

            $item->stocks()->create(['warehouse_id' => $main->id, 'quantity' => 50]);
            $item->stocks()->create(['warehouse_id' => $branch->id, 'quantity' => 5]);
        }

        $this->call(LabConsumablesSeeder::class);
        $this->call(LabItemsSeeder::class);
    }
}
