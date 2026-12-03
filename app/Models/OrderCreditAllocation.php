<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderCreditAllocation extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_used' => 'decimal:2',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderManagement::class, 'order_id');
    }

    public function pending(): float
    {
        return round(max(0, (float) $this->amount - (float) $this->amount_used), 2);
    }
}
