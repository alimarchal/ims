<?php

namespace App\Services\Certificates;

use App\Events\Certificates\CertificateIssued;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Certificate\CertificateIssue;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\NumberSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Issues, re-prints, revokes and reissues certificates.
 *
 * Issue (one DB transaction): lock the enrolment, check eligibility, take the next gapless serial (MCSIT-26-000123), draw a
 * collision-safe verification code, freeze the legal snapshot, render the PDF, store it on the PRIVATE disk, insert the row.
 * `CertificateIssued` is dispatched after commit. A revoked certificate is never deleted; reissue = revoke + issue a new one.
 */
final class CertificateIssuer
{
    public function __construct(
        private readonly CertificateSettings $settings,
        private readonly EligibilityService $eligibility,
        private readonly TemplateRegistry $templates,
        private readonly NumberSequenceService $numbers,
        private readonly AuditLogger $audit,
        private readonly CertificateRenderer $renderer,
    ) {}

    public static function pdfPath(CertificateIssue $issue): string
    {
        return 'certificates/'.$issue->company_id.'/'.$issue->issued_on->format('Y').'/'.$issue->id.'.pdf';
    }

    /** Issue one certificate. */
    public function issue(Enrollment $enrollment, string $templateKey, string $language, bool $blackAndWhite, User $by, ?CertificateIssue $replacing = null, ?string $replaceReason = null, array $overrides = []): CertificateIssue
    {
        if (! CertificateTemplates::exists($templateKey)) {
            throw new RuleViolation('cert_template_unknown', __('Unknown certificate template.'));
        }

        if (! in_array($language, CertificateData::LOCALES, true)) {
            throw new RuleViolation('cert_language_unknown', __('Unknown certificate language.'));
        }

        $stored = null;

        try {
            $issue = DB::transaction(function () use ($enrollment, $templateKey, $language, $blackAndWhite, $by, $replacing, $replaceReason, $overrides, &$stored) {
                $locked = Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

                if ($replacing !== null && $replacing->revoked_at === null) {
                    $this->revokeRow($replacing, trim(__('Reissued').': '.($replaceReason ?? '')), $by, 'reissue');
                }

                $this->eligibility->assertEligible($locked, strict: $replacing === null);

                $row = $this->templates->ensure($templateKey);
                $issuedOn = CarbonImmutable::now((string) Setting::lookup('locale.timezone', config('app.timezone', 'UTC')))->startOfDay();
                $serial = $this->formatSerial($this->numbers->next('certificate', $locked->branch_id, $issuedOn), $locked->branch_id, $issuedOn);
                $snapshots = new CertificateSnapshot($this->settings);

                for ($attempt = 1; ; $attempt++) {
                    $code = $this->freshCode();
                    $snapshot = $snapshots->build($locked, ['serial' => $serial, 'code' => $code, 'issued_on' => $issuedOn, 'language' => $language, 'template_key' => $templateKey, 'freeze' => true] + array_intersect_key($overrides, array_flip(['photo', 'result_mode', 'qr', 'remarks'])));
                    $pdf = $this->renderer->pdf(CertificateSnapshot::toData($snapshot), $templateKey, $blackAndWhite);

                    $issue = new CertificateIssue;
                    $issue->forceFill([
                        'id' => (string) Str::uuid7(),
                        'company_id' => $locked->company_id,
                        'branch_id' => $locked->branch_id,
                        'enrollment_id' => $locked->id,
                        'template_id' => $row->id,
                        'serial' => $serial,
                        'verify_code' => $code,
                        'issued_on' => $issuedOn->toDateString(),
                        'grade' => $snapshot['grade'],
                        'snapshot' => $snapshot,
                        'issued_by' => $by->id,
                        'print_bw' => $blackAndWhite,
                        'language' => $language,
                        'pdf_sha256' => hash('sha256', $pdf),
                        'reissued_from_id' => $replacing?->id,
                    ]);

                    try {
                        // savepoint: a lost race on the code must not abort the surrounding transaction
                        DB::transaction(fn () => $issue->save());
                    } catch (UniqueConstraintViolationException $e) {
                        if ($attempt >= 5 || ! str_contains($e->getMessage(), 'verify_code')) {
                            throw $e;
                        }

                        continue;
                    }

                    break;
                }

                $stored = self::pdfPath($issue);
                Storage::disk('local')->put($stored, $pdf);

                $this->audit->log($replacing ? 'certificate.reissued' : 'certificate.issued', $issue, [
                    'serial' => $issue->serial, 'enrollment_id' => $issue->enrollment_id, 'template' => $templateKey, 'replaces' => $replacing?->id,
                ]);

                CertificateIssued::dispatch($issue->id, $issue->company_id, $issue->branch_id);

                return $issue;
            });
        } catch (\Throwable $e) {
            if ($stored !== null) {
                Storage::disk('local')->delete($stored);
            }

            throw $e;
        }

        return $issue;
    }

    /**
     * Issue for several enrolments; each one in its own transaction so one problem never blocks the rest.
     *
     * @param  iterable<Enrollment>  $enrollments
     * @return list<array{enrollment_id: string, ok: bool, serial?: string, issue_id?: string, reason?: string, message?: string}>
     */
    public function issueMany(iterable $enrollments, string $templateKey, string $language, bool $bw, User $by, array $overrides = []): array
    {
        $out = [];

        foreach ($enrollments as $e) {
            try {
                $i = $this->issue($e, $templateKey, $language, $bw, $by, null, null, $overrides);
                $out[] = ['enrollment_id' => $e->id, 'ok' => true, 'serial' => $i->serial, 'issue_id' => $i->id];
            } catch (RuleViolation $v) {
                $out[] = ['enrollment_id' => $e->id, 'ok' => false, 'reason' => $v->reason, 'message' => $v->getMessage()];
            }
        }

        return $out;
    }

