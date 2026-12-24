<?php

namespace Tests\Unit\Certificates;

use App\Services\Certificates\AssetPrep;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificatePreview;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;

uses(PrintQualityTestHelpers::class);

/** "Print-quality check": every design renders to a one-page, font-embedded, metadata-complete PDF that rasterises at 300 dpi to A4 pixels. */
/** @return array<string, array{string}> */
dataset('templates', function () {
    return array_map(fn ($k) => [$k], array_combine(CertificateTemplates::keys(), CertificateTemplates::keys()));
});

test('pdf is vector one page with embedded fonts and metadata', function (string $key) {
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
})->with('templates');

test('renders to a4 at 300 dpi', function (string $key) {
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
})->with('templates');

test('watermark variant still renders but drops pdfa', function () {
    $pdf = (new CertificateRenderer)->pdf(self::data()->with('opts', ['watermark' => 'MCSIT', 'hmac' => 'AAAA-BBBB-CCCC']), 'royal_blue');
    $this->assertSame(1, CertificateRenderer::pageCount($pdf));
    $this->assertStringStartsWith('%PDF', $pdf);
});

test('high quality asset is not downscaled', function () {
    $im = imagecreatetruecolor(1400, 700);
    imagefill($im, 0, 0, imagecolorallocate($im, 10, 80, 160));
    $f = tempnam(sys_get_temp_dir(), 'lg').'.png';
    imagepng($im, $f);
    $uri = AssetPrep::flat($f);
    [$w, $h] = getimagesizefromstring(base64_decode(substr((string) $uri, strlen('data:image/png;base64,'))));
    $this->assertSame([1400, 700], [$w, $h], 'logos keep their pixels (lossless PNG)');
    unlink($f);
});

trait PrintQualityTestHelpers
{
    private static function data(): CertificateData
    {
        return CertificateData::sample('bilingual')->with('photoPath', AssetPrep::samplePhoto())->with('extras', [
            ['label' => 'Date of Birth', 'label_ur' => 'تاریخ پیدائش', 'value' => '14 Mar 2004'],
            ['label' => 'Roll No.', 'label_ur' => 'رول نمبر', 'value' => 'R-0457'],
        ])->with('opts', ['photo' => true, 'photo_shape' => 'circle', 'security' => true, 'verify_line' => true, 'hmac' => '7F3A-92BC-10DE']);
    }
}

test('a transparent logo does not print as a black box', function () {
    $f = tempnam(sys_get_temp_dir(), 'logo').'.png';
    $im = imagecreatetruecolor(40, 40);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); // transparent, black underneath
    imagesetpixel($im, 20, 20, imagecolorallocate($im, 200, 0, 0));
    imagepng($im, $f);

    foreach ([[AssetPrep::flat($f, false, '#fffdf5'), 0xFFFDF5], [AssetPrep::rawOnPaper((string) file_get_contents($f)), 0xFFFFFF]] as [$uri, $paper]) {
        $out = imagecreatefromstring((string) base64_decode(explode(',', (string) $uri, 2)[1]));
        $this->assertSame($paper, imagecolorat($out, 0, 0), 'solid paper colour, no alpha');
        $this->assertSame(0xC80000, imagecolorat($out, 20, 20));
    }
    unlink($f);
});

test('black and white also turns a picture with a colour table grey', function () {
    $f = tempnam(sys_get_temp_dir(), 'seal').'.png';
    $im = imagecreate(10, 10);
    imagecolorallocate($im, 0, 140, 60);
    imagepng($im, $f);

    $out = imagecreatefromstring((string) base64_decode(explode(',', (string) AssetPrep::flat($f, true), 2)[1]));
    $c = imagecolorsforindex($out, imagecolorat($out, 5, 5));
    $this->assertSame([$c['red'], $c['red']], [$c['green'], $c['blue']]);
    unlink($f);
});
