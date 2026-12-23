<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Requisition;
use App\Models\RequisitionItem;
use App\Models\StockMovement;
use App\Rules\Active;
use App\Services\WhatsAppService;
use App\Support\ArabicValidation;
use App\Support\BatchStock;
use App\Support\LocksStock;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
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
        'item_id' => 'الصنف',
        'quantity' => 'الكمية',
    ];

    public function index(Request $request)
    {
        $query = Requisition::with(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', $this->itemsRelation($request)])
            ->latest('created_at')
            ->latest('id');

        if (! $this->seesAllDepartments($request)) {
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

        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->date('date'));
        }

        return $query->paginate($this->perPage($request));
    }

    public function store(Request $request)
    {
        // Users who work across departments (admin, storekeeper) choose the department;
        // everyone else always requests for their own.
        $picksDepartment = $this->seesAllDepartments($request);

        if (! $picksDepartment && ! $request->user()->department_id) {
            throw ValidationException::withMessages([
                'department_id' => 'حسابك غير مرتبط بأي قسم، يرجى التواصل مع الإدارة',
            ]);
        }

        $data = $request->validate([
            'department_id' => [$picksDepartment ? 'required' : 'nullable', 'exists:departments,id', new Active('departments')],
            'warehouse_id' => ['required', 'exists:warehouses,id', new Active('warehouses')],
            'note' => ['nullable', 'string', 'max:255'],
            // Items are no longer required at creation: the requisition is created as an empty
            // pending header first, and items are added to it one at a time afterwards.
            'items' => ['sometimes', 'array'],
            // One line per item: the same item twice would be reviewed and issued as two separate lines.
            'items.*.item_id' => ['required', 'distinct', 'exists:items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $departmentId = $picksDepartment ? $data['department_id'] : $request->user()->department_id;

        if (! $picksDepartment && ! $request->user()->department?->is_active) {
            throw ValidationException::withMessages([
                'department_id' => 'قسمك موقوف، لا يمكن إنشاء طلبات جديدة',
            ]);
        }

        $requisition = DB::transaction(function () use ($data, $request, $departmentId) {
            // Created as a draft: the department can still freely add/remove items.
            // The warehouse manager isn't notified, and can't approve it, until it's submitted.
            $requisition = Requisition::create([
                'daily_number' => $this->nextDailyNumber(),
                'department_id' => $departmentId,
                'warehouse_id' => $data['warehouse_id'],
                'status' => 'draft',
                'requested_by' => $request->user()->id,
                'note' => $data['note'] ?? null,
            ]);

            foreach ($data['items'] ?? [] as $line) {
                RequisitionItem::create([
                    'requisition_id' => $requisition->id,
                    'item_id' => $line['item_id'],
                    'requested_quantity' => $line['quantity'],
                ]);
            }

            return $requisition;
        });

        $requisition->load(['department', 'warehouse', 'requestedByUser', $this->itemsRelation($request)]);

        return response()->json($requisition, 201);
    }

    // The department is done adding items and sends the requisition off for review: it
    // becomes 'pending' (items lock), and this is the point the warehouse manager is
    // notified — not at creation, since a draft might still be empty or half-filled.
    public function submit(Request $request, Requisition $requisition)
    {
        if (! $this->seesAllDepartments($request) && $requisition->department_id !== $request->user()->department_id) {
            abort(403);
        }

        if ($requisition->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'تم إرسال هذا الطلب مسبقًا',
            ]);
        }

        if (! $requisition->items()->exists()) {
            throw ValidationException::withMessages([
                'items' => 'أضف صنفًا واحدًا على الأقل قبل إرسال الطلب',
            ]);
        }

        $requisition->update(['status' => 'pending']);
        $requisition->load(['department', 'warehouse', 'requestedByUser']);

        $this->notifyWarehouseManager($requisition);

        return $requisition->load(['reviewedByUser', $this->itemsRelation($request)]);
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
        } catch (HttpClientException $exception) {
            // The requisition is already saved: a WhatsApp failure (API error, timeout or no network)
            // must not turn into an error response, or the user would retry and create a duplicate.
            Log::warning('Failed to notify warehouse manager of new requisition via WhatsApp', [
                'requisition_id' => $requisition->id,
                'error' => $exception instanceof RequestException ? $exception->response->json() : $exception->getMessage(),
            ]);
        }
    }

    public function show(Request $request, Requisition $requisition)
    {
        if (! $this->seesAllDepartments($request) && $requisition->department_id !== $request->user()->department_id) {
            abort(403);
        }

        return $requisition->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', $this->itemsRelation($request)]);
    }

    public function addItem(Request $request, Requisition $requisition)
    {
        $this->ensureEditable($request, $requisition);

        $line = $request->validate([
            'item_id' => [
                'required',
                'exists:items,id',
                Rule::unique('requisition_items', 'item_id')->where('requisition_id', $requisition->id),
            ],
            'quantity' => ['required', 'integer', 'min:1'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        RequisitionItem::create([
            'requisition_id' => $requisition->id,
            'item_id' => $line['item_id'],
            'requested_quantity' => $line['quantity'],
        ]);

        return response()->json(
            $requisition->refresh()->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', $this->itemsRelation($request)]),
            201
        );
    }

    public function destroyItem(Request $request, Requisition $requisition, RequisitionItem $item)
    {
        $this->ensureEditable($request, $requisition);

        if ($item->requisition_id !== $requisition->id) {
            abort(404);
        }

        $item->delete();

        return $requisition->refresh()->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', $this->itemsRelation($request)]);
    }

    public function approve(Request $request, Requisition $requisition)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.requisition_item_id' => ['required', 'integer', 'distinct', 'exists:requisition_items,id'],
            'items.*.approved_quantity' => ['required', 'integer', 'min:0'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        DB::transaction(function () use ($data, $request, $requisition) {
            // Lock the requisition row and re-check its status inside the transaction, so two
            // concurrent approvals cannot both pass the check and deduct stock twice.
            $locked = Requisition::whereKey($requisition->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => $locked->status === 'draft'
                        ? 'يجب إرسال الطلب للمراجعة أولًا'
                        : 'تم معالجة هذا الطلب مسبقًا',
                ]);
            }

            $requisitionItems = RequisitionItem::with('item')
                ->where('requisition_id', $locked->id)
                ->get()
                ->keyBy('id');

            $approved = collect($data['items'])->mapWithKeys(fn ($line) => [
                (int) $line['requisition_item_id'] => (int) $line['approved_quantity'],
            ]);

            // Every line of the requisition must be decided, and only its own lines.
            if ($approved->count() !== $requisitionItems->count()
                || $requisitionItems->keys()->diff($approved->keys())->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'يجب تحديد الكمية المعتمدة لجميع أصناف الطلب',
                ]);
            }

            // Process lines in item_id order so stock rows are always locked in the same order (avoids deadlocks).
            foreach ($requisitionItems->sortBy('item_id') as $requisitionItem) {
                $approvedQuantity = $approved[$requisitionItem->id];

                if ($approvedQuantity > $requisitionItem->requested_quantity) {
                    throw ValidationException::withMessages([
                        'items' => 'الكمية المعتمدة لصنف "'.$requisitionItem->item->name.'" أكبر من الكمية المطلوبة',
                    ]);
                }

                if ($approvedQuantity > 0) {
                    $stock = $this->lockOrCreateStock($requisitionItem->item_id, $locked->warehouse_id);

                    if ($stock->quantity < $approvedQuantity) {
                        throw ValidationException::withMessages([
                            'items' => 'الكمية المطلوبة لصنف "'.$requisitionItem->item->name.'" أكبر من الرصيد المتاح ('.$stock->quantity.')',
                        ]);
                    }

                    $stock->decrement('quantity', $approvedQuantity);
                    $this->consumeBatchStockFifo($requisitionItem->item_id, $locked->warehouse_id, $approvedQuantity);

                    StockMovement::create([
                        'item_id' => $requisitionItem->item_id,
                        'warehouse_id' => $locked->warehouse_id,
                        'type' => 'out',
                        'quantity' => $approvedQuantity,
                        'note' => 'صرف طلب قسم: '.$locked->department->name,
                        'user_id' => $request->user()->id,
                        'requisition_id' => $locked->id,
                    ]);
                }

                $requisitionItem->update(['approved_quantity' => $approvedQuantity]);
            }

            $locked->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        return $requisition->refresh()->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', $this->itemsRelation($request)]);
    }

    public function reject(Request $request, Requisition $requisition)
    {
        if ($requisition->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => $requisition->status === 'draft'
                    ? 'يجب إرسال الطلب للمراجعة أولًا'
                    : 'تم معالجة هذا الطلب مسبقًا',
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

        return $requisition->load(['department', 'warehouse', 'requestedByUser', 'reviewedByUser', $this->itemsRelation($request)]);
    }

    private function seesAllDepartments(Request $request): bool
    {
        return $request->user()->can('requisitions.view.all');
    }

    // A small, human-friendly counter that restarts at 1 every day, shown to warehouse
    // staff instead of the database id. Locks today's rows first so two requisitions
    // created at the same moment can't be handed the same number.
    private function nextDailyNumber(): int
    {
        $max = Requisition::whereDate('created_at', now()->toDateString())
            ->lockForUpdate()
            ->max('daily_number');

        return ($max ?? 0) + 1;
    }

    // Per-warehouse balances are only needed (and only shown) to people who review requests.
    private function itemsRelation(Request $request): string
    {
        return $request->user()->can('stocks.view') ? 'items.item.stocks' : 'items.item';
    }

    private function ensureEditable(Request $request, Requisition $requisition): void
    {
        if ($requisition->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => $requisition->status === 'pending'
                    ? 'تم إرسال هذا الطلب للمراجعة، لا يمكن تعديل أصنافه'
                    : 'تم معالجة هذا الطلب مسبقًا، لا يمكن تعديل أصنافه',
            ]);
        }

        if (! $this->seesAllDepartments($request) && $requisition->department_id !== $request->user()->department_id) {
            abort(403);
        }
    }
}
