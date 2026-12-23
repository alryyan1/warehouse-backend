<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions are defined here in code, because each one is enforced by a route.
 * Roles live in the database and are managed from the "الأدوار والصلاحيات" screen;
 * DEFAULT_ROLES only seeds them the first time.
 *
 * After adding or removing a permission here, run on every environment:
 *   php artisan db:seed --class=RolesAndPermissionsSeeder --force
 */
class Permissions
{
    public const GUARD = 'web';

    /** The built-in administrator role: always has every permission and cannot be edited or deleted. */
    public const ADMIN_ROLE = 'admin';

    /** permission name => Arabic label */
    public const PERMISSIONS = [
        'dashboard.view' => 'عرض لوحة التحكم',

        'items.view' => 'عرض الأصناف',
        'items.manage' => 'إدارة الأصناف',
        'categories.manage' => 'إدارة الفئات',

        'stocks.view' => 'عرض الأرصدة والصلاحية والأسعار',

        'movements.view' => 'عرض الحركات',
        'movements.in' => 'إدخال مخزون',
        'movements.out' => 'صرف مخزون',
        'movements.transfer' => 'تحويل بين المخازن',

        'suppliers.view' => 'عرض الموردين',
        'suppliers.manage' => 'إدارة الموردين',

        'purchases.view' => 'عرض المشتريات',
        'purchases.create' => 'إنشاء وتعديل فواتير الشراء',
        'purchases.confirm' => 'تأكيد فواتير الشراء',

        'purchase_requests.view' => 'عرض طلبات الشراء',
        'purchase_requests.create' => 'إنشاء طلبات الشراء',
        'purchase_requests.approve' => 'اعتماد ورفض طلبات الشراء',

        'purchase_orders.view' => 'عرض أوامر الشراء',
        'purchase_orders.create' => 'إنشاء وتعديل وإلغاء أوامر الشراء',
        'purchase_orders.approve' => 'اعتماد أوامر الشراء',

        'requisitions.view.own' => 'عرض طلبات قسمه',
        'requisitions.view.all' => 'عرض طلبات كل الأقسام',
        'requisitions.create' => 'إنشاء طلب',
        'requisitions.approve' => 'اعتماد الطلبات',
        'requisitions.reject' => 'رفض الطلبات',

        'warehouses.manage' => 'إدارة المخازن',
        'departments.manage' => 'إدارة الأقسام',
        'users.manage' => 'إدارة المستخدمين',
        'roles.manage' => 'إدارة الأدوار والصلاحيات',

        'whatsapp.send' => 'إرسال رسائل واتساب',
        'whatsapp.settings' => 'إعدادات واتساب',

        'reports.view' => 'عرض التقارير',
    ];

    /** permission-name prefix => Arabic group title, for the role editor */
    public const GROUPS = [
        'dashboard' => 'لوحة التحكم',
        'items' => 'الأصناف',
        'categories' => 'الأصناف',
        'stocks' => 'الأرصدة',
        'movements' => 'الحركات',
        'suppliers' => 'الموردون',
        'purchases' => 'المشتريات',
        'purchase_requests' => 'طلبات وأوامر الشراء',
        'purchase_orders' => 'طلبات وأوامر الشراء',
        'requisitions' => 'طلبات الأقسام',
        'warehouses' => 'الإدارة',
        'departments' => 'الإدارة',
        'users' => 'الإدارة',
        'roles' => 'الإدارة',
        'whatsapp' => 'واتساب',
        'reports' => 'التقارير',
    ];

    /** Roles created on first setup: role name => [Arabic label, permissions] */
    public const DEFAULT_ROLES = [
        self::ADMIN_ROLE => ['مدير النظام', ['*']],

        'storekeeper' => ['أمين المخزن', [
            'dashboard.view',
            'items.view', 'items.manage',
            'stocks.view',
            'movements.view', 'movements.in', 'movements.out', 'movements.transfer',
            'suppliers.view',
            'purchases.view', 'purchases.create', 'purchases.confirm',
            'purchase_requests.view', 'purchase_requests.create', 'purchase_orders.view',
            'requisitions.view.all', 'requisitions.create', 'requisitions.approve', 'requisitions.reject',
            'reports.view',
        ]],

        'purchaser' => ['موظف المشتريات', [
            'dashboard.view',
            'items.view',
            'suppliers.view', 'suppliers.manage',
            'purchases.view', 'purchases.create',
            'purchase_requests.view', 'purchase_orders.view', 'purchase_orders.create',
        ]],

        'department_staff' => ['موظف القسم', [
            'items.view',
            'requisitions.view.own', 'requisitions.create',
        ]],

        'auditor' => ['مراجع / مدقق', [
            'dashboard.view',
            'items.view',
            'stocks.view',
            'movements.view',
            'suppliers.view',
            'purchases.view',
            'purchase_requests.view', 'purchase_orders.view',
            'requisitions.view.all',
            'reports.view',
        ]],
    ];

