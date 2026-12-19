<?php

namespace App\Services\Certificates;

use App\Enums\EnrollmentItemStatus;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Branch;
use App\Models\Company;
use App\Services\Certificates\Assessment\Grading;
use App\Services\Certificates\Assessment\ResultCalculator;
use App\Services\Students\StudentFiles;
use App\Support\Validation\Pk;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds the legal snapshot (what is printed, frozen at issue time) and turns a stored snapshot back into render data.
 * Stored files are referenced as "disk:path"; they are only resolved to absolute paths at render time.
 */
final class CertificateSnapshot
{
    public function __construct(private readonly CertificateSettings $settings) {}

    /**
     * @param  array{serial: string, code: string, issued_on: CarbonInterface, language: string, template_key: string, photo?: ?bool, result_mode?: ?string, qr?: ?bool, remarks?: ?string}  $meta
     * @return array<string, mixed>
     */
    public function build(Enrollment $enrollment, array $meta): array
    {
        $enrollment->loadMissing(['student', 'program']);
        $items = EnrollmentItem::query()->where('enrollment_id', $enrollment->id)->with(['course', 'marks'])->orderBy('sequence')->get();
        $done = $items->where('status', EnrollmentItemStatus::Done)->values();
        $calc = new ResultCalculator($this->settings);
        $program = $calc->program($items);
        $gmode = $this->settings->gradingMode($enrollment->program_id);
        $shaped = Grading::shapeProgram($program, $gmode);
        $cols = Grading::columns($gmode);
        $program['grade'] = $shaped['grade'];
        $program['percent'] = $shaped['percent'];
        $company = Company::query()->findOrFail($enrollment->company_id);
        $branch = Branch::query()->where('company_id', $enrollment->company_id)->findOrFail($enrollment->branch_id);
        $student = $enrollment->student;

        $courses = $done->map(function (EnrollmentItem $i) use ($calc, $gmode) {
            $r = $calc->course($i);

            return ['name' => $i->course->name, 'hours' => $i->course->credit_hours, 'grade' => $gmode === 'letter' || $gmode === 'marks' ? ($r['grade'] ?? null) : null];
        })->all();

        $months = $enrollment->program->duration_months;
        $start = $done->min('starts_on');
        $end = $done->max('ends_on');

        if ($months === null && $start && $end) {
            $months = max(1, (int) round($start->diffInDays($end) / 30));
        }

        $phones = array_values(array_filter(array_map([Pk::class, 'displayPhone'], [$branch->phone, $company->phone])));

        $defs = $this->settings->extraFields($meta['template_key']);
        $extras = $defs === [] ? [] : ExtraFields::resolve($defs, $enrollment, $student, $branch, $done, ['grade' => $program['grade'], 'percent' => $program['percent'], 'remarks' => $meta['remarks'] ?? '']);
        $mode = $meta['result_mode'] ?? $this->settings->resultMode($enrollment->program_id);
        $photoOn = $meta['photo'] ?? $this->settings->photoDefault($enrollment->program_id);
        $photoRef = $photoOn ? $this->photoRef($enrollment, (bool) ($meta['freeze'] ?? false)) : null;
        $style = $this->settings->photoStyle($meta['template_key']);
        $rows = $mode === 'table' ? $done->map(function (EnrollmentItem $i) use ($calc, $cols) {
            $r = $calc->course($i);

            return [
                'name' => $i->course->name, 'hours' => $i->course->credit_hours === null ? null : (string) $i->course->credit_hours,
                'obtained' => $r && $cols['obtained'] ? (string) (float) $r['obtained'] : null, 'max' => $r && $cols['obtained'] ? (string) (float) $r['max'] : null,
                'percent' => $r && $cols['percent'] ? number_format($r['percent'], 1, '.', '') : null, 'grade' => $cols['grade'] ? ($r['grade'] ?? null) : null,
                'result' => $r ? ($r['passed'] ? 'Pass' : 'Fail') : null,
            ];
        })->values()->all() : [];

        $snapshot = [
            'v' => 2,
            'holder_name' => $student->full_name,
            'serial_no' => $meta['serial'],
            'verify_code' => $meta['code'],
            'verify_url' => $this->settings->verifyUrl($meta['code']),
            'institute_name' => $company->legal_name ?: $company->name,
            'program_name' => $enrollment->program->name,
            'program_name_ur' => $enrollment->program->name_ur,
            'father_name' => $this->guardianName($enrollment),
            'admission_no' => $student->admission_no,
            'cnic_masked' => $student->cnic ? substr($student->cnic, 0, 5).'-*******-'.substr($student->cnic, 12, 1) : null,
            'courses' => $courses,
            'duration' => $months ? $months.' '.($months === 1 ? 'Month' : 'Months') : null,
            'start_date' => $start?->toDateString(),
            'end_date' => $end?->toDateString(),
            'issue_date' => $meta['issued_on']->toDateString(),
            'grade' => $program['grade'],
            'percentage' => $program['percent'] === null ? null : rtrim(rtrim(number_format($program['percent'], 1, '.', ''), '0'), '.').'%',
            'branch_name' => $branch->name,
            'address' => trim(implode(', ', array_filter([$branch->address ?: $company->address, $branch->address ? $branch->city : $company->city]))) ?: null,
            'phones' => $phones,
            'logo_path' => $this->settings->logoRef(),
            'signers' => $this->settings->signers(),
            'registration_text' => $this->settings->registrationText(),
            'locale' => $meta['language'],
            'template_key' => $meta['template_key'],
            'extras' => $extras,
            'results' => $rows,
            'photo_path' => $photoRef,
            'seal_path' => $this->settings->sealRef(),
            'opts' => [
                'photo' => $photoRef !== null,
                'photo_shape' => $style['shape'],
                'photo_scale' => $style['scale'],
                'qr' => $meta['qr'] ?? $this->settings->qrOn(),
                'verify_line' => $this->settings->verifyLineOn(),
                'security' => $this->settings->securityBorder(),
                'watermark' => $this->settings->watermark(),
                'result_mode' => $mode,
            ],
        ];

        return SnapshotSigner::seal($snapshot);
    }

