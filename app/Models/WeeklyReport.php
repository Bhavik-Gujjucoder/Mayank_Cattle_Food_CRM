<?php

namespace App\Models;

use App\Support\ProductUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WeeklyReport extends Model
{
    use SoftDeletes;

    public const BAGS_PER_HOUR = 135;

    protected $table = 'weekly_reports';

    protected $guarded = [];

    protected $casts = [
        'report_date'       => 'date',
        'already_produced'  => 'decimal:2',
        'production_hours'  => 'decimal:4',
        'bags_per_hour'     => 'decimal:2',
    ];

    /* ── Relationships ───────────────────────────────────────────── */

    public function items()
    {
        return $this->hasMany(WeeklyReportItem::class, 'weekly_report_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Planned rows for the Daily Dispatch list. Null keeps both soda and retail.
     *
     * @return \Illuminate\Support\Collection<int, WeeklyReportItem>
     */
    public function itemsForOrderType(?string $orderType)
    {
        $items = $this->items;

        if (! in_array($orderType, [OrderManagement::TYPE_SODA, OrderManagement::TYPE_RETAIL], true)) {
            return $items;
        }

        return $items
            ->filter(function (WeeklyReportItem $item) use ($orderType) {
                $type = $item->order?->order_type ?: OrderManagement::TYPE_SODA;

                return $type === $orderType;
            })
            ->values();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /* ── Helpers ─────────────────────────────────────────────────── */

    /**
     * Soda lines only, and only when the product is included in the production summary.
     * A missing order type is treated as soda. A missing flag is treated as included.
     */
    public function itemCountsTowardProduction(WeeklyReportItem $item): bool
    {
        $type = $item->order?->order_type ?: OrderManagement::TYPE_SODA;
        if ($type === OrderManagement::TYPE_RETAIL) {
            return false;
        }

        if ($item->dispatch_kg !== null && (float) $item->dispatch_kg > 0) {
            return true;
        }

        return (int) ($item->product?->include_in_production_summary ?? 1) === 1;
    }

    /** Sum of production lines converted to bag-equivalents. */
    public function totalQuantityInBags(): float
    {
        if ($this->relationLoaded('items')) {
            $this->items->loadMissing([
                'product:id,unit,include_in_production_summary',
                'order:id,order_type',
            ]);
            $items = $this->items;
        } else {
            $items = $this->items()->with([
                'product:id,unit,include_in_production_summary',
                'order:id,order_type',
            ])->get();
        }

        return (float) $items->sum(function (WeeklyReportItem $item) {
            if (! $this->itemCountsTowardProduction($item)) {
                return 0;
            }

            return $this->productionBags($item);
        });
    }

    /**
     * Bags counted in the production summary.
     * Contract KG lines already store bags, so they are not converted again by product unit.
     * Other lines keep the bag, KG, and ton conversion.
     */
    public function productionBags(WeeklyReportItem $item): float
    {
        if ($item->dispatch_kg !== null && (float) $item->dispatch_kg > 0) {
            $bagKg = (float) ($item->bag_kg ?? 0);
            if ($bagKg > 0) {
                return round((float) $item->dispatch_kg / $bagKg, 2);
            }

            return (float) $item->quantity;
        }

        return ProductUnit::toBags(
            (float) $item->quantity,
            $item->product?->unit
        );
    }

    /**
     * Remaining to produce: Total − ready stock.
     * When ready stock is 0, difference equals total quantity.
     * When ready stock exceeds total, difference is negative.
     */
    public function differenceInBags(): float
    {
        return $this->totalQuantityInBags() - (float) $this->already_produced;
    }

    /** Effective bags-per-hour divisor for this report. */
    public function bagsPerHour(): float
    {
        $value = $this->bags_per_hour;

        return ($value !== null && (float) $value > 0)
            ? (float) $value
            : self::BAGS_PER_HOUR;
    }

    /** Auto hours from difference ÷ bags per hour. */
    public function calculatedProductionHours(): float
    {
        return $this->differenceInBags() / $this->bagsPerHour();
    }

    /**
     * Effective hours: stored admin override when set, otherwise auto calc.
     */
    public function productionHours(): float
    {
        if ($this->production_hours !== null) {
            return (float) $this->production_hours;
        }

        return $this->calculatedProductionHours();
    }

    public function hasConfirmedItems(): bool
    {
        if ($this->relationLoaded('items')) {
            return $this->items->contains(
                fn (WeeklyReportItem $item) => $item->isConfirmed()
            );
        }

        return $this->items()->where('status', WeeklyReportItem::STATUS_CONFIRMED)->exists();
    }

    /**
     * Retail totals by unit, and soda totals by product, for this date.
     *
     * @return array{retail: list<array{unit: string, qty: float}>, soda: list<array{name: string, unit: string, qty: float}>}
     */
    public function dispatchQuantityBreakdown(): array
    {
        if ($this->relationLoaded('items')) {
            $this->items->loadMissing([
                'product:id,name,unit',
                'order:id,order_type',
            ]);
            $items = $this->items;
        } else {
            $items = $this->items()->with([
                'product:id,name,unit',
                'order:id,order_type',
            ])->get();
        }

        $retailByUnit = [];
        $sodaByProduct = [];
        foreach ($items as $item) {
            $type = $item->order?->order_type ?: OrderManagement::TYPE_SODA;
            $contractKg = $item->dispatch_kg !== null && (float) $item->dispatch_kg > 0;
            $qty = $contractKg ? $this->productionBags($item) : (float) $item->quantity;
            $unit = $contractKg ? 'Bag' : (string) ($item->product?->unit ?? '');
            if ($type === OrderManagement::TYPE_RETAIL) {
                $retailByUnit[$unit] = ($retailByUnit[$unit] ?? 0) + $qty;
                continue;
            }
            $key = (int) $item->product_id.'|'.$unit;
            if (! isset($sodaByProduct[$key])) {
                $sodaByProduct[$key] = [
                    'name' => $item->product?->name ?: 'Unknown product',
                    'unit' => $unit,
                    'qty' => 0.0,
                ];
            }
            $sodaByProduct[$key]['qty'] += $qty;
        }

        uasort($sodaByProduct, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $retail = [];
        foreach ($retailByUnit as $unit => $qty) {
            $retail[] = ['unit' => (string) $unit, 'qty' => (float) $qty];
        }

        return [
            'retail' => $retail,
            'soda' => array_values($sodaByProduct),
        ];
    }
}
