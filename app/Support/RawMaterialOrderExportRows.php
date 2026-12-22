<?php

namespace App\Support;

use App\Models\RawMaterialOrder;
use App\Models\RawMaterialOrderItem;
use App\Models\RawMaterialReceive;
use App\Services\RawMaterial\RawMaterialFilterService;
use App\Services\RawMaterialCacheService;
use Illuminate\Support\Collection;

/** Shared rows for raw material order Excel and PDF, laid out like the sales export. */
class RawMaterialOrderExportRows
{
    /**
     * One row per order item, with the parent order details repeated on each line.
     *
     * @param  Collection<int, RawMaterialOrder>  $orders
     * @return array{
     *     lines: list<list<int|float|string>>,
     *     summary: list<list<int|float|string>>
     * }
     */
    public static function listing(Collection $orders): array
    {
        $lines = [];
        $totalQty = 0.0;
        $receivedQty = 0.0;
        $onRoadQty = 0.0;
        $pendingQty = 0.0;
        $writeOffQty = 0.0;
        $grandTotal = 0.0;

        foreach ($orders->values() as $order) {
            $orderOnRoad = rmQty($order->receives->where('status', 0)->sum('qty'));
            $orderPending = max(0, rmQty(rmQty($order->items->sum('pending_qty')) - $orderOnRoad));
            $grandTotal += (float) $order->total_price;
            $status = self::orderStatusLabel($order, $orderOnRoad, $orderPending);
            $items = $order->items->values();

            if ($items->isEmpty()) {
                $lines[] = self::listingItemRow($order, null, 0, 0, 0, 0, 0, $status);
                continue;
            }

            foreach ($items as $item) {
                $received = rmQty($item->received_qty);
                $onRoad = rmQty($order->receives
                    ->where('status', 0)
                    ->where('raw_material_order_item_id', $item->id)
                    ->sum('qty'));
                $pending = max(0, rmQty(rmQty($item->pending_qty) - $onRoad));
                $writeOff = rmQty($item->write_off_qty);
                $qty = rmQty($item->total_qty);

                $totalQty += $qty;
                $receivedQty += $received;
                $onRoadQty += $onRoad;
                $pendingQty += $pending;
                $writeOffQty += $writeOff;

                $lines[] = self::listingItemRow(
                    $order,
                    $item,
                    $qty,
                    $received,
                    $onRoad,
                    $pending,
                    $writeOff,
                    $status
                );
            }
        }

        return [
            'lines' => $lines,
            'summary' => [
                ['Total Qty', rmQty($totalQty)],
                ['Received Qty', rmQty($receivedQty)],
                ['On Road Qty', rmQty($onRoadQty)],
                ['Pending Qty', rmQty($pendingQty)],
                ['Write Off', rmQty($writeOffQty)],
                ['Grand Total', number_format($grandTotal, 2, '.', '')],
                ['Orders', $orders->count()],
                ['Items', count($lines)],
            ],
        ];
    }

    /**
     * @return list<int|float|string>
     */
    private static function listingItemRow(
        RawMaterialOrder $order,
        ?RawMaterialOrderItem $item,
        float $qty,
        float $received,
        float $onRoad,
        float $pending,
        float $writeOff,
        string $status
    ): array {
        return [
            $order->order_unique_id ?: '—',
            $order->supplierBroker?->name ?? '—',
            $order->supplier?->name ?? '—',
            $order->supplier_order_id ?: '—',
            $item?->rawMaterial?->category?->name ?? '—',
            $item?->rawMaterial?->name ?? '—',
            $order->price_basis ?: '—',
            $order->order_date?->format('d-m-Y') ?? '—',
            $qty,
            $received,
            $onRoad,
            $pending,
            $writeOff,
            $item ? '₹ ' . number_format((float) $item->price, 3) : '—',
            $item ? self::taxPercent($item) : '—',
            $item ? number_format((float) $item->other_expense, 2, '.', '') : '—',
            $item ? number_format((float) $item->tds_amount, 2, '.', '') : '—',
            $item ? number_format((float) $item->total_price, 2, '.', '') : '—',
            number_format((float) $order->advance_payment, 2, '.', ''),
            number_format((float) $order->total_freight, 2, '.', ''),
            $status,
        ];
    }

    private static function taxPercent(RawMaterialOrderItem $item): string
    {
        return rtrim(rtrim(number_format((float) ($item->tax_percent ?? 0), 3, '.', ''), '0'), '.');
    }

