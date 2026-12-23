<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $department_id
 * @property int $warehouse_id
 * @property string $status
 * @property int $requested_by
 * @property int|null $reviewed_by
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property string|null $note
 * @property string|null $review_note
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Department $department
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\RequisitionItem> $items
 * @property-read int|null $items_count
 * @property-read \App\Models\User $requestedByUser
 * @property-read \App\Models\User|null $reviewedByUser
 * @property-read \App\Models\Warehouse $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereDepartmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereRequestedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereReviewNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereReviewedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereReviewedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Requisition whereWarehouseId($value)
 * @mixin \Eloquent
 */
class Requisition extends Model
{
    use HasFactory;

    protected $fillable = [
        'daily_number',
        'department_id',
        'warehouse_id',
        'status',
        'requested_by',
        'reviewed_by',
        'reviewed_at',
        'note',
        'review_note',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function requestedByUser()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewedByUser()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function items()
    {
        return $this->hasMany(RequisitionItem::class);
    }
}
