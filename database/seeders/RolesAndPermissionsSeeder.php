<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;

/**
 * Re-syncs roles and permissions from App\Support\Permissions. Safe to run repeatedly:
 *   php artisan db:seed --class=RolesAndPermissionsSeeder --force
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        Permissions::sync();
    }
}
