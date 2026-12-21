<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Requisition;
use App\Models\User;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DepartmentController extends Controller
{
    private const ATTRIBUTES = [
        'name' => 'اسم القسم',
        'is_active' => 'الحالة',
    ];

    public function index()
    {
        return Department::orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        return response()->json(Department::create($data), 201);
    }

    public function show(Department $department)
    {
        return $department;
    }

    public function update(Request $request, Department $department)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $department->update($data);

        return $department;
    }

    public function destroy(Department $department)
    {
        if (Requisition::where('department_id', $department->id)->exists()
            || User::where('department_id', $department->id)->exists()) {
            throw ValidationException::withMessages([
                'name' => 'لا يمكن حذف قسم له طلبات أو موظفون مرتبطون به، يمكنك إيقافه بدلًا من ذلك',
            ]);
        }

        $department->delete();

        return response()->json(null, 204);
    }
}
