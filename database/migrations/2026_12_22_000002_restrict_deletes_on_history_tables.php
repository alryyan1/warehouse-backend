<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock movements and requisitions are history: deleting a warehouse, user or department
 * must never silently wipe them. Switch those foreign keys from CASCADE to RESTRICT so the
 * database refuses such a delete even if a controller check is ever missed.
 */
return new class extends Migration
{
    private const KEYS = [
        'stock_movements' => [
            'warehouse_id' => 'warehouses',
            'to_warehouse_id' => 'warehouses',
            'user_id' => 'users',
        ],
        'requisitions' => [
            'department_id' => 'departments',
            'warehouse_id' => 'warehouses',
            'requested_by' => 'users',
        ],
    ];

    public function up(): void
    {
        $this->rebuild(fn ($foreign) => $foreign->restrictOnDelete());
    }

    public function down(): void
    {
        $this->rebuild(fn ($foreign) => $foreign->cascadeOnDelete());
    }

    private function rebuild(callable $onDelete): void
    {
        foreach (self::KEYS as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns, $onDelete) {
                foreach ($columns as $column => $references) {
                    $table->dropForeign([$column]);
                    $onDelete($table->foreign($column)->references('id')->on($references));
                }
            });
        }
    }
};
