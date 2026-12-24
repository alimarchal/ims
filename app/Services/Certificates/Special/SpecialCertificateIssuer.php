<?php

namespace App\Services\Certificates\Special;

use App\Exceptions\RuleViolation;
use App\Models\Branch;
use App\Models\Certificate\CertificateIssue;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificateIssuer;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateSettings;
use App\Services\Certificates\CertificateSnapshot;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\SnapshotSigner;
use App\Services\Certificates\TemplateRegistry;
use App\Services\Certificates\VerifyCode;
use App\Services\NumberSequenceService;
use App\Services\Students\StudentFiles;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Validation\Pk;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Special / one-off certificates (training, workshop, seminar, internship, participation, achievement, appreciation, winner).
 * The recipient is an existing student OR a person typed in by hand; the free-text lines (event title, dates, venue, hours,
 * position, remarks, signers) are frozen in the same signed snapshot as a programme certificate, so the public page, the API,
 * the QR code, the fingerprint and reprints work unchanged. Each type has its own gapless serial series (TRN-26-000001).
 *
 * `$in` = recipient + event: type, template, language, bw, title, title_ur?, start?, end?, venue?, hours?, position?, remarks?,
 *         signers? [{name,title}], fields? (optional fields to print), photo? (bool), and per recipient: student_id | name, name_ur?, father?, organisation?, cnic?, photo_file?
 */
final class SpecialCertificateIssuer
{
    public function __construct(
        private readonly CertificateSettings $settings,
        private readonly TemplateRegistry $templates,
        private readonly NumberSequenceService $numbers,
        private readonly AuditLogger $audit,
        private readonly CertificateRenderer $renderer,
    ) {}

