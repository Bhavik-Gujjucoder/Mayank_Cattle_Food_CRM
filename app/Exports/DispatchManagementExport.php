<?php

namespace App\Exports;

use App\Models\CreditNote;
use App\Models\DispatchManagement;
use App\Models\DispatchTrip;
use App\Models\OrderCreditAllocation;
use App\Services\PaymentReceivableService;
use App\Support\LessFreight;
use App\Support\ProductUnit;
use App\Support\SalesCreditExportRows;
use App\Support\TripReferenceColor;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DispatchManagementExport implements FromArray, WithStyles, WithEvents
{
    /** @var list<array{row: int, type: string}> */
    protected array $styleMap = [];

    /** @var list<list<string>> */
    protected array $rows = [];

    protected string $lastCol = 'R';

    protected int $colCount = 18;

    /** @var list<string> */
    protected array $headings = [
        'Order / Trip',
        'Type',
        'Order ID',
        'Product',
        'Price Basis',
        'Qty',
        'Goods',
        'Less freight',
        'Late fee',
        'Final amount',
        'Dealer / Party',
        'Bill To',
        'Dispatch Date',
        'Transport',
        'Truck No',
        'Contact',
        'Balance Due',
        'Status',
    ];

    /**
     * @param  Collection<int, DispatchManagement>  $records
     */
    public function __construct(
        protected Collection $records,
        protected string $filterLabel,
        protected PaymentReceivableService $receivable,
    ) {}

    public function array(): array
    {
        $this->rows = [];
        $this->styleMap = [];
        $line = 1;

        $this->pushRow(['Dispatch Management'], $line++, 'title');
        $this->pushRow([$this->filterLabel.' — Exported '.now()->format('d M Y, h:i A')], $line++, 'subtitle');
        $this->pushRow([
            'Rows stay in the same order as the list. Blue rows are soda. Orange rows are retail. A trip\'s orders sit under that trip; freight, late fee, and payment are on the trip row only.',
        ], $line++, 'subtitle');
        $this->pushRow($this->headings, $line++, 'table-header');

        foreach ($this->records as $row) {
            $isTrip = $row->dispatch_trip_id && $row->trip && ! $row->order?->isRetail();
            if ($isTrip) {
                $this->pushRow($this->tripRow($row), $line++, 'row-trip');
                foreach ($row->trip->dispatches as $dispatch) {
                    $this->pushRow($this->tripLine($row->trip, $dispatch), $line++, 'row-trip-line');
                }
                $this->pushCreditAndReturns($line, $row->trip->dispatches->pluck('order')->filter(), $this->notesForTrip((int) $row->trip->id));
                continue;
            }

            $retail = (bool) $row->order?->isRetail();
            $this->pushRow($this->singleRow($row), $line++, $retail ? 'row-retail' : 'row-soda');
            if (! $retail) {
                $this->pushCreditAndReturns($line, collect([$row->order])->filter(), $this->notesForDispatch((int) $row->id));
            }
        }

        return $this->rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->freezePane('A5');
                $sheet->setAutoFilter('A4:'.$this->lastCol.'4');

                foreach ($this->styleMap as $mark) {
                    $row = $mark['row'];
                    $type = $mark['type'];
                    $range = 'A'.$row.':'.$this->lastCol.$row;

                    match ($type) {
                        'title' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '262A2A']],
                            ]);
                        })(),
                        'subtitle' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['size' => 9, 'italic' => true, 'color' => ['rgb' => '64748B']],
                                'alignment' => ['wrapText' => true],
                            ]);
                        })(),
                        'table-header' => $sheet->getStyle($range)->applyFromArray([
                            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '1E293B']],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                        ]),
                        'row-trip' => $this->paint($sheet, $range, 'DBEAFE', '1E3A5F', true),
                        'row-trip-line' => $this->paint($sheet, $range, 'F8FBFF', '334155', false),
                        'credit-section' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $this->paint($sheet, $range, 'DBEAFE', '1E3A5F', true);
                        })(),
                        'credit-head' => $this->paint($sheet, $range, 'E8F1FB', '1E3A5F', true),
                        'credit-row' => $this->paint($sheet, $range, 'F8FBFF', '1E293B', false),
                        'return-section' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $this->paint($sheet, $range, 'FFEDD5', '9A3412', true);
                        })(),
                        'return-head' => $this->paint($sheet, $range, 'FFF7ED', '9A3412', true),
                        'return-row' => $this->paint($sheet, $range, 'FFFBF7', '1E293B', false),
                        'row-soda' => $this->paint($sheet, $range, 'E0F2FE', '0C4A6E', false),
                        'row-retail' => $this->paint($sheet, $range, 'FFEDD5', '9A3412', false),
                        default => null,
                    };

                    if (str_starts_with($type, 'row-') || in_array($type, ['table-header', 'credit-head', 'credit-row', 'return-head', 'return-row'], true)) {
                        $sheet->getStyle($range)->getBorders()->getAllBorders()->applyFromArray([
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => 'E2E8F0'],
                        ]);
                    }

                    if ($type === 'row-trip') {
                        $bill = trim((string) $sheet->getCell('L'.$row)->getValue());
                        if ($bill !== '' && $bill !== '—') {
                            $sheet->getStyle('L'.$row)->applyFromArray([
                                'font' => ['bold' => true, 'color' => ['rgb' => '8A5A00']],
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF4E0']],
                            ]);
                        }
                    }
                }

                TripReferenceColor::paintSheet($sheet);

                $widths = [18, 14, 22, 24, 14, 14, 16, 22, 18, 16, 26, 32, 16, 22, 16, 16, 16, 22];
                foreach ($widths as $index => $width) {
                    $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
                }
                $sheet->getRowDimension(3)->setRowHeight(32);
            },
        ];
    }

    /**
     * @return list<string>
     */
    private function tripRow(DispatchManagement $row): array
    {
        $trip = $row->trip;
        $summary = $this->receivable->summarizeTrip($trip);
        $units = $trip->dispatches->map(fn ($line) => $line->orderItem?->product?->unit)->filter()->unique()->values();
        $qty = (int) $summary['quantity'];
        $qtyLabel = $units->count() === 1
            ? ProductUnit::formatWithUnit($qty, $units->first())
            : $qty.' (mixed units)';
        $products = $trip->dispatches
            ->map(fn ($line) => $line->orderItem?->product?->name)
            ->filter()
            ->unique()
            ->implode(', ');
        $behalf = PaymentReceivableService::lateFeeBehalfLabel($trip->lateFeeDispatch);

        return [
            $trip->displayLabel(),
            'Soda trip',
            $trip->dispatches->count().' order'.($trip->dispatches->count() === 1 ? '' : 's'),
            $products !== '' ? $products : '—',
            \App\Support\SodaOrderPriceBasis::exportValueForLines($trip->dispatches),
            $qtyLabel,
            $this->money($summary['gross_amount']),
            $this->freightText($summary['less_freight'], $trip->less_freight_per_qty, $qty),
            $this->lateText($summary['accrued_late_fee'], $behalf),
            $this->money($summary['total_receivable']).(((float) ($summary['credit_off'] ?? 0) > 0) ? ' after credit/return '.$this->money((float) $summary['credit_off']) : ''),
            $row->order?->partyLabel() ?? '—',
            $trip->billToText() !== '' ? $trip->billToText() : '—',
            $trip->dispatch_date?->format('d M Y') ?? '—',
            $trip->transporter?->name ?: ($row->transporter?->name ?? '—'),
            $trip->truck_number ?: ($row->truck_number ?: '—'),
            $trip->driver_contact ?: ($row->driver_contact ?: '—'),
            $this->dueText($summary['balance_due'], (int) $trip->status),
            $this->paymentText((int) $trip->status, $trip->partial_paid_amount),
        ];
    }

    /**
     * @return list<string>
     */
    private function tripLine(DispatchTrip $trip, DispatchManagement $line): array
    {
        $qty = (int) $line->no_of_bags;
        $price = app(\App\Services\KgContract::class)->billingUnitPrice($line);

        return [
            '↳ '.$trip->displayLabel(),
            'On this trip',
            $line->order?->unique_order_id ?? '—',
            app(\App\Services\KgContract::class)->productLabel($line),
            \App\Support\SodaOrderPriceBasis::exportValue($line->orderItem),
            app(\App\Services\KgContract::class)->qtyLabel($qty, $line->product?->unit ?? $line->orderItem?->product?->unit, $line->bag_kg, $line->dispatch_kg, $line->line_role),
            $this->money(app(\App\Services\KgContract::class)->goodsAmount($line)),
            '—',
            '—',
            '—',
            '—',
            '—',
            '—',
            '—',
            '—',
            '—',
            '—',
            $this->paymentText((int) $line->status, null),
        ];
    }

    /**
     * @return list<string>
     */
    private function singleRow(DispatchManagement $row): array
    {
        $summary = $this->receivable->summarizeDispatch($row);
        $retail = (bool) $row->order?->isRetail();
        $unit = $row->orderItem?->product?->unit;

        return [
            $row->order?->unique_order_id ?? '—',
            $retail ? 'Retail order' : 'Soda order',
            $row->order?->unique_order_id ?? '—',
            $row->line_role === 'sub'
                ? app(\App\Services\KgContract::class)->productLabel($row)
                : ($row->orderItem?->product?->name ?? '—'),
            \App\Support\SodaOrderPriceBasis::exportValue($row->orderItem),
            ProductUnit::formatWithUnit((int) $row->no_of_bags, $unit),
            $this->money($summary['gross_amount']),
            $summary['less_freight'] > 0 ? $this->money($summary['less_freight']) : '—',
            $summary['accrued_late_fee'] > 0 ? $this->money($summary['accrued_late_fee']) : '—',
            $this->money($summary['base_amount']),
            $row->order?->partyLabel() ?? '—',
            '—',
            $row->dispatch_date?->format('d M Y') ?? '—',
            $row->transporter?->name ?? '—',
            $row->truck_number ?: '—',
            $row->driver_contact ?: '—',
            $this->dueText($summary['balance_due'], (int) $row->status),
            $this->paymentText((int) $row->status, $row->partial_paid_amount),
        ];
    }

    private function freightText(float $total, mixed $rate, int $qty): string
    {
        if ($total <= 0) {
            return '—';
        }
        $prefix = ($rate !== null && $rate !== '')
            ? $this->money((float) $rate).' × '.$qty.' = '
            : '';

        return $prefix.$this->money($total);
    }

    private function lateText(float $amount, string $behalf): string
    {
        if ($amount <= 0) {
            return '—';
        }

        return $this->money($amount).($behalf !== '' ? ' for '.$behalf : '');
    }

    private function dueText(float $due, int $status): string
    {
        if ($status === DispatchManagement::STATUS_PAID || $due <= 0) {
            return '—';
        }

        return $this->money($due);
    }

    private function paymentText(int $status, mixed $partial): string
    {
        return match ($status) {
            DispatchManagement::STATUS_PAID => 'Paid',
            DispatchManagement::STATUS_PARTIAL => 'Partial'
                .($partial !== null && $partial !== '' ? ' (Paid '.$this->money((float) $partial).')' : ''),
            default => 'Unpaid',
        };
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $orders
     * @param  \Illuminate\Support\Collection<int, CreditNote>  $notes
     */
    private function pushCreditAndReturns(int &$line, $orders, $notes): void
    {
        $orderIds = collect($orders)->pluck('id')->filter()->unique()->values();
        $loaded = $orderIds->isEmpty()
            ? collect()
            : OrderCreditAllocation::query()
                ->with('order:id,unique_order_id,grand_total,order_type')
                ->whereIn('order_id', $orderIds)
                ->where('amount', '>', 0)
                ->get()
                ->pluck('order');

        SalesCreditExportRows::pushBlocks(
            function (array $row, string $kind) use (&$line) {
                $this->pushRow($row, $line++, $kind);
            },
            $loaded,
            $notes
        );
    }

    /** @return \Illuminate\Support\Collection<int, CreditNote> */
    private function notesForTrip(int $tripId): \Illuminate\Support\Collection
    {
        if ($tripId <= 0) {
            return collect();
        }

        return CreditNote::query()->forDisplay()->where('dispatch_trip_id', $tripId)->get();
    }

    /** @return \Illuminate\Support\Collection<int, CreditNote> */
    private function notesForDispatch(int $dispatchId): \Illuminate\Support\Collection
    {
        if ($dispatchId <= 0) {
            return collect();
        }

        return CreditNote::query()->forDisplay()
            ->where('dispatch_id', $dispatchId)
            ->whereNull('dispatch_trip_id')
            ->get();
    }

    private function money(float $amount): string
    {
        return '₹ '.number_format($amount, 2);
    }

    /**
     * @param  list<string>  $cells
     */
    private function pushRow(array $cells, int $line, string $type): void
    {
        $this->rows[] = array_pad($cells, $this->colCount, '');
        $this->styleMap[] = ['row' => $line, 'type' => $type];
    }

    private function paint(Worksheet $sheet, string $range, string $bg, string $text, bool $bold): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['size' => 10, 'bold' => $bold, 'color' => ['rgb' => $text]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
        ]);
    }
}
