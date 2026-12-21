<?php

namespace App\Support;

use App\Models\Stock;

trait LocksStock
{
    private function lockOrCreateStock(int $itemId, int $warehouseId): Stock
    {
        $stock = Stock::where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first();

        if ($stock) {
            return $stock;
        }

        return Stock::create([
            'item_id' => $itemId,
            'warehouse_id' => $warehouseId,
            'quantity' => 0,
        ]);
    }
}