    public function revoke(CertificateIssue $issue, string $reason, User $by): CertificateIssue
    {
        return DB::transaction(function () use ($issue, $reason, $by) {
            $fresh = CertificateIssue::query()->whereKey($issue->id)->lockForUpdate()->firstOrFail();
            $this->revokeRow($fresh, $reason, $by, 'revoke');

            return $fresh;
        });
    }

    public function reissue(CertificateIssue $issue, string $templateKey, string $language, bool $bw, User $by, string $reason, array $overrides = []): CertificateIssue
    {
        $old = CertificateIssue::query()->whereKey($issue->id)->firstOrFail();

        if ($old->enrollment_id === null) {
            throw new RuleViolation('cert_special_no_reissue', __('A special certificate cannot be reissued: revoke it and issue a new one.'));
        }

        $enrollment = Enrollment::query()->whereKey($old->enrollment_id)->firstOrFail();

        return $this->issue($enrollment, $templateKey, $language, $bw, $by, $old, $reason, $overrides);
    }

    /**
     * PDF bytes for a valid certificate. The stored file is served when intact; if it is missing or altered it is rebuilt from the
     * legal snapshot (same serial, code and fingerprint) and stored again. `$bw` overrides the stored choice (one-off print).
     */
    public function pdf(CertificateIssue $issue, ?bool $bw = null): string
    {
        $path = self::pdfPath($issue);
        $disk = Storage::disk('local');

        if ($bw === null && $disk->exists($path)) {
            $bytes = (string) $disk->get($path);

            if ($issue->pdf_sha256 !== null && hash_equals($issue->pdf_sha256, hash('sha256', $bytes))) {
                return $bytes;
            }
        }

        $key = (string) ($issue->snapshot['template_key'] ?? CertificateTemplates::DEFAULT);
        $pdf = $this->renderer->pdf(CertificateSnapshot::toData($issue->snapshot), CertificateTemplates::exists($key) ? $key : CertificateTemplates::DEFAULT, $bw ?? (bool) $issue->print_bw);

        if ($bw === null) {
            $disk->put($path, $pdf);
            // the original bytes cannot be reproduced exactly (PDF timestamps), so the stored fingerprint follows the restored file
            DB::table('certificate_issues')->where('id', $issue->id)->where('company_id', $issue->company_id)->update(['pdf_sha256' => hash('sha256', $pdf)]);
            $this->audit->log('certificate.pdf_restored', $issue, ['serial' => $issue->serial]);
        }

        return $pdf;
    }

    /** Preview PDF for an enrolment before issuing: real data, placeholder serial and code, nothing is stored or numbered. */
    public function preview(Enrollment $enrollment, string $templateKey, string $language, bool $bw, array $overrides = []): string
    {
        $issuedOn = CarbonImmutable::now((string) Setting::lookup('locale.timezone', config('app.timezone', 'UTC')))->startOfDay();
        $snapshot = (new CertificateSnapshot($this->settings))->build($enrollment, [
            'serial' => 'PREVIEW-000000', 'code' => 'PREVIEW0', 'issued_on' => $issuedOn, 'language' => $language, 'template_key' => $templateKey,
        ] + array_intersect_key($overrides, array_flip(['photo', 'result_mode', 'qr', 'remarks'])));

        return $this->renderer->pdf(CertificateSnapshot::toData($snapshot), $templateKey, $bw);
    }

    private function revokeRow(CertificateIssue $issue, string $reason, User $by, string $why): void
    {
        if ($issue->revoked_at !== null) {
            throw new RuleViolation('cert_already_revoked', __('This certificate is already revoked.'));
        }

        $reason = trim($reason);

        if (mb_strlen($reason) < 3) {
            throw new RuleViolation('cert_reason_required', __('Give a reason for the revocation.'));
        }

        $issue->forceFill(['revoked_at' => now(), 'revoke_reason' => mb_substr($reason, 0, 255), 'revoked_by' => $by->id])->save();

        if ($why === 'revoke') {
            $this->audit->log('certificate.revoked', $issue, ['serial' => $issue->serial, 'reason' => $reason]);
        }
    }

    /** Applies the institute's serial pattern ({prefix}{n} by default) to the number the numbering service handed out. */
    private function formatSerial(string $raw, string $branchId, CarbonImmutable $on): string
    {
        $format = $this->settings->serialFormat();

        if ($format === '{prefix}{n}' && $this->settings->serialPadding() === 6) {
            return $raw;
        }

        preg_match('/^(.*?)(\d+)$/', $raw, $m);
        $prefix = $m[1] ?? '';
        $n = str_pad((string) (int) ($m[2] ?? 0), $this->settings->serialPadding(), '0', STR_PAD_LEFT);

        return mb_substr(strtr($format, ['{prefix}' => $prefix, '{yy}' => $on->format('y'), '{yyyy}' => $on->format('Y'), '{n}' => $n]), 0, 30);
    }

    private function freshCode(): string
    {
        do {
            $code = VerifyCode::generate();
        } while (DB::table('certificate_issues')->where('verify_code', $code)->exists());

        return $code;
    }
}
