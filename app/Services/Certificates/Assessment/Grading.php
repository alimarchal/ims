<?php

namespace App\Services\Certificates\Assessment;

/**
 * Presentation of a result in the grading mode of its programme (marks | percent | letter | gpa | passfail).
 * Storage never changes: every mode is kept as obtained / max marks; the mode decides how teachers enter and what is shown.
 */
final class Grading
{
    /** Short text of one course result for lists and the transcript. @param array<string, mixed>|null $r ResultCalculator::course() */
    public static function cell(?array $r, string $mode): string
    {
        if ($r === null) {
            return '-';
        }

        $n = static fn (float $v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');

        return match ($mode) {
            'percent' => $n((float) $r['percent']).'%',
            'letter' => (string) $r['grade'],
            'gpa' => number_format((float) $r['gpa'], 2).' ('.$r['grade'].')',
            'passfail' => $r['passed'] ? 'Pass' : 'Fail',
            default => $n((float) $r['obtained']).' / '.$n((float) $r['max']),
        };
    }

    /**
     * Programme grade and percentage as they are printed in this mode.
     *
     * @param  array{grade: ?string, percent: ?float, gpa?: ?float, passed: ?bool}  $program  ResultCalculator::program()
     * @return array{grade: ?string, percent: ?float}
     */
    public static function shapeProgram(array $program, string $mode): array
    {
        return match ($mode) {
            'percent' => ['grade' => null, 'percent' => $program['percent']],
            'letter' => ['grade' => $program['grade'], 'percent' => null],
            'gpa' => ['grade' => $program['gpa'] === null ? null : 'GPA '.number_format((float) $program['gpa'], 2), 'percent' => null],
            'passfail' => ['grade' => $program['passed'] === null ? null : ($program['passed'] ? 'Pass' : 'Fail'), 'percent' => null],
            default => ['grade' => $program['grade'], 'percent' => $program['percent']],
        };
    }

    /** Which result columns a mode prints in the per-course table of a certificate. @return array<string, bool> */
    public static function columns(string $mode): array
    {
        return match ($mode) {
            'percent' => ['obtained' => false, 'percent' => true, 'grade' => false],
            'letter', 'gpa' => ['obtained' => false, 'percent' => false, 'grade' => true],
            'passfail' => ['obtained' => false, 'percent' => false, 'grade' => false],
            default => ['obtained' => true, 'percent' => true, 'grade' => true],
        };
    }
}
