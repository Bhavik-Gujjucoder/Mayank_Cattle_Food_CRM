<?php

namespace App\Exports;

use App\Models\OrderManagement;
use App\Support\SodaOrderExportRows;
use App\Support\TripReferenceColor;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class SodaOrderExport implements FromArray, WithColumnWidths, WithEvents, WithStrictNullComparison, WithTitle
{
    /** @var list<list<int|string>> */
    private array $rows;

    /** @var list<string> */
    private array $kinds;

    /**
     * @param  array{ordered: int, dispatched: int, pending: int}  $summary
     * @param  Collection<int, OrderManagement>  $orders
     */
    public function __construct(
        array $summary,
        Collection $orders,
        private string $title,
        private ?int $productId = null,
    ) {
        $layout = SodaOrderExportRows::excel($summary, $orders, $title, $productId);
        $this->rows = $layout['rows'];
        $this->kinds = $layout['kinds'];
    }

    public function title(): string
    {
        return 'Soda Orders';
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function columnWidths(): array
    {
        $widths = [];
        foreach (SodaOrderExportRows::simpleHeadings() as $index => $heading) {
            $widths[Coordinate::stringFromColumnIndex($index + 1)] = max(14, min(28, strlen($heading) + 6));
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $headings = SodaOrderExportRows::simpleHeadings();
                $lastColumn = Coordinate::stringFromColumnIndex(count($headings));
                $referenceColumn = Coordinate::stringFromColumnIndex((int) array_search('Reference', $headings, true) + 1);
                $lastDataRow = 4;

                $sheet->mergeCells('A1:'.$lastColumn.'1');
                $sheet->mergeCells('A2:'.$lastColumn.'2');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('64748B');
                $sheet->getStyle('A1:'.$lastColumn.max(1, count($this->rows)))
                    ->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);

                foreach ($this->kinds as $index => $kind) {
                    $row = $index + 1;
                    if ($kind === 'line') {
                        $lastDataRow = $row;
                    }
                    if (! in_array($kind, ['head', 'section', 'summary', 'qty-label', 'line'], true)) {
                        continue;
                    }

                    $range = 'A'.$row.':'.(in_array($kind, ['summary', 'qty-label'], true) ? 'B' : $lastColumn).$row;
                    if ($kind === 'section') {
                        $sheet->mergeCells('A'.$row.':'.$lastColumn.$row);
                        $range = 'A'.$row.':'.$lastColumn.$row;
                    }

                    $style = match ($kind) {
                        'head', 'section', 'qty-label' => [
                            'font' => ['bold' => true, 'color' => ['rgb' => '1E3A5F']],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F1FB']],
                        ],
                        'summary' => [
                            'font' => ['bold' => true],
                        ],
                        default => null,
                    };

                    if ($style !== null) {
                        $sheet->getStyle($range)->applyFromArray($style);
                    }

                    if ($kind === 'line') {
                        $reference = trim((string) $sheet->getCell($referenceColumn.$row)->getValue());
                        if ($reference !== '' && $reference !== '—') {
                            $sheet->getStyle($referenceColumn.$row)->applyFromArray([
                                'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'DC2626']],
                                'borders' => [
                                    'allBorders' => [
                                        'borderStyle' => Border::BORDER_MEDIUM,
                                        'color' => ['rgb' => 'DC2626'],
                                    ],
                                ],
                            ]);
                        }
                    }
                }

                if ($lastDataRow >= 4) {
                    $sheet->setAutoFilter('A4:'.$lastColumn.$lastDataRow);
                    $sheet->freezePane('A5');
                }

                TripReferenceColor::paintSheet($sheet);
            },
        ];
    }
}
