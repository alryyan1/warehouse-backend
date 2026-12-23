<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Rules\Active;
use App\Support\ArabicValidation;
use App\Support\BatchStock;
use App\Support\LocksStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    use LocksStock;
    use BatchStock;

    private const ATTRIBUTES = [
        'supplier_id' => 'المورد',
        'warehouse_id' => 'المخزن',
        'invoice_number' => 'رقم الفاتورة',
        'purchase_date' => 'تاريخ الفاتورة',
        'note' => 'الملاحظة',
        'item_id' => 'الصنف',
        'quantity' => 'الكمية',
        'unit_cost' => 'سعر الوحدة',
        'batch_number' => 'رقم الدفعة',
        'expiry_date' => 'تاريخ الصلاحية',
    ];

    private const RELATIONS = ['supplier', 'warehouse', 'user', 'items.item', 'purchaseOrder:id,status'];

    public function index(Request $request)
    {
        $query = Purchase::with(self::RELATIONS)
            ->latest('purchase_date')
            ->latest('id');

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('from_date')) {
            $query->whereDate('purchase_date', '>=', $request->date('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->whereDate('purchase_date', '<=', $request->date('to_date'));
        }

        return $query->paginate($this->perPage($request));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id', new Active('suppliers')],
            'warehouse_id' => ['required', 'exists:warehouses,id', new Active('warehouses')],
            'invoice_number' => ['nullable', 'string', 'max:255'],
            'purchase_date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $purchase = Purchase::create([
            'supplier_id' => $data['supplier_id'],
            'warehouse_id' => $data['warehouse_id'],
            'invoice_number' => $data['invoice_number'] ?? null,
            'purchase_date' => $data['purchase_date'],
            'total_amount' => 0,
            'status' => 'draft',
            'note' => $data['note'] ?? null,
            'user_id' => $request->user()->id,
        ]);

        return response()->json($purchase->load(self::RELATIONS), 201);
    }

    public function show(Purchase $purchase)
    {
        return $purchase->load(self::RELATIONS);
    }

    public function addItem(Request $request, Purchase $purchase)
    {
        $this->ensureDraft($purchase);

        if ($purchase->purchase_order_id) {
            throw ValidationException::withMessages([
                'item_id' => 'هذه الفاتورة استلام لأمر شراء، يمكن تعديل كميات أصناف الأمر فقط',
            ]);
        }

        $line = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        DB::transaction(function () use ($line, $purchase) {
            $locked = $this->lockDraft($purchase);
            $subtotal = $line['quantity'] * $line['unit_cost'];

            PurchaseItem::create([
                'purchase_id' => $locked->id,
                'item_id' => $line['item_id'],
                'quantity' => $line['quantity'],
                'unit_cost' => $line['unit_cost'],
                'subtotal' => $subtotal,
                'batch_number' => $line['batch_number'] ?? null,
                'expiry_date' => $line['expiry_date'] ?? null,
            ]);

            $locked->increment('total_amount', $subtotal);
        });

        return response()->json($purchase->refresh()->load(self::RELATIONS), 201);
    }

    public function updateItem(Request $request, Purchase $purchase, PurchaseItem $item)
    {
        $this->ensureDraft($purchase);
        $this->ensureBelongsToPurchase($purchase, $item);

        $line = $request->validate([
            'item_id' => ['required', 'exists:items,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'expiry_date' => ['nullable', 'date'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        DB::transaction(function () use ($line, $purchase, $item) {
            $locked = $this->lockDraft($purchase);
            // Re-read the line under the purchase lock so the total is adjusted from its current subtotal.
            $item->refresh();

            if ($item->purchase_order_item_id && (int) $line['item_id'] !== $item->item_id) {
                throw ValidationException::withMessages([
                    'item_id' => 'لا يمكن تغيير صنف سطر من أمر الشراء',
                ]);
            }
            $subtotal = $line['quantity'] * $line['unit_cost'];

            $locked->increment('total_amount', $subtotal - (float) $item->subtotal);

            $item->update([
                'item_id' => $line['item_id'],
                'quantity' => $line['quantity'],
                'unit_cost' => $line['unit_cost'],
                'subtotal' => $subtotal,
                'batch_number' => $line['batch_number'] ?? null,
                'expiry_date' => $line['expiry_date'] ?? null,
            ]);
        });

        return response()->json($purchase->refresh()->load(self::RELATIONS));
    }

    public function destroyItem(Purchase $purchase, PurchaseItem $item)
    {
        $this->ensureDraft($purchase);
        $this->ensureBelongsToPurchase($purchase, $item);

        DB::transaction(function () use ($purchase, $item) {
            $locked = $this->lockDraft($purchase);
            $item->refresh();

            $locked->decrement('total_amount', (float) $item->subtotal);
            $item->delete();
        });

        return response()->json($purchase->refresh()->load(self::RELATIONS));
    }

    public function confirm(Request $request, Purchase $purchase)
    {
        DB::transaction(function () use ($purchase, $request) {
            // Lock the purchase and re-check its status inside the transaction, so two concurrent
            // confirms cannot both pass the draft check and add the stock twice.
            $locked = $this->lockDraft($purchase);

            // The warehouse may have been deactivated after this draft was created.
            if (! $locked->warehouse->is_active) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'المخزن "'.$locked->warehouse->name.'" موقوف، لا يمكن تأكيد الفاتورة عليه',
                ]);
            }

            // Read the lines after the lock, so no line can be added or edited mid-confirm.
            // Ordered by item_id so stock rows are always locked in the same order (avoids deadlocks).
            $items = $locked->items()->orderBy('item_id')->orderBy('id')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن تأكيد فاتورة لا تحتوي على أصناف',
                ]);
            }

            foreach ($items as $item) {
                $expiryDate = $item->expiry_date?->toDateString();

                $stock = $this->lockOrCreateStock($item->item_id, $locked->warehouse_id);
                $stock->increment('quantity', $item->quantity);

                $this->addBatchStock(
                    $item->item_id,
                    $locked->warehouse_id,
                    $item->batch_number,
                    $expiryDate,
                    $item->quantity
                );

                StockMovement::create([
                    'item_id' => $item->item_id,
                    'warehouse_id' => $locked->warehouse_id,
                    'type' => 'in',
                    'quantity' => $item->quantity,
                    'note' => $locked->invoice_number
                        ? 'شراء - فاتورة رقم '.$locked->invoice_number
                        : 'شراء',
                    'user_id' => $request->user()->id,
                    'purchase_id' => $locked->id,
                    'batch_number' => $item->batch_number,
                    'expiry_date' => $expiryDate,
                ]);

                Item::whereKey($item->item_id)->update(['cost_price' => $item->unit_cost]);
            }

            if ($locked->purchase_order_id) {
                $this->recordReceipt($locked, $items);
            }

            $locked->update(['status' => 'confirmed']);
        });

        return response()->json($purchase->refresh()->load(self::RELATIONS));
    }

    /**
     * Adds this receipt's quantities to its purchase order and moves the order to partially
     * received / received. Must run inside the confirm transaction (after the purchase lock).
     */
    private function recordReceipt(Purchase $purchase, $items): void
    {
        $order = PurchaseOrder::whereKey($purchase->purchase_order_id)->lockForUpdate()->firstOrFail();

        if (! in_array($order->status, PurchaseOrder::RECEIVABLE, true)) {
            throw ValidationException::withMessages([
                'status' => 'أمر الشراء '.$order->number.' لم يعد قابلًا للاستلام',
            ]);
        }

        $orderLines = $order->items()->lockForUpdate()->with('item:id,name')->get()->keyBy('id');

        foreach ($items->whereNotNull('purchase_order_item_id')->groupBy('purchase_order_item_id') as $lineId => $received) {
            $orderLine = $orderLines->get($lineId);
            $quantity = $received->sum('quantity');

            if (! $orderLine) {
                throw ValidationException::withMessages(['items' => 'سطر غير موجود في أمر الشراء']);
            }

            if ($quantity > $orderLine->remaining_quantity) {
                throw ValidationException::withMessages([
                    'items' => 'الكمية المستلمة من "'.$orderLine->item->name.'" ('.$quantity
                        .') أكبر من المتبقي في أمر الشراء ('.$orderLine->remaining_quantity.')',
                ]);
            }

            $orderLine->increment('received_quantity', $quantity);
        }

        // increment() also updated the in-memory lines, so remaining_quantity is current.
        $fullyReceived = $orderLines->every(fn ($line) => $line->remaining_quantity === 0);
        $order->update(['status' => $fullyReceived ? 'received' : 'partially_received']);
    }

    /**
     * Lock the purchase row and make sure it is still a draft. Must be called inside a transaction.
     */
    private function lockDraft(Purchase $purchase): Purchase
    {
        $locked = Purchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
        $this->ensureDraft($locked);

        return $locked;
    }

    private function ensureDraft(Purchase $purchase): void
    {
        if ($purchase->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'الفاتورة مؤكدة بالفعل، لا يمكن تعديلها',
            ]);
        }
    }

    private function ensureBelongsToPurchase(Purchase $purchase, PurchaseItem $item): void
    {
        if ($item->purchase_id !== $purchase->id) {
            abort(404);
        }
    }
}
