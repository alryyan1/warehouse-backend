<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $item_id
 * @property int $warehouse_id
 * @property int|null $to_warehouse_id
 * @property string $type
 * @property int $quantity
 * @property string|null $note
 * @property int $user_id
 * @property int|null $purchase_id
 * @property int|null $requisition_id
 * @property string|null $batch_number
 * @property \Illuminate\Support\Carbon|null $expiry_date
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read \App\Models\Item $item
 * @property-read \App\Models\Purchase|null $purchase
 * @property-read \App\Models\Requisition|null $requisition
 * @property-read \App\Models\Warehouse|null $toWarehouse
 * @property-read \App\Models\User $user
 * @property-read \App\Models\Warehouse $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereBatchNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereExpiryDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereItemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement wherePurchaseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereRequisitionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereToWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|StockMovement whereWarehouseId($value)
 * @mixin \Eloquent
 */
class StockMovement extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = [
        'item_id',
        'warehouse_id',
        'to_warehouse_id',
        'type',
        'quantity',
        'note',
        'user_id',
        'purchase_id',
        'requisition_id',
        'batch_number',
        'expiry_date',
    ];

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

    public function toWarehouse()
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function requisition()
    {
        return $this->belongsTo(Requisition::class);
    }
}
