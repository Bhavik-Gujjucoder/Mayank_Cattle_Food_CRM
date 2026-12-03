<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealerCreditLedger extends Model
{
    public const EARN = 'earn';

    public const CUT_DUE = 'cut_due';

    public const RESERVE = 'reserve';

    public const USE = 'use';

    public const RELEASE = 'release';

    protected $table = 'dealer_credit_ledger';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(DealerManagement::class, 'dealer_id');
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class, 'credit_note_id');
    }

    public function fromOrder(): BelongsTo
    {
        return $this->belongsTo(OrderManagement::class, 'from_order_id');
    }

    public function fromTrip(): BelongsTo
    {
        return $this->belongsTo(DispatchTrip::class, 'from_trip_id');
    }

    public function toOrder(): BelongsTo
    {
        return $this->belongsTo(OrderManagement::class, 'to_order_id');
    }

    public function toTrip(): BelongsTo
    {
        return $this->belongsTo(DispatchTrip::class, 'to_trip_id');
    }

    public function typeLabel(): string
    {
        return match ($this->entry_type) {
            self::EARN => 'Credited',
            self::CUT_DUE => 'Cut from bill',
            self::RESERVE => 'Reserved on order',
            self::USE => 'Used on trip',
            self::RELEASE => 'Released',
            default => $this->entry_type,
        };
    }
}
