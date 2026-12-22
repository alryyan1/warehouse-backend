<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $requisition_id
 * @property int $item_id
 * @property int $requested_quantity
 * @property int|null $approved_quantity
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Item $item
 * @property-read \App\Models\Requisition $requisition
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem whereApprovedQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem whereItemId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem whereRequestedQuantity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem whereRequisitionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|RequisitionItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class RequisitionItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'requisition_id',
        'item_id',
        'requested_quantity',
        'approved_quantity',
    ];

    public function requisition()
    {
        return $this->belongsTo(Requisition::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }
}
