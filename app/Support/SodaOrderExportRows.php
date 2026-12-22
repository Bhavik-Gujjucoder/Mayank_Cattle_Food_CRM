<?php

namespace App\Support;

use App\Models\DispatchManagement;
use App\Models\OrderManagement;
use App\Services\PaymentReceivableService;
use Illuminate\Support\Collection;

/** Shared rows for the Soda/Order Excel sheets and PDF. */
class SodaOrderExportRows
{
    /**
     * @param  array{ordered: int, dispatched: int, pending: int}  $summary
     * @param  Collection<int, OrderManagement>  $orders
     * @return array{
     *     cards: list<list<int|string>>,
     *     groups: list<array{meta: list<array{label: string, value: string}>, products: list<array{line: list<int|string>, dispatches: list<list<int|string>>}>}>
     * }
     */
    public static function build(array $summary, Collection $orders): array
    {
        $receivable = app(PaymentReceivableService::class);
        $groups = [];

        foreach ($orders as $order) {
            $groups[] = self::group($order, $receivable);
        }

        return [
            'cards' => [
                ['Total number of bags', (int) ($summary['ordered'] ?? 0)],
                ['Total number of dispatch bags', (int) ($summary['dispatched'] ?? 0)],
                ['Total number of pending bags', (int) ($summary['pending'] ?? 0)],
                ['Orders', $orders->count()],
            ],
            'groups' => $groups,
        ];
    }

    /**
     * One worksheet laid out like the PDF: cards, then each order, then each product with its dispatches underneath.
     *
     * @param  array{ordered: int, dispatched: int, pending: int}  $summary
     * @param  Collection<int, OrderManagement>  $orders
     * @return array{rows: list<list<int|string>>, kinds: list<string>}
     */
    public static function excel(array $summary, Collection $orders, string $title, ?int $productId = null): array
    {
        $simple = self::simple($summary, $orders, $productId);
        $rows = [];
        $kinds = [];

        $width = count(self::simpleHeadings());
        $push = function (array $row, string $kind) use (&$rows, &$kinds, $width) {
            $rows[] = array_pad($row, $width, '');
            $kinds[] = $kind;
        };

        $push([$title], 'title');
        $push(['Exported '.now()->format('d M Y').' · '.count($orders).' orders'], 'subtitle');
        $push([], 'blank');
        $push(self::simpleHeadings(), 'head');

        if ($simple['lines'] === []) {
            $push(['No orders'], 'empty');
        }

        foreach ($simple['lines'] as $line) {
            $push($line, 'line');
        }

        $push([], 'blank');
        $push(['Summary'], 'section');
        foreach ($simple['summary'] as $card) {
            $push($card, 'summary');
        }

        $push([], 'blank');
        $push(['Dispatch quantities'], 'section');
        $push(['Retail'], 'qty-label');
        if ($simple['retail'] === []) {
            $push(['No retail orders.'], 'empty');
        } else {
            foreach ($simple['retail'] as $retail) {
                $push([$retail], 'qty');
            }
        }

        $push(['Soda'], 'qty-label');
        if ($simple['soda'] === []) {
            $push(['No soda orders.'], 'empty');
        } else {
            foreach ($simple['soda'] as $product) {
                $push([$product['name'], $product['qty']], 'qty');
            }
        }

        return ['rows' => $rows, 'kinds' => $kinds];
    }

