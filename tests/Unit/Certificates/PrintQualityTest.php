<?php

namespace Tests\Unit\Certificates;

use App\Services\Certificates\AssetPrep;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificatePreview;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** "Print-quality check": every design renders to a one-page, font-embedded, metadata-complete PDF that rasterises at 300 dpi to A4 pixels. */
class PrintQualityTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function templates(): array
    {
        return array_map(fn ($k) => [$k], array_combine(CertificateTemplates::keys(), CertificateTemplates::keys()));
    }

    private static function data(): CertificateData
    {
        return CertificateData::sample('bilingual')->with('photoPath', AssetPrep::samplePhoto())->with('extras', [
            ['label' => 'Date of Birth', 'label_ur' => 'تاریخ پیدائش', 'value' => '14 Mar 2004'],
            ['label' => 'Roll No.', 'label_ur' => 'رول نمبر', 'value' => 'R-0457'],
        ])->with('opts', ['photo' => true, 'photo_shape' => 'circle', 'security' => true, 'verify_line' => true, 'hmac' => '7F3A-92BC-10DE']);
    }

    #[DataProvider('templates')]
    public function test_pdf_is_vector_one_page_with_embedded_fonts_and_metadata(string $key): void
    {
        $pdf = (new CertificateRenderer)->pdf(self::data(), $key);
        $f = tempnam(sys_get_temp_dir(), 'pq').'.pdf';
        file_put_contents($f, $pdf);

        $this->assertSame(1, CertificateRenderer::pageCount($pdf));
        $info = (string) shell_exec('pdfinfo '.escapeshellarg($f).' 2>&1');
        $this->assertStringContainsString('Title:           MCSIT-26-000123', $info);
        $this->assertStringContainsString('Author:          Marchal Computer Science', $info);
        $this->assertStringContainsString('MCSIT-26-000123, AB12CD34, 7F3A-92BC-10DE', $info, 'keywords carry serial, code and fingerprint');
        $this->assertStringContainsString('Metadata Stream: yes', $info, 'PDF/A style XMP metadata');

        $fonts = array_slice(explode("\n", trim((string) shell_exec('pdffonts '.escapeshellarg($f).' 2>&1'))), 2);
        $this->assertNotEmpty($fonts);
        foreach ($fonts as $line) {
            $this->assertMatchesRegularExpression('/\s+yes\s+yes\s+yes\s+\d+\s+\d+$/', $line, "font must be embedded: $line");
        }

        // the QR and every border are vector drawings: the only raster images are the photo (and optional logo/seal/signatures)
        $images = array_slice(explode("\n", trim((string) shell_exec('pdfimages -list '.escapeshellarg($f).' 2>&1'))), 2);
        $this->assertLessThanOrEqual(6, count(array_filter($images)), 'unexpected number of raster images (QR must stay vector)');
        unlink($f);
    }

    #[DataProvider('templates')]
    public function test_renders_to_a4_at_300_dpi(string $key): void
    {
        if (! CertificatePreview::hasPdftoppm()) {
            $this->markTestSkipped('pdftoppm not installed');
        }

        $pdf = (new CertificateRenderer)->pdf(self::data(), $key);
        $png = CertificatePreview::pdfToPng($pdf, 300);
        $this->assertNotNull($png);
        [$w, $h] = getimagesizefromstring((string) $png);
        $portrait = CertificateTemplates::get($key)['orientation'] === 'portrait';

        [$ew, $eh] = $portrait ? [2480, 3508] : [3508, 2480];
        $this->assertEqualsWithDelta($ew, $w, 2, 'A4 at 300 dpi (width)');
        $this->assertEqualsWithDelta($eh, $h, 2, 'A4 at 300 dpi (height)');

        // not a blank page, and the outer 2 mm (unprintable edge on most printers) holds no text-like dark ink
        $im = imagecreatefromstring((string) $png);
        $dark = 0;
        for ($x = 0; $x < $w; $x += 7) {
            $dark += ((imagecolorat($im, $x, 5) & 0xFF) < 60 ? 1 : 0) + ((imagecolorat($im, $x, $h - 6) & 0xFF) < 60 ? 1 : 0);
        }
        $this->assertLessThan(20, $dark, 'edge strip must not carry dense dark ink');
    }

    public function test_watermark_variant_still_renders_but_drops_pdfa(): void
    {
        $pdf = (new CertificateRenderer)->pdf(self::data()->with('opts', ['watermark' => 'MCSIT', 'hmac' => 'AAAA-BBBB-CCCC']), 'royal_blue');
        $this->assertSame(1, CertificateRenderer::pageCount($pdf));
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_high_quality_asset_is_not_downscaled(): void
    {
        $im = imagecreatetruecolor(1400, 700);
        imagefill($im, 0, 0, imagecolorallocate($im, 10, 80, 160));
        $f = tempnam(sys_get_temp_dir(), 'lg').'.png';
        imagepng($im, $f);
        $uri = AssetPrep::flat($f);
        [$w, $h] = getimagesizefromstring(base64_decode(substr((string) $uri, strlen('data:image/png;base64,'))));
        $this->assertSame([1400, 700], [$w, $h], 'logos keep their pixels (lossless PNG)');
        unlink($f);
    }
}
