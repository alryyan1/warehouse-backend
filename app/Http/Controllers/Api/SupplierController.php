<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    private const ATTRIBUTES = [
        'name' => 'اسم المورد',
        'phone' => 'رقم الهاتف',
        'address' => 'العنوان',
        'notes' => 'ملاحظات',
        'is_active' => 'الحالة',
    ];

    public function index()
    {
        return Supplier::orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        return response()->json(Supplier::create($data), 201);
    }

    public function show(Supplier $supplier)
    {
        return $supplier;
    }

    public function update(Request $request, Supplier $supplier)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $supplier->update($data);

        return $supplier;
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->purchases()->exists()) {
            throw ValidationException::withMessages([
                'name' => 'لا يمكن حذف مورد له فواتير شراء مسجلة',
            ]);
        }

        $supplier->delete();

        return response()->json(null, 204);
    }
}
