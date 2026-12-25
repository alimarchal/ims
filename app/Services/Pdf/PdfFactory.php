<?php

namespace App\Services\Pdf;

use Illuminate\Support\Facades\View;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one place that builds mPDF instances for printed documents (invoices, receipts, schedules, statements, lists).
 * Offline: bundled fonts only (resources/fonts/certificates, shared with the certificate engine), never remote URLs.
 * Urdu: use `font-family: urdu` (Lateef) or `naskh` (Amiri) with dir="rtl" on the element.
 *
 * Formats: 'A4' (portrait, default), 'A4-L' (landscape), '80mm' (thermal receipt roll, auto height), 'A5'.
 * $blackAndWhite = true adds the `bw` class on <body> and a grey-only stylesheet hook, templates read `$bw`.
 */
class PdfFactory
{
    public const FONT_SANS = 'imssans';

    public const FONT_SERIF = 'imsserif';

    public const FONT_URDU = 'urdu';

    public const FONT_NASKH = 'naskh';

    public const A4 = 'A4';

    public const A4_LANDSCAPE = 'A4-L';

    public const A5 = 'A5';

    public const RECEIPT_80MM = '80mm';

    /** The paper asked for in a print address (`?format=80mm`): the roll, or A4 for anything else. */
    public static function paper(mixed $format): string
    {
        return $format === self::RECEIPT_80MM ? self::RECEIPT_80MM : self::A4;
    }

    /** @var array<string, true> */
    private static array $warmed = [];

    public static function fontDir(): string
    {
        return resource_path('fonts/certificates');
    }

    /** @return array<string, array<string, mixed>> */
    public static function fontData(): array
    {
        return [
            self::FONT_SANS => ['R' => 'NotoSans-Regular.ttf', 'B' => 'NotoSans-Bold.ttf', 'I' => 'NotoSans-Italic.ttf', 'BI' => 'NotoSans-BoldItalic.ttf'],
            self::FONT_SERIF => ['R' => 'LiberationSerif-Regular.ttf', 'B' => 'LiberationSerif-Bold.ttf', 'I' => 'LiberationSerif-Italic.ttf', 'BI' => 'LiberationSerif-BoldItalic.ttf'],
            self::FONT_URDU => ['R' => 'lateef-regular.ttf', 'B' => 'lateef-bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 0],
            self::FONT_NASKH => ['R' => 'amiri-regular.ttf', 'B' => 'amiri-bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 0],
        ];
    }

    public static function tempDir(): string
    {
        return storage_path('app/mpdf');
    }

    /**
     * @param  array<string, mixed>  $config  any mPDF constructor option, overrides the format defaults
     */
    public function make(string $format = self::A4, array $config = []): Mpdf
    {
        $tmp = self::tempDir();

        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }

        $this->warm($tmp);

        // mPDF refuses HTML longer than this limit; a full ledger or a batch of 300 slips is a few MB
        if ((int) ini_get('pcre.backtrack_limit') < 20_000_000) {
            ini_set('pcre.backtrack_limit', '20000000');
        }

        $mpdf = $this->mute(fn () => new Mpdf($config + $this->formatConfig($format) + [
            'mode' => 'utf-8',
            'tempDir' => $tmp,
            'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [self::fontDir()]),
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + self::fontData(),
            'default_font' => self::FONT_SANS,
            'useSubstitutions' => true,
            'backupSubsFont' => ['dejavusans'],
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'simpleTables' => false,
            'packTableData' => false,
            'shrink_tables_to_fit' => 1,
            'allow_charset_conversion' => false,
        ]));

        $mpdf->SetCreator((string) config('app.name', 'IMS'));
        $mpdf->SetCompression(true);
        // never fetch remote resources (offline + no SSRF): only data: URIs and local files
        $mpdf->curlAllowUnsafeSslRequests = false;
        $mpdf->whitelistStreamWrappers = [];
        $mpdf->showImageErrors = false;

        return $mpdf;
    }

    /** Render HTML to PDF bytes. */
    public function fromHtml(string $html, string $format = self::A4, array $config = [], ?string $title = null): string
    {
        $meta = (array) ($config['meta'] ?? []);
        unset($config['meta']);

        return $this->mute(function () use ($html, $format, $config, $title, $meta) {
            $mpdf = $this->make($format, $config);

            if ($title !== null) {
                $mpdf->SetTitle($title);
            }

            if (! empty($meta['author'])) {
                $mpdf->SetAuthor((string) $meta['author']);
            }

            if (! empty($meta['subject'])) {
                $mpdf->SetSubject((string) $meta['subject']);
            }

            if (! empty($meta['keywords'])) {
                $mpdf->SetKeywords((string) $meta['keywords']);
            }

            // cards: the print dialog starts at 100 %, not "fit to page"
            if (! empty($meta['actual_size'])) {
                $mpdf->SetDisplayPreferences('NoPrintScaling');
            }

            $mpdf->WriteHTML(self::urduFont($html));

            return $mpdf->Output('', 'S');
        });
    }

    /**
     * Urdu words typed by staff (a student's name on an English receipt) in the Urdu font: the Latin fonts have no such letters and mPDF
     * does not replace Arabic script by itself, so they would print as empty boxes. The Urdu font is small, so it is set larger there.
     * Elements and documents that are Urdu already (class "ur", dir="rtl") have their own font and size.
     */
    private static function urduFont(string $html): string
    {
        $urdu = 'class="[^"]*\bur\b|dir="rtl"';
        $style = 'font-family:'.self::FONT_URDU.(preg_match("/<html[^>]*dir=\"rtl\"|<body[^>]*>\s*<[^>]*({$urdu})/", $html) === 1 ? '' : ';font-size:1.3em');

        return preg_replace_callback('/(<[^<>]*>)([^<]*\p{Arabic}[^<]*)(?=<)/u', fn (array $m) => $m[1].(preg_match("/{$urdu}/", $m[1]) === 1 ? $m[2]
            : preg_replace('/\p{Arabic}+(?:[\s،۔]+\p{Arabic}+)*/u', '<span style="'.$style.'">$0</span>', $m[2])), $html) ?? $html;
    }

    /**
     * Render a Blade view (resources/views) to PDF bytes. The view receives `$bw` (bool), `$format` and `$fonts` (FONT_* names).
     *
     * @param  array<string, mixed>  $data
     */
    public function fromView(string $view, array $data = [], string $format = self::A4, bool $blackAndWhite = false, ?string $title = null, array $config = []): string
    {
        return $this->fromHtml($this->html($view, $data, $format, $blackAndWhite), $format, $config, $title);
    }

    /** The HTML of a document view, with the variables every document view gets. @param array<string, mixed> $data */
    public function html(string $view, array $data, string $format = self::A4, bool $blackAndWhite = false): string
    {
        return View::make($view, $data + [
            'bw' => $blackAndWhite,
            'format' => $format,
            'fonts' => ['sans' => self::FONT_SANS, 'serif' => self::FONT_SERIF, 'urdu' => self::FONT_URDU, 'naskh' => self::FONT_NASKH],
        ])->render();
    }

    /**
     * Many documents in one PDF, each starting on its own page with its own "page x of y". Built in ONE mPDF instance, so
     * hundreds of documents are one quick job. On the 80 mm roll every document is one page as long as its content, so the
     * printer cuts after each slip.
     *
     * @param  list<string>  $documents  HTML of each document
     */
    public function batch(array $documents, string $format = self::A4, ?string $title = null): string
    {
        $documents = array_map(self::urduFont(...), $documents);

        return $this->mute(function () use ($documents, $format, $title) {
            $roll = $format === self::RECEIPT_80MM;
            $heights = $roll ? $this->rollHeights($documents) : [];
            $mpdf = $this->make($format, $roll ? ['format' => [80, $heights[0] ?? 297]] : []);

            if ($title !== null) {
                $mpdf->SetTitle($title);
            }

            foreach ($documents as $i => $html) {
                $mpdf->AddPageByArray(['resetpagenum' => 1] + ($roll ? ['orientation' => 'P', 'sheet-size' => [80, $heights[$i]]] : []));
                $mpdf->WriteHTML($html);
            }

            return $mpdf->Output('', 'S');
        });
    }

    /** Paper length (mm) each slip needs on the roll. @param list<string> $documents @return list<int> */
    private function rollHeights(array $documents): array
    {
        $probe = $this->make(self::RECEIPT_80MM, ['format' => [80, 2000]]);
        $heights = [];

        foreach ($documents as $html) {
            $probe->AddPage();
            $first = $probe->page;
            $probe->WriteHTML($html);
            // longer than one sheet can be (a list of hundreds of rows): equal parts, no empty paper after the last one
            $more = $probe->page - $first;
            $heights[] = $more === 0 ? (int) max(90, min(1990, ceil($probe->y) + 8)) : (int) min(1990, ceil(($more * 1992 + $probe->y) / ($more + 1)) + 25);
        }

        return $heights;
    }

    /** Inline PDF HTTP response (opens in the browser's viewer, prints from there). */
    public static function inline(string $bytes, string $filename): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $filename).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, mixed> */
    private function formatConfig(string $format): array
    {
        return match ($format) {
            self::RECEIPT_80MM => [
                // thermal roll: 80mm paper, ~72mm printable; tall page, the receipt is short
                'format' => [80, 297], 'orientation' => 'P', 'default_font_size' => 8,
                'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 4, 'margin_header' => 0, 'margin_footer' => 0,
            ],
            self::A4_LANDSCAPE => ['format' => 'A4', 'orientation' => 'L', 'default_font_size' => 9, 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12],
            self::A5 => ['format' => 'A5', 'orientation' => 'P', 'default_font_size' => 9, 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 8, 'margin_bottom' => 10],
            default => ['format' => 'A4', 'orientation' => 'P', 'default_font_size' => 10, 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 14],
        };
    }

