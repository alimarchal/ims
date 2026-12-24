<?php

namespace App\Services\Certificates;

use Illuminate\Container\Container;

/**
 * Sample PDFs and gallery thumbnails for the template picker. Thumbnails are PNG (via pdftoppm, or sips on a Mac) and
 * otherwise a generated SVG sketch, cached on disk and rebuilt whenever the template view or the engine changes.
 */
final class CertificatePreview
{
    public function __construct(private readonly ?string $dir = null, private readonly ?CertificateRenderer $renderer = null) {}

    public function directory(): string
    {
        $dir = $this->dir ?? ((function_exists('storage_path') && Container::getInstance()->bound('path.storage'))
            ? storage_path('app/previews') : sys_get_temp_dir().'/ims-cert-previews');

        if (! is_dir($dir.'/thumbs')) {
            @mkdir($dir.'/thumbs', 0775, true);
        }

        return $dir;
    }

    /** First page of a PDF as PNG bytes at $dpi (null without pdftoppm). */
    public static function pdfToPng(string $pdf, int $dpi = 72): ?string
    {
        if (! self::canRasterise($dpi)) {
            return null;
        }

        $base = tempnam(sys_get_temp_dir(), 'imspv');
        file_put_contents($base.'.pdf', $pdf);
        @exec(self::command($base.'.pdf', $base, max(20, min(600, $dpi))), $o, $code);
        $png = is_file($base.'.png') ? (string) file_get_contents($base.'.png') : null;
        @unlink($base);
        @unlink($base.'.pdf');
        @unlink($base.'.png');

        return $code === 0 && $png !== null && $png !== '' ? $png : null;
    }

    public static function hasPdftoppm(): bool
    {
        static $has = null;

        return $has ??= (function_exists('exec') && trim((string) @shell_exec('command -v pdftoppm 2>/dev/null')) !== '');
    }

    /** pdftoppm, or on a Mac its own `sips` (screen resolution only, so not for print sizes). */
    public static function canRasterise(int $dpi = 72): bool
    {
        return self::hasPdftoppm() || ($dpi <= 110 && PHP_OS_FAMILY === 'Darwin' && function_exists('exec') && is_executable('/usr/bin/sips'));
    }

    /** Shell command writing page 1 of $pdf to $base.png. */
    private static function command(string $pdf, string $base, int $dpi): string
    {
        return self::hasPdftoppm()
            ? 'pdftoppm -r '.$dpi.' -png -singlefile -f 1 -l 1 '.escapeshellarg($pdf).' '.escapeshellarg($base).' 2>&1'
            : '/usr/bin/sips -s format png '.escapeshellarg($pdf).' --out '.escapeshellarg($base.'.png').' 2>&1';
    }

    /**
     * Render the sample PDF (and PNG thumbnail when possible) for one or all templates.
     *
     * @return array<string, array{pdf: string, thumbnail: ?string}>
     */
    public function generate(?string $key = null, string $locale = 'en', bool $blackAndWhite = false): array
    {
        $renderer = $this->renderer ?? new CertificateRenderer;
        $out = [];

        foreach ($key ? [$key] : CertificateTemplates::keys() as $k) {
            $pdf = $this->directory().'/'.$k.($blackAndWhite ? '-bw' : '').'.pdf';
            file_put_contents($pdf, $renderer->pdf(CertificateData::sample($locale), $k, $blackAndWhite));
            $out[$k] = ['pdf' => $pdf, 'thumbnail' => $this->rasterise($pdf, $this->directory().'/'.$k.($blackAndWhite ? '-bw' : ''), 110)];
        }

        return $out;
    }

    /**
     * Absolute path of a cached preview image for the template: PNG when pdftoppm exists, else SVG. Safe to call per request.
     */
    public function thumbnail(string $key): string
    {
        $tpl = CertificateTemplates::get($key);
        $stamp = substr(md5(
            (string) @filemtime(CertificateRenderer::viewsDir().'/certificates/templates/'.$key.'.blade.php')
            .(string) @filemtime(CertificateRenderer::viewsDir().'/certificates/blocks/body.blade.php')
            .json_encode($tpl),
        ), 0, 8);

        $base = $this->directory().'/thumbs/'.$key.'-'.$stamp;

        // a sketch made before a converter was available is replaced by the real picture
        foreach (self::canRasterise(70) ? ['png'] : ['png', 'svg'] as $ext) {
            if (is_file("{$base}.{$ext}")) {
                return "{$base}.{$ext}";
            }
        }

        foreach (glob($this->directory().'/thumbs/'.$key.'-*') ?: [] as $old) {
            @unlink($old);
        }

        if (self::canRasterise(70)) {
            $tmp = $base.'.pdf';
            file_put_contents($tmp, ($this->renderer ?? new CertificateRenderer)->pdf(CertificateData::sample(), $key));
            $png = $this->rasterise($tmp, $base, 70);
            @unlink($tmp);

            if ($png) {
                return $png;
            }
        }

        file_put_contents("{$base}.svg", $this->sketch($tpl));

        return "{$base}.svg";
    }

    private function rasterise(string $pdf, string $basePath, int $dpi): ?string
    {
        if (! self::canRasterise($dpi)) {
            return null;
        }

        @exec(self::command($pdf, $basePath, $dpi), $o, $code);

        return $code === 0 && is_file($basePath.'.png') ? $basePath.'.png' : null;
    }

    /** Schematic SVG used when PDF rasterising is unavailable. @param array<string, mixed> $tpl */
    private function sketch(array $tpl): string
    {
        $p = $tpl['palette'];
        [$w, $h] = $tpl['orientation'] === 'landscape' ? [297, 210] : [210, 297];
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" width="'.$w.'" height="'.$h.'">'
            .'<rect width="'.$w.'" height="'.$h.'" fill="'.$p['paper'].'"/>'
            .'<rect x="8" y="8" width="'.($w - 16).'" height="'.($h - 16).'" fill="none" stroke="'.$p['primary'].'" stroke-width="2.5"/>'
            .'<rect x="12" y="12" width="'.($w - 24).'" height="'.($h - 24).'" fill="none" stroke="'.$p['secondary'].'" stroke-width="0.8"/>'
            .'<rect x="'.($w * 0.2).'" y="'.($h * 0.18).'" width="'.($w * 0.6).'" height="'.($h * 0.07).'" fill="'.$p['primary'].'" opacity="0.85"/>'
            .'<rect x="'.($w * 0.3).'" y="'.($h * 0.38).'" width="'.($w * 0.4).'" height="'.($h * 0.05).'" fill="'.$p['secondary'].'"/>'
            .'<rect x="'.($w * 0.25).'" y="'.($h * 0.5).'" width="'.($w * 0.5).'" height="3" fill="'.$p['muted'].'"/>'
            .'<rect x="'.($w * 0.28).'" y="'.($h * 0.58).'" width="'.($w * 0.44).'" height="3" fill="'.$p['muted'].'"/>'
            .'<circle cx="'.($w * 0.5).'" cy="'.($h * 0.8).'" r="'.($h * 0.07).'" fill="'.$p['secondary'].'"/>'
            .'<title>'.$e($tpl['name']).'</title></svg>';
    }
}
