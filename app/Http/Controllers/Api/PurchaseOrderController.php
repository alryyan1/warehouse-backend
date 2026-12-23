<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Rules\Active;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase order (أمر شراء) to a supplier.
 * draft -> approved -> partially_received -> received, or cancelled.
 *
 * Goods are received through an ordinary purchase invoice linked to the order (see receive()),
 * and PurchaseController::confirm() adds the stock and updates the received quantities.
 */
class PurchaseOrderController extends Controller
{
    private const ATTRIBUTES = [
        'supplier_id' => 'المورد',
        'warehouse_id' => 'المخزن',
        'purchase_request_id' => 'طلب الشراء',
        'order_date' => 'تاريخ الأمر',
        'expected_date' => 'تاريخ التوريد المتوقع',
        'note' => 'الملاحظة',
        'items' => 'الأصناف',
        'items.*.item_id' => 'الصنف',
        'items.*.quantity' => 'الكمية',
        'items.*.unit_cost' => 'سعر الوحدة',
    ];

    private const RELATIONS = [
        'supplier', 'warehouse', 'createdByUser', 'approvedByUser', 'items.item',
        'purchaseRequest:id,status',
        'receipts:id,purchase_order_id,invoice_number,purchase_date,status,total_amount',
    ];

    public function index(Request $request)
    {
        $query = PurchaseOrder::with(self::RELATIONS)->latest('order_date')->latest('id');

        foreach (['supplier_id', 'warehouse_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->integer($filter));
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $query->paginate($this->perPage($request));
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        return $purchaseOrder->load(self::RELATIONS);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, creating: true);

        $order = DB::transaction(function () use ($data, $request) {
            if (! empty($data['purchase_request_id'])) {
                // One order per request: lock it so two orders can't be raised from it at once.
                $purchaseRequest = PurchaseRequest::whereKey($data['purchase_request_id'])->lockForUpdate()->firstOrFail();

                if ($purchaseRequest->status !== 'approved') {
                    throw ValidationException::withMessages([
                        'purchase_request_id' => 'يمكن إنشاء أمر شراء من طلب شراء معتمد فقط',
                    ]);
                }

                $purchaseRequest->update(['status' => 'ordered']);
            }

            $order = PurchaseOrder::create([
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'purchase_request_id' => $data['purchase_request_id'] ?? null,
                'status' => 'draft',
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $this->replaceItems($order, $data['items']);

            return $order;
        });

        return response()->json($order->load(self::RELATIONS), 201);
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder)
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($purchaseOrder, $data) {
            $locked = $this->lock($purchaseOrder);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن تعديل أمر شراء بعد اعتماده',
                ]);
            }

            $locked->update([
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'note' => $data['note'] ?? null,
            ]);

            $this->replaceItems($locked, $data['items']);
        });

        return $purchaseOrder->refresh()->load(self::RELATIONS);
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder)
    {
        DB::transaction(function () use ($purchaseOrder, $request) {
            $locked = $this->lock($purchaseOrder);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'أمر الشراء معتمد بالفعل',
                ]);
            }

            $locked->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);
        });

        return $purchaseOrder->refresh()->load(self::RELATIONS);
    }

    /**
     * Stops the order. Anything already received stays in stock; the rest will not be received.
     * If nothing was received, its purchase request goes back to approved so a new order can be raised.
     */
    public function cancel(PurchaseOrder $purchaseOrder)
    {
        DB::transaction(function () use ($purchaseOrder) {
            $locked = $this->lock($purchaseOrder);

            if (in_array($locked->status, ['received', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'status' => $locked->status === 'received' ? 'تم استلام أمر الشراء بالكامل' : 'أمر الشراء ملغى بالفعل',
                ]);
            }

            if ($locked->receipts()->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'يوجد استلام غير مؤكد لهذا الأمر، أكّده أو احذف أصنافه أولًا',
                ]);
            }

            $nothingReceived = ! $locked->items()->where('received_quantity', '>', 0)->exists();

            $locked->update(['status' => 'cancelled']);

            if ($nothingReceived && $locked->purchase_request_id) {
                PurchaseRequest::whereKey($locked->purchase_request_id)
                    ->where('status', 'ordered')
                    ->update(['status' => 'approved']);
            }
        });

        return $purchaseOrder->refresh()->load(self::RELATIONS);
    }

    /**
     * Opens a draft purchase invoice for what is still to be received, at the ordered prices.
     * The user then adjusts quantities, adds batch/expiry and confirms it like any purchase.
     * Only one open receipt per order: if one exists it is returned instead.
     */
    public function receive(Request $request, PurchaseOrder $purchaseOrder)
    {
        [$purchase, $created] = DB::transaction(function () use ($purchaseOrder, $request) {
            $locked = $this->lock($purchaseOrder);

            if (! in_array($locked->status, PurchaseOrder::RECEIVABLE, true)) {
                throw ValidationException::withMessages([
                    'status' => $locked->status === 'draft'
                        ? 'يجب اعتماد أمر الشراء قبل الاستلام'
                        : 'لا يوجد ما يُستلم في هذا الأمر',
                ]);
            }

            if ($open = $locked->receipts()->where('status', 'draft')->first()) {
                return [$open, false];
            }

            $lines = $locked->items()->orderBy('id')->get()->filter(fn ($line) => $line->remaining_quantity > 0);

            $purchase = Purchase::create([
                'supplier_id' => $locked->supplier_id,
                'warehouse_id' => $locked->warehouse_id,
                'purchase_order_id' => $locked->id,
                'purchase_date' => now()->toDateString(),
                'total_amount' => 0,
                'status' => 'draft',
                'note' => 'استلام أمر الشراء '.$locked->number,
                'user_id' => $request->user()->id,
            ]);

            $total = 0;
            foreach ($lines as $line) {
                $subtotal = $line->remaining_quantity * $line->unit_cost;
                $total += $subtotal;

                $purchase->items()->create([
                    'purchase_order_item_id' => $line->id,
                    'item_id' => $line->item_id,
                    'quantity' => $line->remaining_quantity,
                    'unit_cost' => $line->unit_cost,
                    'subtotal' => $subtotal,
                ]);
            }

            $purchase->update(['total_amount' => $total]);

            return [$purchase, true];
        });

        return response()->json(
            $purchase->load(['supplier', 'warehouse', 'user', 'items.item', 'purchaseOrder:id,status']),
            $created ? 201 : 200
        );
    }

    private function validated(Request $request, bool $creating = false): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id', new Active('suppliers')],
            'warehouse_id' => ['required', 'exists:warehouses,id', new Active('warehouses')],
            'purchase_request_id' => $creating ? ['nullable', 'exists:purchase_requests,id'] : ['prohibited'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'distinct', 'exists:items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);
    }

    private function replaceItems(PurchaseOrder $order, array $lines): void
    {
        $order->items()->delete();

        $total = 0;
        foreach ($lines as $line) {
            $subtotal = $line['quantity'] * $line['unit_cost'];
            $total += $subtotal;

            $order->items()->create([
                'item_id' => $line['item_id'],
                'quantity' => $line['quantity'],
                'unit_cost' => $line['unit_cost'],
                'subtotal' => $subtotal,
            ]);
        }

        $order->update(['total_amount' => $total]);
    }

    /** Lock the order row. Must be called inside a transaction. */
    private function lock(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
    }
}