    /**
     * One row per order line, then bag totals and quantity by product.
     *
     * @param  array{ordered: int, dispatched: int, pending: int}  $summary
     * @param  Collection<int, OrderManagement>  $orders
     * @return array{
     *     lines: list<list<int|string>>,
     *     summary: list<list<int|string>>,
     *     retail: list<string>,
     *     soda: list<array{name: string, qty: string}>
     * }
     */
    public static function simple(array $summary, Collection $orders, ?int $productId = null): array
    {
        $receivable = app(PaymentReceivableService::class);
        $lines = [];
        $retailByUnit = [];
        $sodaByProduct = [];

        foreach ($orders as $order) {
            $retail = $order->isRetail();
            $due = $receivable->summarizeOrderPendingDispatches($order->dispatches);
            $note = trim((string) ($order->note ?? ''));
            $orderCells = [
                $order->unique_order_id ?: '—',
                $order->orderTypeLabel(),
                $retail ? '—' : ($order->broker?->name ?? '—'),
                $order->brand?->name ?? '—',
                $order->partyLabel(),
                $order->dealer?->city?->city_name ?? '—',
                $order->order_date?->format('d-m-Y') ?? '—',
                self::orderPaymentLabel($order->payment_status),
                $order->paymentTypeLabel(),
                self::money((float) $order->grand_total),
                self::money($order->lessFreightTotal()),
                self::money($order->netAmount()),
                self::money((float) ($due['total_balance_due'] ?? 0)),
            ];

            $orderItemIds = $order->items->pluck('id')->map(fn ($id) => (int) $id)->all();
            $items = $productId
                ? $order->items->filter(fn ($item) => (int) $item->product_id === $productId)->values()
                : $order->items;

            foreach ($items as $item) {
                $itemDispatches = $order->dispatches
                    ->filter(fn (DispatchManagement $dispatch) => (int) $dispatch->order_item_id === (int) $item->id)
                    ->values();
                $kg = app(\App\Services\KgContract::class);
                $usesKg = $kg->usesKg($item);
                $orderedQty = $usesKg ? $kg->contractKg($item) : (int) $item->qty;
                $ordered = $usesKg ? $kg->formatKg($orderedQty) : $orderedQty;
                $dispatched = $usesKg ? $kg->formatKg($kg->dispatchedKg($item)) : $item->dispatchedQty();
                $pending = $usesKg ? $kg->formatKg($kg->pendingKg($item)) : $item->pendingQty();
                $productCells = [
                    $item->product?->name ?? '—',
                    self::money((float) $item->unit_price),
                    $ordered,
                    $dispatched,
                    $pending,
                    self::money($kg->itemAmount($item)),
                ];
                $dispatchRows = $itemDispatches->isEmpty() ? [null] : $itemDispatches->all();
                foreach ($dispatchRows as $dispatch) {
                    $lines[] = array_merge(
                        $orderCells,
                        self::tripCells($dispatch, $retail),
                        $productCells,
                        self::dispatchAmountCells($dispatch, $retail, $receivable),
                        [$note !== '' ? $note : '—']
                    );
                }

                self::addQuantity(
                    $retail,
                    $item->product?->name,
                    $usesKg ? 'KG' : (string) ($item->product?->unit ?? ''),
                    $orderedQty,
                    (int) $item->product_id,
                    $retailByUnit,
                    $sodaByProduct
                );
            }

            $orphans = $order->dispatches->reject(
                fn (DispatchManagement $dispatch) => in_array((int) $dispatch->order_item_id, $orderItemIds, true)
            );
            if ($productId) {
                $orphans = $orphans->filter(
                    fn (DispatchManagement $dispatch) => (int) $dispatch->product_id === $productId
                );
            }
            foreach ($orphans as $dispatch) {
                $bags = (int) $dispatch->no_of_bags;
                $lines[] = array_merge(
                    $orderCells,
                    self::tripCells($dispatch, $retail),
                    [
                        $dispatch->product?->name ?? 'Other',
                        '—',
                        0,
                        $bags,
                        0,
                        '—',
                    ],
                    self::dispatchAmountCells($dispatch, $retail, $receivable),
                    [$note !== '' ? $note : '—']
                );
                self::addQuantity($retail, $dispatch->product?->name ?? 'Other', (string) ($dispatch->product?->unit ?? ''), $bags, (int) $dispatch->product_id, $retailByUnit, $sodaByProduct);
            }
        }

        uasort($sodaByProduct, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return [
            'lines' => $lines,
            'summary' => [
                ['Total number of bags', (int) ($summary['ordered'] ?? 0)],
                ['Total number of dispatch bags', (int) ($summary['dispatched'] ?? 0)],
                ['Total number of pending bags', (int) ($summary['pending'] ?? 0)],
                ['Orders', $orders->count()],
            ],
            'retail' => collect($retailByUnit)
                ->map(fn ($qty, $unit) => self::formatCount((float) $qty, (string) $unit))
                ->values()
                ->all(),
            'soda' => collect($sodaByProduct)->map(fn ($product) => [
                'name' => $product['name'],
                'qty' => self::formatCount((float) $product['qty'], $product['unit']),
            ])->values()->all(),
        ];
    }

    /** @return list<string> */
    public static function simpleHeadings(): array
    {
        return [
            'Order ID',
            'Order Type',
            'Broker',
            'Brand',
            'Dealer',
            'City',
            'Order Date',
            'Payment Status',
            'Payment Type',
            'Order Amount',
            'Less Freight',
            'Net Amount',
            'Due Charges',
            'Trip',
            'Reference',
            'Product',
            'Unit Price',
            'Ordered',
            'Dispatched',
            'Pending',
            'Line Total',
            'Dispatch Date',
            'Dispatch Bags',
            'Dispatch Amount',
            'Dispatch Less Freight',
            'Final Amount',
            'Transporter',
            'Truck Number',
            'Driver Contact',
            'Late Fee',
            'Balance Due',
            'Dispatch Payment',
            'Note',
        ];
    }

    /**
     * @return list<string>
     */
    private static function tripCells(?DispatchManagement $dispatch, bool $retail): array
    {
        if ($dispatch === null || $retail) {
            return ['—', '—'];
        }

        $reference = trim((string) ($dispatch->trip?->reference ?? ''));

        return [
            $dispatch->trip?->label() ?? '—',
            $reference !== '' ? $reference : '—',
        ];
    }

    /**
     * @return list<int|string>
     */
    private static function dispatchAmountCells(?DispatchManagement $dispatch, bool $retail, PaymentReceivableService $receivable): array
    {
        if ($dispatch === null) {
            return ['—', '—', '—', '—', '—', '—', '—', '—', '—', '—', '—'];
        }

        $bags = (int) $dispatch->no_of_bags;
        $unitPrice = app(\App\Services\KgContract::class)->billingUnitPrice($dispatch);
        $onTrip = ! $retail && $dispatch->dispatch_trip_id !== null;

        return [
            $dispatch->dispatch_date?->format('d-m-Y') ?? '—',
            app(\App\Services\KgContract::class)->qtyLabel($bags, $dispatch->product?->unit ?? $dispatch->orderItem?->product?->unit, $dispatch->bag_kg, $dispatch->dispatch_kg, $dispatch->line_role),
            self::money(app(\App\Services\KgContract::class)->goodsAmount($dispatch)),
            $onTrip ? '—' : self::money(LessFreight::deduction($bags, $dispatch->less_freight_per_qty)),
            self::money($onTrip
                ? app(\App\Services\KgContract::class)->goodsAmount($dispatch)
                : app(\App\Services\PaymentReceivableService::class)->baseAmount($dispatch)),
            $dispatch->transporter?->name ?? '—',
            $dispatch->truck_number ?: '—',
            $dispatch->driver_contact ?: '—',
            $onTrip ? '—' : self::money($receivable->accruedLateFee($dispatch)),
            $onTrip ? '—' : self::money($receivable->balanceDue($dispatch)),
            $onTrip ? '—' : self::dispatchPaymentLabel((int) $dispatch->status),
        ];
    }

    /**
     * @param  array<string, float>  $retailByUnit
     * @param  array<string, array{name: string, unit: string, qty: float}>  $sodaByProduct
     */
    private static function addQuantity(bool $retail, ?string $name, string $unit, float $qty, int $productId, array &$retailByUnit, array &$sodaByProduct): void
    {
        if ($retail) {
            $retailByUnit[$unit] = ($retailByUnit[$unit] ?? 0) + $qty;

            return;
        }

        $key = $productId.'|'.$unit;
        if (! isset($sodaByProduct[$key])) {
            $sodaByProduct[$key] = [
                'name' => $name ?: 'Unknown product',
                'unit' => $unit,
                'qty' => 0,
            ];
        }
        $sodaByProduct[$key]['qty'] += $qty;
    }

    private static function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    private static function joinValues(Collection $values): string
    {
        $unique = $values
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '' && $value !== '—')
            ->unique()
            ->values();

        return $unique->isEmpty() ? '—' : $unique->implode(', ');
    }

