<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function stats()
    {
        return response()->json([
            'movements_trend' => $this->movementsTrend(),
            'top_items' => $this->topMovingItems(),
            'stock_value_by_warehouse' => $this->stockValueByWarehouse(),
        ]);
    }

    private function movementsTrend(): array
    {
        $days = 14;
        $start = Carbon::today()->subDays($days - 1);

        $rows = StockMovement::selectRaw(
            "DATE(created_at) as date, ".
            "SUM(CASE WHEN type = 'in' THEN quantity ELSE 0 END) as in_quantity, ".
            "SUM(CASE WHEN type = 'out' THEN quantity ELSE 0 END) as out_quantity"
        )
            ->where('created_at', '>=', $start)
            ->groupBy('date')
            ->get()
            ->keyBy('date');

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i)->toDateString();
            $row = $rows->get($date);
            $series[] = [
                'date' => $date,
                'in' => (int) ($row->in_quantity ?? 0),
                'out' => (int) ($row->out_quantity ?? 0),
            ];
        }

        return $series;
    }

    private function topMovingItems(): array
    {
        return StockMovement::query()
            ->join('items', 'items.id', '=', 'stock_movements.item_id')
            ->where('stock_movements.type', 'out')
            ->where('stock_movements.created_at', '>=', Carbon::today()->subDays(29))
            ->groupBy('items.id', 'items.name')
            ->selectRaw('items.name as name, SUM(stock_movements.quantity) as quantity')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'quantity' => (int) $row->quantity])
            ->all();
    }

    private function stockValueByWarehouse(): array
    {
        return Stock::query()
            ->join('items', 'items.id', '=', 'stocks.item_id')
            ->join('warehouses', 'warehouses.id', '=', 'stocks.warehouse_id')
            ->groupBy('warehouses.id', 'warehouses.name')
            ->selectRaw('warehouses.name as warehouse, SUM(stocks.quantity * items.cost_price) as value')
            ->orderByDesc('value')
            ->get()
            ->map(fn ($row) => ['warehouse' => $row->warehouse, 'value' => round((float) $row->value, 2)])
            ->all();
    }
}
