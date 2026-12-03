<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripCreditUse extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'forced' => 'boolean',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(DispatchTrip::class, 'dispatch_trip_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderManagement::class, 'order_id');
    }
}