    private static function formatCount(float $qty, string $unit): string
    {
        $text = fmod($qty, 1.0) === 0.0 ? (string) (int) $qty : number_format($qty, 2, '.', '');

        return trim($text.' '.$unit);
    }

    /**
     * @param  callable(array, string): void  $push
     * @param  array{credit_rows?: list<list<int|string>>, return_rows?: list<list<int|string>>}  $group
     */
    private static function pushPreparedCredit(callable $push, array $group): void
    {
        $credit = $group['credit_rows'] ?? [];
        if ($credit !== []) {
            $push(['Credit reserved — set aside on the order and used on a trip. This is not a bag return.'], 'credit-section');
            $push(SalesCreditExportRows::creditHeadings(), 'credit-head');
            foreach ($credit as $row) {
                $push($row, 'credit-row');
            }
        }

        $returns = $group['return_rows'] ?? [];
        if ($returns !== []) {
            $push(['Return history — dispatched bags stay on the trip. These lines are what changed the bill.'], 'return-section');
            $push(SalesCreditExportRows::returnHeadings(), 'return-head');
            foreach ($returns as $row) {
                $push($row, 'return-row');
            }
        }
    }

    /** @return list<string> */
    public static function cardHeadings(): array
    {
        return ['Metric', 'Value'];
    }

