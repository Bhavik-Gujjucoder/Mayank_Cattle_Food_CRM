<?php

namespace App\Exports;

use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Support\LessFreight;
use App\Support\ProductUnit;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class WeeklyReportSimpleSheet implements FromArray, WithEvents, WithTitle
{
    /** @var list<int> */
    protected array $referenceRows = [];

    /** @var list<int> */
    protected array $sectionRows = [];

    protected int $lastDataRow = 4;

    /** @var list<list<string>> */
    protected array $rows = [];

    /** @var list<string> */
    protected array $headings = [
        'Date',
        'Trip',
        'Reference',
        'Order',
        'Type',
        'Dealer',
        'City',
        'Product',
        'Price Basis',
        'Qty',
        'Amount',
        'Transport',
        'Truck',
        'Contact',
        'Note',
        'Status',
    ];

    /**
     * @param  list<array{date: Carbon, report: WeeklyReport|null}>  $days
     * @param  array{mode: string, date: string|null, date_from: string|null, date_to: string|null, order_type?: string|null}  $filters
     */
    public function __construct(
        protected array $days,
        protected array $filters,
    ) {}

    public function title(): string
    {
        return 'Simple';
    }

    public function array(): array
    {
        $this->rows = [];
        $this->referenceRows = [];
        $this->sectionRows = [];
        $line = 1;

        $this->rows[] = ['Daily Dispatch'];
        $line++;
        $this->rows[] = [$this->filterLabel().' — Exported '.now()->format('d M Y, h:i A')];
        $line++;
        $this->rows[] = [''];
        $line++;

        $this->rows[] = $this->headings;
        $line++;
        $this->lastDataRow = $line - 1;

        foreach ($this->days as $day) {
            /** @var Carbon $dayDate */
            $dayDate = $day['date'];
            /** @var WeeklyReport|null $report */
            $report = $day['report'] ?? null;
            $dateLabel = $dayDate->format('d M Y');
            $items = $report?->itemsForOrderType($this->filters['order_type'] ?? null);
            if (! $report || $items === null || $items->isEmpty()) {
                $this->rows[] = array_merge(
                    [$dateLabel, 'No planned orders for this date.'],
                    array_fill(0, count($this->headings) - 2, '')
                );
                $line++;
                continue;
            }

            foreach ($this->lines($items) as $item) {
                $retail = (bool) $item->order?->isRetail();
                $trip = (! $retail && $item->dispatch_trip_id) ? $item->trip : null;
                $qty = (int) $item->quantity;
                $amount = app(\App\Services\KgContract::class)->goodsAmount($item);
                $reference = trim((string) ($trip?->reference ?? ''));

                if ($reference !== '') {
                    $this->referenceRows[] = $line;
                }

                $this->rows[] = [
                    $dateLabel,
                    $trip?->label() ?? '—',
                    $reference !== '' ? $reference : '—',
                    $item->order?->unique_order_id ?? '—',
                    $item->order?->orderTypeLabel() ?? '—',
                    $item->order?->partyLabel() ?? '—',
                    $item->order?->dealer?->city?->city_name ?? '—',
                    app(\App\Services\KgContract::class)->productLabel($item),
                    \App\Support\SodaOrderPriceBasis::exportValue($item->orderItem),
                    app(\App\Services\KgContract::class)->qtyLabel($qty, $item->product?->unit, $item->bag_kg, $item->dispatch_kg, $item->line_role),
                    number_format($amount, 2),
                    $retail ? '—' : ($trip?->transporter?->name ?: ($item->transporter?->name ?? '—')),
                    $retail ? '—' : ($trip?->truck_number ?: ($item->truck_number ?: '—')),
                    $retail ? '—' : ($trip?->driver_contact ?: ($item->driver_contact ?: '—')),
                    ($trip?->note ?: $item->note) ?: '—',
                    $item->isConfirmed() ? 'Confirmed' : 'Pending',
                ];
                $line++;
            }
        }
        $this->lastDataRow = $line - 1;

        $summaries = [];
        foreach ($this->days as $day) {
            $report = $day['report'] ?? null;
            if ($report instanceof WeeklyReport) {
                $summaries[] = ['date' => $day['date'], 'report' => $report];
            }
        }

        if ($summaries !== []) {
            $this->rows[] = array_fill(0, count($this->headings), '');
            $line++;
            foreach ($summaries as $summary) {
                $this->appendDaySummary($summary['report'], $summary['date'], $line);
            }
        }

        return $this->rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $last = $sheet->getHighestRow();
                $sheet->mergeCells('A1:P1');
                $sheet->mergeCells('A2:P2');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('64748B');
                $sheet->freezePane('A5');
                $sheet->setAutoFilter('A4:P'.$this->lastDataRow);
                $sheet->getStyle('A1:P'.$last)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
                $sheet->getStyle('A4:P4')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '1E3A5F']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F1FB']],
                ]);

                foreach ($this->sectionRows as $row) {
                    $sheet->getStyle('A'.$row.':P'.$row)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E3A5F']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F1FB']],
                    ]);
                }

                foreach ($this->referenceRows as $row) {
                    $sheet->getStyle('C'.$row)->applyFromArray([
                        'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'DC2626']],
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => Border::BORDER_MEDIUM,
                                'color' => ['rgb' => 'DC2626'],
                            ],
                        ],
                    ]);
                }

                $widths = [14, 12, 16, 22, 12, 28, 16, 26, 14, 12, 14, 20, 16, 16, 24, 12];
                foreach ($widths as $index => $width) {
                    $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
                }
            },
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, WeeklyReportItem>  $items
     * @return list<WeeklyReportItem>
     */
    private function lines($items): array
    {
        $groups = [];
        $order = [];
        foreach ($items as $item) {
            $key = ($item->dispatch_trip_id && ! $item->order?->isRetail())
                ? 'trip-'.$item->dispatch_trip_id
                : 'item-'.$item->id;
            if (! isset($groups[$key])) {
                $groups[$key] = [];
                $order[] = $key;
            }
            $groups[$key][] = $item;
        }

        $lines = [];
        foreach ($order as $key) {
            foreach ($groups[$key] as $item) {
                $lines[] = $item;
            }
        }

        return $lines;
    }

    private function appendDaySummary(WeeklyReport $report, Carbon $date, int &$line): void
    {
        $heading = $date->format('d M Y').' — '.strtoupper($date->format('l'));
        $blank = array_fill(0, count($this->headings) - 1, '');

        $this->sectionRows[] = $line;
        $this->rows[] = array_merge(['Production summary — '.$heading], $blank);
        $line++;
        foreach ([
            ['Total quantity (bags)', number_format($report->totalQuantityInBags(), 2)],
            ['Already produced / ready stock', number_format((float) $report->already_produced, 2)],
            ['Difference', number_format($report->differenceInBags(), 2)],
            ['Bags per hour (divisor)', number_format($report->bagsPerHour(), 2)],
            ['Production hours (÷ '.number_format($report->bagsPerHour(), 0).')', number_format($report->productionHours(), 2)],
        ] as $pair) {
            $this->rows[] = array_merge($pair, array_fill(0, count($this->headings) - 2, ''));
            $line++;
        }

        $this->rows[] = array_fill(0, count($this->headings), '');
        $line++;
        $this->sectionRows[] = $line;
        $this->rows[] = array_merge(['Dispatch quantities — '.$heading], $blank);
        $line++;

        $counts = $report->dispatchQuantityBreakdown();
        $this->rows[] = array_merge(['Retail'], $blank);
        $line++;
        if ($counts['retail'] === []) {
            $this->rows[] = array_merge(['No retail orders on this date.'], $blank);
            $line++;
        } else {
            foreach ($counts['retail'] as $retail) {
                $this->rows[] = array_merge([$this->formatCount($retail['qty'], $retail['unit'])], $blank);
                $line++;
            }
        }

        $this->rows[] = array_merge(['Soda'], $blank);
        $line++;
        if ($counts['soda'] === []) {
            $this->rows[] = array_merge(['No soda orders on this date.'], $blank);
            $line++;
        } else {
            foreach ($counts['soda'] as $product) {
                $this->rows[] = array_merge(
                    [$product['name'], $this->formatCount($product['qty'], $product['unit'])],
                    array_fill(0, count($this->headings) - 2, '')
                );
                $line++;
            }
        }

        $this->rows[] = array_fill(0, count($this->headings), '');
        $line++;
    }

    private function formatCount(float $qty, string $unit): string
    {
        $text = fmod($qty, 1.0) === 0.0 ? (string) (int) $qty : number_format($qty, 2, '.', '');

        return trim($text.' '.$unit);
    }

    private function filterLabel(): string
    {
        if (($this->filters['mode'] ?? 'single') === 'range') {
            $from = Carbon::parse($this->filters['date_from'])->format('d M Y');
            $to = Carbon::parse($this->filters['date_to'])->format('d M Y');

            return "Date range: {$from} – {$to}";
        }

        return 'Date: '.Carbon::parse($this->filters['date'] ?? now())->format('d M Y');
    }
}
