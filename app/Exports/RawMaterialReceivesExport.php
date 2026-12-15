<?php

namespace App\Exports;

use App\Exports\Concerns\StyledExportHeading;
use App\Models\RawMaterialReceive;
use App\Services\RawMaterial\RawMaterialFilterService;
use App\Services\RawMaterialCacheService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

class RawMaterialReceivesExport implements FromCollection, WithHeadings, WithStyles
{
    use StyledExportHeading;

    public function __construct(
        protected Collection $rows
    ) {}

    public static function fromQuery($query): self
    {
        return new self($query->get());
    }

    public function collection(): Collection
    {
        return $this->rows->values()->map(function (RawMaterialReceive $row, int $index) {
            $price = (float) ($row->orderItem?->price ?? 0);
            $total = RawMaterialCacheService::qtyMaterialAmount((float) $row->qty, $price);

            return [
                $index + 1,
                $row->order?->supplier?->name ?? '—',
                $row->order?->order_date?->format('d-m-Y') ?? '—',
                $row->rawMaterial?->name ?? '—',
                rmQty($row->qty),
                '₹ ' . number_format($price, 3) . "/kg\nTotal: ₹ " . number_format($total, 2),
                RawMaterialCacheService::receiveFreightPlain($row),
                $row->vehicle_number ?: '—',
                $row->bill_no ?: '—',
                $row->on_road_date?->format('d-m-Y') ?? '—',
                $row->received_date?->format('d-m-Y') ?? '—',
                RawMaterialFilterService::receiveStatusLabel((int) $row->status),
                (int) $row->payment_status === 1 ? 'Paid' : 'Unpaid',
            ];
        });
    }

    public function headings(): array
    {
        return [
            'Sr No',
            'Supplier',
            'Order Date',
            'Material',
            'Qty (tons)',
            'Price / Amount',
            'Freight',
            'Vehicle No',
            'Bill No',
            'On Road Date',
            'Received Date',
            'Status',
            'Payment',
        ];
    }
}
