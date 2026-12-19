<?php

namespace App\Services\Reporting;

use App\Services\Pdf\PdfFactory;

/**
 * A4 fitting for printed tables: picks portrait or landscape from the number of columns (or honours the user's choice) and a
 * font size that keeps the whole table one page wide (mPDF also shrinks a table that still overflows; the header row repeats on
 * every page). Laser printers: 10 mm margins, black on white.
 */
final class PrintLayout
{
    /** @return array{format: string, orientation: string, font: float, pad: float, width_mm: int} */
    public static function forColumns(int $columns, string $orient = 'auto'): array
    {
        $columns = max(1, $columns);
        // usable width (mm) minus a ~42 mm name column, divided by a ~13 mm number column at 8.5 pt
        $fitsPortrait = (190 - 42) / max(1, $columns - 1) >= 14; // keeps at least 8.5 pt in portrait
        $landscape = match ($orient) {
            'portrait' => false,
            'landscape' => true,
            default => ! $fitsPortrait,
        };
        $width = $landscape ? 277 : 190;
        $per = ($width - 42) / max(1, $columns - 1);
        $font = match (true) {
            $per >= 18 => 9.5,
            $per >= 14 => 8.5,
            $per >= 11 => 7.5,
            default => 6.5,
        };

        return [
            'format' => $landscape ? PdfFactory::A4_LANDSCAPE : PdfFactory::A4,
            'orientation' => $landscape ? 'landscape' : 'portrait',
            'font' => $font,
            'pad' => $font >= 8.5 ? 3.0 : 2.0,
            'width_mm' => $width,
        ];
    }
}
