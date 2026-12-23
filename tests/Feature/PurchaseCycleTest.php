<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Stock;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Purchase request -> purchase order -> receipt.
 *
 * Needs MySQL/MariaDB, like BugHuntTest:
 *   DB_CONNECTION=mysql DB_DATABASE=warehouse_test php vendor/bin/phpunit tests/Feature/PurchaseCycleTest.php
 */
class PurchaseCycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $keeper;
    private User $purchaser;
    private Warehouse $wh;
    private Supplier $supplier;
    private Item $gloves;
    private Item $tubes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin');
        $this->keeper = $this->user('storekeeper');
        $this->purchaser = $this->user('purchaser');
        $this->wh = Warehouse::create(['name' => 'Main', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        $this->gloves = Item::create(['name' => 'Gloves', 'unit' => 'box', 'cost_price' => 1000]);
        $this->tubes = Item::create(['name' => 'Tubes', 'unit' => 'box', 'cost_price' => 2000]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => $role, 'password' => 'secret12', 'role' => $role]);
    }

    private function qty(Item $item): int
    {
        return (int) Stock::where('item_id', $item->id)->where('warehouse_id', $this->wh->id)->value('quantity');
    }

    private function approvedRequest(): array
    {
        Sanctum::actingAs($this->keeper);
        $pr = $this->postJson('/api/purchase-requests', [
            'warehouse_id' => $this->wh->id,
            'needed_by' => '2027-01-10',
            'items' => [
                ['item_id' => $this->gloves->id, 'quantity' => 10],
                ['item_id' => $this->tubes->id, 'quantity' => 5],
            ],
        ])->assertCreated()->assertJsonPath('status', 'pending')->json();

        $this->assertMatchesRegularExpression('/^PR-\d{5}$/', $pr['number']);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/purchase-requests/{$pr['id']}/approve")->assertOk()->assertJsonPath('status', 'approved');

        return $pr;
    }

    private function approvedOrder(?array $pr = null): array
    {
        Sanctum::actingAs($this->purchaser);
        $po = $this->postJson('/api/purchase-orders', [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->wh->id,
            'purchase_request_id' => $pr['id'] ?? null,
            'order_date' => '2026-12-23',
            'expected_date' => '2026-12-30',
            'items' => [
                ['item_id' => $this->gloves->id, 'quantity' => 10, 'unit_cost' => 1500],
                ['item_id' => $this->tubes->id, 'quantity' => 5, 'unit_cost' => 2500],
            ],
        ])->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('total_amount', '27500.00')
            ->json();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/purchase-orders/{$po['id']}/approve")->assertOk()->assertJsonPath('status', 'approved');

        return $po;
    }

    private function receive(array $po, int $status = 201): array
    {
        Sanctum::actingAs($this->keeper);

        return $this->postJson("/api/purchase-orders/{$po['id']}/receive")->assertStatus($status)->json();
    }

    public function test_full_cycle_with_partial_receipts(): void
    {
        $pr = $this->approvedRequest();
        $po = $this->approvedOrder($pr);
        $this->assertSame('ordered', PurchaseRequest::find($pr['id'])->status);

        // First delivery: 6 of 10 gloves (with batch), no tubes yet.
        $receipt = $this->receive($po);
        $this->assertSame($po['id'], $receipt['purchase_order_id']);
        $this->assertSame([10, 5], array_column($receipt['items'], 'quantity'));
        $this->assertSame('1500.00', $receipt['items'][0]['unit_cost'], 'Receipt uses the ordered price');

        [$glovesLine, $tubesLine] = $receipt['items'];
        $this->putJson("/api/purchases/{$receipt['id']}/items/{$glovesLine['id']}", [
            'item_id' => $this->gloves->id, 'quantity' => 6, 'unit_cost' => 1500,
            'batch_number' => 'B-1', 'expiry_date' => '2028-01-01',
        ])->assertOk();
        $this->deleteJson("/api/purchases/{$receipt['id']}/items/{$tubesLine['id']}")->assertOk();
        $this->postJson("/api/purchases/{$receipt['id']}/confirm")->assertOk()->assertJsonPath('status', 'confirmed');

        $this->assertSame(6, $this->qty($this->gloves));
        $this->assertSame(6, (int) StockBatch::where('item_id', $this->gloves->id)->where('batch_number', 'B-1')->value('quantity'));
        $order = PurchaseOrder::with('items')->find($po['id']);
        $this->assertSame('partially_received', $order->status);
        $this->assertSame([6, 0], $order->items->sortBy('id')->pluck('received_quantity')->all());

        // Second delivery: everything that is left.
        $second = $this->receive($po);
        $this->assertSame([4, 5], array_column($second['items'], 'quantity'));
        $this->postJson("/api/purchases/{$second['id']}/confirm")->assertOk();

        $this->assertSame(10, $this->qty($this->gloves));
        $this->assertSame(5, $this->qty($this->tubes));
        $this->assertSame('received', PurchaseOrder::find($po['id'])->status);

        $this->receive($po, 422);
    }

    public function test_receive_reuses_the_open_receipt(): void
    {
        $po = $this->approvedOrder();
        $first = $this->receive($po);
        $again = $this->receive($po, 200);

        $this->assertSame($first['id'], $again['id']);
        $this->assertSame(1, PurchaseOrder::find($po['id'])->receipts()->count());
    }

    public function test_cannot_receive_more_than_ordered(): void
    {
        $po = $this->approvedOrder();
        $receipt = $this->receive($po);
        $line = $receipt['items'][0];

        $this->putJson("/api/purchases/{$receipt['id']}/items/{$line['id']}", [
            'item_id' => $this->gloves->id, 'quantity' => 11, 'unit_cost' => 1500,
        ])->assertOk();

        $this->postJson("/api/purchases/{$receipt['id']}/confirm")
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $this->assertSame(0, $this->qty($this->gloves), 'A rejected receipt must not add stock');
        $this->assertSame('draft', \App\Models\Purchase::find($receipt['id'])->status);
    }

    public function test_receipt_lines_must_come_from_the_order(): void
    {
        $po = $this->approvedOrder();
        $receipt = $this->receive($po);
        $other = Item::create(['name' => 'Other', 'unit' => 'box']);

        $this->postJson("/api/purchases/{$receipt['id']}/items", ['item_id' => $other->id, 'quantity' => 1, 'unit_cost' => 1])
            ->assertStatus(422);
        $this->putJson("/api/purchases/{$receipt['id']}/items/{$receipt['items'][0]['id']}", [
            'item_id' => $other->id, 'quantity' => 1, 'unit_cost' => 1,
        ])->assertStatus(422);
    }

    public function test_order_status_rules(): void
    {
        Sanctum::actingAs($this->purchaser);
        $po = $this->postJson('/api/purchase-orders', [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'order_date' => '2026-12-23',
            'items' => [['item_id' => $this->gloves->id, 'quantity' => 1, 'unit_cost' => 1000]],
        ])->json();

        // Draft: editable, not receivable.
        $this->putJson("/api/purchase-orders/{$po['id']}", [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'order_date' => '2026-12-23',
            'items' => [['item_id' => $this->gloves->id, 'quantity' => 3, 'unit_cost' => 1000]],
        ])->assertOk()->assertJsonPath('total_amount', '3000.00')->assertJsonCount(1, 'items');
        $this->receive($po, 422);

        // Approved: no more edits.
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/purchase-orders/{$po['id']}/approve")->assertOk();
        $this->postJson("/api/purchase-orders/{$po['id']}/approve")->assertStatus(422);
        Sanctum::actingAs($this->purchaser);
        $this->putJson("/api/purchase-orders/{$po['id']}", [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'order_date' => '2026-12-23',
            'items' => [['item_id' => $this->gloves->id, 'quantity' => 99, 'unit_cost' => 1]],
        ])->assertStatus(422);

        $this->postJson('/api/purchase-orders', [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id,
            'order_date' => '2026-12-23', 'expected_date' => '2026-12-01',
            'items' => [['item_id' => $this->gloves->id, 'quantity' => 1, 'unit_cost' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('expected_date');
    }

    public function test_orders_from_requests(): void
    {
        Sanctum::actingAs($this->keeper);
        $pending = $this->postJson('/api/purchase-requests', [
            'warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->gloves->id, 'quantity' => 1]],
        ])->json();

        $order = fn ($prId) => $this->postJson('/api/purchase-orders', [
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_request_id' => $prId,
            'order_date' => '2026-12-23', 'items' => [['item_id' => $this->gloves->id, 'quantity' => 1, 'unit_cost' => 1]],
        ]);

        Sanctum::actingAs($this->purchaser);
        $order($pending['id'])->assertStatus(422)->assertJsonValidationErrors('purchase_request_id');

        $approved = $this->approvedRequest();
        Sanctum::actingAs($this->purchaser);
        $po = $order($approved['id'])->assertCreated()->json();
        $order($approved['id'])->assertStatus(422);

        // Cancelling an order before anything arrives frees the request for a new order.
        $this->postJson("/api/purchase-orders/{$po['id']}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->assertSame('approved', PurchaseRequest::find($approved['id'])->status);
    }

    public function test_cannot_cancel_order_with_open_receipt(): void
    {
        $po = $this->approvedOrder();
        $this->receive($po);

        Sanctum::actingAs($this->purchaser);
        $this->postJson("/api/purchase-orders/{$po['id']}/cancel")->assertStatus(422);
    }

    public function test_request_review_rules(): void
    {
        $pr = $this->approvedRequest();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/purchase-requests/{$pr['id']}/reject")->assertStatus(422);

        // Someone else who can only create requests may not cancel this one; the requester may.
        $other = User::create(['name' => 'K2', 'username' => 'keeper2', 'password' => 'secret12', 'role' => 'storekeeper']);
        Sanctum::actingAs($other);
        $this->postJson("/api/purchase-requests/{$pr['id']}/cancel")->assertForbidden();
        Sanctum::actingAs($this->keeper);
        $this->postJson("/api/purchase-requests/{$pr['id']}/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
    }

    public function test_permissions(): void
    {
        $pr = $this->approvedRequest();
        $po = $this->approvedOrder($pr);

        Sanctum::actingAs($this->keeper);
        $this->postJson("/api/purchase-requests/{$pr['id']}/approve")->assertForbidden();
        $this->postJson('/api/purchase-orders', [])->assertForbidden();
        $this->postJson("/api/purchase-orders/{$po['id']}/approve")->assertForbidden();

        Sanctum::actingAs($this->purchaser);
        $this->postJson("/api/purchase-orders/{$po['id']}/approve")->assertForbidden();
        $receipt = $this->postJson("/api/purchase-orders/{$po['id']}/receive")->assertCreated()->json();
        $this->postJson("/api/purchases/{$receipt['id']}/confirm")->assertForbidden();

        $nurse = User::create(['name' => 'N', 'username' => 'nurse', 'password' => 'secret12', 'role' => 'department_staff',
            'department_id' => \App\Models\Department::create(['name' => 'ICU', 'is_active' => true])->id]);
        Sanctum::actingAs($nurse);
        $this->getJson('/api/purchase-requests')->assertForbidden();
        $this->getJson('/api/purchase-orders')->assertForbidden();
    }
}
