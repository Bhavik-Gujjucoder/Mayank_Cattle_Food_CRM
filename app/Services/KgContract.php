<?php

namespace App\Services;

use App\Models\DispatchManagement;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\WeeklyReportItem;
use App\Support\ProductUnit;
use Illuminate\Validation\ValidationException;

class KgContract
{
    public function usesKg(?OrderItem $item): bool
    {
        return $item !== null && $item->contract_qty_kg !== null && (float) $item->contract_qty_kg > 0;
    }

    public function contractKg(OrderItem $item): float
    {
        return round((float) $item->contract_qty_kg, 2);
    }

    /** Bag lines stay qty × price. A Contract KG line is contract KG × price. */
    public function lineAmount(float|int $qty, float $price, mixed $contractKg): float
    {
        $kg = $contractKg !== null && $contractKg !== '' ? (float) $contractKg : 0.0;
        if ($kg > 0) {
            return round($kg * max(0, $price), 2);
        }

        return round(max(0, (float) $qty) * max(0, $price), 2);
    }

    public function itemAmount(OrderItem $item): float
    {
        return $this->lineAmount((float) $item->qty, (float) $item->unit_price, $item->contract_qty_kg);
    }

    public function dispatchedKg(OrderItem $item, ?int $exceptDispatchId = null): float
    {
        $query = $item->dispatches();
        if ($exceptDispatchId) {
            $query->where('id', '!=', $exceptDispatchId);
        }

        $returnedKg = app(DispatchReturn::class)->kgForOrderItem($item, $exceptDispatchId);

        return max(0, round((float) $query->sum('dispatch_kg') - $returnedKg, 2));
    }

    public function reservedKg(OrderItem $item, ?int $exceptWeeklyItemId = null): float
    {
        $query = WeeklyReportItem::query()
            ->where('order_item_id', $item->id)
            ->where('status', WeeklyReportItem::STATUS_PENDING);

        if ($exceptWeeklyItemId) {
            $query->where('id', '!=', $exceptWeeklyItemId);
        }

        return round((float) $query->sum('dispatch_kg'), 2);
    }

    public function remainingKg(OrderItem $item, ?int $exceptDispatchId = null, ?int $exceptWeeklyItemId = null): float
    {
        if (! $this->usesKg($item)) {
            return 0.0;
        }

        return max(0, round(
            $this->contractKg($item)
            - $this->dispatchedKg($item, $exceptDispatchId)
            - $this->reservedKg($item, $exceptWeeklyItemId),
            2
        ));
    }

    public function pendingKg(OrderItem $item, ?int $exceptDispatchId = null): float
    {
        if (! $this->usesKg($item)) {
            return 0.0;
        }

        return max(0, round($this->contractKg($item) - $this->dispatchedKg($item, $exceptDispatchId), 2));
    }

    public function bagsFromKg(float $qtyKg, float $bagKg, string $errorPrefix = ''): int
    {
        if ($bagKg <= 0) {
            throw ValidationException::withMessages([
                $errorPrefix.'bag_kg' => 'Enter kg per bag.',
            ]);
        }

        $bags = $qtyKg / $bagKg;
        if (abs($bags - round($bags)) > 0.001) {
            throw ValidationException::withMessages([
                $errorPrefix.'dispatch_kg' => 'Qty KG must divide evenly by kg per bag.',
            ]);
        }

        $whole = (int) round($bags);
        if ($whole < 1) {
            throw ValidationException::withMessages([
                $errorPrefix.'quantity' => ProductUnit::minMessage(),
            ]);
        }

        return $whole;
    }

