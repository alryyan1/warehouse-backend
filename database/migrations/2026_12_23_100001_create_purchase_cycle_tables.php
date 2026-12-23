<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase cycle: purchase request -> purchase order -> receipt.
 * A receipt is an ordinary purchase invoice linked to the order, so stock-in keeps
 * using the existing (tested) confirm logic.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            // pending, approved, rejected, ordered, cancelled
            $table->string('status', 20)->default('pending')->index();
            $table->date('needed_by')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_request_id')->nullable()->unique()->constrained()->restrictOnDelete();
            // draft, approved, partially_received, received, cancelled
            $table->string('status', 20)->default('draft')->index();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('subtotal', 12, 2);
            $table->unsignedInteger('received_quantity')->default(0);
            $table->timestamps();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('purchase_order_id')->nullable()->after('warehouse_id')->constrained()->restrictOnDelete();
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->foreignId('purchase_order_item_id')->nullable()->after('purchase_id')->constrained()->restrictOnDelete();
        });

        // Creates the new permissions (the admin role gets them automatically), then gives the
        // built-in roles sensible defaults. Roles edited since then keep their other permissions.
        Permissions::sync();
        Permissions::grant([
            'storekeeper' => ['purchase_requests.view', 'purchase_requests.create', 'purchase_orders.view'],
            'purchaser' => ['purchase_requests.view', 'purchase_orders.view', 'purchase_orders.create', 'purchases.view', 'purchases.create'],
            'auditor' => ['purchase_requests.view', 'purchase_orders.view'],
        ]);
    }

    public function down(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_order_item_id');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_order_id');
        });

        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('purchase_request_items');
        Schema::dropIfExists('purchase_requests');
    }
};
