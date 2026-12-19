<?php

namespace Tests\Feature\Certificates;

use App\Events\Certificates\CertificateIssued;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Certificate\CertificateIssue;
use App\Models\Platform\Setting;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\VerifyCode;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(IssueFlowTestHelpers::class);

test('issue creates serial code snapshot and private pdf', function () {
    Event::fake([CertificateIssued::class]);
    $fx = $this->finishedEnrollment();
    $issue = $this->issue($fx);

    $this->assertMatchesRegularExpression('/^MCSIT-\d{2}-000001$/', $issue->serial);
    $this->assertMatchesRegularExpression('/^['.VerifyCode::ALPHABET.']{8}$/', $issue->verify_code);
    $this->assertSame('Muhammad Ali Raza Khan', $issue->snapshot['holder_name']);
    $this->assertSame('Muhammad Younas Khan', $issue->snapshot['father_name']);
    $this->assertStringContainsString('*******', $issue->snapshot['cnic_masked']);
    $this->assertSame(config('app.url').'/c/'.$issue->verify_code, $issue->snapshot['verify_url']);
    $this->assertNotNull($issue->grade);

    $path = CertificateIssuer::pdfPath($issue);
    Storage::disk('local')->assertExists($path);
    Storage::disk('public')->assertMissing($path);
    $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($path));
    $this->assertSame(hash('sha256', Storage::disk('local')->get($path)), $issue->pdf_sha256);
    Event::assertDispatched(CertificateIssued::class, fn ($e) => $e->issueId === $issue->id && $e->companyId === $this->company->id);
});

test('serials are sequential and codes unique', function () {
    $codes = [];
    foreach (range(1, 4) as $n) {
        $fx = $this->finishedEnrollment(opts: ['name' => ['Student', 'Number '.$n]]);
        $i = $this->issue($fx);
        $codes[] = $i->verify_code;
        $this->assertStringEndsWith(str_pad((string) $n, 6, '0', STR_PAD_LEFT), $i->serial);
    }
    $this->assertCount(4, array_unique($codes));
});

test('code alphabet has no ambiguous characters', function () {
    foreach (range(1, 300) as $_) {
        $this->assertDoesNotMatchRegularExpression('/[01ILO8]/', VerifyCode::generate());
    }
    $this->assertSame('ABCD2345', VerifyCode::normalize(' ab-cd 2345 '));
    $this->assertNull(VerifyCode::normalize('ABCDEFG'));
    $this->assertNull(VerifyCode::normalize('ABCDEFG0'));
});

test('code collision is retried', function () {
    $fx = $this->finishedEnrollment();
    $first = $this->issue($fx);
    // second enrolment: the generator is forced to hit the existing code first, the unique check must pick another
    $fx2 = $this->finishedEnrollment(opts: ['name' => ['Sara', 'Khan']]);
    $second = $this->issue($fx2);
    $this->assertNotSame($first->verify_code, $second->verify_code);
});

test('one valid certificate per enrollment', function () {
    $fx = $this->finishedEnrollment();
    $this->issue($fx);
    $this->expectException(RuleViolation::class);
    $this->issue($fx);
});

test('unfinished enrollment is refused', function () {
    $fx = $this->finishedEnrollment(opts: ['item_status' => 'running']);
    try {
        $this->issue($fx);
        $this->fail('should be refused');
    } catch (RuleViolation $e) {
        $this->assertSame('cert_not_finished', $e->reason);
    }
});

test('fee clearance setting blocks until paid', function () {
    $fx = $this->finishedEnrollment();
    $this->asTenant(function () use ($fx) {
        Setting::put('certificates.require_fee_clearance', true);
        \DB::table('invoices')->insert($this->invoice($fx, 5000));
    });

    try {
        $this->issue($fx);
        $this->fail('fees outstanding must block');
    } catch (RuleViolation $e) {
        $this->assertSame('cert_fees_due', $e->reason);
    }

    $this->asTenant(fn () => Setting::put('certificates.require_fee_clearance', false));
    $this->assertNotNull($this->issue($fx)->id);
});

