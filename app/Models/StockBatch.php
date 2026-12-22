<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $item_id
 * @property int $warehouse_id
 * @property string|null $batch_number
 * @property \Illuminate\Support\Carbon|null $expiry_date
 * @property int $quantity
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Item $item
 * @property-read \App\Models\Warehouse $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereBatchNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereExpiryDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereItemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockBatch whereWarehouseId($value)
 * @mixin \Eloquent
 */
class StockBatch extends Model
{
    use HasFactory;

    protected $fillable = ['item_id', 'warehouse_id', 'batch_number', 'expiry_date', 'quantity'];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
        ];
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}