    /** @return list<string> */
    public static function lineHeadings(): array
    {
        return ['Product', 'Unit Price', 'Ordered', 'Dispatched', 'Pending', 'Line Total'];
    }

    /** @return list<string> */
    public static function dispatchHeadings(bool $withTrip = true): array
    {
        $headings = [
            'Dispatch Date',
            'Bags',
            'Dispatch Amount',
            'Less Freight',
            'Final Amount',
            'Transporter',
            'Truck Number',
            'Driver Contact',
            'Late Fee',
            'Balance Due',
            'Payment Status',
        ];

        if ($withTrip) {
            array_unshift($headings, 'Trip');
        }

        return $headings;
    }

    /**
     * @return array{meta: list<array{label: string, value: string}>, lines: list<list<int|string>>, dispatches: list<list<int|string>>}
     */
    private static function group(OrderManagement $order, PaymentReceivableService $receivable): array
    {
        $due = $receivable->summarizeOrderPendingDispatches($order->dispatches);

        $meta = [
            ['label' => 'Order ID', 'value' => (string) $order->unique_order_id],
            ['label' => 'Order Type', 'value' => $order->orderTypeLabel()],
        ];
        if ($order->isRetail()) {
            $meta[] = ['label' => 'Party Name', 'value' => $order->party_name ?: '—'];
            $meta[] = ['label' => 'Brand', 'value' => $order->brand?->name ?? '—'];
            $meta[] = ['label' => 'Note', 'value' => $order->note ?: '—'];
        } else {
            $meta[] = ['label' => 'Broker', 'value' => $order->broker?->name ?? '—'];
            $meta[] = ['label' => 'Brand', 'value' => $order->brand?->name ?? '—'];
            $meta[] = ['label' => 'Dealer', 'value' => $order->dealer?->user?->name ?? $order->dealer?->firm_shop_name ?? '—'];
        }
        $meta = array_merge($meta, [
            ['label' => 'Order Date', 'value' => $order->order_date?->format('d-m-Y') ?? '—'],
            ['label' => 'Payment Status', 'value' => self::orderPaymentLabel($order->payment_status)],
            ['label' => 'Payment Type', 'value' => $order->paymentTypeLabel()],
            ['label' => 'Order Amount', 'value' => number_format((float) $order->grand_total, 2, '.', '')],
            ['label' => 'Less Freight', 'value' => number_format($order->lessFreightTotal(), 2, '.', '')],
            ['label' => 'Net Amount', 'value' => number_format($order->netAmount(), 2, '.', '')],
            ['label' => 'Due Charges', 'value' => number_format($due['total_balance_due'], 2, '.', '')],
        ]);
        if (! $order->isRetail()) {
            $meta[] = ['label' => 'Trips', 'value' => self::tripLabels($order)];
        }

        $withTrip = ! $order->isRetail();
        $dispatchHeadings = self::dispatchHeadings($withTrip);
        $dispatchesByItem = $order->dispatches->groupBy(
            fn (DispatchManagement $dispatch) => (int) $dispatch->order_item_id
        );
        $products = [];

        foreach ($order->items as $item) {
            $kg = app(\App\Services\KgContract::class);
            $usesKg = $kg->usesKg($item);
            $itemDispatches = $dispatchesByItem->get($item->id, collect());
            $ordered = $usesKg ? $kg->formatKg($kg->contractKg($item)) : (int) $item->qty;
            $dispatched = $usesKg ? $kg->formatKg($kg->dispatchedKg($item)) : $item->dispatchedQty();
            $pending = $usesKg ? $kg->formatKg($kg->pendingKg($item)) : $item->pendingQty();
            $products[] = [
                'line' => [
                    $item->product?->name ?? '—',
                    number_format((float) $item->unit_price, 2, '.', ''),
                    $ordered,
                    $dispatched,
                    $pending,
                    number_format($kg->itemAmount($item), 2, '.', ''),
                ],
                'dispatch_headings' => $dispatchHeadings,
                'dispatches' => self::dispatchRows($itemDispatches, $receivable, $withTrip),
            ];
        }

        $matchedItemIds = $order->items->pluck('id')->map(fn ($id) => (int) $id);
        $orphans = $order->dispatches->reject(
            fn (DispatchManagement $dispatch) => $matchedItemIds->contains((int) $dispatch->order_item_id)
        );
        if ($orphans->isNotEmpty()) {
            $products[] = [
                'line' => ['Other', '—', 0, (int) $orphans->sum('no_of_bags'), 0, '—'],
                'dispatch_headings' => $dispatchHeadings,
                'dispatches' => self::dispatchRows($orphans, $receivable, $withTrip),
            ];
        }

        $notes = $order->isRetail() ? collect() : $order->creditNotes;

        return [
            'meta' => $meta,
            'products' => $products,
            'credit_rows' => SalesCreditExportRows::creditRows(collect([$order])),
            'return_rows' => SalesCreditExportRows::returnRows($notes),
        ];
    }

