<?php

namespace App\Support;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Single source of truth for the system's permissions and roles.
 *
 * After changing anything here, run on every environment:
 *   php artisan db:seed --class=RolesAndPermissionsSeeder --force
 */
class Permissions
{
    public const GUARD = 'web';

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

        'requisitions.view.own' => 'عرض طلبات قسمه',
        'requisitions.view.all' => 'عرض طلبات كل الأقسام',
        'requisitions.create' => 'إنشاء طلب',
        'requisitions.approve' => 'اعتماد الطلبات',
        'requisitions.reject' => 'رفض الطلبات',

        'warehouses.manage' => 'إدارة المخازن',
        'departments.manage' => 'إدارة الأقسام',
        'users.manage' => 'إدارة المستخدمين',

        'whatsapp.send' => 'إرسال رسائل واتساب',
        'whatsapp.settings' => 'إعدادات واتساب',

        'reports.view' => 'عرض التقارير',
    ];

    /** role name => [Arabic label, permissions ('*' = all)] */
    public const ROLES = [
        'admin' => ['مدير النظام', ['*']],

        'storekeeper' => ['أمين المخزن', [
            'dashboard.view',
            'items.view', 'items.manage',
            'stocks.view',
            'movements.view', 'movements.in', 'movements.out', 'movements.transfer',
            'suppliers.view',
            'purchases.view', 'purchases.create', 'purchases.confirm',
            'requisitions.view.all', 'requisitions.create', 'requisitions.approve', 'requisitions.reject',
            'reports.view',
        ]],

        'purchaser' => ['موظف المشتريات', [
            'dashboard.view',
            'items.view',
            'suppliers.view', 'suppliers.manage',
            'purchases.view', 'purchases.create',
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
            'requisitions.view.all',
            'reports.view',
        ]],
    ];

    public static function roleNames(): array
    {
        return array_keys(self::ROLES);
    }

    public static function roleLabel(?string $role): ?string
    {
        return self::ROLES[$role][0] ?? null;
    }

    /** Roles with their labels and permissions, for the user-management screen. */
    public static function rolesForApi(): array
    {
        return collect(self::ROLES)->map(fn ($role, $name) => [
            'name' => $name,
            'label' => $role[0],
            'permissions' => $role[1] === ['*'] ? array_keys(self::PERMISSIONS) : $role[1],
        ])->values()->all();
    }

    /**
     * Create/update all permissions and roles and give every user the Spatie role matching
     * their `role` column. Idempotent: safe to run on every deploy.
     */
    public static function sync(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            Permission::findOrCreate($name, self::GUARD);
        }

        Permission::where('guard_name', self::GUARD)
            ->whereNotIn('name', array_keys(self::PERMISSIONS))
            ->delete();

        foreach (self::ROLES as $name => [, $permissions]) {
            Role::findOrCreate($name, self::GUARD)->syncPermissions(
                $permissions === ['*'] ? array_keys(self::PERMISSIONS) : $permissions
            );
        }

        User::query()->each(fn (User $user) => $user->syncRoles([$user->role]));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
