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
            'role' => 'storekeeper',
        ]);

        // WithoutModelEvents skips the User hook that assigns Spatie roles, so sync them here.
        $this->call(RolesAndPermissionsSeeder::class);

        $main = Warehouse::create(['name' => 'المخزن الرئيسي', 'location' => 'المقر الرئيسي']);
        $branch = Warehouse::create(['name' => 'مخزن الفرع', 'location' => 'الفرع']);

   
        // $this->call(LabConsumablesSeeder::class);
        $this->call(LabItemsSeeder::class);
    }
}
