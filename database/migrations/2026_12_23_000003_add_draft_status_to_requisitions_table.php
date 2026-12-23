<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // A requisition now starts as a 'draft' the department can freely add/remove items
        // on; it only becomes 'pending' (visible to the warehouse manager for review) once
        // the department explicitly submits it.
        DB::statement("ALTER TABLE requisitions MODIFY status ENUM('draft', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'draft'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('requisitions')->where('status', 'draft')->update(['status' => 'pending']);

        DB::statement("ALTER TABLE requisitions MODIFY status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending'");
    }
};
