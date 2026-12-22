<?php

namespace App\Exports;

use App\Models\RawMaterialOrder;
use App\Support\RawMaterialOrderExportRows;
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

class RawMaterialOrderReportExport implements FromArray, WithColumnWidths, WithEvents, WithStrictNullComparison, WithTitle
{
    /** @var list<list<int|float|string>> */
    private array $rows = [];

    /** @var list<string> */
    private array $kinds = [];

    /** @param  list<int>|null  $orderIds  Null exports every order. */
    public function __construct(
        private ?array $orderIds,
        private string $title,
        private bool $listing = false,
    ) {}

    public function title(): string
    {
        return 'Raw Material Orders';
    }

    public function array(): array
    {
        $query = RawMaterialOrder::query()
            ->with([
                'supplier',
                'supplierBroker',
                'items.rawMaterial.category',
                'receives.rawMaterial',
            ])
            ->orderByDesc('id');

        if ($this->orderIds !== null) {
            $query->whereIn('id', $this->orderIds);
        }

        $orders = $query->get();
        $layout = $this->listing
            ? RawMaterialOrderExportRows::listingExcel($orders, $this->title)
            : RawMaterialOrderExportRows::excel($orders, $this->title);
        $this->rows = $layout['rows'];
        $this->kinds = $layout['kinds'];

        return $this->rows;
    }

    public function columnWidths(): array
    {
        $widths = [];
        $headings = $this->listing
            ? RawMaterialOrderExportRows::listingHeadings()
            : RawMaterialOrderExportRows::headings();
        foreach ($headings as $index => $heading) {
            $widths[Coordinate::stringFromColumnIndex($index + 1)] = max(14, min(28, strlen($heading) + 6));
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $headings = $this->listing
                    ? RawMaterialOrderExportRows::listingHeadings()
                    : RawMaterialOrderExportRows::headings();
                $lastColumn = Coordinate::stringFromColumnIndex(count($headings));
                $lastDataRow = 4;

                $sheet->mergeCells('A1:' . $lastColumn . '1');
                $sheet->mergeCells('A2:' . $lastColumn . '2');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('64748B');
                $sheet->getStyle('A1:' . $lastColumn . max(1, count($this->rows)))
                    ->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);

                foreach ($this->kinds as $index => $kind) {
                    $row = $index + 1;
                    if ($kind === 'line') {
                        $lastDataRow = $row;
                    }
                    if (! in_array($kind, ['head', 'section', 'summary', 'line'], true)) {
                        continue;
                    }

                    $range = 'A' . $row . ':' . (in_array($kind, ['summary'], true) ? 'B' : $lastColumn) . $row;
                    if ($kind === 'section') {
                        $sheet->mergeCells('A' . $row . ':' . $lastColumn . $row);
                        $range = 'A' . $row . ':' . $lastColumn . $row;
                    }

                    $style = match ($kind) {
                        'head', 'section' => [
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

                    if (in_array($kind, ['head', 'line'], true)) {
                        $sheet->getStyle($range)
                            ->getBorders()
                            ->getAllBorders()
                            ->setBorderStyle(Border::BORDER_THIN)
                            ->getColor()
                            ->setRGB('D6E4F5');
                    }
                }

                if ($lastDataRow >= 4) {
                    $sheet->setAutoFilter('A4:' . $lastColumn . $lastDataRow);
                    $sheet->freezePane('A5');
                }
            },
        ];
    }
}