    /** Current student photo as a stored-file reference ("disk:path"), or null. */
    private function photoRef(Enrollment $e, bool $freeze): ?string
    {
        $doc = DB::table('student_documents')->where('company_id', $e->company_id)->where('student_id', $e->student_id)->where('kind', 'photo')
            ->orderByDesc('created_at')->first(['disk', 'path']);

        if (! $doc) {
            return null;
        }

        $ref = $doc->disk.':'.$doc->path;

        if (! $freeze) {
            return $ref;
        }

        // an issued certificate keeps its own copy: replacing the student's photo later must not change a reprint
        $disk = StudentFiles::disk($doc->disk);

        if (! $disk->exists($doc->path)) {
            return null;
        }

        $copy = 'certificates/'.$e->company_id.'/photos/'.Str::uuid().'.'.(pathinfo($doc->path, PATHINFO_EXTENSION) ?: 'jpg');
        Storage::disk('local')->put($copy, (string) $disk->get($doc->path));

        return 'local:'.$copy;
    }

    /** Stored snapshot -> engine value object (asset references resolved to absolute paths; missing files are skipped). */
    public static function toData(array $snapshot): CertificateData
    {
        $snapshot['logo_path'] = CertificateSettings::resolve($snapshot['logo_path'] ?? null);
        $snapshot['photo_path'] = CertificateSettings::resolve($snapshot['photo_path'] ?? null);
        $snapshot['seal_path'] = CertificateSettings::resolve($snapshot['seal_path'] ?? null);
        $snapshot['signers'] = array_map(
            fn ($s) => ['name' => (string) ($s['name'] ?? ''), 'title' => $s['title'] ?? null, 'image' => CertificateSettings::resolve($s['image'] ?? null)],
            (array) ($snapshot['signers'] ?? []),
        );

        return CertificateData::fromArray($snapshot);
    }

    private function guardianName(Enrollment $e): ?string
    {
        $row = DB::table('student_guardians as sg')
            ->join('guardians as g', fn ($j) => $j->on('g.id', '=', 'sg.guardian_id')->on('g.company_id', '=', 'sg.company_id'))
            ->where('sg.company_id', $e->company_id)
            ->where('sg.student_id', $e->student_id)
            ->orderByRaw("(sg.relationship = 'father') DESC")
            ->orderByDesc('sg.is_primary')
            ->orderBy('sg.created_at')
            ->value('g.name');

        return $row ?: null;
    }
}
