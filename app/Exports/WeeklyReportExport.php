<?php

namespace App\Exports;

use App\Models\CreditNote;
use App\Models\OrderCreditAllocation;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Support\LessFreight;
use App\Support\ProductUnit;
use App\Support\SalesCreditExportRows;
use App\Support\TripReferenceColor;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WeeklyReportExport implements FromArray, WithStyles, WithEvents, WithTitle
{
    /** @var list<array{row: int, type: string}> */
    protected array $styleMap = [];

    /** @var list<list<string>> */
    protected array $rows = [];

    protected string $lastCol = 'S';

    protected int $colCount = 19;

    /** @var list<string> */
    protected array $headings = [
        'Trip / Order No',
        'Order ID',
        'Type',
        'Product',
        'Price Basis',
        'Dealer / Party',
        'Bill To',
        'City',
        'Qty',
        'Amount',
        'Less freight/qty',
        'Less freight',
        'Late fee',
        'Final',
        'Transport',
        'Truck No',
        'Contact',
        'Note',
        'Status',
    ];

    /**
     * @param  list<array{date: Carbon, report: WeeklyReport|null}>  $days
     * @param  array{mode: string, date: string|null, date_from: string|null, date_to: string|null}  $filters
     */
    public function __construct(
        protected array $days,
        protected array $filters,
    ) {}

    public function title(): string
    {
        return 'Detailed';
    }

    public function array(): array
    {
        $this->rows = [];
        $this->styleMap = [];

        $line = 1;

        $this->pushRow(['Sales — Daily Dispatch (Dispatch Prediction)'], $line++, 'title');
        $this->pushRow([$this->filterLabel() . ' — Exported ' . now()->format('d M Y, h:i A')], $line++, 'subtitle');
        $this->pushSpacer($line);

        $pendingIndex = 0;

        foreach ($this->days as $day) {
            /** @var Carbon $dayDate */
            $dayDate = $day['date'];
            /** @var WeeklyReport|null $report */
            $report = $day['report'] ?? null;

            $this->pushSpacer($line);
            $this->pushRow([
                $dayDate->format('d M Y') . ' — ' . strtoupper($dayDate->format('l')),
            ], $line++, 'day-header');

            if (! $report) {
                $this->pushRow(['No report exists for this date.'], $line++, 'empty-day');
                continue;
            }

            $plannedItems = $report->itemsForOrderType($this->filters['order_type'] ?? null);
            $soda = [];
            $retail = [];
            foreach ($this->buckets($plannedItems) as $bucket) {
                $first = $bucket['rows']->first();
                if ($first?->order?->isRetail()) {
                    $retail[] = $bucket;
                } else {
                    $soda[] = $bucket;
                }
            }

            if ($soda === [] && $retail === []) {
                $this->pushRow(['No planned orders for this date.'], $line++, 'empty-day');
            }

            if ($soda !== []) {
                $this->pushRow(['SODA — each blue row is one truck. The rows under it are that truck\'s orders, not separate dispatches.'], $line++, 'section-soda');
                $this->pushRow($this->headings, $line++, 'table-header');
                foreach ($soda as $bucket) {
                    $rows = $bucket['rows'];
                    if ($bucket['trip']) {
                        $this->pushRow($this->tripSummary($rows), $line++, 'row-trip');
                        foreach ($rows as $item) {
                            $this->pushRow($this->tripOrderLine($item), $line++, 'row-trip-line');
                        }
                        $this->pushCreditAndReturns($line, $rows->pluck('order')->filter(), $this->notesForTrip((int) $rows->first()->dispatch_trip_id));
                        $this->pushSpacer($line, 'spacer-sm');
                        continue;
                    }

                    $item = $rows->first();
                    $isConfirmed = $item->isConfirmed();
                    $type = $isConfirmed
                        ? 'row-confirmed'
                        : ($pendingIndex % 2 === 0 ? 'row-pending-odd' : 'row-pending-even');
                    $pendingIndex++;
                    $this->pushRow($this->soloLine($item), $line++, $type);
                    $this->pushCreditAndReturns($line, collect([$item->order])->filter(), $this->notesForDispatch((int) $item->dispatch_id));
                }
            }

            if ($retail !== []) {
                $this->pushSpacer($line, 'spacer-sm');
                $this->pushRow(['RETAIL — each row is its own order. Retail has no trip, freight, transporter, or Bill To.'], $line++, 'section-retail');
                $this->pushRow($this->headings, $line++, 'table-header');
                foreach ($retail as $bucket) {
                    $item = $bucket['rows']->first();
                    $type = $item->isConfirmed() ? 'row-retail-confirmed' : 'row-retail';
                    $this->pushRow($this->soloLine($item), $line++, $type);
                }
            }

            $this->pushSpacer($line, 'spacer-sm');
            $this->pushRow(['Production summary'], $line++, 'summary-header');
            $this->pushRow(
                ['Total quantity (bags)', number_format($report->totalQuantityInBags(), 2)],
                $line++,
                'summary-row'
            );
            $this->pushRow(
                ['Already produced / ready stock', number_format((float) $report->already_produced, 2)],
                $line++,
                'summary-row'
            );
            $this->pushRow(
                ['Difference', number_format($report->differenceInBags(), 2)],
                $line++,
                'summary-row'
            );
            $this->pushRow(
                ['Bags per hour (divisor)', number_format($report->bagsPerHour(), 2)],
                $line++,
                'summary-row'
            );
            $this->pushRow(
                ['Production hours (÷ ' . number_format($report->bagsPerHour(), 0) . ')', number_format($report->productionHours(), 2)],
                $line++,
                'summary-row'
            );
        }

        $this->pushSpacer($line);
        $this->pushRow(['A trip row is the truck. Its orders are listed underneath and do not repeat the dealer, Bill To, freight, or late fee.'], $line++, 'footnote');
        $this->pushRow(['Bill To is the name on that truck\'s bill. The payment stays on the dealer. Leave it blank to bill the dealer.'], $line++, 'footnote');
        $this->pushRow(['Retail rows have no freight, transporter, or Bill To. Production summary counts soda only, and only products whose switch is on.'], $line++, 'footnote');
        $this->pushRow(['Credit reserved sits under the trip or order it belongs to. Return history lists each bag return with the order, trip, product, and what is still to pay.'], $line++, 'footnote');

        return $this->rows;
    }

    protected function filterLabel(): string
    {
        if (($this->filters['mode'] ?? 'single') === 'range') {
            $from = Carbon::parse($this->filters['date_from'])->format('d M Y');
            $to = Carbon::parse($this->filters['date_to'])->format('d M Y');

            return $this->withOrderType("Date range: {$from} – {$to} (" . count($this->days) . ' day(s))');
        }

        $date = Carbon::parse($this->filters['date'] ?? now())->format('d M Y');

        return $this->withOrderType('Date: ' . $date);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, WeeklyReportItem>  $items
     * @return list<array{trip: bool, rows: \Illuminate\Support\Collection<int, WeeklyReportItem>}>
     */
    protected function buckets($items): array
    {
        $groups = [];
        $order = [];

        foreach ($items as $item) {
            $key = ($item->dispatch_trip_id && ! $item->order?->isRetail())
                ? 'trip-'.$item->dispatch_trip_id
                : 'item-'.$item->id;
            if (! isset($groups[$key])) {
                $groups[$key] = collect();
                $order[] = $key;
            }
            $groups[$key]->push($item);
        }

        $buckets = [];
        foreach ($order as $key) {
            $buckets[] = [
                'trip' => str_starts_with($key, 'trip-'),
                'rows' => $groups[$key],
            ];
        }

        return $buckets;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, WeeklyReportItem>  $rows
     * @return list<string>
     */
    protected function tripSummary($rows): array
    {
        $trip = $rows->first()?->trip;
        $lead = $rows->first();
        $qty = (int) $rows->sum(fn (WeeklyReportItem $row) => (int) $row->quantity);
        $goods = round((float) $rows->sum(fn (WeeklyReportItem $row) => app(\App\Services\KgContract::class)->goodsAmount($row)), 2);
        $freight = $trip ? LessFreight::deduction($qty, $trip->less_freight_per_qty) : 0.0;
        $late = round((float) ($trip?->accrued_late_fee ?? 0), 2);
        $creditOff = $trip ? app(\App\Services\DealerCreditService::class)->tripReduction((int) $trip->id) : 0.0;
        $final = round(max(0, $goods - $freight - $creditOff) + $late, 2);
        $units = $rows->map(fn (WeeklyReportItem $row) => $row->product?->unit)->filter()->unique()->values();
        $qtyLabel = $units->count() === 1
            ? ProductUnit::formatWithUnit($qty, $units->first())
            : (string) $qty;
        $confirmed = $rows->every(fn (WeeklyReportItem $row) => $row->isConfirmed());
        $pending = $rows->every(fn (WeeklyReportItem $row) => ! $row->isConfirmed());
        $billTo = $trip?->billToText() ?? '';

        return [
            $trip?->displayLabel() ?? 'Trip',
            $rows->count().' order'.($rows->count() === 1 ? '' : 's'),
            'Soda trip',
            '—',
            \App\Support\SodaOrderPriceBasis::exportValueForLines($rows),
            $lead?->order?->partyLabel() ?? '—',
            $billTo !== '' ? $billTo : '—',
            $lead?->order?->dealer?->city?->city_name ?? '—',
            $qtyLabel,
            $this->money($goods),
            $trip && $trip->less_freight_per_qty !== null ? number_format((float) $trip->less_freight_per_qty, 2) : '—',
            $freight > 0 ? $this->money($freight) : '—',
            $late > 0 ? $this->money($late) : '—',
            $this->money($final),
            $lead?->transporter?->name ?? '—',
            $trip?->truck_number ?: ($lead?->truck_number ?: '—'),
            $trip?->driver_contact ?: ($lead?->driver_contact ?: '—'),
            $trip?->note ?: '—',
            $confirmed ? 'Confirmed' : ($pending ? 'Pending' : 'Mixed'),
        ];
    }

    /** @return list<string> */
    protected function tripOrderLine(WeeklyReportItem $item): array
    {
        $qty = (int) $item->quantity;
        $price = app(\App\Services\KgContract::class)->billingUnitPrice($item);

        return [
            '↳ '.$item->sort_order,
            $item->order?->unique_order_id ?? '—',
            'On this trip',
            app(\App\Services\KgContract::class)->productLabel($item),
            \App\Support\SodaOrderPriceBasis::exportValue($item->orderItem),
            '',
            '',
            '',
            app(\App\Services\KgContract::class)->qtyLabel($qty, $item->product?->unit, $item->bag_kg, $item->dispatch_kg, $item->line_role),
            $this->money(app(\App\Services\KgContract::class)->goodsAmount($item)),
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            $item->note ?: '—',
            $item->isConfirmed() ? 'Confirmed' : 'Pending',
        ];
    }

    /** @return list<string> */
    protected function soloLine(WeeklyReportItem $item): array
    {
        $retail = (bool) $item->order?->isRetail();
        $qty = (int) $item->quantity;
        $price = (float) ($item->orderItem?->unit_price ?? 0);
        $less = $retail ? 0.0 : LessFreight::deduction($qty, $item->less_freight_per_qty);
        $goods = app(\App\Services\KgContract::class)->goodsAmount($item);
        $base = $retail
            ? $goods
            : round(max(0, $goods - $less), 2);
        $lateFeeRow = $item->isConfirmed() && $item->dispatch ? $item->dispatch : $item;
        $late = $retail ? 0.0 : round((float) ($lateFeeRow->accrued_late_fee ?? 0), 2);

        return [
            $item->order?->unique_order_id ?? '—',
            $item->order?->unique_order_id ?? '—',
            $retail ? 'Retail order' : 'Soda order',
            app(\App\Services\KgContract::class)->productLabel($item),
            \App\Support\SodaOrderPriceBasis::exportValue($item->orderItem),
            $item->order?->partyLabel() ?? '—',
            '—',
            $item->order?->dealer?->city?->city_name ?? ($retail ? '—' : '—'),
            app(\App\Services\KgContract::class)->qtyLabel($qty, $item->product?->unit, $item->bag_kg, $item->dispatch_kg, $item->line_role),
            $this->money($goods),
            ! $retail && $item->less_freight_per_qty !== null ? number_format((float) $item->less_freight_per_qty, 2) : '—',
            $less > 0 ? $this->money($less) : '—',
            $late > 0 ? $this->money($late) : '—',
            $this->money($base + $late),
            $retail ? '—' : ($item->transporter?->name ?? '—'),
            $retail ? '—' : ($item->truck_number ?? '—'),
            $item->driver_contact ?? '—',
            $item->note ?: '—',
            $item->isConfirmed() ? 'Confirmed' : 'Pending',
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $orders
     * @param  \Illuminate\Support\Collection<int, CreditNote>  $notes
     */
    protected function pushCreditAndReturns(int &$line, $orders, $notes): void
    {
        $orderIds = collect($orders)->pluck('id')->filter()->unique()->values();
        if ($orderIds->isNotEmpty()) {
            $loaded = OrderCreditAllocation::query()
                ->with('order:id,unique_order_id,grand_total,order_type')
                ->whereIn('order_id', $orderIds)
                ->where('amount', '>', 0)
                ->get()
                ->pluck('order');
        } else {
            $loaded = collect();
        }

        SalesCreditExportRows::pushBlocks(
            function (array $row, string $kind) use (&$line) {
                $this->pushRow($row, $line++, $kind);
            },
            $loaded,
            $notes
        );
    }

    /** @return \Illuminate\Support\Collection<int, CreditNote> */
    protected function notesForTrip(int $tripId): \Illuminate\Support\Collection
    {
        if ($tripId <= 0) {
            return collect();
        }

        return CreditNote::query()->forDisplay()->where('dispatch_trip_id', $tripId)->get();
    }

    /** @return \Illuminate\Support\Collection<int, CreditNote> */
    protected function notesForDispatch(int $dispatchId): \Illuminate\Support\Collection
    {
        if ($dispatchId <= 0) {
            return collect();
        }

        return CreditNote::query()->forDisplay()
            ->where('dispatch_id', $dispatchId)
            ->whereNull('dispatch_trip_id')
            ->get();
    }

    protected function money(float $amount): string
    {
        return number_format($amount, 2);
    }

    protected function withOrderType(string $label): string
    {
        $type = $this->filters['order_type'] ?? null;
        if ($type === \App\Models\OrderManagement::TYPE_RETAIL) {
            return $label . ' · Retail';
        }
        if ($type === \App\Models\OrderManagement::TYPE_SODA) {
            return $label . ' · Soda';
        }

        return $label;
    }

    /**
     * @param  list<string>  $cells
     */
    protected function pushRow(array $cells, int $rowNum, string $type): void
    {
        $this->rows[] = array_pad($cells, $this->colCount, '');
        $this->styleMap[] = ['row' => $rowNum, 'type' => $type];
    }

    protected function pushSpacer(int &$line, string $type = 'spacer'): void
    {
        $this->pushRow([''], $line++, $type);
    }

    protected function columnLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $index--;
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }

    protected function fullRange(int $row): string
    {
        return 'A' . $row . ':' . $this->lastCol . $row;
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

                foreach ($this->styleMap as $map) {
                    $row = $map['row'];
                    $type = $map['type'];
                    $range = $this->fullRange($row);

                    if (in_array($type, ['section-soda', 'section-retail'], true)) {
                        $sheet->getRowDimension($row)->setRowHeight(22);
                    }

                    if (in_array($type, ['spacer', 'spacer-sm'], true)) {
                        $sheet->getRowDimension($row)->setRowHeight($type === 'spacer-sm' ? 6 : 12);
                        continue;
                    }

                    match ($type) {
                        'title' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '262A2A']],
                                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                            ]);
                        })(),
                        'subtitle', 'footnote' => (function () use ($sheet, $range, $type) {
                            $sheet->mergeCells($range);
                            $style = $sheet->getStyle($range);
                            $style->getFont()->setSize(9)->getColor()->setRGB('64748B');
                            if ($type === 'footnote') {
                                $style->getFont()->setItalic(true);
                            }
                            $style->getAlignment()->setWrapText(true);
                        })(),
                        'section-soda' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '1E3A5F']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'DBEAFE'],
                                ],
                                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                            ]);
                        })(),
                        'section-retail' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '9A3412']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'FFEDD5'],
                                ],
                                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                            ]);
                        })(),
                        'day-header' => $sheet->getStyle($range)->applyFromArray([
                            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '3E6EAF']],
                            'fill' => [
                                'fillType'   => Fill::FILL_SOLID,
                                'startColor' => ['rgb' => 'F0F4FA'],
                            ],
                            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        ]),
                        'table-header' => $sheet->getStyle($range)->applyFromArray([
                            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '3E6EAF']],
                            'fill' => [
                                'fillType'   => Fill::FILL_SOLID,
                                'startColor' => ['rgb' => 'F0F4FA'],
                            ],
                            'alignment' => [
                                'vertical' => Alignment::VERTICAL_CENTER,
                                'wrapText'   => true,
                            ],
                        ]),
                        'row-pending-odd' => $this->applyDataRowStyle($sheet, $range, 'FFFFFF', '475569'),
                        'row-pending-even' => $this->applyDataRowStyle($sheet, $range, 'F8FAFC', '475569'),
                        'row-confirmed' => $this->applyDataRowStyle($sheet, $range, 'ECFDF5', '166534'),
                        'row-trip' => $this->applyDataRowStyle($sheet, $range, 'E8F1FB', '1E3A5F'),
                        'row-trip-line' => $this->applyDataRowStyle($sheet, $range, 'F8FAFC', '475569'),
                        'credit-section' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '1E3A5F']],
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBEAFE']],
                                'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
                            ]);
                        })(),
                        'credit-head' => $this->applyDataRowStyle($sheet, $range, 'E8F1FB', '1E3A5F'),
                        'credit-row' => $this->applyDataRowStyle($sheet, $range, 'F8FBFF', '1E293B'),
                        'return-section' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '9A3412']],
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFEDD5']],
                                'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
                            ]);
                        })(),
                        'return-head' => $this->applyDataRowStyle($sheet, $range, 'FFF7ED', '9A3412'),
                        'return-row' => $this->applyDataRowStyle($sheet, $range, 'FFFBF7', '1E293B'),
                        'row-retail' => $this->applyDataRowStyle($sheet, $range, 'FFF7ED', '9A3412'),
                        'row-retail-confirmed' => $this->applyDataRowStyle($sheet, $range, 'ECFDF5', '166534'),
                        'empty-day' => (function () use ($sheet, $range) {
                            $sheet->mergeCells($range);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['size' => 10, 'italic' => true, 'color' => ['rgb' => '64748B']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'F8FAFC'],
                                ],
                            ]);
                        })(),
                        'summary-header' => (function () use ($sheet, $range, $row) {
                            $sheet->mergeCells('A' . $row . ':B' . $row);
                            $sheet->getStyle($range)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '3E6EAF']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'EFF6FF'],
                                ],
                            ]);
                        })(),
                        'summary-row' => (function () use ($sheet, $range, $row) {
                            $sheet->getStyle('A' . $row)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '475569']],
                            ]);
                            $sheet->getStyle('B' . $row)->applyFromArray([
                                'font' => ['size' => 10, 'color' => ['rgb' => '262A2A']],
                                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                            ]);
                        })(),
                        default => null,
                    };

                    if (in_array($type, ['credit-head', 'return-head'], true)) {
                        $sheet->getStyle($range)->getFont()->setBold(true);
                    }

                    if (in_array($type, ['day-header', 'section-soda', 'section-retail', 'table-header', 'row-pending-odd', 'row-pending-even', 'row-confirmed', 'row-trip', 'row-trip-line', 'row-retail', 'row-retail-confirmed', 'empty-day', 'summary-header', 'credit-section', 'credit-head', 'credit-row', 'return-section', 'return-head', 'return-row'], true)) {
                        $sheet->getStyle($range)->getBorders()->getAllBorders()->applyFromArray([
                            'borderStyle' => Border::BORDER_THIN,
                            'color'       => ['rgb' => 'E8E8E8'],
                        ]);
                    }

                    if (str_starts_with($type, 'row-')) {
                        $statusCell = $this->lastCol . $row;
                        $status = $sheet->getCell($statusCell)->getValue();
                        if ($status === WeeklyReportItem::STATUS_CONFIRMED || $status === 'Confirmed') {
                            $sheet->getStyle($statusCell)->applyFromArray([
                                'font' => ['bold' => true, 'color' => ['rgb' => '047857']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'D1FAE5'],
                                ],
                            ]);
                        } elseif ($status === WeeklyReportItem::STATUS_PENDING || $status === 'Pending') {
                            $sheet->getStyle($statusCell)->applyFromArray([
                                'font' => ['bold' => true, 'color' => ['rgb' => 'B45309']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'FFEECD'],
                                ],
                            ]);
                        } elseif ($status === 'Mixed') {
                            $sheet->getStyle($statusCell)->applyFromArray([
                                'font' => ['bold' => true, 'color' => ['rgb' => '1D4ED8']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'DBEAFE'],
                                ],
                            ]);
                        }
                    }

                    if ($type === 'row-trip') {
                        $billCell = 'G'.$row;
                        $billTo = trim((string) $sheet->getCell($billCell)->getValue());
                        if ($billTo !== '' && $billTo !== '—') {
                            $sheet->getStyle($billCell)->applyFromArray([
                                'font' => ['bold' => true, 'color' => ['rgb' => '8A5A00']],
                                'fill' => [
                                    'fillType'   => Fill::FILL_SOLID,
                                    'startColor' => ['rgb' => 'FFF4E0'],
                                ],
                                'alignment' => [
                                    'wrapText' => true,
                                    'vertical' => Alignment::VERTICAL_TOP,
                                ],
                            ]);
                        }
                        $sheet->getStyle('A'.$row)->getFont()->setBold(true);
                    }

                    if (str_starts_with($type, 'row-')) {
                        $sheet->getRowDimension($row)->setRowHeight(-1);
                    }
                }

                TripReferenceColor::paintSheet($sheet);

                $widths = [16, 20, 12, 26, 14, 28, 32, 16, 14, 14, 16, 14, 12, 14, 20, 16, 16, 24, 12];
                foreach ($widths as $index => $width) {
                    $sheet->getColumnDimension($this->columnLetter($index + 1))->setWidth($width);
                }
            },
        ];
    }

    protected function applyDataRowStyle(Worksheet $sheet, string $range, string $bg, string $text): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['size' => 10, 'color' => ['rgb' => $text]],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $bg],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_TOP,
                'wrapText' => true,
            ],
        ]);
    }
}
