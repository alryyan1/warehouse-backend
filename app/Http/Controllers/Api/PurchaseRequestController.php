<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest;
use App\Rules\Active;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase request (طلب شراء): asks for items to be bought for a warehouse.
 * pending -> approved -> ordered (a purchase order was created from it), or rejected / cancelled.
 */
class PurchaseRequestController extends Controller
{
    private const ATTRIBUTES = [
        'warehouse_id' => 'المخزن',
        'needed_by' => 'مطلوب قبل',
        'note' => 'الملاحظة',
        'review_note' => 'ملاحظة المراجعة',
        'items' => 'الأصناف',
        'items.*.item_id' => 'الصنف',
        'items.*.quantity' => 'الكمية',
        'items.*.note' => 'ملاحظة الصنف',
    ];

    private const RELATIONS = ['warehouse', 'requestedByUser', 'reviewedByUser', 'items.item', 'purchaseOrder:id,purchase_request_id,status'];

    public function index(Request $request)
    {
        $query = PurchaseRequest::with(self::RELATIONS)->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        return $query->paginate($this->perPage($request));
    }

    public function show(PurchaseRequest $purchaseRequest)
    {
        return $purchaseRequest->load(self::RELATIONS);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id', new Active('warehouses')],
            'needed_by' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'distinct', 'exists:items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $purchaseRequest = DB::transaction(function () use ($data, $request) {
            $purchaseRequest = PurchaseRequest::create([
                'warehouse_id' => $data['warehouse_id'],
                'status' => 'pending',
                'needed_by' => $data['needed_by'] ?? null,
                'note' => $data['note'] ?? null,
                'requested_by' => $request->user()->id,
            ]);

            $purchaseRequest->items()->createMany(array_map(fn ($line) => [
                'item_id' => $line['item_id'],
                'quantity' => $line['quantity'],
                'note' => $line['note'] ?? null,
            ], $data['items']));

            return $purchaseRequest;
        });

        return response()->json($purchaseRequest->load(self::RELATIONS), 201);
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest)
    {
        return $this->review($request, $purchaseRequest, 'approved');
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest)
    {
        return $this->review($request, $purchaseRequest, 'rejected');
    }

    /** The requester, or anyone who reviews requests, can withdraw a request not yet ordered. */
    public function cancel(Request $request, PurchaseRequest $purchaseRequest)
    {
        $user = $request->user();
        if ($purchaseRequest->requested_by !== $user->id && ! $user->can('purchase_requests.approve')) {
            abort(403, 'غير مصرح لك بهذا الإجراء');
        }

        DB::transaction(function () use ($purchaseRequest) {
            $locked = PurchaseRequest::whereKey($purchaseRequest->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['pending', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن إلغاء طلب '.$this->statusLabel($locked->status),
                ]);
            }

            $locked->update(['status' => 'cancelled']);
        });

        return $purchaseRequest->refresh()->load(self::RELATIONS);
    }

    private function review(Request $request, PurchaseRequest $purchaseRequest, string $status)
    {
        $data = $request->validate([
            'review_note' => ['nullable', 'string', 'max:255'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        DB::transaction(function () use ($purchaseRequest, $status, $data, $request) {
            // Lock and re-check, so two reviewers can't both act on the same request.
            $locked = PurchaseRequest::whereKey($purchaseRequest->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'تمت مراجعة هذا الطلب بالفعل',
                ]);
            }

            $locked->update([
                'status' => $status,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
            ]);
        });

        return $purchaseRequest->refresh()->load(self::RELATIONS);
    }

    private function statusLabel(string $status): string
    {
        return [
            'rejected' => 'مرفوض',
            'ordered' => 'صدر له أمر شراء',
            'cancelled' => 'ملغى',
        ][$status] ?? $status;
    }
}
