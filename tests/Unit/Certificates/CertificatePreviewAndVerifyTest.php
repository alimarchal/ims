<?php

namespace Tests\Unit\Certificates;

use App\Services\Certificates\CertificatePreview;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\VerificationResult;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class CertificatePreviewAndVerifyTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/ims-prev-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/{*,thumbs/*}', GLOB_BRACE) ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir.'/thumbs');
        @rmdir($this->dir);
    }

    public function test_thumbnail_is_generated_and_cached_for_every_template(): void
    {
        $preview = new CertificatePreview($this->dir);

        foreach (CertificateTemplates::keys() as $key) {
            $path = $preview->thumbnail($key);
            $this->assertFileExists($path);
            $this->assertContains(pathinfo($path, PATHINFO_EXTENSION), ['png', 'svg']);
            $this->assertSame($path, $preview->thumbnail($key), 'second call must hit the cache');
        }
    }

    public function test_generate_writes_pdf(): void
    {
        $out = (new CertificatePreview($this->dir))->generate('modern_minimal');

        $this->assertStringStartsWith('%PDF', (string) file_get_contents($out['modern_minimal']['pdf']));
    }

    public function test_verify_page_states(): void
    {
        $r = new CertificateRenderer;
        $valid = new VerificationResult(VerificationResult::VALID, 'AB12CD34', 'Muhammad Ali Raza Khan', 'Diploma in IT', 'MCSIT-26-000123', new DateTimeImmutable('2026-07-10'), 'Muzaffarabad', 'Marchal Institute');

        $html = $r->view('certificates.verify', ['result' => $valid]);
        $this->assertStringContainsString('VALID', $html);
        $this->assertStringContainsString('Muhammad A** R*** K***', $html);
        $this->assertStringNotContainsString('Raza Khan', $html);
        $this->assertStringContainsString('width=device-width', $html);

        $revoked = new VerificationResult(VerificationResult::REVOKED, 'AB12CD34', 'Sara Khan', 'Course', 'S-1', new DateTimeImmutable('2026-01-01'), revokedAt: new DateTimeImmutable('2026-02-01'), revokedReason: 'Issued in error <b>');
        $html = $r->view('certificates.verify', ['result' => $revoked]);
        $this->assertStringContainsString('REVOKED', $html);
        $this->assertStringContainsString('Issued in error &lt;b&gt;', $html);

        $html = $r->view('certificates.verify', ['result' => VerificationResult::notFound('ZZ<9')]);
        $this->assertStringContainsString('NOT FOUND', $html);
        $this->assertStringContainsString('ZZ&lt;9', $html);
        $this->assertStringNotContainsString('Holder', $html);
    }
}