    /** mPDF's OpenType parser emits harmless notices on some glyph tables; Laravel would turn them into exceptions. */
    private function mute(callable $fn): mixed
    {
        set_error_handler(
            fn (int $no, string $str, string $file) => str_contains(str_replace('\\', '/', $file), '/mpdf/mpdf/src/') || str_contains(str_replace('\\', '/', $file), '/bacon/'),
            E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_DEPRECATED,
        );

        try {
            return $fn();
        } finally {
            restore_error_handler();
        }
    }

    /** Build mPDF's per-font cache once (with warnings muted) so the first real document is not slow or noisy. */
    private function warm(string $tmp): void
    {
        if (isset(self::$warmed[$tmp])) {
            return;
        }

        self::$warmed[$tmp] = true;

        if (is_file($tmp.'/ttfontdata/'.self::FONT_URDU.'.GSUBGPOStables.dat')) {
            return;
        }

        $this->mute(function () use ($tmp) {
            $m = new Mpdf(['mode' => 'utf-8', 'tempDir' => $tmp,
                'fontDir' => array_merge((new ConfigVariables)->getDefaults()['fontDir'], [self::fontDir()]),
                'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + self::fontData(),
                'default_font' => self::FONT_SANS, 'autoScriptToLang' => false, 'autoLangToFont' => false]);
            $m->WriteHTML('<p>Warm</p><p dir="rtl" style="font-family:'.self::FONT_URDU.'"><b>رسید</b> فیس</p><p dir="rtl" style="font-family:'.self::FONT_NASKH.'">رسید</p>');
            $m->Output('', 'S');
        });
    }
}
