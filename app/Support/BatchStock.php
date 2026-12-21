<?php

namespace App\Support;

use App\Models\StockBatch;

trait BatchStock
{
    /**
     * Add quantity to a batch (matched by item + warehouse + batch_number + expiry_date),
     * creating it if it doesn't exist yet.
     */
    private function addBatchStock(int $itemId, int $warehouseId, ?string $batchNumber, ?string $expiryDate, int $quantity): StockBatch
    {
        $batch = StockBatch::where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->where('batch_number', $batchNumber)
            ->where('expiry_date', $expiryDate)
            ->lockForUpdate()
            ->first();

        if (! $batch) {
            $batch = StockBatch::create([
                'item_id' => $itemId,
                'warehouse_id' => $warehouseId,
                'batch_number' => $batchNumber,
                'expiry_date' => $expiryDate,
                'quantity' => 0,
            ]);
        }

        $batch->increment('quantity', $quantity);

        return $batch;
    }

    /**
     * Consume quantity across a warehouse's batches for an item, oldest expiry first
     * (batches without an expiry date are treated as "never expires" and consumed last).
     *
     * Returns the list of consumed chunks: [['batch_number' => ..., 'expiry_date' => ..., 'quantity' => ...], ...].
     */
    private function consumeBatchStockFifo(int $itemId, int $warehouseId, int $quantity): array
    {
        $batches = StockBatch::where('item_id', $itemId)
            ->where('warehouse_id', $warehouseId)
            ->where('quantity', '>', 0)
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = $quantity;
        $consumed = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, $batch->quantity);
            $batch->decrement('quantity', $take);
            $remaining -= $take;

            $consumed[] = [
                'batch_number' => $batch->batch_number,
                'expiry_date' => $batch->expiry_date?->toDateString(),
                'quantity' => $take,
            ];
        }

        // Any shortfall means this item/warehouse still carries stock recorded before
        // batch tracking existed (no batch rows for it). The aggregate `stocks` table
        // already guarantees enough total quantity, so record it as an untracked batch.
        if ($remaining > 0) {
            $consumed[] = [
                'batch_number' => null,
                'expiry_date' => null,
                'quantity' => $remaining,
            ];
        }

        return $consumed;
    }
}
