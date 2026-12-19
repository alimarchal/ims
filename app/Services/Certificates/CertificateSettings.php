<?php

namespace App\Services\Certificates;

use App\Models\Company;
use App\Models\Platform\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Typed access to the certificate / assessment settings of the current institute (company defaults, branch overrides).
 * Nothing here is hard-coded to an institute: every institute edits these on the certificate settings page.
 *
 * File references are stored as "disk:relative/path" (disk = local (private) | public) so a stored snapshot can always
 * be resolved back to the same file; branding files are never overwritten (a new upload gets a new name).
 */
final class CertificateSettings
{
    public const DEFAULT_BANDS = [
        ['min' => 90, 'grade' => 'A+'],
        ['min' => 80, 'grade' => 'A'],
        ['min' => 70, 'grade' => 'B'],
        ['min' => 60, 'grade' => 'C'],
        ['min' => 50, 'grade' => 'D'],
        ['min' => 40, 'grade' => 'E'],
    ];

    public function __construct(private readonly ?string $companyId = null, private readonly ?string $branchId = null) {}

    private function get(string $key, mixed $default = null): mixed
    {
        return Setting::lookup($key, $default, $this->companyId, $this->branchId);
    }

    public function passPercent(): float
    {
        return max(0, min(100, (float) $this->get('assessment.pass_percent', 40)));
    }

    /** @return list<array{min: float, grade: string}> sorted high to low */
    public function gradeBands(): array
    {
        $bands = $this->get('assessment.grade_bands', self::DEFAULT_BANDS);
        $clean = [];

        foreach ((array) $bands as $b) {
            if (is_array($b) && isset($b['min'], $b['grade']) && is_numeric($b['min']) && trim((string) $b['grade']) !== '') {
                $clean[] = ['min' => (float) $b['min'], 'grade' => mb_substr(trim((string) $b['grade']), 0, 10)];
            }
        }

        $clean = $clean ?: array_map(fn ($b) => ['min' => (float) $b['min'], 'grade' => $b['grade']], self::DEFAULT_BANDS);
        usort($clean, fn ($a, $b) => $b['min'] <=> $a['min']);

        return $clean;
    }

    public function failGrade(): string
    {
        return (string) $this->get('assessment.fail_grade', 'F');
    }

    public function requireFeeClearance(): bool
    {
        return (bool) $this->get('certificates.require_fee_clearance', false);
    }

    /** A recorded failing result blocks the certificate. */
    public function requirePass(): bool
    {
        return (bool) $this->get('certificates.require_pass', true);
    }

    /** Marks must exist for every completed course before a certificate is offered. */
    public function requireMarks(): bool
    {
        return (bool) $this->get('certificates.require_marks', false);
    }

    /** masked (default) | hidden | full: what the public page and API show of the holder's name. */
    public function nameDisplay(): string
    {
        $v = (string) $this->get('certificates.verify_name_display', 'masked');

        return in_array($v, ['masked', 'hidden', 'full'], true) ? $v : 'masked';
    }

    public function defaultTemplate(?string $programId = null): string
    {
        if ($programId !== null) {
            $key = $this->get('certificates.program_template.'.$programId);

            if (is_string($key) && CertificateTemplates::exists($key)) {
                return $key;
            }
        }

        $key = (string) $this->get('certificates.default_template', CertificateTemplates::DEFAULT);

        return CertificateTemplates::exists($key) ? $key : CertificateTemplates::DEFAULT;
    }

    public function defaultLanguage(): string
    {
        $l = (string) $this->get('certificates.default_language', 'en');

        return in_array($l, CertificateData::LOCALES, true) ? $l : 'en';
    }

    public function defaultBlackAndWhite(): bool
    {
        return (bool) $this->get('certificates.default_bw', false);
    }

    public function registrationText(): ?string
    {
        $v = trim((string) $this->get('certificates.registration_text', ''));

        return $v === '' ? null : $v;
    }

    /** Base URL printed in the QR code and under it. Configurable so a short domain can be used later. */
    public function verificationBaseUrl(): string
    {
        $v = trim((string) $this->get('certificates.verification_base_url', ''));

        return rtrim($v !== '' ? $v : (string) config('app.url'), '/');
    }

    public function verifyUrl(string $code): string
    {
        return $this->verificationBaseUrl().'/c/'.$code;
    }

    /** @return list<string> */
    public function digestRecipients(): array
    {
        return array_values(array_filter(array_map('trim', (array) $this->get('certificates.digest_recipients', [])), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
    }

    /** @return list<array{name: string, title: string, image: ?string}> image = "disk:path" reference */
    public function signers(): array
    {
        $out = [];

        foreach ((array) $this->get('certificates.signers', []) as $s) {
            if (is_array($s) && trim((string) ($s['name'] ?? '')) !== '') {
                $out[] = ['name' => trim((string) $s['name']), 'title' => trim((string) ($s['title'] ?? '')), 'image' => ($s['image'] ?? null) ?: null];
            }
        }

        return array_slice($out, 0, 3);
    }

    /** Certificate logo reference: the uploaded certificate logo, else the institute logo. */
    public function logoRef(): ?string
    {
        $own = $this->get('certificates.logo');

        if (is_string($own) && $own !== '') {
            return $own;
        }

        $company = Company::query()->whereKey($this->companyId ?? app(\App\Support\Tenancy\CurrentTenant::class)->companyId())->first(['id', 'logo_path']);

        return $company?->logo_path ? 'public:'.$company->logo_path : null;
    }

    /** "disk:path" -> absolute file path (null when missing or the reference is malformed). */
    public static function resolve(?string $ref): ?string
    {
        if ($ref === null || ! str_contains($ref, ':')) {
            return null;
        }

        [$disk, $path] = explode(':', $ref, 2);

        if (! in_array($disk, ['local', 'public'], true) || $path === '' || str_contains($path, '..')) {
            return null;
        }

        $storage = Storage::disk($disk);

        return $storage->exists($path) ? $storage->path($path) : null;
    }
}
