<?php

namespace Tests\Unit\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;

uses(CertificateRendererTestHelpers::class);

/** @return iterable<string, array{string, string, bool}> */
dataset('matrix', function () {
    foreach (CertificateTemplates::keys() as $key) {
        foreach (['en', 'ur', 'bilingual'] as $locale) {
            foreach ([false, true] as $bw) {
                yield "{$key}/{$locale}/".($bw ? 'bw' : 'colour') => [$key, $locale, $bw];
            }
        }
    }
});

/** @return iterable<string, array{string}> */
dataset('templates', function () {
    foreach (CertificateTemplates::keys() as $k) {
        yield $k => [$k];
    }
});

test('registry has twelve distinct templates', function () {
    $all = CertificateTemplates::all();

    $this->assertCount(12, $all);
    $this->assertCount(12, array_unique(array_column($all, 'name')));
    $this->assertCount(12, array_unique(array_column($all, 'view')));

    foreach ($all as $key => $t) {
        $this->assertFileExists(CertificateRenderer::viewsDir().'/certificates/templates/'.$key.'.blade.php');
        $this->assertContains($t['orientation'], ['landscape', 'portrait']);
    }
});

test('every template renders one page pdf', function (string $key, string $locale, bool $bw) {
    $data = CertificateData::sample($locale);
    $pdf = $this->renderer()->pdf($data, $key, $bw);

    $this->assertStringStartsWith('%PDF', $pdf);
    $this->assertSame(1, CertificateRenderer::pageCount($pdf), 'certificate must be exactly one page');
})->with('matrix');

test('qr serial and verification url are embedded', function () {
    $data = CertificateData::sample();
    $html = $this->renderer()->html($data, 'classic_gold');

    $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
    $this->assertStringContainsString($data->serialNo, $html);
    $this->assertStringContainsString('ims.example.pk/c/AB12CD34', $html);  // printed "Verify at" line (scheme-less)
    $this->assertStringContainsString($data->verifyCode, $html);
    $this->assertStringContainsString($data->fingerprint(), $html);

    // the QR is a vector image: the PDF contains an extra form XObject next to the seal and divider
    $this->assertStringContainsString('/XObject', $this->renderer()->pdf($data, 'classic_gold'));
});

test('urdu text is present in urdu and bilingual output', function () {
    foreach (['ur', 'bilingual'] as $locale) {
        $html = $this->renderer()->html(CertificateData::sample($locale), 'modern_minimal');
        $this->assertStringContainsString('محمد علی رضا خان', $html);
        $this->assertStringContainsString('تصدیق کی جاتی ہے کہ', $html);
    }

    $this->assertStringNotContainsString('تصدیق کی جاتی ہے کہ', $this->renderer()->html(CertificateData::sample('en'), 'modern_minimal'));

    // and the Urdu font is really embedded in the PDF
    $pdf = $this->renderer()->pdf(CertificateData::sample('ur'), 'classic_gold');
    $this->assertMatchesRegularExpression('/Lateef/i', $pdf);
});

test('user text is html escaped', function () {
    $data = CertificateData::sample()->with('holderName', '<script>alert(1)</script> & "Sons"')->with('instituteName', '<b>Evil</b> Institute');
    $html = $this->renderer()->html($data, 'royal_blue');

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringNotContainsString('<b>Evil</b>', $html);
    $this->assertStringContainsString('&lt;script&gt;', $html);
    $this->assertSame(1, CertificateRenderer::pageCount($this->renderer()->pdf($data, 'royal_blue')));
});

test('long names and many courses stay on one page', function (string $key) {
    $courses = [];
    for ($i = 1; $i <= 40; $i++) {
        $courses[] = ['name' => "Advanced Professional Course Module Number {$i} with a Very Long Descriptive Title", 'hours' => 26, 'grade' => 'A+'];
    }

    foreach (['en', 'ur', 'bilingual'] as $locale) {
        $data = CertificateData::sample($locale)
            ->with('holderName', 'Muhammad Abdul Rehman Siddiqui Al-Hashmi Bin Abdul Qadir Khan Yousafzai Durrani')
            ->with('holderNameUr', 'محمد عبدالرحمٰن صدیقی الہاشمی ابن عبدالقادر خان یوسفزئی درانی')
            ->with('fatherName', 'Abdul Qadir Muhammad Ibrahim Siddiqui Al-Hashmi Yousafzai')
            ->with('programName', 'Advanced Professional Diploma in Information Technology, Networking and Cyber Security Management')
            ->with('instituteName', 'Marchal Institute of Computer Science, Information Technology and Vocational Training Skills Development')
            ->with('courses', $courses);

        $pdf = $this->renderer()->pdf($data, $key);
        $this->assertSame(1, CertificateRenderer::pageCount($pdf), "{$key}/{$locale} overflowed");
    }
})->with('templates');

test('missing optional data still renders', function () {
    $data = new CertificateData(
        holderName: 'Sara Khan', serialNo: 'X-1', verifyCode: 'ZZ99ZZ99', verifyUrl: 'https://h.test/c/ZZ99ZZ99',
        instituteName: 'Tiny Institute', programName: 'Short Course',
        logoPath: '/does/not/exist.png', photoPath: '/nope.jpg', signers: [['name' => 'A', 'image' => '/missing.png']],
    );

    foreach (CertificateTemplates::keys() as $key) {
        $this->assertSame(1, CertificateRenderer::pageCount($this->renderer()->pdf($data, $key)), $key);
    }
});

test('unknown template and locale are rejected', function () {
    $this->expectException(\InvalidArgumentException::class);
    $this->renderer()->pdf(CertificateData::sample(), 'nope');
});

test('unknown locale rejected', function () {
    $this->expectException(\InvalidArgumentException::class);
    CertificateData::sample('fr');
});

test('bw variant has no colour', function () {
    foreach (CertificateTemplates::keys() as $key) {
        $html = preg_replace('~data:image/[^"\']+~', '', $this->renderer()->html(CertificateData::sample(), $key, true)) ?? '';
        preg_match_all('/#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})\b/i', $html, $m, PREG_SET_ORDER);

        $this->assertNotEmpty($m);
        foreach ($m as $c) {
            $this->assertTrue(strtolower($c[1]) === strtolower($c[2]) && strtolower($c[2]) === strtolower($c[3]), "{$key}: non-grey colour {$c[0]} in B/W output");
        }
    }
});

test('fingerprint changes with legal fields', function () {
    $a = CertificateData::sample();

    $this->assertSame($a->fingerprint(), CertificateData::sample()->fingerprint());
    $this->assertNotSame($a->fingerprint(), $a->with('holderName', 'Someone Else')->fingerprint());
});

trait CertificateRendererTestHelpers
{
    private static ?CertificateRenderer $renderer = null;

    private function renderer(): CertificateRenderer
    {
        return self::$renderer ??= new CertificateRenderer;
    }
}
