<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\RichText\Run;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TripReferenceColor
{
    public const RGB = 'DC2626';

    /** Make the reference red and larger, and keep a red box around that cell. */
    public static function paintSheet(Worksheet $sheet): void
    {
        $highestRow = $sheet->getHighestRow();
        $highestColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());

        for ($row = 1; $row <= $highestRow; $row++) {
            for ($column = 1; $column <= $highestColumn; $column++) {
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column).$row;
                $cell = $sheet->getCell($coordinate);
                $value = $cell->getValue();
                if ($value instanceof RichText || ! is_string($value) || ! preg_match('/DD-\d+ · /', $value)) {
                    continue;
                }

                $font = $sheet->getStyle($coordinate)->getFont();
                $base = strtoupper((string) $font->getColor()->getRGB());
                if ($base === '' || $base === '000000') {
                    $base = '334155';
                }
                $size = (int) ($font->getSize() ?: 10);

                $cell->setValue(self::richText($value, $base, (bool) $font->getBold(), $size));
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

                $height = $sheet->getRowDimension($row)->getRowHeight();
                if ($height < 0 || $height < 22) {
                    $sheet->getRowDimension($row)->setRowHeight(22);
                }
            }
        }
    }

    public static function richText(string $value, string $baseRgb, bool $bold, int $size): RichText
    {
        $rich = new RichText();
        $offset = 0;
        $referenceSize = max(14, $size + 4);

        if (preg_match_all('/DD-\d+ · .+?(?=, DD-\d+|$)/u', $value, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$chunk, $position]) {
                if ($position > $offset) {
                    self::styleRun($rich->createTextRun(substr($value, $offset, $position - $offset)), $baseRgb, $bold, $size);
                }
                [$trip, $reference] = explode(' · ', $chunk, 2);
                self::styleRun($rich->createTextRun($trip.' · '), $baseRgb, $bold, $size);
                self::styleRun($rich->createTextRun($reference), self::RGB, true, $referenceSize);
                $offset = $position + strlen($chunk);
            }
        }

        if ($offset < strlen($value)) {
            self::styleRun($rich->createTextRun(substr($value, $offset)), $baseRgb, $bold, $size);
        }

        return $rich;
    }

    private static function styleRun(Run $run, string $rgb, bool $bold, int $size): void
    {
        $font = $run->getFont();
        $font->setBold($bold);
        $font->setSize($size);
        $font->getColor()->setRGB($rgb);
    }
}
