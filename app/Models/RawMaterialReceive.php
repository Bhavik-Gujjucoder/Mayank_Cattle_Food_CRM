<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RawMaterialReceive extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'received_date'  => 'date',
        'on_road_date'   => 'date',
        'qty'            => 'float',
        'payment_status' => 'integer',
    ];

    public function rawMaterial(): BelongsTo
    {
        return $this->belongsTo(RawMaterial::class, 'raw_material_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RawMaterialOrder::class, 'raw_material_order_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(RawMaterialOrderItem::class, 'raw_material_order_item_id');
    }

    /** Every product saved in the same received form, this one included. */
    public function entryLines(): HasMany
    {
        return $this->hasMany(self::class, 'receive_group_id', 'receive_group_id')->orderBy('id');
    }

    public function entryNumber(): string
    {
        return 'RE-'.($this->receive_group_id ?: $this->id);
    }

    public function statusBadge(): string
    {
        return match ((int) $this->status) {
            1 => '<span class="badge badge-pill badge-status bg-success">Received</span>',
            2 => '<span class="badge badge-pill badge-status bg-danger">Cancelled</span>',
            default => '<span class="badge badge-pill badge-status bg-secondary">On Road</span>',
        };
    }

    public function paymentStatusBadge(): string
    {
        return (int) $this->payment_status === 1
            ? '<span class="badge badge-pill badge-status bg-success">Paid</span>'
            : '<span class="badge badge-pill badge-status bg-warning">Unpaid</span>';
    }

    public function isOnRoad(): bool
    {
        return (int) $this->status === 0;
    }

    /** On-road and received entries can be edited. Cancelled entries cannot. */
    public function isEditable(): bool
    {
        return in_array((int) $this->status, [0, 1], true);
    }
}
