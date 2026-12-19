<?php

namespace App\Services\Certificates;

use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Branch;
use App\Models\Student\Student;
use Illuminate\Support\Collection;

/**
 * Catalogue of the extra certificate fields an institute can switch on (settings > Certificates > Fields) and the code that
 * turns a source into printable text from an enrolment. Values are frozen into the snapshot at issue time.
 */
final class ExtraFields
{
    /** @var array<string, array{0: string, 1: string}> source => [English label, Urdu label] */
    public const CATALOG = [
        'dob' => ['Date of Birth', 'تاریخ پیدائش'],
        'gender' => ['Gender', 'جنس'],
        'cnic' => ['CNIC / B-Form', 'شناختی کارڈ'],
        'district' => ['District', 'ضلع'],
        'qualification' => ['Qualification', 'تعلیمی قابلیت'],
        'roll_no' => ['Roll No.', 'رول نمبر'],
        'total_hours' => ['Total Hours', 'کل گھنٹے'],
        'session' => ['Session', 'سیشن'],
        'start_date' => ['Start Date', 'آغاز کی تاریخ'],
        'completion_date' => ['Completion Date', 'تکمیل کی تاریخ'],
        'training_location' => ['Training Location', 'مقامِ تربیت'],
        'grade' => ['Grade', 'گریڈ'],
        'percentage' => ['Percentage', 'فیصد'],
        'remarks' => ['Remarks', 'ریمارکس'],
        'custom' => ['Note', 'نوٹ'],
    ];

    /**
     * @param  list<array{key: string, source: string, label_en: string, label_ur: string, text: string}>  $defs
     * @param  Collection<int, EnrollmentItem>  $done  completed course rows (for hours and dates)
     * @param  array<string, mixed>  $ctx  grade, percent, remarks (per-issue free text)
     * @return list<array{key: string, label: string, label_ur: string, value: string}>
     */
    public static function resolve(array $defs, Enrollment $enrollment, Student $student, Branch $branch, Collection $done, array $ctx = []): array
    {
        $student->loadMissing(['district', 'qualification']);
        $date = static fn ($d) => $d ? $d->format('d M Y') : null;
        $start = $done->min('starts_on');
        $end = $done->max('ends_on');
        $out = [];

        foreach ($defs as $f) {
            $value = match ($f['source']) {
                'dob' => $date($student->dob),
                'gender' => ucfirst((string) ($student->gender->value ?? $student->gender)),
                'cnic' => $student->cnic ? substr($student->cnic, 0, 5).'-'.substr($student->cnic, 5, 7).'-'.substr($student->cnic, 12, 1) : null,
                'district' => $student->district?->name,
                'qualification' => $student->qualification?->name,
                'roll_no' => $student->admission_no,
                'total_hours' => ($h = (int) $done->sum(fn ($i) => (int) ($i->course?->credit_hours ?? 0))) > 0 ? (string) $h : null,
                'session' => $start && $end ? ($start->format('M Y') === $end->format('M Y') ? $start->format('M Y') : $start->format('M').' - '.$end->format('M Y')) : null,
                'start_date' => $date($start),
                'completion_date' => $date($end),
                'training_location' => trim(implode(', ', array_filter([$branch->name, $branch->city]))) ?: null,
                'grade' => $ctx['grade'] ?? null,
                'percentage' => isset($ctx['percent']) && $ctx['percent'] !== null ? rtrim(rtrim(number_format((float) $ctx['percent'], 1, '.', ''), '0'), '.').'%' : null,
                'remarks' => ($ctx['remarks'] ?? '') !== '' ? (string) $ctx['remarks'] : null,
                'custom' => $f['text'] !== '' ? $f['text'] : null,
                default => null,
            };

            if ($value !== null && trim((string) $value) !== '') {
                $out[] = ['key' => $f['key'], 'label' => $f['label_en'], 'label_ur' => $f['label_ur'], 'value' => mb_substr(trim((string) $value), 0, 120)];
            }
        }

        return $out;
    }

    /** Sample values for the live preview in settings. */
    public static function sampleValue(string $source, string $text = ''): string
    {
        return match ($source) {
            'dob' => '14 Mar 2004', 'gender' => 'Male', 'cnic' => '82101-1234567-5', 'district' => 'Muzaffarabad', 'qualification' => 'Intermediate',
            'roll_no' => 'R-0457', 'total_hours' => '247', 'session' => 'Jan - Jun 2026', 'start_date' => '05 Jan 2026', 'completion_date' => '30 Jun 2026',
            'training_location' => 'Muzaffarabad Campus', 'grade' => 'A', 'percentage' => '86.5%', 'remarks' => 'Excellent attendance',
            default => $text !== '' ? $text : 'Sample note',
        };
    }
}
