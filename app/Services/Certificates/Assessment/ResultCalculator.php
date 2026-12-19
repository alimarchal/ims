<?php

namespace App\Services\Certificates\Assessment;

use App\Models\Academic\EnrollmentItem;
use App\Services\Certificates\CertificateSettings;
use Illuminate\Support\Collection;

/**
 * Course and programme results from enrollment_marks. Pure arithmetic on already loaded rows (no queries):
 * course % = sum(obtained) / sum(max_marks); programme % = credit-hour weighted mean of the course %s;
 * grade = first configured band whose minimum is reached (below the pass mark = the fail grade).
 */
final class ResultCalculator
{
    public function __construct(private readonly CertificateSettings $settings) {}

    public function grade(float $percent): string
    {
        if ($percent < $this->settings->passPercent()) {
            return $this->settings->failGrade();
        }

        foreach ($this->settings->gradeBands() as $band) {
            if ($percent + 1e-9 >= $band['min']) {
                return $band['grade'];
            }
        }

        // pass mark reached but below the lowest band: lowest band's grade
        $bands = $this->settings->gradeBands();

        return $bands[array_key_last($bands)]['grade'];
    }

    /**
     * @param  EnrollmentItem  $item  with `marks` loaded
     * @return array{obtained: float, max: float, percent: float, grade: string, passed: bool}|null null = no marks yet
     */
    public function course(EnrollmentItem $item): ?array
    {
        $obtained = 0.0;
        $max = 0.0;

        foreach ($item->marks as $m) {
            $obtained += (float) $m->obtained;
            $max += (float) $m->max_marks;
        }

        if ($max <= 0) {
            return null;
        }

        $percent = round($obtained / $max * 100, 2);

        return [
            'obtained' => round($obtained, 2),
            'max' => round($max, 2),
            'percent' => $percent,
            'grade' => $this->grade($percent),
            'passed' => $percent + 1e-9 >= $this->settings->passPercent(),
        ];
    }

    /**
     * @param  Collection<int, EnrollmentItem>  $items  items of ONE enrolment with `marks` and `course` loaded
     * @return array{courses: list<array<string, mixed>>, percent: ?float, grade: ?string, passed: ?bool, graded: int, total: int, missing: int}
     */
    public function program(Collection $items): array
    {
        $rows = [];
        $weighted = 0.0;
        $weights = 0.0;
        $allPassed = true;
        $graded = 0;
        $missing = 0;

        foreach ($items as $item) {
            $r = $this->course($item);
            $rows[] = ['item_id' => $item->id, 'course' => $item->course?->name, 'hours' => $item->course?->credit_hours, 'status' => $item->status->value, 'result' => $r];

            if ($item->status->value === 'skipped') {
                continue;
            }

            if ($r === null) {
                $missing++;

                continue;
            }

            $w = max(1, (int) ($item->course?->credit_hours ?? 1));
            $weighted += $r['percent'] * $w;
            $weights += $w;
            $graded++;
            $allPassed = $allPassed && $r['passed'];
        }

        $percent = $weights > 0 ? round($weighted / $weights, 2) : null;

        return [
            'courses' => $rows,
            'percent' => $percent,
            'grade' => $percent === null ? null : $this->grade($percent),
            'passed' => $percent === null ? null : ($allPassed && $percent + 1e-9 >= $this->settings->passPercent()),
            'graded' => $graded,
            'total' => $items->where(fn ($i) => $i->status->value !== 'skipped')->count(),
            'missing' => $missing,
        ];
    }
}
