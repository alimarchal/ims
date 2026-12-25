<?php

namespace App\Services\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Payroll\PayrollRun;
use Illuminate\Support\Facades\DB;

/**
 * The people paid from one fee can never get more than the whole fee. Teachers of a class share it by weight, so they stay within 100 %
 * by themselves; a share of a particular student given to somebody who does not teach that class comes on top and is checked here:
 * when the pay setup is typed (warning) and saved (refused), and once more when a payroll is approved (the class may have changed).
 */
final class ShareTotals
{
    /**
     * Course runs whose fee would be shared for more than 100 % on $date or on a later start date of a share rule.
     *
     * @param  ?string  $profileId  look only at students this person is paid for (null = every student with an own rule)
     * @return list<array{student: string, course: string, percent: string}>
     */
    public static function over(string $companyId, RuleBook $book, string $date, ?string $profileId = null): array
    {
        $picks = $book->picks();
        if ($picks === []) {
            return [];
        }
        $calc = new ShareCalculator;
        $items = DB::table('enrollment_items as ei')->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')->join('students as s', 's.id', '=', 'e.student_id')
            ->join('courses as c', 'c.id', '=', 'ei.course_id')
            ->where('ei.company_id', $companyId)->whereIn('e.student_id', array_keys($picks))->where('ei.status', '<>', 'skipped')
            ->orderBy('s.first_name')->orderBy('ei.sequence')
            ->get(['ei.id', 'ei.course_id', 'ei.enrollment_id', 'e.program_id', 'e.branch_id', 'e.student_id', 's.first_name', 's.last_name', 'c.name as course']);
        $calc->loadTeachers($companyId, $items->pluck('id')->all());
        $active = DB::table('payroll_profiles')->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereNotNull('left_on'))->pluck('id')->flip();
        $dates = [$date, ...$book->shareStartsAfter($date)];
        $out = [];

        foreach ($items as $i) {
            $teachers = $calc->teachersOf($companyId, $i->id);
            $weight = array_sum(array_column($teachers, 'weight'));
            $own = array_column($teachers, 'profile');
            $outside = array_unique(array_column(array_filter($picks[$i->student_id], fn (array $p) => ! in_array($p['profile'], $own, true) && $active->has($p['profile'])
                && in_array($p['enrollment'], [null, $i->enrollment_id], true)), 'profile'));
            if ($outside === [] || ($profileId !== null && ! in_array($profileId, [...$own, ...$outside], true))) {
                continue;
            }
            $worst = 0;
            foreach ($dates as $day) {
                $pct = fn (string $p, bool $only) => Paisa::pct($book->scoped($p, 'fee_share', $i->branch_id, $i->course_id, $i->program_id, $day, $i->student_id, $i->enrollment_id, $only)->percent ?? '0');
                $sum = 0;
                foreach ($teachers as $t) {
                    $sum += $t['profile'] === null || $weight === 0 ? 0 : intdiv($pct($t['profile'], false) * $t['weight'], $weight);
                }
                foreach ($outside as $p) {
                    $sum += $pct($p, true);
                }
                $worst = max($worst, $sum);
            }
            if ($worst > 10000) {
                $out[] = ['student' => trim($i->first_name.' '.$i->last_name), 'course' => $i->course, 'percent' => rtrim(rtrim(Paisa::money($worst), '0'), '.')];
            }
        }

        return $out;
    }

    /** The first fee of this payroll that would be paid out for more than 100 %, everybody paid for it so far included. @return ?array{student: string, course: string, percent: string} */
    public static function overInRun(PayrollRun $run): ?array
    {
        // piece = source_key without ":<profile uuid>": the piece of money; its size = a person's part / their newest weight (a part may be what others left)
        $piece = 'substr(source_key, 1, length(source_key) - 37)';
        $r = DB::selectOne("SELECT MAX(t.student) AS student, MAX(t.course) AS course, ROUND(SUM(t.share) * 100 / MAX(t.fee / t.weight), 2) AS percent
            FROM (SELECT b.piece, b.profile_id, MAX(TRIM(concat_ws(' ', s.first_name, s.last_name))) AS student, MAX(c.name) AS course,
                         SUM(b.fee_amount) AS fee, SUM(b.share_amount) AS share, MAX(CASE WHEN b.newest = 1 THEN b.weight_share END) AS weight
                  FROM (SELECT {$piece} AS piece, profile_id, student_id, course_id, fee_amount, share_amount, weight_share,
                               row_number() OVER (PARTITION BY source_key, profile_id ORDER BY created_at DESC, id DESC) AS newest
                        FROM payroll_share_basis
                        WHERE company_id = ? AND branch_id = ? AND NOT left_out AND (counted OR run_id = ?)
                          AND invoice_line_id IN (SELECT invoice_line_id FROM payroll_share_basis WHERE run_id = ? AND NOT left_out AND fee_amount > 0)
                          AND {$piece} IN (SELECT {$piece} FROM payroll_share_basis WHERE run_id = ? AND NOT left_out AND fee_amount > 0)) b
                  LEFT JOIN students s ON s.id = b.student_id LEFT JOIN courses c ON c.id = b.course_id
                  GROUP BY b.piece, b.profile_id HAVING SUM(b.fee_amount) > 0) t
            GROUP BY t.piece HAVING SUM(t.share) > MAX(t.fee / t.weight) * 1.0005 + 0.05 LIMIT 1", [$run->company_id, $run->branch_id, $run->id, $run->id, $run->id]);

        return $r === null ? null : ['student' => (string) $r->student, 'course' => (string) $r->course, 'percent' => rtrim(rtrim((string) $r->percent, '0'), '.')];
    }

    /** @param array{student: string, course: string, percent: string} $over */
    public static function violation(array $over): RuleViolation
    {
        return new RuleViolation('payroll_share_over', self::message($over));
    }

    /** @param array{student: string, course: string, percent: string} $over */
    public static function message(array $over): string
    {
        return __('The shares of :s (:c) add up to :p% of the fee. All teachers together can get 100% at most.', ['s' => $over['student'], 'c' => $over['course'], 'p' => $over['percent']]);
    }
}