    public function dispatchKg(int $bags, float $bagKg): float
    {
        return round($bags * $bagKg, 2);
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{line_role: string, product_id: int, quantity: int, bag_kg: float, dispatch_kg: float, unit_price: float}
     */
    public function normalizeDispatchLine(OrderItem $item, array $line, string $errorPrefix = ''): array
    {
        $role = strtolower(trim((string) ($line['line_role'] ?? 'main')));
        if (! in_array($role, ['main', 'sub'], true)) {
            $role = 'main';
        }

        $bagKg = (float) ($line['bag_kg'] ?? 0);
        if ($bagKg <= 0) {
            throw ValidationException::withMessages([
                $errorPrefix.'bag_kg' => 'Enter kg per bag.',
            ]);
        }

        if ($role === 'sub') {
            $productId = (int) ($line['product_id'] ?? 0);
            $product = $productId ? Product::query()->where('status', 1)->find($productId) : null;
            if (! $product) {
                throw ValidationException::withMessages([
                    $errorPrefix.'product_id' => 'Select a sub product.',
                ]);
            }
            if ($productId === (int) $item->product_id) {
                throw ValidationException::withMessages([
                    $errorPrefix.'product_id' => 'Select a sub product other than the main product.',
                ]);
            }

            $qtyKg = (float) ($line['dispatch_kg'] ?? $line['qty_kg'] ?? 0);
            if ($qtyKg <= 0) {
                throw ValidationException::withMessages([
                    $errorPrefix.'dispatch_kg' => 'Enter qty in KG.',
                ]);
            }

            $bags = $this->bagsFromKg($qtyKg, $bagKg, $errorPrefix);
            $dispatchKg = $this->dispatchKg($bags, $bagKg);
            $postedPrice = (float) ($line['unit_price'] ?? 0);
            $productPrice = (float) $product->price;
            $unitPrice = $postedPrice > 0
                ? $postedPrice
                : ($productPrice > 0 ? $productPrice : (float) $item->unit_price);
            if ($unitPrice <= 0) {
                throw ValidationException::withMessages([
                    $errorPrefix.'unit_price' => 'Enter a price for the sub product.',
                ]);
            }
        } else {
            $productId = (int) $item->product_id;
            $qtyKg = (float) ($line['dispatch_kg'] ?? $line['qty_kg'] ?? 0);
            if ($qtyKg > 0) {
                $bags = $this->bagsFromKg($qtyKg, $bagKg, $errorPrefix);
                $dispatchKg = $this->dispatchKg($bags, $bagKg);
            } else {
                $bags = (int) ($line['quantity'] ?? $line['no_of_bags'] ?? 0);
                if ($bags < 1) {
                    throw ValidationException::withMessages([
                        $errorPrefix.'quantity' => ProductUnit::minMessage(),
                    ]);
                }
                $dispatchKg = $this->dispatchKg($bags, $bagKg);
            }
            $unitPrice = (float) $item->unit_price;
        }

        return [
            'line_role' => $role,
            'product_id' => $productId,
            'quantity' => $bags,
            'bag_kg' => round($bagKg, 2),
            'dispatch_kg' => $dispatchKg,
            'unit_price' => $unitPrice,
        ];
    }

    /** The order's main product behind a sub product line. Empty for main product lines. */
    public function mainProductName(WeeklyReportItem|DispatchManagement $line): string
    {
        $orderItem = $line->line_role === 'sub' ? $line->orderItem : null;
        if ($orderItem === null || (int) $orderItem->product_id === (int) $line->product_id) {
            return '';
        }

        return (string) ($orderItem->product?->name ?? '');
    }

    /** Product text of a line: "Sub · Lamin (Main: Cotton Cake)", or just the product name. */
    public function productLabel(WeeklyReportItem|DispatchManagement $line): string
    {
        $name = $line->product?->name ?? $line->orderItem?->product?->name ?? '—';
        $main = $this->mainProductName($line);

        return ($line->line_role === 'sub' ? 'Sub · ' : '').$name.($main !== '' ? ' (Main: '.$main.')' : '');
    }

    public function assertFits(OrderItem $item, float $dispatchKg, ?int $exceptDispatchId = null, ?int $exceptWeeklyItemId = null, string $errorKey = 'dispatch_kg'): void
    {
        $remaining = $this->remainingKg($item, $exceptDispatchId, $exceptWeeklyItemId);
        if ($dispatchKg - $remaining > 0.009) {
            throw ValidationException::withMessages([
                $errorKey => 'Dispatch KG cannot exceed the remaining contract KG ('.$this->formatKg($remaining).').',
            ]);
        }
    }

    public function formatKg(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 2, '.', ''), '0'), '.').' KG';
    }

    public function usesListingKg(WeeklyReportItem|DispatchManagement $line): bool
    {
        return $line->dispatch_kg !== null && (float) $line->dispatch_kg > 0;
    }

    public function listingQty(WeeklyReportItem|DispatchManagement $line): float
    {
        if ($this->usesListingKg($line)) {
            return round((float) $line->dispatch_kg, 2);
        }

        return (float) ($line instanceof DispatchManagement ? $line->no_of_bags : $line->quantity);
    }

    public function listingUnit(WeeklyReportItem|DispatchManagement $line): string
    {
        if ($this->usesListingKg($line)) {
            return 'KG';
        }

        return (string) ($line->product?->unit ?? '');
    }

    public function listingRate(WeeklyReportItem|DispatchManagement $line): float
    {
        return $this->billingUnitPrice($line);
    }

    public function bagQty(WeeklyReportItem|DispatchManagement $line): int
    {
        return (int) ($line instanceof DispatchManagement ? $line->no_of_bags : $line->quantity);
    }

    public function goodsAmount(WeeklyReportItem|DispatchManagement $line): float
    {
        $price = $this->billingUnitPrice($line);
        if ($this->usesListingKg($line)) {
            return round(max(0, (float) $line->dispatch_kg) * max(0, $price), 2);
        }

        return \App\Support\LessFreight::gross($this->bagQty($line), $price);
    }

    public function qtyLabel(int $bags, ?string $unit, mixed $bagKg, mixed $dispatchKg = null, ?string $role = null): string
    {
        if ($dispatchKg !== null && $dispatchKg !== '' && (float) $dispatchKg > 0) {
            $prefix = $role === 'sub' ? 'Sub · ' : ($role === 'main' ? 'Main · ' : '');
            $label = $prefix.$this->formatKg((float) $dispatchKg);
            if ($bags > 0) {
                $label .= ' · '.ProductUnit::formatWithUnit($bags, $unit ?: 'Bag');
            }

            return $label;
        }

        return ProductUnit::formatWithUnit($bags, $unit);
    }

    public function storedSubPrice(?string $role, mixed $price): ?float
    {
        if ($role !== 'sub') {
            return null;
        }

        $value = round((float) $price, 2);

        return $value > 0 ? $value : null;
    }

    public function billingUnitPrice(DispatchManagement|WeeklyReportItem $line): float
    {
        $stored = $line->unit_price ?? null;
        if ($stored !== null && $stored !== '' && (float) $stored > 0) {
            return (float) $stored;
        }

        $orderItem = $line->orderItem;
        if ($orderItem && (int) $line->product_id !== (int) $orderItem->product_id) {
            $price = $line->product?->price;
            if ($price !== null && (float) $price > 0) {
                return (float) $price;
            }
        }

        return (float) ($orderItem?->unit_price ?? 0);
    }

    public function orderedLabel(OrderItem $item): string
    {
        if ($this->usesKg($item)) {
            return $this->formatKg($this->contractKg($item));
        }

        return (string) (int) $item->qty;
    }

    public function dispatchedLabel(OrderItem $item): string
    {
        if ($this->usesKg($item)) {
            return $this->formatKg($this->dispatchedKg($item));
        }

        return (string) $item->dispatchedQty();
    }

    public function pendingLabel(OrderItem $item): string
    {
        if ($this->usesKg($item)) {
            return $this->formatKg($this->pendingKg($item));
        }

        return (string) $item->pendingQty();
    }
}
