<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    /** Orders that may still be received against. */
    public const RECEIVABLE = ['approved', 'partially_received'];

    protected $fillable = [
        'supplier_id',
        'warehouse_id',
        'purchase_request_id',
        'status',
        'order_date',
        'expected_date',
        'total_amount',
        'note',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $appends = ['number'];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
            'approved_at' => 'datetime',
            'total_amount' => 'decimal:2',
        ];
    }

    protected function number(): Attribute
    {
        return Attribute::get(fn () => $this->id ? 'PO-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT) : null);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedByUser()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /** Receipts (purchase invoices) recorded against this order. */
    public function receipts()
    {
        return $this->hasMany(Purchase::class);
    }
}
