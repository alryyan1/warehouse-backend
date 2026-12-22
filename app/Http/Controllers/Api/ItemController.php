<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;

class ItemController extends Controller
{
    private const ATTRIBUTES = [
        'barcode' => 'الباركود',
        'category_id' => 'الفئة',
        'name' => 'اسم الصنف',
        'unit' => 'الوحدة',
        'purchase_unit' => 'وحدة الشراء',
        'units_per_purchase_unit' => 'عدد الوحدات في وحدة الشراء',
        'cost_price' => 'سعر التكلفة',
    ];

    public function index(Request $request)
    {
        $items = Item::with('category')
            ->withSum('stocks as quantity_on_hand', 'quantity')
            ->orderBy('name')
            ->get();

        return $this->canSeeStock($request) ? $items : $items->makeHidden(self::STOCK_FIELDS);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'barcode' => ['nullable', 'string', 'max:100', 'unique:items,barcode'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:50'],
            'purchase_unit' => ['nullable', 'string', 'max:50'],
            'units_per_purchase_unit' => ['integer', 'min:1'],
            'cost_price' => ['numeric', 'min:0'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        return response()->json(Item::create($data)->load('category'), 201);
    }

    public function show(Request $request, Item $item)
    {
        $item->load('category')->loadSum('stocks as quantity_on_hand', 'quantity');

        return $this->canSeeStock($request) ? $item : $item->makeHidden(self::STOCK_FIELDS);
    }

    /** Cost and balance are hidden from users who may only browse the catalog (e.g. department staff). */
    private const STOCK_FIELDS = ['cost_price', 'quantity_on_hand'];

    private function canSeeStock(Request $request): bool
    {
        return $request->user()->can('stocks.view');
    }

    public function update(Request $request, Item $item)
    {
        $data = $request->validate([
            'barcode' => ['nullable', 'string', 'max:100', 'unique:items,barcode,'.$item->id],
            'category_id' => ['nullable', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:50'],
            'purchase_unit' => ['nullable', 'string', 'max:50'],
            'units_per_purchase_unit' => ['integer', 'min:1'],
            'cost_price' => ['numeric', 'min:0'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $item->update($data);

        return $item->load('category');
    }

}
