<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles become editable from the UI: each gets an Arabic display name, and the new
 * roles.manage permission is created (and given to the admin role) by the sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(config('permission.table_names.roles'), function (Blueprint $table) {
            $table->string('label')->nullable()->after('name');
        });

        Permissions::sync();
    }

    public function down(): void
    {
        Schema::table(config('permission.table_names.roles'), function (Blueprint $table) {
            $table->dropColumn('label');
        });

        Permissions::flushLabels();
    }
};