    /**
     * @param  Collection<int, DispatchManagement>  $dispatches
     * @return list<list<int|string>>
     */
    private static function dispatchRows(Collection $dispatches, PaymentReceivableService $receivable, bool $withTrip): array
    {
        return $dispatches->map(function (DispatchManagement $dispatch) use ($receivable, $withTrip) {
            $bags = (int) $dispatch->no_of_bags;
            $kg = app(\App\Services\KgContract::class);
            $onTrip = $withTrip && $dispatch->dispatch_trip_id !== null;
            $goods = $kg->goodsAmount($dispatch);

            $row = [
                $dispatch->dispatch_date?->format('d-m-Y') ?? '—',
                $kg->usesListingKg($dispatch) ? $kg->listingQty($dispatch) : $bags,
                number_format($goods, 2, '.', ''),
                $onTrip ? '—' : number_format(LessFreight::deduction($bags, $dispatch->less_freight_per_qty), 2, '.', ''),
                number_format($onTrip ? $goods : $receivable->baseAmount($dispatch), 2, '.', ''),
                $dispatch->transporter?->name ?? '—',
                $dispatch->truck_number ?: '—',
                $dispatch->driver_contact ?: '—',
                $onTrip ? '—' : number_format($receivable->accruedLateFee($dispatch), 2, '.', ''),
                $onTrip ? '—' : number_format($receivable->balanceDue($dispatch), 2, '.', ''),
                $onTrip ? '—' : self::dispatchPaymentLabel((int) $dispatch->status),
            ];

            if ($withTrip) {
                array_unshift($row, $dispatch->trip?->displayLabel() ?? '—');
            }

            return $row;
        })->values()->all();
    }

    private static function tripLabels(OrderManagement $order): string
    {
        if ($order->isRetail()) {
            return '—';
        }

        $labels = $order->dispatches
            ->map(fn (DispatchManagement $dispatch) => $dispatch->trip?->displayLabel())
            ->filter()
            ->unique()
            ->values();

        return $labels->isEmpty() ? '—' : $labels->implode(', ');
    }

    private static function orderPaymentLabel(?string $status): string
    {
        return match ($status) {
            'paid' => 'Paid',
            'partial' => 'Partial',
            default => 'Unpaid',
        };
    }

    private static function dispatchPaymentLabel(int $status): string
    {
        return match ($status) {
            DispatchManagement::STATUS_PAID => 'Paid',
            DispatchManagement::STATUS_PARTIAL => 'Partial',
            default => 'Unpaid',
        };
    }
}
