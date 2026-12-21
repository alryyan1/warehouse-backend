<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    private const ATTRIBUTES = [
        'name' => 'اسم المخزن',
        'location' => 'الموقع',
        'manager_phone' => 'رقم واتساب مدير المخزن',
        'is_active' => 'الحالة',
    ];

    public function index()
    {
        return Warehouse::orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'manager_phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        return response()->json(Warehouse::create($data), 201);
    }

    public function show(Warehouse $warehouse)
    {
        return $warehouse;
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'manager_phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $warehouse->update($data);

        return $warehouse;
    }

    public function destroy(Warehouse $warehouse)
    {
        $warehouse->delete();

        return response()->json(null, 204);
    }
}
