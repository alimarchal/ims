<?php

namespace Tests\Unit\Certificates;

use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CertificateRendererTest extends TestCase
{
    private static ?CertificateRenderer $renderer = null;

    private function renderer(): CertificateRenderer
    {
        return self::$renderer ??= new CertificateRenderer;
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function matrix(): iterable
    {
        foreach (CertificateTemplates::keys() as $key) {
            foreach (['en', 'ur', 'bilingual'] as $locale) {
                foreach ([false, true] as $bw) {
                    yield "{$key}/{$locale}/".($bw ? 'bw' : 'colour') => [$key, $locale, $bw];
                }
            }
        }
    }

    public function test_registry_has_twelve_distinct_templates(): void
    {
        $all = CertificateTemplates::all();

        $this->assertCount(12, $all);
        $this->assertCount(12, array_unique(array_column($all, 'name')));
        $this->assertCount(12, array_unique(array_column($all, 'view')));

        foreach ($all as $key => $t) {
            $this->assertFileExists(CertificateRenderer::viewsDir().'/certificates/templates/'.$key.'.blade.php');
            $this->assertContains($t['orientation'], ['landscape', 'portrait']);
        }
    }

    #[DataProvider('matrix')]
    public function test_every_template_renders_one_page_pdf(string $key, string $locale, bool $bw): void
    {
        $data = CertificateData::sample($locale);
        $pdf = $this->renderer()->pdf($data, $key, $bw);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(1, CertificateRenderer::pageCount($pdf), 'certificate must be exactly one page');
    }

    public function test_qr_serial_and_verification_url_are_embedded(): void
    {
        $data = CertificateData::sample();
        $html = $this->renderer()->html($data, 'classic_gold');

        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString($data->serialNo, $html);
        $this->assertStringContainsString('ims.example.pk/c/AB12CD34', $html);  // printed "Verify at" line (scheme-less)
        $this->assertStringContainsString($data->verifyCode, $html);
        $this->assertStringContainsString($data->fingerprint(), $html);

        // the QR is a vector image: the PDF contains an extra form XObject next to the seal and divider
        $this->assertStringContainsString('/XObject', $this->renderer()->pdf($data, 'classic_gold'));
    }

    public function test_urdu_text_is_present_in_urdu_and_bilingual_output(): void
    {
        foreach (['ur', 'bilingual'] as $locale) {
            $html = $this->renderer()->html(CertificateData::sample($locale), 'modern_minimal');
            $this->assertStringContainsString('محمد علی رضا خان', $html);
            $this->assertStringContainsString('تصدیق کی جاتی ہے کہ', $html);
        }

        $this->assertStringNotContainsString('تصدیق کی جاتی ہے کہ', $this->renderer()->html(CertificateData::sample('en'), 'modern_minimal'));

        // and the Urdu font is really embedded in the PDF
        $pdf = $this->renderer()->pdf(CertificateData::sample('ur'), 'classic_gold');
        $this->assertMatchesRegularExpression('/Lateef/i', $pdf);
    }

    public function test_user_text_is_html_escaped(): void
    {
        $data = CertificateData::sample()->with('holderName', '<script>alert(1)</script> & "Sons"')->with('instituteName', '<b>Evil</b> Institute');
        $html = $this->renderer()->html($data, 'royal_blue');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>Evil</b>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertSame(1, CertificateRenderer::pageCount($this->renderer()->pdf($data, 'royal_blue')));
    }

    /** @return iterable<string, array{string}> */
    public static function templates(): iterable
    {
        foreach (CertificateTemplates::keys() as $k) {
            yield $k => [$k];
        }
    }

    #[DataProvider('templates')]
    public function test_long_names_and_many_courses_stay_on_one_page(string $key): void
    {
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
    }

    public function test_missing_optional_data_still_renders(): void
    {
        $data = new CertificateData(
            holderName: 'Sara Khan', serialNo: 'X-1', verifyCode: 'ZZ99ZZ99', verifyUrl: 'https://h.test/c/ZZ99ZZ99',
            instituteName: 'Tiny Institute', programName: 'Short Course',
            logoPath: '/does/not/exist.png', photoPath: '/nope.jpg', signers: [['name' => 'A', 'image' => '/missing.png']],
        );

        foreach (CertificateTemplates::keys() as $key) {
            $this->assertSame(1, CertificateRenderer::pageCount($this->renderer()->pdf($data, $key)), $key);
        }
    }

    public function test_unknown_template_and_locale_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->renderer()->pdf(CertificateData::sample(), 'nope');
    }

    public function test_unknown_locale_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CertificateData::sample('fr');
    }

    public function test_bw_variant_has_no_colour(): void
    {
        foreach (CertificateTemplates::keys() as $key) {
            $html = preg_replace('~data:image/[^"\']+~', '', $this->renderer()->html(CertificateData::sample(), $key, true)) ?? '';
            preg_match_all('/#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})\b/i', $html, $m, PREG_SET_ORDER);

            $this->assertNotEmpty($m);
            foreach ($m as $c) {
                $this->assertTrue(strtolower($c[1]) === strtolower($c[2]) && strtolower($c[2]) === strtolower($c[3]), "{$key}: non-grey colour {$c[0]} in B/W output");
            }
        }
    }

    public function test_fingerprint_changes_with_legal_fields(): void
    {
        $a = CertificateData::sample();

        $this->assertSame($a->fingerprint(), CertificateData::sample()->fingerprint());
        $this->assertNotSame($a->fingerprint(), $a->with('holderName', 'Someone Else')->fingerprint());
    }
}
