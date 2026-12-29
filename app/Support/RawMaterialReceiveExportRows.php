<?php

namespace App\Support;

use App\Models\RawMaterialReceive;
use App\Services\RawMaterial\RawMaterialFilterService;
use App\Services\RawMaterialCacheService;
use Illuminate\Support\Collection;

/** Shared rows for raw material receive Excel and PDF, laid out like the sales export. */
class RawMaterialReceiveExportRows
{
    /**
     * @param  Collection<int, RawMaterialReceive>  $receives
     * @return array{
     *     lines: list<list<int|float|string>>,
     *     summary: list<list<int|float|string>>
     * }
     */
    public static function build(Collection $receives): array
    {
        $lines = [];
        $onRoadQty = 0.0;
        $receivedQty = 0.0;

        foreach ($receives as $receive) {
            $qty = rmQty($receive->qty);
            if ((int) $receive->status === 0) {
                $onRoadQty += $qty;
            } elseif ((int) $receive->status === 1) {
                $receivedQty += $qty;
            }

            $price = (float) ($receive->orderItem?->price ?? 0);
            $amount = RawMaterialCacheService::qtyMaterialAmount($qty, $price);

            $lines[] = [
                $receive->entryNumber(),
                $receive->order?->order_unique_id ?: '—',
                $receive->order?->supplierBroker?->name ?? '—',
                $receive->order?->supplier?->name ?? '—',
                $receive->order?->order_date?->format('d-m-Y') ?? '—',
                $receive->rawMaterial?->name ?? '—',
                $qty,
                number_format($price, 3, '.', ''),
                number_format($amount, 2, '.', ''),
                number_format((float) $receive->freight, 2, '.', ''),
                number_format(RawMaterialCacheService::receiveFreightAmount($receive), 2, '.', ''),
                $receive->transport ?: '—',
                $receive->vehicle_number ?: '—',
                $receive->bill_no ?: '—',
                $receive->on_road_date?->format('d-m-Y') ?? '—',
                $receive->received_date?->format('d-m-Y') ?? '—',
                RawMaterialFilterService::receiveStatusLabel((int) $receive->status),
                (int) $receive->payment_status === 1 ? 'Paid' : 'Unpaid',
            ];
        }

        return [
            'lines' => $lines,
            'summary' => [
                ['On Road Qty (tons)', rmQty($onRoadQty)],
                ['Received Qty (tons)', rmQty($receivedQty)],
                ['Entries', self::entryCount($receives)],
                ['Product lines', $receives->count()],
            ],
        ];
    }

    /**
     * @param  Collection<int, RawMaterialReceive>  $receives
     * @return array{rows: list<list<int|float|string>>, kinds: list<string>}
     */
    public static function excel(Collection $receives, string $title): array
    {
        $built = self::build($receives);
        $rows = [];
        $kinds = [];
        $width = count(self::headings());

        $push = function (array $row, string $kind) use (&$rows, &$kinds, $width) {
            $rows[] = array_pad($row, $width, '');
            $kinds[] = $kind;
        };

        $push([$title], 'title');
        $push(['Exported ' . now()->format('d M Y') . ' · ' . self::entryCount($receives) . ' entries'], 'subtitle');
        $push([], 'blank');
        $push(self::headings(), 'head');

        if ($built['lines'] === []) {
            $push(['No receive entries'], 'empty');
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

    /** One entry can hold several products, the same as one row in the Received list. */
    private static function entryCount(Collection $receives): int
    {
        return $receives->unique('receive_group_id')->count();
    }

    /** @return list<string> */
    public static function headings(): array
    {
        return [
            'Entry No',
            'Order ID',
            'Supplier Broker',
            'Supplier',
            'Order Date',
            'Material',
            'Qty (tons)',
            'Price/kg',
            'Amount',
            'Freight / ton',
            'Freight amount',
            'Transport',
            'Vehicle No',
            'Bill No',
            'On Road Date',
            'Received Date',
            'Status',
            'Payment',
        ];
    }

    /** @return list<list<string>> */
    public static function pdfGroups(): array
    {
        return [
            ['Entry No', 'Order ID', 'Supplier Broker', 'Supplier', 'Order Date', 'Material'],
            ['Qty (tons)', 'Price/kg', 'Amount', 'Freight / ton', 'Freight amount'],
            ['Transport', 'Vehicle No', 'Bill No', 'On Road Date', 'Received Date'],
            ['Status', 'Payment'],
        ];
    }
}
