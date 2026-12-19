<?php

namespace App\Services\Certificates;

use App\Models\Company;
use App\Models\Platform\Setting;
use App\Support\Tenancy\CurrentTenant;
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

    // -- grading modes ---------------------------------------------------------------------------------------------

    public const GRADING_MODES = ['marks', 'percent', 'letter', 'gpa', 'passfail'];

    /** Default GPA points of a grade letter (editable per grade in settings). */
    public const DEFAULT_GPA = ['A+' => 4.0, 'A' => 3.7, 'B' => 3.0, 'C' => 2.0, 'D' => 1.0, 'E' => 0.5];

    /** How marks are entered and shown: marks (obtained/total) | percent | letter | gpa | passfail. Per programme with a global default. */
    public function gradingMode(?string $programId = null): string
    {
        $map = (array) $this->get('assessment.program_grading', []);
        $v = $programId !== null ? ($map[$programId] ?? null) : null;
        $v = is_string($v) && in_array($v, self::GRADING_MODES, true) ? $v : (string) $this->get('assessment.grading_mode', 'marks');

        return in_array($v, self::GRADING_MODES, true) ? $v : 'marks';
    }

    /** @return array<string, string> programme id => mode (overrides only) */
    public function programGradingModes(): array
    {
        return array_filter((array) $this->get('assessment.program_grading', []), fn ($m) => in_array($m, self::GRADING_MODES, true));
    }

    /** Pass mark of one course (its own, else the institute's). */
    public function coursePassPercent(?string $courseId): float
    {
        $v = $courseId !== null ? ((array) $this->get('assessment.course_pass', []))[$courseId] ?? null : null;

        return is_numeric($v) ? max(0, min(100, (float) $v)) : $this->passPercent();
    }

    /** Pass mark of one assessment component (e.g. practical 50), or null = only the course total counts. */
    public function componentPassPercent(?string $componentId): ?float
    {
        $v = $componentId !== null ? ((array) $this->get('assessment.component_pass', []))[$componentId] ?? null : null;

        return is_numeric($v) ? max(0, min(100, (float) $v)) : null;
    }

    /** @return array<string, float> overrides only: course id => pass % */
    public function coursePassMap(): array
    {
        return array_map('floatval', array_filter((array) $this->get('assessment.course_pass', []), 'is_numeric'));
    }

    /** @return array<string, float> */
    public function componentPassMap(): array
    {
        return array_map('floatval', array_filter((array) $this->get('assessment.component_pass', []), 'is_numeric'));
    }

    /** GPA points of a grade letter. */
    public function gpaFor(string $grade): float
    {
        $map = (array) $this->get('assessment.gpa_points', []);

        if (isset($map[$grade]) && is_numeric($map[$grade])) {
            return (float) $map[$grade];
        }

        return self::DEFAULT_GPA[$grade] ?? 0.0;
    }

    /** @return array<string, float> grade => points, for every band plus the fail grade */
    public function gpaTable(): array
    {
        $out = [];

        foreach ($this->gradeBands() as $b) {
            $out[$b['grade']] = $this->gpaFor($b['grade']);
        }

        $out[$this->failGrade()] = $this->gpaFor($this->failGrade());

        return $out;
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

        $company = Company::query()->whereKey($this->companyId ?? app(CurrentTenant::class)->companyId())->first(['id', 'logo_path']);

        return $company?->logo_path ? 'public:'.$company->logo_path : null;
    }

    /** "disk:path" -> absolute file path (null when missing or the reference is malformed). */
    public static function resolve(?string $ref): ?string
    {
        if ($ref === null || ! str_contains($ref, ':')) {
            return null;
        }

        [$disk, $path] = explode(':', $ref, 2);

        if (! in_array($disk, ['local', 'public'], true) && ! ($disk === 'private' && config('filesystems.disks.private') !== null) || $path === '' || str_contains($path, '..')) {
            return null;
        }

        $storage = Storage::disk($disk);

        return $storage->exists($path) ? $storage->path($path) : null;
    }

    // -- print options (extra fields, photo, verification, security) -------------------------------------------------

    /**
     * Extra certificate fields the institute chose, in print order, for one design.
     *
     * @return list<array{key: string, source: string, label_en: string, label_ur: string, text: string}>
     */
    public function extraFields(?string $templateKey = null): array
    {
        $out = [];

        foreach ((array) $this->get('certificates.extra_fields', []) as $f) {
            if (! is_array($f) || ! ($f['show'] ?? true)) {
                continue;
            }

            $scope = array_values(array_filter((array) ($f['templates'] ?? []), 'is_string'));

            if ($templateKey !== null && $scope !== [] && ! in_array($templateKey, $scope, true)) {
                continue;
            }

            $source = (string) ($f['source'] ?? '');

            if (! isset(ExtraFields::CATALOG[$source])) {
                continue;
            }

            $out[] = [
                'key' => (string) ($f['key'] ?? $source),
                'source' => $source,
                'label_en' => trim((string) ($f['label_en'] ?? '')) ?: ExtraFields::CATALOG[$source][0],
                'label_ur' => trim((string) ($f['label_ur'] ?? '')) ?: ExtraFields::CATALOG[$source][1],
                'text' => trim((string) ($f['text'] ?? '')),
            ];
        }

        return array_slice($out, 0, 8);
    }

    /** Raw definitions for the settings screen (hidden ones included). @return list<array<string, mixed>> */
    public function extraFieldDefinitions(): array
    {
        return array_values(array_filter((array) $this->get('certificates.extra_fields', []), 'is_array'));
    }

    public function photoDefault(?string $programId = null): bool
    {
        if ($programId !== null) {
            $v = $this->get('certificates.program_photo.'.$programId);

            if ($v === 'on' || $v === 'off') {
                return $v === 'on';
            }
        }

        return (bool) $this->get('certificates.photo_default', false);
    }

    /** @return array{shape: string, scale: float} photo look for one design (per-design override, else the global setting) */
    public function photoStyle(string $templateKey): array
    {
        $own = (array) (((array) $this->get('certificates.photo_templates', []))[$templateKey] ?? []);
        $shape = (string) ($own['shape'] ?? $this->get('certificates.photo_shape', 'rect'));
        $scale = (float) ($own['scale'] ?? $this->get('certificates.photo_scale', 1.0));

        return ['shape' => $shape === 'circle' ? 'circle' : 'rect', 'scale' => max(0.7, min(1.35, $scale))];
    }

    public function qrOn(): bool
    {
        return (bool) $this->get('certificates.qr_on', true);
    }

    public function verifyLineOn(): bool
    {
        return (bool) $this->get('certificates.verify_line', true);
    }

    public function securityBorder(): bool
    {
        return (bool) $this->get('certificates.security_border', true);
    }

    public function watermark(): string
    {
        return mb_substr(trim((string) $this->get('certificates.watermark', '')), 0, 40);
    }

    /** none | grade | table, per programme with a global default. */
    public function resultMode(?string $programId = null): string
    {
        $v = $programId !== null ? $this->get('certificates.program_result_mode.'.$programId) : null;
        $v = is_string($v) && in_array($v, ['none', 'grade', 'table'], true) ? $v : (string) $this->get('certificates.result_mode', 'grade');

        return in_array($v, ['none', 'grade', 'table'], true) ? $v : 'grade';
    }

    /** Pattern for the printed serial: {prefix} = institute-year prefix from the numbering service, {yy}, {yyyy}, {n} = counter. */
    public function serialFormat(): string
    {
        $f = trim((string) $this->get('certificates.serial_format', '{prefix}{n}'));

        return ($f !== '' && str_contains($f, '{n}') && (str_contains($f, '{prefix}') || str_contains($f, '{yy}') || str_contains($f, '{yyyy}'))) ? mb_substr($f, 0, 40) : '{prefix}{n}';
    }

    public function serialPadding(): int
    {
        return max(3, min(9, (int) $this->get('certificates.serial_padding', 6)));
    }

    /** Fields the public verification page may show next to the verdict. @return list<string> */
    public function publicFields(): array
    {
        $all = ['program', 'issue_date', 'branch', 'serial', 'grade', 'institute'];
        $v = $this->get('certificates.verify_fields', ['program', 'issue_date', 'branch', 'serial', 'institute']);

        return array_values(array_intersect($all, array_map('strval', (array) $v)));
    }

    public function verifiedCopyEnabled(): bool
    {
        return (bool) $this->get('certificates.verified_copy', false);
    }

    public function sealRef(): ?string
    {
        $v = $this->get('certificates.seal');

        return is_string($v) && $v !== '' ? $v : null;
    }
}
