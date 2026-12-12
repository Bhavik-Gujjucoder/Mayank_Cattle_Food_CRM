<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TripReferenceColor
{
    public const RGB = 'DC2626';

    /** Draw a red box around each cell that shows a trip reference. The letters stay the row color. */
    public static function paintSheet(Worksheet $sheet): void
    {
        $highestRow = $sheet->getHighestRow();
        $highestColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());

        for ($row = 1; $row <= $highestRow; $row++) {
            for ($column = 1; $column <= $highestColumn; $column++) {
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column).$row;
                $value = $sheet->getCell($coordinate)->getValue();
                if (! is_string($value) || ! preg_match('/DD-\d+ · /', $value)) {
                    continue;
                }

                $sheet->getStyle($coordinate)->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'FFFFFF'],
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_MEDIUM,
                            'color' => ['rgb' => self::RGB],
                        ],
                    ],
                ]);
            }
        }
    }
}
