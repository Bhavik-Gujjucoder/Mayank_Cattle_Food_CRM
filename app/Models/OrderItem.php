<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderItem extends Model
{
    use SoftDeletes;

    protected $table = 'order_items';

    protected $guarded = [];

    protected $casts = [
        'unit_price'       => 'decimal:2',
        'total_price'      => 'decimal:2',
        'contract_qty_kg'  => 'decimal:2',
        'price_basis'      => 'string',
    ];

    /* ── Relationships ───────────────────────────────────────────── */

    public function order()
    {
        return $this->belongsTo(OrderManagement::class, 'order_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function dispatches()
    {
        return $this->hasMany(DispatchManagement::class, 'order_item_id');
    }

    /* ── Helpers ─────────────────────────────────────────────────── */

    public function dispatchedQty(): int
    {
        $bags = $this->relationLoaded('dispatches')
            ? (int) $this->dispatches->sum('no_of_bags')
            : (int) $this->dispatches()->sum('no_of_bags');
        $returned = app(\App\Services\DispatchReturn::class)->bagsForOrderItem($this);

        return max(0, $bags - $returned);
    }

    public function usesKgContract(): bool
    {
        return app(\App\Services\KgContract::class)->usesKg($this);
    }

    public function pendingQty(): int
    {
        if ($this->usesKgContract()) {
            $remaining = app(\App\Services\KgContract::class)->pendingKg($this);

            return $remaining > 0 ? max(1, (int) floor($remaining)) : 0;
        }

        return max(0, (int) $this->qty - $this->dispatchedQty());
    }

    public function remainingKg(): float
    {
        return app(\App\Services\KgContract::class)->remainingKg($this);
    }

    /** Max bags allowed when editing an existing dispatch (includes its current qty). */
    public function maxBagsWhenEditing(DispatchManagement $dispatch): int
    {
        $otherBags = $this->relationLoaded('dispatches')
            ? (int) $this->dispatches->where('id', '!=', $dispatch->id)->sum('no_of_bags')
            : (int) $this->dispatches()
                ->where('id', '!=', $dispatch->id)
                ->sum('no_of_bags');
        $otherBags = max(0, $otherBags - app(\App\Services\DispatchReturn::class)->bagsForOrderItem($this, (int) $dispatch->id));

        if ($this->usesKgContract()) {
            return max((int) $dispatch->no_of_bags, 1);
        }

        $maxFromOrder = max(0, (int) $this->qty - $otherBags);

        return max($maxFromOrder, (int) $dispatch->no_of_bags);
    }
}
