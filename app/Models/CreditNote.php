<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditNote extends Model
{
    public const CUT_DUE = 'cut_due';

    public const TO_WALLET = 'to_wallet';

    public const SPLIT = 'split';

    protected $guarded = [];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'amount' => 'decimal:2',
        'bags' => 'integer',
    ];

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(DealerManagement::class, 'dealer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderManagement::class, 'order_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(DispatchTrip::class, 'dispatch_trip_id');
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(DispatchManagement::class, 'dispatch_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(DealerCreditLedger::class, 'credit_note_id');
    }

    public function scopeForDisplay(Builder $query): Builder
    {
        return $query
            ->with([
                'order:id,unique_order_id',
                'trip:id,dispatch_date,less_freight_per_qty,accrued_late_fee,status,partial_paid_amount',
                'product:id,name',
                'dispatch:id,status,partial_paid_amount,no_of_bags,bag_kg,dispatch_kg,line_role,less_freight_per_qty,accrued_late_fee,order_item_id,dispatch_trip_id,product_id',
            ])
            ->withSum(['ledger as cut_amount' => fn (Builder $ledger) => $ledger->where('entry_type', DealerCreditLedger::CUT_DUE)], 'amount')
            ->withSum(['ledger as earn_amount' => fn (Builder $ledger) => $ledger->where('entry_type', DealerCreditLedger::EARN)], 'amount')
            ->latest('id');
    }
}
