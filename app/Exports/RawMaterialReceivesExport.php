<?php

namespace App\Exports;

use App\Support\RawMaterialReceiveExportRows;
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

class RawMaterialReceivesExport implements FromArray, WithColumnWidths, WithEvents, WithStrictNullComparison, WithTitle
{
    /** @var list<list<int|float|string>> */
    private array $rows;

    /** @var list<string> */
    private array $kinds;

    public function __construct(
        protected Collection $receives,
        private string $title = 'Raw Material Received',
    ) {
        $layout = RawMaterialReceiveExportRows::excel($this->receives, $this->title);
        $this->rows = $layout['rows'];
        $this->kinds = $layout['kinds'];
    }

    public static function fromQuery($query): self
    {
        return new self($query->get());
    }

    public function title(): string
    {
        return 'Received';
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function columnWidths(): array
    {
        $widths = [];
        foreach (RawMaterialReceiveExportRows::headings() as $index => $heading) {
            $widths[Coordinate::stringFromColumnIndex($index + 1)] = max(14, min(28, strlen($heading) + 6));
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $headings = RawMaterialReceiveExportRows::headings();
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
