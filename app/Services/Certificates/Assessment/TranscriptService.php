<?php

namespace App\Services\Certificates\Assessment;

use App\Models\Academic\AssessmentComponent;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Services\Billing\BillingDocuments;
use App\Services\Certificates\CertificateSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Printable A4 result card / transcript of one enrolment: every course with its components, result in the programme's grading
 * mode, pass or fail, earlier attempts, and the overall result. Black & white friendly; English, Urdu or both.
 */
final class TranscriptService
{
    private const LABELS = [
        'title' => ['Result card', 'رزلٹ کارڈ'], 'student' => ['Student', 'طالب علم'], 'id' => ['Admission no.', 'داخلہ نمبر'], 'program' => ['Programme', 'پروگرام'],
        'course' => ['Course', 'کورس'], 'hours' => ['Hrs', 'گھنٹے'], 'component' => ['Component', 'حصہ'], 'marks' => ['Marks', 'نمبر'], 'percent' => ['%', 'فیصد'],
        'passmark' => ['Pass mark', 'پاسنگ مارک'], 'result' => ['Result', 'نتیجہ'], 'grade' => ['Grade', 'گریڈ'], 'pass' => ['Pass', 'کامیاب'], 'fail' => ['Fail', 'ناکام'],
        'overall' => ['Overall result', 'مجموعی نتیجہ'], 'attempts' => ['Earlier attempts', 'پچھلی کوششیں'], 'attempt' => ['Attempt', 'کوشش'], 'pending' => ['Pending', 'زیر التواء'],
        'teacher' => ['Teacher', 'استاد'], 'gpa' => ['GPA', 'جی پی اے'], 'status' => ['Status', 'حیثیت'], 'note' => ['Computer generated result card. Valid with the institute stamp.', 'کمپیوٹر سے تیار شدہ رزلٹ کارڈ۔ ادارے کی مہر کے ساتھ معتبر۔'],
        'principal' => ['Controller of Examinations', 'کنٹرولر امتحانات'], 'date' => ['Date', 'تاریخ'],
    ];

    public function __construct(private readonly BillingDocuments $docs) {}

    public function pdf(Enrollment $enrollment, string $lang = 'en', bool $bw = true): string
    {
        $settings = new CertificateSettings;
        $calc = new ResultCalculator($settings);
        $enrollment->loadMissing(['student', 'program']);
        $items = EnrollmentItem::query()->where('enrollment_id', $enrollment->id)->with(['course', 'marks', 'teacher'])->orderBy('sequence')->get();
        $names = AssessmentComponent::query()->get(['id', 'name', 'name_ur'])->keyBy('id');
        $mode = $settings->gradingMode($enrollment->program_id);
        $attempts = DB::table('enrollment_attempts')->where('company_id', $enrollment->company_id)->whereIn('enrollment_item_id', $items->pluck('id'))->orderBy('attempt_no')->get()->groupBy('enrollment_item_id');
        $n = static fn (float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        $courses = $items->map(function (EnrollmentItem $i) use ($calc, $names, $attempts, $mode, $n, $settings) {
            $r = $calc->course($i);

            return [
                'name' => $i->course->name, 'hours' => $i->course->credit_hours, 'teacher' => $i->teacher?->name, 'status' => $i->status->value, 'result' => $r,
                'cell' => $r ? Grading::cell($r, $mode) : null,
                'parts' => $i->marks->map(function ($m) use ($names, $n, $settings) {
                    $pct = (float) $m->max_marks > 0 ? (float) $m->obtained / (float) $m->max_marks * 100 : 0;
                    $need = $settings->componentPassPercent($m->component_id);

                    return ['name' => $names[$m->component_id]->name ?? '-', 'marks' => $n((float) $m->obtained).' / '.$n((float) $m->max_marks), 'percent' => $n(round($pct, 2)), 'need' => $need === null ? null : $n($need), 'ok' => $need === null || $pct + 1e-9 >= $need];
                })->values()->all(),
                'tries' => collect($attempts[$i->id] ?? [])->map(fn ($a) => ['no' => (int) $a->attempt_no, 'percent' => $a->percent === null ? null : $n((float) $a->percent), 'grade' => $a->grade, 'at' => CarbonImmutable::parse($a->created_at)->format('d-M-Y')])->all(),
            ];
        })->all();

        $program = $calc->program($items);
        $branded = $this->docs->branded($enrollment->branch_id, $enrollment->student);
        $L = [];

        foreach (self::LABELS as $k => [$en, $ur]) {
            $L[$k] = match ($lang) {
                'ur' => '<span class="ur">'.e($ur).'</span>',
                'bilingual' => e($en).' / <span class="ur">'.e($ur).'</span>',
                default => e($en),
            };
        }

        $data = $branded + [
            'title' => 'Result card', 'title_html' => $L['title'], 'number' => $enrollment->student->admission_no, 'L' => $L, 'mode' => $mode, 'courses' => $courses, 'program_result' => $program,
            'program_name' => $enrollment->program->name, 'pass_percent' => $settings->passPercent(), 'cell' => Grading::cell(
                $program['percent'] === null ? null : ['obtained' => $program['percent'], 'max' => 100, 'percent' => $program['percent'], 'grade' => $program['grade'], 'gpa' => $program['gpa'], 'passed' => (bool) $program['passed']], $mode === 'marks' ? 'percent' : $mode),
            'lang' => $lang, 'student' => $enrollment->student, 'student_phone' => null,
        ];

        return $this->docs->renderBranded('certificates.transcript', $data, $bw, 'Result card '.$enrollment->student->admission_no);
    }
}
