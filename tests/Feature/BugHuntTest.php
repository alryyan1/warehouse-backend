<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Item;
use App\Models\Stock;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression tests for the stock-integrity, deletion-safety and auth fixes.
 * Each test asserts the CORRECT behaviour.
 *
 * Needs MySQL/MariaDB (one migration uses MySQL-only SQL), e.g.:
 *   DB_CONNECTION=mysql DB_DATABASE=warehouse_test php vendor/bin/phpunit tests/Feature/BugHuntTest.php
 */
class BugHuntTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $staff;
    private Department $dept;
    private Warehouse $wh;
    private Warehouse $wh2;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dept = Department::create(['name' => 'ICU', 'is_active' => true]);
        $this->admin = User::create(['name' => 'A', 'username' => 'admin', 'password' => 'secret12', 'role' => 'admin']);
        $this->staff = User::create(['name' => 'S', 'username' => 'staff', 'password' => 'secret12', 'role' => 'staff', 'department_id' => $this->dept->id]);
        $this->wh = Warehouse::create(['name' => 'Main', 'is_active' => true]);
        $this->wh2 = Warehouse::create(['name' => 'Second', 'is_active' => true]);
        $this->item = Item::create(['name' => 'Gloves', 'unit' => 'box', 'cost_price' => 10, 'units_per_purchase_unit' => 10, 'purchase_unit' => 'carton']);
    }

    private function stockIn(int $qty, ?Warehouse $wh = null): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/movements/in', ['item_id' => $this->item->id, 'warehouse_id' => ($wh ?? $this->wh)->id, 'quantity' => $qty])->assertCreated();
    }

    private function qty(?Warehouse $wh = null): int
    {
        return (int) Stock::where('item_id', $this->item->id)->where('warehouse_id', ($wh ?? $this->wh)->id)->value('quantity');
    }

    private function makeRequisition(int $qty): array
    {
        Sanctum::actingAs($this->staff);
        return $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => $qty]]])->assertCreated()->json();
    }

    public function test_duplicate_line_in_approve_does_not_double_deduct(): void
    {
        $this->stockIn(100);
        $req = $this->makeRequisition(10);
        $lineId = $req['items'][0]['id'];

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/requisitions/{$req['id']}/approve", ['items' => [
            ['requisition_item_id' => $lineId, 'approved_quantity' => 10],
            ['requisition_item_id' => $lineId, 'approved_quantity' => 10],
        ]])->assertStatus(422);

        $this->assertSame(100, $this->qty(), 'Duplicate lines must be rejected without touching stock');
    }

    public function test_normal_approve_deducts_stock_once(): void
    {
        $this->stockIn(100);
        $req = $this->makeRequisition(10);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/requisitions/{$req['id']}/approve", ['items' => [
            ['requisition_item_id' => $req['items'][0]['id'], 'approved_quantity' => 7],
        ]])->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('items.0.approved_quantity', 7);

        $this->assertSame(93, $this->qty());
        $this->postJson("/api/requisitions/{$req['id']}/approve", ['items' => [
            ['requisition_item_id' => $req['items'][0]['id'], 'approved_quantity' => 7],
        ]])->assertStatus(422);
        $this->assertSame(93, $this->qty());
    }

    public function test_approve_must_cover_every_line(): void
    {
        $this->stockIn(100);
        Sanctum::actingAs($this->staff);
        $other = Item::create(['name' => 'Masks', 'unit' => 'box', 'cost_price' => 1]);
        $req = $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [
            ['item_id' => $this->item->id, 'quantity' => 5],
            ['item_id' => $other->id, 'quantity' => 5],
        ]])->json();

        Sanctum::actingAs($this->admin);
        $res = $this->postJson("/api/requisitions/{$req['id']}/approve", ['items' => [
            ['requisition_item_id' => $req['items'][0]['id'], 'approved_quantity' => 5],
        ]]);

        $res->assertStatus(422);
    }

    public function test_staff_cannot_withdraw_stock_directly(): void
    {
        $this->markTestSkipped('Pending decision: staff/department permissions (roles).');

        $this->stockIn(100);
        Sanctum::actingAs($this->staff);
        $this->postJson('/api/movements/out', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh->id, 'quantity' => 50])
            ->assertForbidden();
    }

    public function test_staff_cannot_confirm_purchase(): void
    {
        $this->markTestSkipped('Pending decision: staff/department permissions (roles).');

        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->staff);
        $p = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01']);
        $p->assertForbidden();
    }

    public function test_deleting_warehouse_keeps_movement_history(): void
    {
        $this->stockIn(5, $this->wh2);
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/warehouses/{$this->wh2->id}")->assertStatus(422);
        $this->assertSame(1, StockMovement::count(), 'Movement history was wiped by warehouse delete');
    }

    public function test_deleting_warehouse_with_purchases_returns_422_not_500(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->assertCreated();
        $this->deleteJson("/api/warehouses/{$this->wh->id}")->assertStatus(422);
    }

    public function test_deleting_user_with_purchases_returns_422_not_500(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        $other = User::create(['name' => 'B', 'username' => 'admin2', 'password' => 'secret12', 'role' => 'admin']);
        Sanctum::actingAs($other);
        $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->assertCreated();
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/users/{$other->id}")->assertStatus(422);
    }

    public function test_deleting_user_keeps_their_movement_history(): void
    {
        $other = User::create(['name' => 'B', 'username' => 'admin2', 'password' => 'secret12', 'role' => 'admin']);
        Sanctum::actingAs($other);
        $this->postJson('/api/movements/in', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh->id, 'quantity' => 5])->assertCreated();
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/users/{$other->id}")->assertStatus(422);
        $this->assertSame(1, StockMovement::count(), 'Movement history was wiped by user delete');
        $this->assertSame(5, $this->qty());
    }

    public function test_admin_cannot_delete_self(): void
    {
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/users/{$this->admin->id}")->assertStatus(422);
    }

    public function test_deleting_department_keeps_requisitions(): void
    {
        $this->stockIn(10);
        $this->makeRequisition(2);
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/departments/{$this->dept->id}")->assertStatus(422);
        $this->assertSame(1, \App\Models\Requisition::count(), 'Requisitions wiped by department delete');
    }

    public function test_unused_records_can_still_be_deleted(): void
    {
        Sanctum::actingAs($this->admin);
        $u = User::create(['name' => 'N', 'username' => 'newbie', 'password' => 'secret12', 'role' => 'staff']);
        $d = Department::create(['name' => 'Empty', 'is_active' => true]);
        $this->deleteJson("/api/users/{$u->id}")->assertNoContent();
        $this->deleteJson("/api/departments/{$d->id}")->assertNoContent();
        $this->deleteJson("/api/warehouses/{$this->wh2->id}")->assertNoContent();
    }

    public function test_department_with_users_cannot_be_deleted(): void
    {
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/departments/{$this->dept->id}")->assertStatus(422);
    }

    public function test_warehouse_that_only_received_a_transfer_cannot_be_deleted(): void
    {
        $this->stockIn(5);
        $this->postJson('/api/movements/transfer', ['item_id' => $this->item->id, 'from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $this->wh2->id, 'quantity' => 5])->assertCreated();
        $this->deleteJson("/api/warehouses/{$this->wh2->id}")->assertStatus(422);
        $this->assertSame(2, StockMovement::count());
    }

    public function test_admin_cannot_demote_or_disable_self(): void
    {
        Sanctum::actingAs($this->admin);
        $base = ['name' => 'A', 'username' => 'admin'];
        $this->putJson("/api/users/{$this->admin->id}", $base + ['role' => 'staff'])->assertStatus(422);
        $this->putJson("/api/users/{$this->admin->id}", $base + ['role' => 'admin', 'is_active' => false])->assertStatus(422);
        $this->assertSame('admin', $this->admin->fresh()->role);
        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_disabled_user_cannot_log_in_and_is_signed_out(): void
    {
        $token = $this->postJson('/api/login', ['username' => 'staff', 'password' => 'secret12'])->assertOk()->json('token');

        Sanctum::actingAs($this->admin);
        $this->putJson("/api/users/{$this->staff->id}", ['name' => 'S', 'username' => 'staff', 'role' => 'staff', 'department_id' => $this->dept->id, 'is_active' => false])
            ->assertOk()->assertJsonPath('is_active', false);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->postJson('/api/login', ['username' => 'staff', 'password' => 'secret12'])
            ->assertStatus(422)->assertJsonPath('errors.username.0', 'هذا الحساب موقوف، يرجى التواصل مع الإدارة');
    }

    public function test_inactive_warehouse_rejects_movements(): void
    {
        $this->wh2->update(['is_active' => false]);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/movements/in', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh2->id, 'quantity' => 5])
            ->assertStatus(422);
    }

    public function test_inactive_warehouse_can_be_emptied_but_not_filled(): void
    {
        $this->stockIn(10, $this->wh2);
        $this->wh2->update(['is_active' => false]);
        Sanctum::actingAs($this->admin);

        // can't receive
        $this->postJson('/api/movements/transfer', ['item_id' => $this->item->id, 'from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $this->wh2->id, 'quantity' => 1])
            ->assertStatus(422)->assertJsonPath('errors.to_warehouse_id.0', 'المخزن الوجهة موقوف');
        // can be emptied
        $this->postJson('/api/movements/out', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh2->id, 'quantity' => 4])->assertCreated();
        $this->postJson('/api/movements/transfer', ['item_id' => $this->item->id, 'from_warehouse_id' => $this->wh2->id, 'to_warehouse_id' => $this->wh->id, 'quantity' => 6])->assertCreated();
        $this->assertSame(0, $this->qty($this->wh2));
        $this->assertSame(6, $this->qty());
    }

    public function test_purchase_needs_active_supplier_and_warehouse(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => false]);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])
            ->assertStatus(422)->assertJsonPath('errors.supplier_id.0', 'المورد موقوف');

        $supplier->update(['is_active' => true]);
        $p = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->assertCreated()->json();
        $this->postJson("/api/purchases/{$p['id']}/items", ['item_id' => $this->item->id, 'quantity' => 3, 'unit_cost' => 1])->assertCreated();

        $this->wh->update(['is_active' => false]);
        $this->postJson("/api/purchases/{$p['id']}/confirm")->assertStatus(422);
        $this->assertSame(0, $this->qty());
        $this->assertSame('draft', \App\Models\Purchase::find($p['id'])->status);
    }

    public function test_staff_of_inactive_department_cannot_request(): void
    {
        $this->dept->update(['is_active' => false]);
        Sanctum::actingAs($this->staff);
        $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonPath('errors.department_id.0', 'قسمك موقوف، لا يمكن إنشاء طلبات جديدة');
    }

    public function test_pending_request_on_deactivated_warehouse_can_still_be_approved(): void
    {
        $this->stockIn(10);
        $req = $this->makeRequisition(4);
        $this->wh->update(['is_active' => false]);

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/requisitions/{$req['id']}/approve", ['items' => [['requisition_item_id' => $req['items'][0]['id'], 'approved_quantity' => 4]]])->assertOk();
        $this->assertSame(6, $this->qty());
    }

    public function test_whatsapp_network_failure_does_not_break_requisition(): void
    {
        config(['services.whatsapp.phone_number_id' => '123', 'services.whatsapp.access_token' => 'tok']);
        $this->wh->update(['manager_phone' => '+249900000000']);
        \Illuminate\Support\Facades\Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));

        Sanctum::actingAs($this->staff);
        $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => 1]]])
            ->assertCreated();
        $this->assertSame(1, \App\Models\Requisition::count());

        // an API error response (not a network failure) is also swallowed
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['error' => ['message' => 'bad']], 400)]);
        $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => 1]]])
            ->assertCreated();
    }

    public function test_whatsapp_status_reports_unreachable_on_network_failure(): void
    {
        config(['services.whatsapp.phone_number_id' => '123', 'services.whatsapp.access_token' => 'tok']);
        \Illuminate\Support\Facades\Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));
        Sanctum::actingAs($this->staff);
        $this->getJson('/api/whatsapp/status')->assertOk()->assertJson(['configured' => true, 'reachable' => false]);
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['username' => 'admin', 'password' => 'wrong-'.$i])->assertStatus(422);
        }
        // 6th attempt is blocked, even with the right password
        $this->postJson('/api/login', ['username' => 'admin', 'password' => 'secret12'])
            ->assertStatus(429)->assertJsonPath('message', 'محاولات دخول كثيرة، يرجى المحاولة بعد دقيقة');
        // another user is not affected
        $this->postJson('/api/login', ['username' => 'staff', 'password' => 'secret12'])->assertOk();
    }

    public function test_many_successful_logins_are_not_limited(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->postJson('/api/login', ['username' => 'admin', 'password' => 'secret12'])->assertOk();
        }
    }

    public function test_warehouse_filter_includes_incoming_transfers(): void
    {
        $this->stockIn(5);
        $this->postJson('/api/movements/transfer', ['item_id' => $this->item->id, 'from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $this->wh2->id, 'quantity' => 5])->assertCreated();
        $this->assertCount(1, $this->getJson("/api/movements?warehouse_id={$this->wh2->id}")->json('data'));
    }

    public function test_lists_are_paginated_beyond_200_records(): void
    {
        Sanctum::actingAs($this->admin);
        $rows = [];
        for ($i = 1; $i <= 250; $i++) {
            $rows[] = ['item_id' => $this->item->id, 'warehouse_id' => $this->wh->id, 'type' => 'in', 'quantity' => $i,
                'user_id' => $this->admin->id, 'created_at' => now()->subMinutes(300 - $i)];
        }
        StockMovement::insert($rows);

        $first = $this->getJson('/api/movements?per_page=20')->assertOk();
        $first->assertJsonPath('total', 250)->assertJsonPath('last_page', 13)->assertJsonCount(20, 'data');
        $this->assertSame(250, $first->json('data.0.quantity'));            // newest first
        $last = $this->getJson('/api/movements?per_page=20&page=13')->assertJsonCount(10, 'data');
        $this->assertSame(1, $last->json('data.9.quantity'));               // the oldest record is reachable
        $this->getJson('/api/movements?per_page=100000')->assertJsonPath('per_page', 100);  // clamped
    }

    public function test_purchases_can_be_filtered_by_status(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $draft = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->json();
        $p = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-02'])->json();
        $this->postJson("/api/purchases/{$p['id']}/items", ['item_id' => $this->item->id, 'quantity' => 1, 'unit_cost' => 1]);
        $this->postJson("/api/purchases/{$p['id']}/confirm")->assertOk();

        $res = $this->getJson('/api/purchases?status=draft')->assertJsonPath('total', 1);
        $this->assertSame($draft['id'], $res->json('data.0.id'));
        $this->getJson('/api/requisitions?status=pending&per_page=1')->assertJsonPath('total', 0);
    }

    public function test_login_token_expires_after_a_shift(): void
    {
        $token = $this->postJson('/api/login', ['username' => 'admin', 'password' => 'secret12'])->json('token');
        $this->withToken($token)->getJson('/api/user')->assertOk();

        $this->travel(11)->hours();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertOk();

        $this->travel(2)->hours();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();

        // logging in again clears the expired token instead of letting tokens pile up
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->postJson('/api/login', ['username' => 'admin', 'password' => 'secret12'])->assertOk();
        $this->assertSame(1, $this->admin->tokens()->count());
    }

    public function test_whatsapp_settings_reject_line_breaks(): void
    {
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/whatsapp/settings', ['verify_token' => "abc\nAPP_DEBUG=true"])
            ->assertStatus(422)->assertJsonPath('errors.verify_token.0', 'رمز التحقق يحتوي على أحرف غير مسموحة');
    }

    public function test_requisition_rejects_the_same_item_twice(): void
    {
        Sanctum::actingAs($this->staff);
        $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [
            ['item_id' => $this->item->id, 'quantity' => 1],
            ['item_id' => $this->item->id, 'quantity' => 2],
        ]])->assertStatus(422)->assertJsonPath('errors', fn ($e) => str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), 'الصنف مكرر'));
    }

    public function test_batches_stay_in_sync_with_stock_after_transfer(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/movements/in', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh->id, 'quantity' => 10, 'batch_number' => 'B1', 'expiry_date' => '2027-01-01'])->assertCreated();
        $this->postJson('/api/movements/transfer', ['item_id' => $this->item->id, 'from_warehouse_id' => $this->wh->id, 'to_warehouse_id' => $this->wh2->id, 'quantity' => 4])->assertCreated();
        $this->assertSame(6, (int) StockBatch::where('warehouse_id', $this->wh->id)->sum('quantity'));
        $this->assertSame(4, (int) StockBatch::where('warehouse_id', $this->wh2->id)->sum('quantity'));
        $this->assertSame(4, $this->qty($this->wh2));
    }

    public function test_purchase_confirm_cannot_run_twice(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $p = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->json();
        $this->postJson("/api/purchases/{$p['id']}/items", ['item_id' => $this->item->id, 'quantity' => 3, 'unit_cost' => 2.5])->assertCreated();
        $this->postJson("/api/purchases/{$p['id']}/confirm")->assertOk();
        $this->postJson("/api/purchases/{$p['id']}/confirm")->assertStatus(422);
        $this->assertSame(3, $this->qty());
    }

    public function test_confirmed_purchase_lines_cannot_be_changed(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $p = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->json();
        $line = $this->postJson("/api/purchases/{$p['id']}/items", ['item_id' => $this->item->id, 'quantity' => 3, 'unit_cost' => 2.5])->json('items.0.id');
        $this->postJson("/api/purchases/{$p['id']}/confirm")->assertOk()
            ->assertJsonPath('status', 'confirmed')->assertJsonPath('total_amount', '7.50');

        $this->postJson("/api/purchases/{$p['id']}/items", ['item_id' => $this->item->id, 'quantity' => 1, 'unit_cost' => 1])->assertStatus(422);
        $this->putJson("/api/purchases/{$p['id']}/items/{$line}", ['item_id' => $this->item->id, 'quantity' => 9, 'unit_cost' => 1])->assertStatus(422);
        $this->deleteJson("/api/purchases/{$p['id']}/items/{$line}")->assertStatus(422);

        $this->assertSame(3, $this->qty());
        $this->assertSame(1, StockMovement::where('purchase_id', $p['id'])->count());
        $this->assertEquals('2.50', Item::find($this->item->id)->cost_price);
    }

    public function test_empty_purchase_cannot_be_confirmed(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $p = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->json();
        $this->postJson("/api/purchases/{$p['id']}/confirm")->assertStatus(422);
        $this->assertSame('draft', \App\Models\Purchase::find($p['id'])->status);
    }

    public function test_purchase_item_from_other_purchase_is_404(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $p1 = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->json();
        $p2 = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->json();
        $line = $this->postJson("/api/purchases/{$p1['id']}/items", ['item_id' => $this->item->id, 'quantity' => 3, 'unit_cost' => 2.5])->json('items.0.id');
        $this->deleteJson("/api/purchases/{$p2['id']}/items/{$line}")->assertNotFound();
        // and the owning purchase can still delete it (strict !== int comparison must hold)
        $this->deleteJson("/api/purchases/{$p1['id']}/items/{$line}")->assertOk();
    }

    public function test_purchase_total_tracks_line_edits(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->admin);
        $p = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])->json();
        $line = $this->postJson("/api/purchases/{$p['id']}/items", ['item_id' => $this->item->id, 'quantity' => 3, 'unit_cost' => 0.1])->json('items.0.id');
        $this->putJson("/api/purchases/{$p['id']}/items/{$line}", ['item_id' => $this->item->id, 'quantity' => 7, 'unit_cost' => 0.3])->assertOk();
        $res = $this->getJson("/api/purchases/{$p['id']}")->json();
        $this->assertEquals('2.10', $res['total_amount']);
    }

    public function test_staff_cannot_view_other_department_requisition(): void
    {
        $this->stockIn(10);
        $req = $this->makeRequisition(2);
        $own = $this->getJson("/api/requisitions/{$req['id']}");
        $own->assertOk();
        $other = Department::create(['name' => 'ER', 'is_active' => true]);
        $u = User::create(['name' => 'X', 'username' => 'x', 'password' => 'secret12', 'role' => 'staff', 'department_id' => $other->id]);
        Sanctum::actingAs($u);
        $this->getJson("/api/requisitions/{$req['id']}")->assertForbidden();
    }

    public function test_requisition_for_inactive_department_or_item_blocked(): void
    {
        Sanctum::actingAs($this->admin);
        $d = Department::create(['name' => 'Closed', 'is_active' => false]);
        $this->postJson('/api/requisitions', ['department_id' => $d->id, 'warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => 1]]])
            ->assertStatus(422);
    }
}
