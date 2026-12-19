<?php

namespace App\Services\Certificates;

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Engines\PhpEngine;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * Pure rendering engine: CertificateData + template key -> PDF bytes (mPDF). Needs no database and no booted
 * Laravel application: it compiles the Blade templates with its own view factory.
 */
final class CertificateRenderer
{
    private ?Factory $views = null;

    public function __construct(private readonly ?string $tempDir = null) {}

    public static function fontDir(): string
    {
        return dirname(__DIR__, 3).'/resources/fonts/certificates';
    }

    public static function viewsDir(): string
    {
        return dirname(__DIR__, 3).'/resources/views';
    }

    /**
     * @param  bool  $blackAndWhite  print-friendly variant: no tinted fills, all colours collapse to greys
     */
    public function pdf(CertificateData $data, string $templateKey = CertificateTemplates::DEFAULT, bool $blackAndWhite = false): string
    {
        $tpl = CertificateTemplates::get($templateKey);
        $html = $this->html($data, $templateKey, $blackAndWhite);
        $landscape = $tpl['orientation'] === 'landscape';

        $prev = set_error_handler(
            // mPDF's OpenType parsers emit harmless notices on some glyph tables; mute those only
            fn (int $no, string $str, string $file) => str_contains(str_replace('\\', '/', $file), '/mpdf/mpdf/src/') || str_contains(str_replace('\\', '/', $file), '/bacon/'),
            E_WARNING | E_NOTICE | E_DEPRECATED,
        );

        try {
            $wmText = trim((string) $data->opt('watermark', ''));
            // PDF/A-1b forbids transparency, which a watermark needs: a watermarked certificate is a normal (still font-embedded) PDF
            $mpdf = $this->mpdf($landscape, $wmText === '');
            $mpdf->SetTitle($data->serialNo.' - '.$data->holderName);
            $mpdf->SetAuthor($data->instituteName);
            $mpdf->SetSubject($data->programName.' | verify: '.$data->verifyUrl);
            $mpdf->SetKeywords($data->serialNo.', '.$data->verifyCode.', '.($data->opt('hmac') ?? $data->fingerprint()));
            $mpdf->SetCreator('IMS Certificate Engine (vector PDF, embedded fonts)');

            $wm = trim((string) $data->opt('watermark', ''));
            if ($wm !== '') {
                $mpdf->SetWatermarkText(mb_substr($wm, 0, 40), $blackAndWhite ? 0.07 : 0.06);
                $mpdf->showWatermarkText = true;
                $mpdf->watermark_font = CertificateContext::SANS;
            }

            $mpdf->WriteHTML($html);

            return $mpdf->Output('', 'S');
        } finally {
            restore_error_handler();
            unset($prev);
        }
    }

    /** The complete HTML handed to mPDF (useful for tests and debugging). */
    public function html(CertificateData $data, string $templateKey = CertificateTemplates::DEFAULT, bool $blackAndWhite = false): string
    {
        $tpl = CertificateTemplates::get($templateKey);
        // this design is bilingual by nature, whatever the stored locale is
        if ($templateKey === 'bilingual_urdu_english') {
            $data = $data->with('locale', 'bilingual');
        }

        $ctx = new CertificateContext($data, $templateKey, $blackAndWhite, $tpl['palette'], $tpl['layout']);
        $ctx->setQr(CertificateQr::svg($data->verifyUrl, $ctx->c('ink')));

        return $this->views()->make($tpl['view'], ['t' => $ctx, 'd' => $data, 'tpl' => $tpl])->render();
    }

    /** Render any Blade view from resources/views with this standalone factory (e.g. `certificates.verify`). @param array<string, mixed> $data */
    public function view(string $name, array $data = []): string
    {
        return $this->views()->make($name, $data)->render();
    }

    public static function pageCount(string $pdf): int
    {
        return (int) preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $pdf);
    }

    private function mpdf(bool $landscape, bool $pdfa = true): Mpdf
    {
        $tmp = $this->tempDir ?? self::defaultTempDir();

        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }

        $fonts = self::fontDir();
        $dirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $data = (new FontVariables)->getDefaults()['fontdata'] + [
            CertificateContext::SERIF => ['R' => 'LiberationSerif-Regular.ttf', 'B' => 'LiberationSerif-Bold.ttf', 'I' => 'LiberationSerif-Italic.ttf', 'BI' => 'LiberationSerif-BoldItalic.ttf'],
            CertificateContext::SANS => ['R' => 'NotoSans-Regular.ttf', 'B' => 'NotoSans-Bold.ttf', 'I' => 'NotoSans-Italic.ttf', 'BI' => 'NotoSans-BoldItalic.ttf'],
            CertificateContext::URDU => ['R' => 'lateef-regular.ttf', 'B' => 'lateef-bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 0],
            CertificateContext::NASKH => ['R' => 'amiri-regular.ttf', 'B' => 'amiri-bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 0],
        ];

        $m = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => $landscape ? 'L' : 'P',
            'tempDir' => $tmp,
            'fontDir' => array_merge($dirs, [$fonts]),
            'fontdata' => $data,
            'default_font' => CertificateContext::SERIF,
            'default_font_size' => 11,
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
            'margin_header' => 0, 'margin_footer' => 0,
            'autoPageBreak' => false,
            'useSubstitutions' => true,
            'backupSubsFont' => ['dejavusans'],
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'simpleTables' => false,
            'packTableData' => false,
            'allow_charset_conversion' => false,
            'PDFA' => $pdfa,
            'PDFAauto' => $pdfa,
        ]);

        $m->SetCompression(true);
        $m->curlAllowUnsafeSslRequests = false;
        $m->whitelistStreamWrappers = [];
        $m->showImageErrors = false;

        return $m;
    }

    private static function defaultTempDir(): string
    {
        if (function_exists('app') && function_exists('storage_path') && Container::getInstance()->bound('path.storage')) {
            return storage_path('app/mpdf');
        }

        return sys_get_temp_dir().'/ims-mpdf';
    }

    private function views(): Factory
    {
        if ($this->views !== null) {
            return $this->views;
        }

        $files = new Filesystem;
        $cache = (function_exists('app') && function_exists('storage_path') && Container::getInstance()->bound('path.storage'))
            ? storage_path('framework/views') : sys_get_temp_dir().'/ims-cert-views';
        $files->ensureDirectoryExists($cache);

        $resolver = new EngineResolver;
        $resolver->register('blade', fn () => new CompilerEngine(new BladeCompiler($files, $cache), $files));
        $resolver->register('php', fn () => new PhpEngine($files));

        return $this->views = new Factory($resolver, new FileViewFinder($files, [self::viewsDir()]), new Dispatcher(new Container));
    }
}
