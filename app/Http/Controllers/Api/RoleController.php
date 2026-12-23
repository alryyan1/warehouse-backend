<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ArabicValidation;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    private const ATTRIBUTES = [
        'label' => 'اسم الدور',
        'permissions' => 'الصلاحيات',
        'permissions.*' => 'الصلاحية',
    ];

    /** Roles plus the grouped permission list, for both the role editor and the user form. */
    public function index()
    {
        return response()->json([
            'roles' => Permissions::rolesForApi(),
            'permissions' => Permissions::PERMISSIONS,
            'permission_groups' => Permissions::groupedForApi(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $role = DB::transaction(function () use ($data) {
            // The internal name is never shown; the Arabic label is what users see.
            $role = Role::create([
                'name' => 'role_'.Str::lower(Str::random(10)),
                'guard_name' => Permissions::GUARD,
            ]);
            $role->forceFill(['label' => $data['label']])->save();
            $role->syncPermissions($data['permissions']);

            return $role;
        });

        Permissions::flushLabels();

        return response()->json(Permissions::roleForApi($role->load('permissions')), 201);
    }

    public function update(Request $request, Role $role)
    {
        $this->ensureEditable($role);
        $data = $this->validated($request, $role);

        DB::transaction(function () use ($role, $data) {
            $role->forceFill(['label' => $data['label']])->save();
            $role->syncPermissions($data['permissions']);
        });

        Permissions::flushLabels();

        return Permissions::roleForApi($role->load('permissions'));
    }

    public function destroy(Role $role)
    {
        $this->ensureEditable($role);

        if ($count = Permissions::userCounts()[$role->name] ?? 0) {
            throw ValidationException::withMessages([
                'role' => "لا يمكن حذف دور مرتبط بـ {$count} مستخدم، انقلهم إلى دور آخر أولًا",
            ]);
        }

        $role->delete();
        Permissions::flushLabels();

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'label' => [
                'required', 'string', 'max:100',
                Rule::unique(config('permission.table_names.roles'), 'label')->ignore($role?->id),
            ],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys(Permissions::PERMISSIONS))],
        ], ArabicValidation::messages(), self::ATTRIBUTES);
    }

    private function ensureEditable(Role $role): void
    {
        if ($role->name === Permissions::ADMIN_ROLE) {
            throw ValidationException::withMessages([
                'role' => 'دور مدير النظام ثابت ويملك كل الصلاحيات، لا يمكن تعديله أو حذفه',
            ]);
        }
    }
}
