<?php

namespace App\Services\Students;

use Illuminate\Support\Facades\View;
use Mpdf\Mpdf;

/**
 * Fallback mPDF factory of the students module (used only when App\Services\Pdf\PdfFactory is absent). Same `fromView` API.
 * Offline: mPDF's bundled fonts (DejaVu Sans; Lateef for Urdu through autoLangToFont), no remote resources.
 */
final class StudentPdfFactory
{
    public function fromView(string $view, array $data = [], string $format = 'A4', bool $blackAndWhite = false, ?string $title = null, array $config = []): string
    {
        $html = View::make($view, $data + ['bw' => $blackAndWhite, 'format' => $format,
            'fonts' => ['sans' => 'dejavusans', 'serif' => 'dejavuserif', 'urdu' => 'lateef', 'naskh' => 'lateef']])->render();
        $tmp = storage_path('app/mpdf');

        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }

        $mpdf = new Mpdf($config + ['mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tmp, 'default_font' => 'dejavusans',
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 14]);
        $mpdf->whitelistStreamWrappers = [];
        $mpdf->showImageErrors = false;

        if ($title !== null) {
            $mpdf->SetTitle($title);
        }

        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }
}