    /** One certificate. @param array<string, mixed> $in */
    public function issue(array $in, User $by, ?string $branchId = null): CertificateIssue
    {
        $type = (string) ($in['type'] ?? '');

        if (! SpecialTypes::exists($type)) {
            throw new RuleViolation('cert_type_unknown', __('Unknown certificate type.'));
        }

        $template = (string) ($in['template'] ?? SpecialTypes::defaultTemplate($type));
        $language = (string) ($in['language'] ?? 'en');

        if (! CertificateTemplates::exists($template) || ! in_array($language, CertificateData::LOCALES, true)) {
            throw new RuleViolation('cert_template_unknown', __('Unknown certificate template.'));
        }

        if (trim((string) ($in['title'] ?? '')) === '' || trim((string) ($in['name'] ?? '')) === '' && empty($in['student_id'])) {
            throw new RuleViolation('cert_special_incomplete', __('Event title and recipient name are required.'));
        }

        $branch = $this->branch($branchId);
        $stored = [];

        try {
            return DB::transaction(function () use ($in, $by, $type, $template, $language, $branch, &$stored) {
                $row = $this->templates->ensure($template);
                $on = CarbonImmutable::now((string) Setting::lookup('locale.timezone', config('app.timezone', 'UTC')))->startOfDay();
                $serial = $this->numbers->next(SpecialTypes::series($type), $branch, $on);
                $student = ! empty($in['student_id']) ? $this->student((string) $in['student_id']) : null;

                for ($attempt = 1; ; $attempt++) {
                    $code = $this->freshCode();
                    $snapshot = $this->snapshot($in, $type, $template, $language, $branch, $serial, $code, $on, $student, true, $stored);
                    $bw = (bool) ($in['bw'] ?? false);
                    $pdf = $this->renderer->pdf(CertificateSnapshot::toData($snapshot), $template, $bw);

                    $issue = new CertificateIssue;
                    $issue->forceFill([
                        'id' => (string) Str::uuid7(), 'company_id' => $branch->company_id, 'branch_id' => $branch->id, 'enrollment_id' => null,
                        'kind' => $type, 'student_id' => $student?->id, 'template_id' => $row->id, 'serial' => $serial, 'verify_code' => $code,
                        'issued_on' => $on->toDateString(), 'grade' => null, 'snapshot' => $snapshot, 'issued_by' => $by->id, 'print_bw' => $bw,
                        'language' => $language, 'pdf_sha256' => hash('sha256', $pdf),
                    ]);

                    try {
                        DB::transaction(fn () => $issue->save());
                    } catch (UniqueConstraintViolationException $e) {
                        if ($attempt >= 5 || ! str_contains($e->getMessage(), 'verify_code')) {
                            throw $e;
                        }

                        continue;
                    }

                    break;
                }

                $path = CertificateIssuer::pdfPath($issue);
                Storage::disk('local')->put($path, $pdf);
                $stored[] = $path;
                $this->audit->log('certificate.issued', $issue, ['serial' => $issue->serial, 'kind' => $type, 'student_id' => $student?->id, 'template' => $template]);

                return $issue;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $p) {
                Storage::disk('local')->delete($p);
            }

            throw $e;
        }
    }

    /**
     * Many recipients sharing one event; each in its own transaction.
     *
     * @param  array<string, mixed>  $event
     * @param  list<array<string, mixed>>  $recipients
     * @return list<array{row: int, name: string, ok: bool, serial?: string, issue_id?: string, message?: string}>
     */
    public function issueMany(array $event, array $recipients, User $by, ?string $branchId = null): array
    {
        $out = [];

        foreach ($recipients as $i => $r) {
            $name = (string) ($r['name'] ?? '');

            try {
                $issue = $this->issue($event + $r, $by, $branchId);
                $out[] = ['row' => $i + 1, 'name' => $name !== '' ? $name : (string) ($issue->snapshot['holder_name'] ?? ''), 'ok' => true, 'serial' => $issue->serial, 'issue_id' => $issue->id];
            } catch (RuleViolation $v) {
                $out[] = ['row' => $i + 1, 'name' => $name, 'ok' => false, 'message' => $v->getMessage()];
            }
        }

        return $out;
    }

    /** Preview PDF (placeholder serial and code; nothing stored or numbered). @param array<string, mixed> $in */
    public function preview(array $in, ?string $branchId = null): string
    {
        $type = (string) ($in['type'] ?? 'training');
        $template = (string) ($in['template'] ?? SpecialTypes::defaultTemplate($type));
        $language = (string) ($in['language'] ?? 'en');

        if (! SpecialTypes::exists($type) || ! CertificateTemplates::exists($template) || ! in_array($language, CertificateData::LOCALES, true)) {
            throw new RuleViolation('cert_template_unknown', __('Unknown certificate template.'));
        }

        $branch = $this->branch($branchId);
        $student = ! empty($in['student_id']) ? $this->student((string) $in['student_id']) : null;
        $ignored = [];
        $on = CarbonImmutable::now((string) Setting::lookup('locale.timezone', config('app.timezone', 'UTC')))->startOfDay();
        $snapshot = $this->snapshot($in, $type, $template, $language, $branch, 'PREVIEW-000000', 'PREVIEW0', $on, $student, false, $ignored);

        try {
            return $this->renderer->pdf(CertificateSnapshot::toData($snapshot), $template, (bool) ($in['bw'] ?? false));
        } finally {
            foreach ($ignored as $p) {
                Storage::disk('local')->delete($p);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  list<string>  $stored  files written while building (removed again when the transaction fails)
     * @return array<string, mixed>
     */
    private function snapshot(array $in, string $type, string $template, string $language, Branch $branch, string $serial, string $code, CarbonImmutable $on, ?Student $student, bool $freeze, array &$stored): array
    {
        $company = Company::query()->findOrFail($branch->company_id);
        $fields = array_key_exists('fields', $in) ? (array) $in['fields'] : SpecialTypes::fields($type); // the boxes ticked on the form, else the institute's choice
        $has = fn (string $f) => in_array($f, $fields, true);
        $date = static fn (?string $d) => $d ? CarbonImmutable::parse($d) : null;
        $start = $has('dates') ? $date($in['start'] ?? null) : null;
        $end = $has('dates') ? $date($in['end'] ?? null) : null;
        $clean = static fn (mixed $v, int $n = 120) => ($s = trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '')))) === '' ? null : mb_substr($s, 0, $n);
        $ur = $language === 'ur';
        $lab = static fn (string $k) => SpecialTypes::FIELDS[$k];

        $name = $student ? $student->full_name : (string) $clean($in['name'] ?? '', 80);
        $father = null;
        $extras = [];
        $add = function (string $key, mixed $value) use (&$extras, $lab) {
            if ($value !== null && $value !== '') {
                $extras[] = ['key' => $key, 'label' => $lab($key)[0], 'label_ur' => $lab($key)[1], 'value' => (string) $value];
            }
        };

        if ($has('organisation')) {
            if ($student) {
                $father = $this->guardianName($student);
            } elseif ($clean($in['father'] ?? null)) {
                $father = $clean($in['father'], 80);
            } elseif ($clean($in['organisation'] ?? null)) {
                $add('organisation', $clean($in['organisation'], 100));
            }
        }

        $cnic = $has('cnic') ? ($student?->cnic ?: $clean($in['cnic'] ?? null, 15)) : null;
        $cnicMasked = $cnic && strlen(preg_replace('/\D/', '', $cnic)) === 13 ? substr(preg_replace('/\D/', '', $cnic), 0, 5).'-*******-'.substr(preg_replace('/\D/', '', $cnic), 12, 1) : null;
        $add('venue', $has('venue') ? $clean($in['venue'] ?? null, 100) : null);
        $add('hours', $has('hours') && $clean($in['hours'] ?? null, 10) ? (string) $clean($in['hours'], 10).' hrs' : null);
        $add('position', $has('position') ? $clean($in['position'] ?? null, 80) : null);
        $add('remarks', $has('remarks') ? $clean($in['remarks'] ?? null, 160) : null);

        $photoOn = (bool) ($in['photo'] ?? false) && ($student !== null || ! empty($in['photo_file']));
        $photoRef = $photoOn ? ($student ? $this->studentPhoto($student, $freeze, $stored) : $this->uploadedPhoto($in['photo_file'], (string) $branch->company_id, $freeze, $stored)) : null;
        $style = $this->settings->photoStyle($template);

        $signers = [];

        foreach ((array) ($in['signers'] ?? []) as $s) {
            if (is_array($s) && $clean($s['name'] ?? null, 60)) {
                $signers[] = ['name' => $clean($s['name'], 60), 'title' => (string) $clean($s['title'] ?? '', 60), 'image' => null];
            }
        }

        $phones = array_values(array_filter(array_map([Pk::class, 'displayPhone'], [$branch->phone, $company->phone])));

        return SnapshotSigner::seal([
            'v' => 2, 'kind' => $type,
            'holder_name' => $name, 'holder_name_ur' => $clean($in['name_ur'] ?? null, 80),
            'serial_no' => $serial, 'verify_code' => $code, 'verify_url' => $this->settings->verifyUrl($code),
            'institute_name' => $company->legal_name ?: $company->name,
            'program_name' => (string) $clean($in['title'], 140), 'program_name_ur' => $clean($in['title_ur'] ?? null, 140),
            'father_name' => $father, 'admission_no' => $student?->admission_no, 'cnic_masked' => $cnicMasked,
            'courses' => [], 'duration' => null,
            'start_date' => $start?->toDateString(), 'end_date' => ($end ?? null)?->toDateString(),
            'issue_date' => $on->toDateString(), 'grade' => null, 'percentage' => null,
            'branch_name' => $branch->name,
            'address' => trim(implode(', ', array_filter([$branch->address ?: $company->address, $branch->address ? $branch->city : $company->city]))) ?: null,
            'phones' => $phones, 'logo_path' => $this->settings->logoRef(),
            'signers' => $signers !== [] ? $signers : $this->settings->signers(),
            'registration_text' => $this->settings->registrationText(),
            'locale' => $language, 'template_key' => $template,
            'title_override' => SpecialTypes::title($type, $ur ? 'ur' : 'en'),
            'extras' => $extras, 'results' => [], 'photo_path' => $photoRef, 'seal_path' => $this->settings->sealRef(),
            'opts' => [
                'photo' => $photoRef !== null, 'photo_shape' => $style['shape'], 'photo_scale' => $style['scale'],
                'qr' => $this->settings->qrOn(), 'verify_line' => $this->settings->verifyLineOn(), 'security' => $this->settings->securityBorder(),
                'watermark' => $this->settings->watermark(), 'result_mode' => 'none',
                'phrase_en' => SpecialTypes::phrase($type, 'en'), 'phrase_ur' => SpecialTypes::phrase($type, 'ur'),
            ],
        ]);
    }

    private function branch(?string $branchId): Branch
    {
        $id = $branchId ?? app(CurrentTenant::class)->branchId();
        $q = Branch::query();

        return ($id ? $q->whereKey($id)->first() : $q->orderBy('created_at')->first()) ?? throw new RuleViolation('cert_branch_missing', __('Choose a branch first.'));
    }

    private function student(string $id): Student
    {
        return Student::query()->whereKey($id)->first() ?? throw new RuleViolation('cert_student_missing', __('Student not found.'));
    }

    private function guardianName(Student $s): ?string
    {
        return DB::table('student_guardians as sg')->join('guardians as g', fn ($j) => $j->on('g.id', '=', 'sg.guardian_id')->on('g.company_id', '=', 'sg.company_id'))
            ->where('sg.company_id', $s->company_id)->where('sg.student_id', $s->id)->orderByRaw("(sg.relationship = 'father') DESC")->orderByDesc('sg.is_primary')->value('g.name') ?: null;
    }

    /** @param list<string> $stored */
    private function studentPhoto(Student $s, bool $freeze, array &$stored): ?string
    {
        $doc = DB::table('student_documents')->where('company_id', $s->company_id)->where('student_id', $s->id)->where('kind', 'photo')->orderByDesc('created_at')->first(['disk', 'path']);

        if (! $doc) {
            return null;
        }

        if (! $freeze) {
            return $doc->disk.':'.$doc->path;
        }

        $disk = StudentFiles::disk($doc->disk);

        if (! $disk->exists($doc->path)) {
            return null;
        }

        $copy = 'certificates/'.$s->company_id.'/photos/'.Str::uuid().'.'.(pathinfo($doc->path, PATHINFO_EXTENSION) ?: 'jpg');
        Storage::disk('local')->put($copy, (string) $disk->get($doc->path));
        $stored[] = $copy;

        return 'local:'.$copy;
    }

    /** @param list<string> $stored */
    private function uploadedPhoto(mixed $file, string $companyId, bool $freeze, array &$stored): ?string
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return null;
        }

        $path = 'certificates/'.$companyId.'/photos/'.Str::uuid().'.'.($file->guessExtension() ?: 'jpg');
        Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));

        $stored[] = $path;

        return 'local:'.$path;
    }

    private function freshCode(): string
    {
        do {
            $code = VerifyCode::generate();
        } while (DB::table('certificate_issues')->where('verify_code', $code)->exists());

        return $code;
    }
}
