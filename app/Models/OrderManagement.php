<?php

namespace App\Models;

use App\Services\PaymentReceivableService;
use App\Support\LessFreight;
use App\Support\SalesScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderManagement extends Model
{
    use SoftDeletes;

    public const TYPE_SODA = 'soda';

    public const TYPE_RETAIL = 'retail';

    protected $table = 'order_management';

    protected $guarded = [];

    protected $casts = [
        'order_date'           => 'date',
        'partial_paid_amount'  => 'decimal:2',
        'total_order_amount'   => 'decimal:2',
        'grand_total'          => 'decimal:2',
    ];

    /**
     * Limit orders to what the given user may see (role-based sales scope).
     *
     * @param  Builder<OrderManagement>  $query
     */
    public function scopeForUser(Builder $query, ?\App\Models\User $user = null): Builder
    {
        return SalesScope::scopeOrders($query, $user);
    }

    /* ── Relationships ───────────────────────────────────────────── */

    public function isRetail(): bool
    {
        return $this->order_type === self::TYPE_RETAIL;
    }

    public function orderTypeLabel(): string
    {
        return $this->isRetail() ? 'Retail' : 'Soda';
    }

    public function orderTypeBadge(): string
    {
        $type = $this->isRetail() ? 'retail' : 'soda';

        return '<span class="order-type-badge order-type-badge--'.$type.'">'.e($this->orderTypeLabel()).'</span>';
    }

    /** Dealer name for a soda order, party name for a retail order. */
    public function partyLabel(): string
    {
        if ($this->isRetail()) {
            return $this->party_name !== null && $this->party_name !== ''
                ? $this->party_name
                : '—';
        }

        return $this->dealer?->user?->name
            ?? $this->dealer?->firm_shop_name
            ?? '—';
    }

    public function broker()
    {
        return $this->belongsTo(User::class, 'broker_id');
    }

    public function brand()
    {
        return $this->belongsTo(BrandManagement::class, 'brand_id');
    }

    public function dealer()
    {
        return $this->belongsTo(DealerManagement::class, 'dealer_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function dispatches()
    {
        return $this->hasMany(DispatchManagement::class, 'order_id');
    }

    public function creditNotes()
    {
        return $this->hasMany(CreditNote::class, 'order_id');
    }

    public function creditAllocation()
    {
        return $this->hasOne(OrderCreditAllocation::class, 'order_id');
    }

    /* ── Helpers ─────────────────────────────────────────────────── */

    /**
     * Returns true when every order item has been completely dispatched.
     * Requires 'items.dispatches' to be eager-loaded before calling.
     * An order with no items is treated as complete (nothing to block).
     */
    public function isFullyDispatched(): bool
    {
        if ($this->items->isEmpty()) return true;

        return $this->items->every(
            fn($item) => (int) $item->dispatches->sum('no_of_bags') >= (int) $item->qty
        );
    }

    /** Sum of line item qty (bags/ton). Requires items loaded. */
    public function totalOrderedQty(): int
    {
        return (int) $this->items->sum('qty');
    }

    /** Sum of dispatched bags across all line items. Requires items.dispatches loaded. */
    public function totalDispatchedQty(): int
    {
        return (int) $this->items->sum(
            fn($item) => (int) $item->dispatches->sum('no_of_bags')
        );
    }

    public function dispatchPercent(): int
    {
        $ordered = $this->totalOrderedQty();

        return $ordered > 0
            ? (int) round(($this->totalDispatchedQty() / $ordered) * 100)
            : 0;
    }

    /** Sum of less-freight totals on live dispatches. */
    public function lessFreightTotal(): float
    {
        $dispatches = $this->relationLoaded('dispatches')
            ? $this->dispatches
            : $this->items->flatMap(fn ($item) => $item->dispatches);

        return round($dispatches->sum(
            fn ($dispatch) => LessFreight::deduction((int) $dispatch->no_of_bags, $dispatch->less_freight_per_qty)
        ), 2);
    }

    /** Order amount after less freight. grand_total itself stays the full order amount. */
    public function netAmount(): float
    {
        return round(max(0, (float) $this->grand_total - $this->lessFreightTotal()), 2);
    }

    /** Weighted average unit price: grand_total ÷ total ordered qty. */
    public function weightedAvgUnitPrice(): float
    {
        $ordered = $this->totalOrderedQty();

        return $ordered > 0
            ? (float) $this->grand_total / $ordered
            : 0.0;
    }

    public function pendingLineItemCount(): int
    {
        return $this->items->filter(
            fn($item) => max(0, (int) $item->qty - (int) $item->dispatches->sum('no_of_bags')) > 0
        )->count();
    }

    public function statusBadge(): string
    {
        return $this->status
            ? '<span class="badge bg-success-light text-success">Active</span>'
            : '<span class="badge bg-danger-light text-danger">Inactive</span>';
    }

    public function paymentBadge(): string
    {
        return match ($this->payment_status) {
            'paid'    => '<span class="badge bg-success-light text-success">Paid</span>',
            'partial' => '<span class="badge bg-warning-light text-warning">Partial</span>',
            default   => '<span class="badge bg-danger-light text-danger">Unpaid</span>',
        };
    }

    public function paymentTypeBadge(): string
    {
        return $this->payment_type === 'credit'
            ? '<span class="badge bg-info-light text-info">Credit</span>'
            : '<span class="badge bg-secondary-light text-secondary">Cash</span>';
    }

    public function paymentTypeLabel(): string
    {
        return PaymentReceivableService::paymentTypeLabel($this->payment_type);
    }

    /** @return list<string> */
    public static function pendingPaymentStatuses(): array
    {
        return ['unpaid', 'partial'];
    }

    /**
     * Sync parent order payment status from dispatch payment rows.
     */
    public function syncPaymentStatusFromDispatches(): void
    {
        app(PaymentReceivableService::class)->syncOrderPaymentStatus($this);
    }
}
