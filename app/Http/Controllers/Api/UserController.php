<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\Requisition;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\ArabicValidation;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    private const ATTRIBUTES = [
        'name' => 'الاسم',
        'username' => 'اسم المستخدم',
        'password' => 'كلمة المرور',
        'role' => 'الدور',
        'department_id' => 'القسم',
        'is_active' => 'الحالة',
    ];

    /** Roles a user can be given, with their Arabic labels and permissions. */
    public function roles()
    {
        return response()->json([
            'roles' => Permissions::rolesForApi(),
            'permissions' => Permissions::PERMISSIONS,
        ]);
    }

    public function index()
    {
        return User::with('department')->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', Password::min(6)],
            'role' => ['required', Rule::in(Permissions::roleNames())],
            'department_id' => [Rule::requiredIf($request->input('role') === 'department_staff'), 'nullable', 'exists:departments,id'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $data['password'] = Hash::make($data['password']);

        return response()->json(User::create($data), 201);
    }

    public function show(User $user)
    {
        return $user;
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username,'.$user->id],
            'password' => ['nullable', Password::min(6)],
            'role' => ['required', Rule::in(Permissions::roleNames())],
            'department_id' => [Rule::requiredIf($request->input('role') === 'department_staff'), 'nullable', 'exists:departments,id'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $deactivating = array_key_exists('is_active', $data) && ! $data['is_active'];

        if ($request->user()->is($user)) {
            if ($data['role'] !== 'admin') {
                throw ValidationException::withMessages(['role' => 'لا يمكنك تغيير دورك بنفسك']);
            }

            if ($deactivating) {
                throw ValidationException::withMessages(['is_active' => 'لا يمكنك إيقاف حسابك بنفسك']);
            }
        }

        if ($user->isAdmin() && $user->is_active && ($data['role'] !== 'admin' || $deactivating)) {
            $this->ensureNotLastActiveAdmin();
        }

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $user->update($data);

        // A disabled account must be signed out everywhere right away, not only at its next login.
        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        return $user;
    }

    public function destroy(Request $request, User $user)
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages(['user' => 'لا يمكنك حذف حسابك بنفسك']);
        }

        if ($user->isAdmin() && $user->is_active) {
            $this->ensureNotLastActiveAdmin();
        }

        $hasHistory = StockMovement::where('user_id', $user->id)->exists()
            || Purchase::where('user_id', $user->id)->exists()
            || Requisition::where('requested_by', $user->id)->orWhere('reviewed_by', $user->id)->exists();

        if ($hasHistory) {
            throw ValidationException::withMessages([
                'user' => 'لا يمكن حذف مستخدم له حركات أو فواتير أو طلبات مسجلة، يمكنك إيقاف حسابه بدلًا من ذلك',
            ]);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(null, 204);
    }

    private function ensureNotLastActiveAdmin(): void
    {
        if (User::where('role', 'admin')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'role' => 'لا يمكن إزالة آخر مدير نشط في النظام',
            ]);
        }
    }
}
