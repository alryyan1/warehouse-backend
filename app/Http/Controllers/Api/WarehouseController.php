<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\Requisition;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        $id = $warehouse->id;

        $inUse = StockMovement::where('warehouse_id', $id)->orWhere('to_warehouse_id', $id)->exists()
            || Purchase::where('warehouse_id', $id)->exists()
            || Requisition::where('warehouse_id', $id)->exists()
            || Stock::where('warehouse_id', $id)->where('quantity', '>', 0)->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'name' => 'لا يمكن حذف مخزن له حركات أو رصيد أو فواتير أو طلبات، يمكنك إيقافه بدلًا من ذلك',
            ]);
        }

        $warehouse->delete();

        return response()->json(null, 204);
    }
}
