<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Requisition;
use App\Models\RequisitionItem;
use App\Models\StockMovement;
use App\Services\WhatsAppService;
use App\Support\ArabicValidation;
use App\Support\BatchStock;
use App\Support\LocksStock;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RequisitionController extends Controller
{
    use LocksStock;
    use BatchStock;

    public function __construct(private readonly WhatsAppService $whatsApp) {}

    private const ATTRIBUTES = [
        'warehouse_id' => 'المخزن',
        'department_id' => 'القسم',
        'note' => 'الملاحظة',
        'review_note' => 'ملاحظة المراجعة',
        'items' => 'الأصناف',
        'items.*.item_id' => 'الصنف',
        'items.*.quantity' => 'الكمية',
        'items.*.requisition_item_id' => 'سطر الطلب',
        'items.*.approved_quantity' => 'الكمية المعتمدة',
    ];

    public function index(Request $request)
    {
        $query = Requisition::with(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', 'items.item.stocks'])
            ->latest('created_at');

        if (! $request->user()->isAdmin()) {
            $query->where('department_id', $request->user()->department_id);
        } elseif ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->integer('warehouse_id'));
        }

        return $query->limit(200)->get();
    }

    public function store(Request $request)
    {
        $isAdmin = $request->user()->isAdmin();

        if (! $isAdmin && ! $request->user()->department_id) {
            throw ValidationException::withMessages([
                'department_id' => 'حسابك غير مرتبط بأي قسم، يرجى التواصل مع الإدارة',
            ]);
        }

        $data = $request->validate([
            'department_id' => [$isAdmin ? 'required' : 'nullable', 'exists:departments,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $departmentId = $isAdmin ? $data['department_id'] : $request->user()->department_id;

        $requisition = DB::transaction(function () use ($data, $request, $departmentId) {
            $requisition = Requisition::create([
                'department_id' => $departmentId,
                'warehouse_id' => $data['warehouse_id'],
                'status' => 'pending',
                'requested_by' => $request->user()->id,
                'note' => $data['note'] ?? null,
            ]);

            foreach ($data['items'] as $line) {
                RequisitionItem::create([
                    'requisition_id' => $requisition->id,
                    'item_id' => $line['item_id'],
                    'requested_quantity' => $line['quantity'],
                ]);
            }

            return $requisition;
        });

        $requisition->load(['department', 'warehouse', 'requestedByUser', 'items.item']);

        $this->notifyWarehouseManager($requisition);

        return response()->json($requisition, 201);
    }

    private function notifyWarehouseManager(Requisition $requisition): void
    {
        $managerPhone = $requisition->warehouse->manager_phone ?? null;

        if (! $managerPhone || ! $this->whatsApp->isConfigured()) {
            return;
        }

        try {
            $this->whatsApp->sendTemplateMessage($managerPhone, 'department_requisition_alert', 'ar', [
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => (string) $requisition->id],
                        ['type' => 'text', 'text' => $requisition->department->name],
                        ['type' => 'text', 'text' => $requisition->requestedByUser->name],
                    ],
                ],
            ]);
        } catch (RequestException $exception) {
            Log::warning('Failed to notify warehouse manager of new requisition via WhatsApp', [
                'requisition_id' => $requisition->id,
                'error' => $exception->response?->json(),
            ]);
        }
    }

    public function show(Request $request, Requisition $requisition)
    {
        if (! $request->user()->isAdmin() && $requisition->department_id !== $request->user()->department_id) {
            abort(403);
        }

        return $requisition->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', 'items.item']);
    }

    public function approve(Request $request, Requisition $requisition)
    {
        if ($requisition->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => 'تم معالجة هذا الطلب مسبقًا',
            ]);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.requisition_item_id' => ['required', 'exists:requisition_items,id'],
            'items.*.approved_quantity' => ['required', 'integer', 'min:0'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        DB::transaction(function () use ($data, $request, $requisition) {
            foreach ($data['items'] as $line) {
                $requisitionItem = RequisitionItem::with('item')
                    ->where('requisition_id', $requisition->id)
                    ->whereKey($line['requisition_item_id'])
                    ->firstOrFail();

                $approvedQuantity = $line['approved_quantity'];

                if ($approvedQuantity > $requisitionItem->requested_quantity) {
                    throw ValidationException::withMessages([
                        'items' => 'الكمية المعتمدة لصنف "'.$requisitionItem->item->name.'" أكبر من الكمية المطلوبة',
                    ]);
                }

                if ($approvedQuantity > 0) {
                    $stock = $this->lockOrCreateStock($requisitionItem->item_id, $requisition->warehouse_id);

                    if ($stock->quantity < $approvedQuantity) {
                        throw ValidationException::withMessages([
                            'items' => 'الكمية المطلوبة لصنف "'.$requisitionItem->item->name.'" أكبر من الرصيد المتاح ('.$stock->quantity.')',
                        ]);
                    }

                    $stock->decrement('quantity', $approvedQuantity);
                    $this->consumeBatchStockFifo($requisitionItem->item_id, $requisition->warehouse_id, $approvedQuantity);

                    StockMovement::create([
                        'item_id' => $requisitionItem->item_id,
                        'warehouse_id' => $requisition->warehouse_id,
                        'type' => 'out',
                        'quantity' => $approvedQuantity,
                        'note' => 'صرف طلب قسم: '.$requisition->department->name,
                        'user_id' => $request->user()->id,
                        'requisition_id' => $requisition->id,
                    ]);
                }

                $requisitionItem->update(['approved_quantity' => $approvedQuantity]);
            }

            $requisition->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        return $requisition->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', 'items.item']);
    }

    public function reject(Request $request, Requisition $requisition)
    {
        if ($requisition->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => 'تم معالجة هذا الطلب مسبقًا',
            ]);
        }

        $data = $request->validate([
            'review_note' => ['nullable', 'string', 'max:255'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $requisition->update([
            'status' => 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'] ?? null,
        ]);

        return $requisition->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', 'items.item']);
    }
}
