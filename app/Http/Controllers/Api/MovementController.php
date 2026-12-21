<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use App\Rules\Active;
use App\Support\ArabicValidation;
use App\Support\BatchStock;
use App\Support\LocksStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MovementController extends Controller
{
    use LocksStock;
    use BatchStock;

    private const ATTRIBUTES = [
        'item_id' => 'الصنف',
        'warehouse_id' => 'المخزن',
        'from_warehouse_id' => 'المخزن المصدر',
        'to_warehouse_id' => 'المخزن الوجهة',
        'quantity' => 'الكمية',
        'note' => 'الملاحظة',
        'batch_number' => 'رقم الدفعة',
        'expiry_date' => 'تاريخ الصلاحية',
    ];

    public function index(Request $request)
    {
        $query = StockMovement::with(['item', 'warehouse', 'toWarehouse', 'user'])
            ->latest('created_at')
            ->latest('id');

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->integer('item_id'));
        }

        if ($request->filled('warehouse_id')) {
            $warehouseId = $request->integer('warehouse_id');
            $query->where(fn ($q) => $q->where('warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->date('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->date('to_date'));
        }

        return $query->paginate($this->perPage($request));
    }

    public function in(Request $request)
    {
        $data = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id', new Active('warehouses')],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $movement = DB::transaction(function () use ($data, $request) {
            $stock = $this->lockOrCreateStock($data['item_id'], $data['warehouse_id']);
            $stock->increment('quantity', $data['quantity']);

            $this->addBatchStock(
                $data['item_id'],
                $data['warehouse_id'],
                $data['batch_number'] ?? null,
                $data['expiry_date'] ?? null,
                $data['quantity']
            );

            return StockMovement::create([
                'item_id' => $data['item_id'],
                'warehouse_id' => $data['warehouse_id'],
                'type' => 'in',
                'quantity' => $data['quantity'],
                'note' => $data['note'] ?? null,
                'user_id' => $request->user()->id,
                'batch_number' => $data['batch_number'] ?? null,
                'expiry_date' => $data['expiry_date'] ?? null,
            ]);
        });

        return response()->json($movement, 201);
    }

    public function out(Request $request)
    {
        $data = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $movement = DB::transaction(function () use ($data, $request) {
            $stock = $this->lockOrCreateStock($data['item_id'], $data['warehouse_id']);

            if ($stock->quantity < $data['quantity']) {
                throw ValidationException::withMessages([
                    'quantity' => 'الكمية المطلوبة أكبر من الرصيد المتاح ('.$stock->quantity.')',
                ]);
            }

            $stock->decrement('quantity', $data['quantity']);
            $this->consumeBatchStockFifo($data['item_id'], $data['warehouse_id'], $data['quantity']);

            return StockMovement::create([
                'item_id' => $data['item_id'],
                'warehouse_id' => $data['warehouse_id'],
                'type' => 'out',
                'quantity' => $data['quantity'],
                'note' => $data['note'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });

        return response()->json($movement, 201);
    }

    public function transfer(Request $request)
    {
        $data = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'from_warehouse_id' => ['required', 'exists:warehouses,id', 'different:to_warehouse_id'],
            // The source may be inactive (so a deactivated warehouse can still be emptied), the destination may not.
            'to_warehouse_id' => ['required', 'exists:warehouses,id', new Active('warehouses')],
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $movement = DB::transaction(function () use ($data, $request) {
            // Lock both rows in a consistent order (ascending warehouse_id) to avoid deadlocks
            // when two transfers between the same pair of warehouses run concurrently.
            $locked = $data['from_warehouse_id'] < $data['to_warehouse_id']
                ? [$data['from_warehouse_id'], $data['to_warehouse_id']]
                : [$data['to_warehouse_id'], $data['from_warehouse_id']];

            $stocks = [];
            foreach ($locked as $warehouseId) {
                $stocks[$warehouseId] = $this->lockOrCreateStock($data['item_id'], $warehouseId);
            }

            $source = $stocks[$data['from_warehouse_id']];
            $destination = $stocks[$data['to_warehouse_id']];

            if ($source->quantity < $data['quantity']) {
                throw ValidationException::withMessages([
                    'quantity' => 'الكمية المطلوبة أكبر من الرصيد المتاح في المخزن المصدر ('.$source->quantity.')',
                ]);
            }

            $source->decrement('quantity', $data['quantity']);
            $destination->increment('quantity', $data['quantity']);

            $consumed = $this->consumeBatchStockFifo($data['item_id'], $data['from_warehouse_id'], $data['quantity']);
            foreach ($consumed as $chunk) {
                $this->addBatchStock(
                    $data['item_id'],
                    $data['to_warehouse_id'],
                    $chunk['batch_number'],
                    $chunk['expiry_date'],
                    $chunk['quantity']
                );
            }

            return StockMovement::create([
                'item_id' => $data['item_id'],
                'warehouse_id' => $data['from_warehouse_id'],
                'to_warehouse_id' => $data['to_warehouse_id'],
                'type' => 'transfer',
                'quantity' => $data['quantity'],
                'note' => $data['note'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });

        return response()->json($movement, 201);
    }
}
