<?php

namespace App\Services\Certificates;

use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Branch;
use App\Models\Company;
use App\Services\Certificates\Assessment\ResultCalculator;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Builds the legal snapshot (what is printed, frozen at issue time) and turns a stored snapshot back into render data.
 * Stored files are referenced as "disk:path"; they are only resolved to absolute paths at render time.
 */
final class CertificateSnapshot
{
    public function __construct(private readonly CertificateSettings $settings) {}

    /**
     * @param  array{serial: string, code: string, issued_on: CarbonInterface, language: string, template_key: string}  $meta
     * @return array<string, mixed>
     */
    public function build(Enrollment $enrollment, array $meta): array
    {
        $enrollment->loadMissing(['student', 'program']);
        $items = EnrollmentItem::query()->where('enrollment_id', $enrollment->id)->with(['course', 'marks'])->orderBy('sequence')->get();
        $done = $items->where('status', \App\Enums\EnrollmentItemStatus::Done)->values();
        $calc = new ResultCalculator($this->settings);
        $program = $calc->program($items);
        $company = Company::query()->findOrFail($enrollment->company_id);
        $branch = Branch::query()->where('company_id', $enrollment->company_id)->findOrFail($enrollment->branch_id);
        $student = $enrollment->student;

        $courses = $done->map(function (EnrollmentItem $i) use ($calc) {
            $r = $calc->course($i);

            return ['name' => $i->course->name, 'hours' => $i->course->credit_hours, 'grade' => $r['grade'] ?? null];
        })->all();

        $months = $enrollment->program->duration_months;
        $start = $done->min('starts_on');
        $end = $done->max('ends_on');

        if ($months === null && $start && $end) {
            $months = max(1, (int) round($start->diffInDays($end) / 30));
        }

        $phones = array_values(array_filter([$branch->phone, $company->phone]));

        return [
            'v' => 1,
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
        ];
    }

    /** Stored snapshot -> engine value object (asset references resolved to absolute paths; missing files are skipped). */
    public static function toData(array $snapshot): CertificateData
    {
        $snapshot['logo_path'] = CertificateSettings::resolve($snapshot['logo_path'] ?? null);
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
