<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Item;
use App\Models\Requisition;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Role/permission rules (App\Support\Permissions).
 *
 * Needs MySQL/MariaDB, like BugHuntTest:
 *   DB_CONNECTION=mysql DB_DATABASE=warehouse_test php vendor/bin/phpunit tests/Feature/PermissionsTest.php
 */
class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Warehouse $wh;
    private Item $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dept = Department::create(['name' => 'ICU', 'is_active' => true]);
        $this->wh = Warehouse::create(['name' => 'Main', 'is_active' => true]);
        $this->item = Item::create(['name' => 'Gloves', 'unit' => 'box', 'cost_price' => 1500]);
    }

    private function user(string $role, ?int $departmentId = null): User
    {
        return User::create([
            'name' => $role,
            'username' => $role.random_int(1000, 9999),
            'password' => 'secret12',
            'role' => $role,
            'department_id' => $departmentId,
        ]);
    }

    private function stockIn(User $as, int $qty = 10)
    {
        Sanctum::actingAs($as);

        return $this->postJson('/api/movements/in', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh->id, 'quantity' => $qty]);
    }

    public function test_login_returns_role_label_and_permissions(): void
    {
        $this->user('department_staff', $this->dept->id)->update(['username' => 'nurse']);

        $res = $this->postJson('/api/login', ['username' => 'nurse', 'password' => 'secret12'])->assertOk();

        $this->assertSame('موظف القسم', $res->json('user.role_label'));
        $this->assertEqualsCanonicalizing(
            ['items.view', 'requisitions.view.own', 'requisitions.create'],
            $res->json('user.permissions'),
        );
        $this->assertArrayNotHasKey('roles', $res->json('user'));
    }

    public function test_admin_has_every_permission(): void
    {
        Sanctum::actingAs($this->user('admin'));

        $this->assertCount(count(\App\Support\Permissions::PERMISSIONS), $this->getJson('/api/user')->json('permissions'));
    }

    public function test_department_staff_can_only_browse_items_and_request(): void
    {
        $staff = $this->user('department_staff', $this->dept->id);

        $this->stockIn($staff)->assertForbidden()->assertJson(['message' => 'غير مصرح لك بهذا الإجراء']);

        Sanctum::actingAs($staff);
        $this->getJson('/api/stocks')->assertForbidden();
        $this->getJson('/api/movements')->assertForbidden();
        $this->getJson('/api/purchases')->assertForbidden();
        $this->getJson('/api/dashboard/stats')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();

        $items = $this->getJson('/api/items')->assertOk()->json();
        $this->assertArrayNotHasKey('cost_price', $items[0]);
        $this->assertArrayNotHasKey('quantity_on_hand', $items[0]);

        $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => 1]]])
            ->assertCreated()
            ->assertJsonPath('department_id', $this->dept->id);
    }

    public function test_department_staff_cannot_approve_their_own_request(): void
    {
        $staff = $this->user('department_staff', $this->dept->id);
        Sanctum::actingAs($staff);
        $req = $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => 1]]])->json();

        $this->postJson("/api/requisitions/{$req['id']}/approve", ['items' => [
            ['requisition_item_id' => $req['items'][0]['id'], 'approved_quantity' => 1],
        ]])->assertForbidden();
        $this->postJson("/api/requisitions/{$req['id']}/reject")->assertForbidden();

        $this->assertSame('pending', Requisition::find($req['id'])->status);
    }

    public function test_storekeeper_runs_the_warehouse(): void
    {
        $keeper = $this->user('storekeeper');
        $this->stockIn($keeper, 10)->assertCreated();

        $staff = $this->user('department_staff', $this->dept->id);
        Sanctum::actingAs($staff);
        $req = $this->postJson('/api/requisitions', ['warehouse_id' => $this->wh->id, 'items' => [['item_id' => $this->item->id, 'quantity' => 4]]])->json();

        Sanctum::actingAs($keeper);
        $this->getJson('/api/requisitions')->assertOk()->assertJsonPath('total', 1);
        $this->postJson("/api/requisitions/{$req['id']}/approve", ['items' => [
            ['requisition_item_id' => $req['items'][0]['id'], 'approved_quantity' => 4],
        ]])->assertOk();

        $this->assertArrayHasKey('cost_price', $this->getJson('/api/items')->json()[0]);
        $this->postJson('/api/warehouses', ['name' => 'New'])->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
    }

    public function test_purchaser_drafts_but_cannot_confirm_purchases(): void
    {
        $supplier = Supplier::create(['name' => 'Sup', 'is_active' => true]);
        Sanctum::actingAs($this->user('purchaser'));

        $purchase = $this->postJson('/api/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'purchase_date' => '2026-12-01'])
            ->assertCreated()->json();

        $this->postJson("/api/purchases/{$purchase['id']}/confirm")->assertForbidden();
        $this->postJson('/api/movements/in', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh->id, 'quantity' => 1])->assertForbidden();
    }

    public function test_auditor_can_look_but_not_touch(): void
    {
        Sanctum::actingAs($this->user('auditor'));

        $this->getJson('/api/movements')->assertOk();
        $this->getJson('/api/stocks')->assertOk();
        $this->getJson('/api/purchases')->assertOk();
        $this->getJson('/api/requisitions')->assertOk();

        $this->postJson('/api/movements/out', ['item_id' => $this->item->id, 'warehouse_id' => $this->wh->id, 'quantity' => 1])->assertForbidden();
        $this->putJson("/api/items/{$this->item->id}", ['name' => 'X', 'unit' => 'box'])->assertForbidden();
    }

    public function test_changing_role_changes_permissions(): void
    {
        $user = $this->user('department_staff', $this->dept->id);
        $this->stockIn($user)->assertForbidden();

        Sanctum::actingAs($this->user('admin'));
        $this->putJson("/api/users/{$user->id}", ['name' => 'S', 'username' => $user->username, 'role' => 'storekeeper', 'department_id' => null])
            ->assertOk()
            ->assertJsonPath('role_label', 'أمين المخزن');

        $this->stockIn($user->fresh())->assertCreated();
    }

    public function test_user_form_validation_for_roles(): void
    {
        Sanctum::actingAs($this->user('admin'));

        $this->getJson('/api/roles')->assertOk()->assertJsonCount(5, 'roles');

        $this->postJson('/api/users', ['name' => 'N', 'username' => 'n1', 'password' => 'secret12', 'role' => 'staff'])
            ->assertStatus(422)->assertJsonValidationErrors('role');

        $this->postJson('/api/users', ['name' => 'N', 'username' => 'n2', 'password' => 'secret12', 'role' => 'department_staff'])
            ->assertStatus(422)->assertJsonValidationErrors('department_id');
    }
}