    /**
     * @param  Collection<int, RawMaterialOrder>  $orders
     * @return array{rows: list<list<int|float|string>>, kinds: list<string>}
     */
    public static function listingExcel(Collection $orders, string $title): array
    {
        $built = self::listing($orders);
        $rows = [];
        $kinds = [];
        $width = count(self::listingHeadings());

        $push = function (array $row, string $kind) use (&$rows, &$kinds, $width) {
            $rows[] = array_pad($row, $width, '');
            $kinds[] = $kind;
        };

        $push([$title], 'title');
        $push(['Exported ' . now()->format('d M Y') . ' · ' . $orders->count() . ' orders'], 'subtitle');
        $push([], 'blank');
        $push(self::listingHeadings(), 'head');

        if ($built['lines'] === []) {
            $push(['No orders'], 'empty');
        }

        foreach ($built['lines'] as $line) {
            $push($line, 'line');
        }

        $push([], 'blank');
        $push(['Summary'], 'section');
        foreach ($built['summary'] as $card) {
            $push($card, 'summary');
        }

        return ['rows' => $rows, 'kinds' => $kinds];
    }

    /** @return list<string> */
    public static function listingHeadings(): array
    {
        return [
            'Order ID',
            'Supplier Broker',
            'Supplier',
            'Supplier Order ID',
            'Category',
            'Raw Material',
            'Price Basis',
            'Order Date',
            'Total Qty',
            'Received Qty',
            'On Road Qty',
            'Pending Qty',
            'Write Off',
            'Price/kg',
            'Tax (%)',
            'Other Expense',
            'TDS',
            'Total Price',
            'Advance Payment',
            'Total Freight',
            'Status',
        ];
    }

    /**
     * @param  Collection<int, RawMaterialOrder>  $orders
     * @return array{
     *     lines: list<list<int|float|string>>,
     *     summary: list<list<int|float|string>>
     * }
     */
    public static function build(Collection $orders): array
    {
        $lines = [];
        $totalQty = 0.0;
        $onRoadQty = 0.0;
        $pendingQty = 0.0;
        $receivedQty = 0.0;

        foreach ($orders as $order) {
            $orderOnRoad = rmQty($order->receives->where('status', 0)->sum('qty'));
            $orderPending = rmQty($order->items->sum('pending_qty'));
            $orderReceived = rmQty($order->items->sum('received_qty'));
            $orderDisplayPending = max(0, rmQty($orderPending - $orderOnRoad));

            $totalQty += rmQty($order->items->sum('total_qty'));
            $onRoadQty += $orderOnRoad;
            $pendingQty += $orderDisplayPending;
            $receivedQty += $orderReceived;

            $orderCells = [
                $order->order_unique_id ?: '—',
                $order->supplierBroker?->name ?? '—',
                $order->supplier?->name ?? '—',
                $order->supplier_order_id ?: '—',
                $order->price_basis ?: '—',
                $order->order_date?->format('d-m-Y') ?? '—',
                rmQty($order->total_qty),
                number_format((float) $order->advance_payment, 2, '.', ''),
                number_format((float) $order->total_freight, 2, '.', ''),
                self::orderStatusLabel($order, $orderOnRoad, $orderDisplayPending),
            ];

            $receivesByItem = $order->receives->groupBy(
                fn (RawMaterialReceive $receive) => (int) $receive->raw_material_order_item_id
            );
            $matchedItemIds = [];

            foreach ($order->items as $item) {
                $matchedItemIds[] = (int) $item->id;
                $itemReceives = $receivesByItem->get($item->id, collect());
                $itemOnRoad = rmQty($itemReceives->where('status', 0)->sum('qty'));
                $itemCells = self::itemCells($item, $itemOnRoad);
                $receiveRows = $itemReceives->isEmpty() ? [null] : $itemReceives->all();

                foreach ($receiveRows as $receive) {
                    $lines[] = array_merge($orderCells, $itemCells, self::receiveCells($receive));
                }
            }

            $orphans = $order->receives->reject(
                fn (RawMaterialReceive $receive) => in_array((int) $receive->raw_material_order_item_id, $matchedItemIds, true)
            );
            foreach ($orphans as $receive) {
                $lines[] = array_merge(
                    $orderCells,
                    ['—', $receive->rawMaterial?->name ?? 'Other', 0, 0, 0, 0, 0, rmQty($receive->qty), '—', '—', '—'],
                    self::receiveCells($receive)
                );
            }
        }

        return [
            'lines' => $lines,
            'summary' => [
                ['Total Qty (tons)', rmQty($totalQty)],
                ['On Road Qty (tons)', rmQty($onRoadQty)],
                ['Pending Qty (tons)', rmQty($pendingQty)],
                ['Received Qty (tons)', rmQty($receivedQty)],
                ['Orders', $orders->count()],
            ],
        ];
    }

