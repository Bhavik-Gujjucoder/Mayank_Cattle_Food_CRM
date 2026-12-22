<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RawMaterialOrder extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'order_date'      => 'date',
        'advance_payment' => 'decimal:2',
        'total_qty'       => 'float',
    ];

    /** Remaining payable against order total including extra qty with tax (excludes freight). */
    public function remainingAmount(): float
    {
        return max(0, (float) $this->total_price - (float) $this->advance_payment);
    }

    public function extraQtyTotal(): float
    {
        if ($this->relationLoaded('items')) {
            return rmQty($this->items->sum('extra_qty'));
        }

        return rmQty($this->items()->sum('extra_qty'));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function supplierBroker(): BelongsTo
    {
        return $this->belongsTo(SupplierBroker::class, 'supplier_broker_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RawMaterialOrderItem::class);
    }

    public function receives(): HasMany
    {
        return $this->hasMany(RawMaterialReceive::class);
    }

    public function statusBadge(): string
    {
        return match ((int) $this->status) {
            1 => '<span class="badge badge-pill badge-status bg-info">Partially Received</span>',
            2 => '<span class="badge badge-pill badge-status bg-success">Received</span>',
            3 => '<span class="badge badge-pill badge-status bg-danger">Cancelled</span>',
            4 => '<span class="badge badge-pill badge-status badge-tertiary">Written Off</span>',
            default => '<span class="badge badge-pill badge-status bg-warning">Pending</span>',
        };
    }

    /** Listing badge: a pending order whose remaining tons are all On Road shows On Road. */
    public function listingStatusBadge(float $onRoadQty, float $displayPendingQty): string
    {
        if ((int) $this->status === 0 && $onRoadQty > 0 && $displayPendingQty <= 0) {
            return '<span class="badge badge-pill badge-status bg-secondary">On Road</span>';
        }

        return $this->statusBadge();
    }

    public function isEditable(): bool
    {
        return (int) $this->status === 0;
    }
}