    private static ?array $labels = null;

    /**
     * Give extra permissions to existing roles (used by migrations that add permissions).
     * Roles that were deleted or never created are skipped.
     *
     * @param  array<string, list<string>>  $map  role name => permissions
     */
    public static function grant(array $map): void
    {
        foreach ($map as $roleName => $permissions) {
            Role::where('name', $roleName)->where('guard_name', self::GUARD)->first()?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public static function roleNames(): array
    {
        return Role::where('guard_name', self::GUARD)->pluck('name')->all();
    }

    public static function roleLabel(?string $role): ?string
    {
        self::$labels ??= Schema::hasColumn('roles', 'label')
            ? Role::where('guard_name', self::GUARD)->pluck('label', 'name')->all()
            : [];

        return self::$labels[$role] ?? self::DEFAULT_ROLES[$role][0] ?? $role;
    }

    public static function flushLabels(): void
    {
        self::$labels = null;
    }

    /**
     * A role that may raise requests but cannot see other departments' requests can only
     * request for its own department, so users with it must belong to one.
     */
    public static function roleNeedsDepartment(?string $roleName): bool
    {
        // Unknown names are left to the role field's own validation.
        $role = $roleName ? Role::where('name', $roleName)->where('guard_name', self::GUARD)->first() : null;

        return $role
            && $role->hasPermissionTo('requisitions.create')
            && ! $role->hasPermissionTo('requisitions.view.all');
    }

    /** Permissions grouped for the role editor. */
    public static function groupedForApi(): array
    {
        $groups = [];
        foreach (self::PERMISSIONS as $name => $label) {
            $title = self::GROUPS[strtok($name, '.')] ?? 'أخرى';
            $groups[$title][] = ['name' => $name, 'label' => $label];
        }

        return collect($groups)->map(fn ($permissions, $title) => [
            'label' => $title,
            'permissions' => $permissions,
        ])->values()->all();
    }

    /** Roles with their labels, permissions and number of users. */
    public static function rolesForApi(): array
    {
        $userCounts = self::userCounts();

        return Role::where('guard_name', self::GUARD)
            ->with('permissions:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => self::roleForApi($role, $userCounts[$role->name] ?? 0))
            ->all();
    }

    /**
     * Users per role name. Counted from users.role (kept in step with Spatie's assignment)
     * because Role::users() resolves its model from the current guard, which is `sanctum`
     * inside API requests and has no user provider.
     */
    public static function userCounts(): array
    {
        return User::query()->selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role')->all();
    }

    public static function roleForApi(Role $role, ?int $usersCount = null): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'label' => $role->label ?? self::roleLabel($role->name),
            'permissions' => $role->permissions->pluck('name')->values()->all(),
            'users_count' => $usersCount ?? (self::userCounts()[$role->name] ?? 0),
            'is_system' => $role->name === self::ADMIN_ROLE,
        ];
    }

    /**
     * Brings the database in line with the permissions defined in code. Idempotent: safe to run
     * on every deploy. Creates the default roles only if they are missing and never changes the
     * permissions of existing roles (they are edited from the UI), except that the admin role
     * always gets every permission.
     */
    public static function sync(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $hasLabels = Schema::hasColumn('roles', 'label');

        foreach (array_keys(self::PERMISSIONS) as $name) {
            Permission::findOrCreate($name, self::GUARD);
        }

        Permission::where('guard_name', self::GUARD)
            ->whereNotIn('name', array_keys(self::PERMISSIONS))
            ->delete();

        foreach (self::DEFAULT_ROLES as $name => [$label, $permissions]) {
            $role = Role::where('name', $name)->where('guard_name', self::GUARD)->first();

            if (! $role) {
                $role = Role::create(['name' => $name, 'guard_name' => self::GUARD]);
                $role->syncPermissions($permissions === ['*'] ? array_keys(self::PERMISSIONS) : $permissions);
            }

            // forceFill: mass assignment would silently drop `label` when the model's column list
            // was cached before the column existed (e.g. earlier in the same `migrate` run).
            if ($hasLabels && ! $role->label) {
                $role->forceFill(['label' => $label])->save();
            }
        }

        Role::findByName(self::ADMIN_ROLE, self::GUARD)->syncPermissions(array_keys(self::PERMISSIONS));

        User::query()->each(fn (User $user) => $user->syncRoles([$user->role]));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        self::flushLabels();
    }
}