    /**
     * @param  Collection<int, RawMaterialOrder>  $orders
     * @return array{rows: list<list<int|float|string>>, kinds: list<string>}
     */
    public static function excel(Collection $orders, string $title): array
    {
        $built = self::build($orders);
        $rows = [];
        $kinds = [];
        $width = count(self::headings());

        $push = function (array $row, string $kind) use (&$rows, &$kinds, $width) {
            $rows[] = array_pad($row, $width, '');
            $kinds[] = $kind;
        };

        $push([$title], 'title');
        $push(['Exported ' . now()->format('d M Y') . ' · ' . $orders->count() . ' orders'], 'subtitle');
        $push([], 'blank');
        $push(self::headings(), 'head');

        if ($built['lines'] === []) {
            $push(['No orders'], 'empty');
        }

        foreach ($built['lines'] as $line) {
            $push($line, 'line');
        }

        $push([], 'blank');
        $push(['Summary'], 'section');
        foreach ($built['summary'] as $card) {
            $push($card, 'summary');
        }

        return ['rows' => $rows, 'kinds' => $kinds];
    }

    /** @return list<string> */
    public static function headings(): array
    {
        return [
            'Order ID',
            'Supplier Broker',
            'Supplier',
            'Supplier Order ID',
            'Price Basis',
            'Order Date',
            'Order Total Qty',
            'Advance Payment',
            'Order Freight',
            'Order Status',
            'Category',
            'Material',
            'Total Qty (tons)',
            'Extra Qty',
            'On Road Qty',
            'Pending Qty',
            'Write Off Qty',
            'Received Qty',
            'Price/kg',
            'Total Price',
            'Freight',
            'Transport',
            'Vehicle No',
            'Bill No',
            'On Road Date',
            'Received Date',
            'Receive Qty',
            'Freight / ton',
            'Freight amount',
            'Receive Status',
            'Payment',
        ];
    }

    /** @return list<list<string>> */
    public static function pdfGroups(): array
    {
        return [
            ['Order ID', 'Supplier Broker', 'Supplier', 'Supplier Order ID', 'Price Basis', 'Order Date', 'Order Status'],
            ['Order Total Qty', 'Advance Payment', 'Order Freight', 'Category', 'Material', 'Price/kg', 'Total Price'],
            ['Total Qty (tons)', 'Extra Qty', 'On Road Qty', 'Pending Qty', 'Write Off Qty', 'Received Qty', 'Freight'],
            ['Transport', 'Vehicle No', 'Bill No', 'On Road Date', 'Received Date', 'Receive Qty', 'Receive Status'],
            ['Freight / ton', 'Freight amount', 'Payment'],
        ];
    }

    /** @return list<int|float|string> */
    private static function itemCells(RawMaterialOrderItem $item, float $onRoadQty): array
    {
        $displayPending = max(0, rmQty(rmQty($item->pending_qty) - $onRoadQty));

        return [
            $item->rawMaterial?->category?->name ?? '—',
            $item->rawMaterial?->name ?? '—',
            rmQty($item->total_qty),
            rmQty($item->extra_qty),
            $onRoadQty,
            $displayPending,
            rmQty($item->write_off_qty),
            rmQty($item->received_qty),
            number_format((float) $item->price, 3, '.', ''),
            number_format(RawMaterialCacheService::itemTotalAmount($item), 2, '.', ''),
            number_format((float) $item->total_freight, 2, '.', ''),
        ];
    }

    /** @return list<int|float|string> */
    private static function receiveCells(?RawMaterialReceive $receive): array
    {
        if ($receive === null) {
            return ['—', '—', '—', '—', '—', '—', '—', '—', '—', '—'];
        }

        return [
            $receive->transport ?: '—',
            $receive->vehicle_number ?: '—',
            $receive->bill_no ?: '—',
            $receive->on_road_date?->format('d-m-Y') ?? '—',
            $receive->received_date?->format('d-m-Y') ?? '—',
            rmQty($receive->qty),
            number_format((float) $receive->freight, 2, '.', ''),
            number_format(RawMaterialCacheService::receiveFreightAmount($receive), 2, '.', ''),
            RawMaterialFilterService::receiveStatusLabel((int) $receive->status),
            (int) $receive->payment_status === 1 ? 'Paid' : 'Unpaid',
        ];
    }

    private static function orderStatusLabel(RawMaterialOrder $order, float $onRoadQty, float $displayPendingQty): string
    {
        if ((int) $order->status === 0 && $onRoadQty > 0 && $displayPendingQty <= 0) {
            return 'On Road';
        }

        return RawMaterialFilterService::orderStatusLabel((int) $order->status);
    }
}