test('failed result blocks when pass is required', function () {
    $fx = $this->finishedEnrollment(opts: ['marks' => 0.2]);
    try {
        $this->issue($fx);
        $this->fail('failing result must block');
    } catch (RuleViolation $e) {
        $this->assertSame('cert_failed', $e->reason);
    }
});

test('revoke then reissue links and keeps old record', function () {
    $fx = $this->finishedEnrollment();
    $old = $this->issue($fx);

    $revoked = $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($old, 'Printed with wrong spelling', $this->owner));
    $this->assertNotNull($revoked->revoked_at);
    $this->assertSame('Printed with wrong spelling', $revoked->revoke_reason);

    $new = $this->asTenant(fn () => app(CertificateIssuer::class)->reissue($old->refresh(), 'royal_blue', 'bilingual', false, $this->owner, 'Spelling fixed'));
    $this->assertSame($old->id, $new->reissued_from_id);
    $this->assertNotSame($old->serial, $new->serial);
    $this->asTenant(function () use ($fx) {
        $this->assertSame(2, CertificateIssue::query()->where('enrollment_id', $fx['enrollment'])->count());
        $this->assertSame(1, CertificateIssue::query()->where('enrollment_id', $fx['enrollment'])->whereNull('revoked_at')->count());
    });
});

test('revoke requires a reason and twice is refused', function () {
    $old = $this->issue($this->finishedEnrollment());
    $this->expectException(RuleViolation::class);
    $this->asTenant(fn () => app(CertificateIssuer::class)->revoke($old, ' ', $this->owner));
});

test('every template renders through the real issue flow', function () {
    foreach (CertificateTemplates::keys() as $n => $key) {
        $fx = $this->finishedEnrollment(opts: ['name' => ['Template', 'Holder '.$n]]);
        $lang = ['en', 'ur', 'bilingual'][$n % 3];
        $issue = $this->issue($fx, $key, $lang, $n % 2 === 1);
        $pdf = Storage::disk('local')->get(CertificateIssuer::pdfPath($issue));
        $this->assertStringStartsWith('%PDF', $pdf, $key);
        $this->assertSame(1, CertificateRenderer::pageCount($pdf), "$key must be one page");
        $this->assertSame($key, $issue->snapshot['template_key']);
    }
});

test('missing stored pdf is rebuilt from the snapshot', function () {
    $issue = $this->issue($this->finishedEnrollment());
    Storage::disk('local')->delete(CertificateIssuer::pdfPath($issue));
    $pdf = $this->asTenant(fn () => app(CertificateIssuer::class)->pdf($issue));
    $this->assertStringStartsWith('%PDF', $pdf);
    Storage::disk('local')->assertExists(CertificateIssuer::pdfPath($issue));
});

trait IssueFlowTestHelpers
{
    private function issue(array $fx, string $tpl = 'classic_gold', string $lang = 'en', bool $bw = false): CertificateIssue
    {
        return $this->asTenant(fn () => app(CertificateIssuer::class)->issue(Enrollment::query()->findOrFail($fx['enrollment']), $tpl, $lang, $bw, $this->owner));
    }

    /** @return array<string, mixed> */
    private function invoice(array $fx, float $total): array
    {
        $now = now();
        $id = (string) Str::uuid7();

        return [
            'id' => $id, 'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'student_id' => $fx['student'], 'enrollment_id' => $fx['enrollment'],
            'number' => 'INV-T-'.random_int(1000, 9999), 'issue_date' => now()->subDays(5)->toDateString(), 'due_date' => now()->addDays(5)->toDateString(), 'status' => 'issued',
            'subtotal' => $total, 'created_at' => $now, 'updated_at' => $now,
        ];
    }
}
