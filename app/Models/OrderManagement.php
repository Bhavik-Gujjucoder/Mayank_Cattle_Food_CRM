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

    /**
     * Fully dispatched and paid. Same dispatch rule as isFullyDispatched().
     *
     * @param  Builder<OrderManagement>  $query
     */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('order_management.payment_status', 'paid')
            ->whereDoesntHave('items', fn (Builder $items) => self::wherePendingItem($items));
    }

    /**
     * Every order that is not completed.
     *
     * @param  Builder<OrderManagement>  $query
     */
    public function scopeNotCompleted(Builder $query): Builder
    {
        return $query->where(fn (Builder $open) => $open
            ->where('order_management.payment_status', '!=', 'paid')
            ->orWhereHas('items', fn (Builder $items) => self::wherePendingItem($items)));
    }

    /**
     * Lines with bags or contract KG still to dispatch. Returned bags count as pending again.
     *
     * @param  Builder<OrderItem>  $items
     */
    private static function wherePendingItem(Builder $items): Builder
    {
        return $items->whereRaw('(CASE WHEN COALESCE(order_items.contract_qty_kg, 0) > 0
            THEN ROUND(order_items.contract_qty_kg - COALESCE((
                SELECT SUM(dm.dispatch_kg)
                FROM dispatch_management dm
                WHERE dm.order_item_id = order_items.id
                  AND dm.deleted_at IS NULL
            ), 0) + COALESCE((
                SELECT SUM(cn.bags * dm.bag_kg)
                FROM credit_notes cn
                INNER JOIN dispatch_management dm ON dm.id = cn.dispatch_id AND dm.deleted_at IS NULL
                WHERE cn.order_item_id = order_items.id
                  AND dm.dispatch_kg > 0
                  AND dm.bag_kg > 0
            ), 0), 2)
            ELSE order_items.qty - COALESCE((
                SELECT SUM(dm.no_of_bags)
                FROM dispatch_management dm
                WHERE dm.order_item_id = order_items.id
                  AND dm.deleted_at IS NULL
            ), 0) + COALESCE((
                SELECT SUM(cn.bags)
                FROM credit_notes cn
                WHERE cn.order_item_id = order_items.id
            ), 0)
            END) > 0');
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

        return $this->items->every(function ($item) {
            if ($item->usesKgContract()) {
                return app(\App\Services\KgContract::class)->pendingKg($item) <= 0;
            }

            return $item->dispatchedQty() >= (int) $item->qty;
        });
    }

    /** Sum of line item qty (bags/ton). Requires items loaded. */
    public function totalOrderedQty(): int
    {
        return (int) $this->items->sum('qty');
    }

    /** qty, kg, or mixed. Mixed is only for older orders that booked both ways. */
    public function bookingMode(): string
    {
        if ($this->items->isEmpty()) {
            return 'qty';
        }

        $kgCount = $this->items->filter(fn ($item) => $item->usesKgContract())->count();
        if ($kgCount === 0) {
            return 'qty';
        }
        if ($kgCount === $this->items->count()) {
            return 'kg';
        }

        return 'mixed';
    }

    /**
     * Listing Ordered / Pending / Dispatched for every line on the order.
     * A product filter keeps only the lines of those products.
     *
     * @param  list<int>  $productIds
     * @return array{ordered: string, pending: string, dispatched: string, pending_open: bool}
     */
    public function listingQtySummary(array $productIds = []): array
    {
        $items = $productIds
            ? $this->items->whereIn('product_id', $productIds)->values()
            : $this->items;

        if ($items->isEmpty()) {
            return [
                'ordered' => '—',
                'pending' => '—',
                'dispatched' => '—',
                'pending_open' => false,
            ];
        }

        $kgCount = $items->filter(fn ($item) => $item->usesKgContract())->count();
        $mode = $kgCount === 0 ? 'qty' : ($kgCount === $items->count() ? 'kg' : 'mixed');
        $unitsDiffer = $items
            ->map(fn ($item) => (string) ($item->product?->unit ?? ''))
            ->filter()
            ->unique()
            ->count() > 1;
        $kg = app(\App\Services\KgContract::class);
        $pendingOpen = $items->contains(function ($item) use ($kg) {
            if ($item->usesKgContract()) {
                return $kg->pendingKg($item) > 0;
            }

            return $item->pendingQty() > 0;
        });

        if ($mode === 'mixed' || ($mode === 'qty' && $unitsDiffer)) {
            return [
                'ordered' => 'Mixed',
                'pending' => 'Mixed',
                'dispatched' => 'Mixed',
                'pending_open' => $pendingOpen,
            ];
        }

        if ($mode === 'kg') {
            $ordered = (float) $items->sum(fn ($item) => $kg->contractKg($item));
            $dispatched = (float) $items->sum(fn ($item) => $kg->dispatchedKg($item));
            $pending = (float) $items->sum(fn ($item) => $kg->pendingKg($item));

            return [
                'ordered' => $kg->formatKg($ordered),
                'pending' => $kg->formatKg($pending),
                'dispatched' => $kg->formatKg($dispatched),
                'pending_open' => $pending > 0,
            ];
        }

        $ordered = 0;
        $dispatched = 0;
        $pending = 0;
        foreach ($items as $item) {
            $lineOrdered = (int) $item->qty;
            $lineDispatched = $item->dispatchedQty();
            $ordered += $lineOrdered;
            $dispatched += $lineDispatched;
            $pending += max(0, $lineOrdered - $lineDispatched);
        }

        return [
            'ordered' => (string) $ordered,
            'pending' => (string) $pending,
            'dispatched' => (string) $dispatched,
            'pending_open' => $pending > 0,
        ];
    }

    public function averageUnitLabel(): ?string
    {
        $mode = $this->bookingMode();
        if ($mode === 'mixed' || ($mode === 'qty' && $this->qtyUnitsDiffer())) {
            return null;
        }
        if ($mode === 'kg') {
            return 'KG';
        }

        $unit = (string) ($this->items->first()?->product?->unit ?? 'Bag');

        return $unit !== '' ? $unit : 'Bag';
    }

    private function qtyUnitsDiffer(): bool
    {
        return $this->items
            ->map(fn ($item) => (string) ($item->product?->unit ?? ''))
            ->filter()
            ->unique()
            ->count() > 1;
    }

    /** Sum of dispatched bags across all line items. Requires items.dispatches loaded. */
    public function totalDispatchedQty(): int
    {
        return (int) $this->items->sum(
            fn($item) => $item->dispatchedQty()
        );
    }

    public function dispatchPercent(): int
    {
        if ($this->items->contains(fn ($item) => $item->usesKgContract())) {
            if ($this->items->isEmpty()) {
                return 0;
            }

            $kg = app(\App\Services\KgContract::class);
            $sum = $this->items->sum(function ($item) use ($kg) {
                if ($item->usesKgContract()) {
                    $total = $kg->contractKg($item);

                    return $total > 0 ? ($kg->dispatchedKg($item) / $total) * 100 : 0;
                }

                $total = (int) $item->qty;
                $done = $item->dispatchedQty();

                return $total > 0 ? ($done / $total) * 100 : 0;
            });

            return (int) round($sum / $this->items->count());
        }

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
        if ($this->items->contains(fn ($item) => $item->usesKgContract())) {
            $bagItems = $this->items->reject(fn ($item) => $item->usesKgContract());
            $bagQty = (int) $bagItems->sum('qty');
            if ($bagQty > 0) {
                return (float) $bagItems->sum(fn ($item) => (float) $item->total_price) / $bagQty;
            }

            $kg = (float) $this->items->sum(fn ($item) => (float) ($item->contract_qty_kg ?? 0));

            return $kg > 0 ? (float) $this->grand_total / $kg : 0.0;
        }

        $ordered = $this->totalOrderedQty();

        return $ordered > 0
            ? (float) $this->grand_total / $ordered
            : 0.0;
    }

    public function pendingLineItemCount(): int
    {
        $kg = app(\App\Services\KgContract::class);

        return $this->items->filter(function ($item) use ($kg) {
            if ($item->usesKgContract()) {
                return $kg->pendingKg($item) > 0;
            }

            return $item->pendingQty() > 0;
        })->count();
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
