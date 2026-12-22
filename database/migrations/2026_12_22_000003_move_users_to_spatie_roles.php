<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Replaces the fixed admin/staff roles with Spatie roles and permissions.
 *
 * `users.role` stays as the user's single role name (mirrored into Spatie's tables by the
 * User model), so it becomes a string instead of an admin/staff enum. Existing staff are
 * mapped by what they were used for: staff linked to a department become department_staff,
 * the rest (warehouse staff) become storekeeper.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 50)->default('department_staff')->change();
        });

        DB::table('users')->where('role', 'staff')->whereNotNull('department_id')->update(['role' => 'department_staff']);
        DB::table('users')->where('role', 'staff')->update(['role' => 'storekeeper']);

        Permissions::sync();
    }

    public function down(): void
    {
        DB::table('users')->where('role', '!=', 'admin')->update(['role' => 'staff']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'staff'])->default('staff')->change();
        });

        DB::table(config('permission.table_names.model_has_roles'))->delete();
        DB::table(config('permission.table_names.model_has_permissions'))->delete();
        Role::query()->delete();
        Permission::query()->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
