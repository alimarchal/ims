<?php

namespace App\Services\Payroll;

use Illuminate\Support\Facades\DB;

/**
 * The effective-dated pay rules of a set of people, loaded once per calculation. Scoped kinds (fee share, per class / hour /
 * student) pick the MOST SPECIFIC rule active on the date: course beats programme beats "any course", a branch rule beats an
 * all-branches rule (same idea as FeeRateResolver). A fee share rule for one student beats them all, one for a single enrolment of
 * the student beats that.
 */
final class RuleBook
{
    /** @var array<string, list<object>> profile_id => rules */
    private array $rules = [];

    /** @param list<string> $profileIds */
    public function __construct(private readonly string $companyId, array $profileIds)
    {
        if ($profileIds === []) {
            return;
        }

        $rows = DB::table('payroll_rules')->where('company_id', $companyId)->whereIn('profile_id', array_values(array_unique($profileIds)))
            ->orderBy('effective_from')->get();

        foreach ($rows as $r) {
            $this->rules[$r->profile_id][] = $r;
        }
    }

    /** A book over rules that are not saved (the live example of the pay setup screen). @param array<string, list<object>> $rules profile_id => rules */
    public static function of(array $rules): self
    {
        $book = new self('', []);
        $book->rules = $rules;

        return $book;
    }

    /** The same book with one person's rules replaced. @param list<object> $rules */
    public function with(string $profileId, array $rules): self
    {
        return self::of([$profileId => $rules] + $this->rules);
    }

    /** Fee share rules for particular students. @return array<string, list<array{profile: string, enrollment: ?string}>> student id => who */
    public function picks(): array
    {
        $out = [];
        foreach ($this->rules as $profileId => $rules) {
            foreach ($rules as $r) {
                if ($r->kind === 'fee_share' && ($r->student_id ?? null) !== null) {
                    $out[$r->student_id][] = ['profile' => (string) $profileId, 'enrollment' => $r->enrollment_id ?? null];
                }
            }
        }

        return $out;
    }

    /** Days after $date on which some fee share starts. @return list<string> */
    public function shareStartsAfter(string $date): array
    {
        $out = [];
        foreach ($this->rules as $rules) {
            foreach ($rules as $r) {
                if ($r->kind === 'fee_share' && $r->effective_from > $date) {
                    $out[$r->effective_from] = true;
                }
            }
        }

        return array_keys($out);
    }

    /**
     * Most specific scoped rule of $kind active on $date for a class of $course / $program in $branch (and the student / enrolment that
     * paid). $studentOnly = the person does not teach the class: only a rule for this very student counts.
     */
    public function scoped(string $profileId, string $kind, string $branchId, ?string $courseId, ?string $programId, string $date, ?string $studentId = null, ?string $enrollmentId = null, bool $studentOnly = false): ?object
    {
        $best = null;
        $bestScore = -1;

        foreach ($this->rules[$profileId] ?? [] as $r) {
            if ($r->kind !== $kind || ! self::activeOn($r, $date)) {
                continue;
            }
            if (($r->branch_id !== null && $r->branch_id !== $branchId)
                || ($r->course_id !== null && $r->course_id !== $courseId)
                || ($r->program_id !== null && $r->program_id !== $programId)
                || (($r->student_id ?? null) !== null && $r->student_id !== $studentId)
                || (($r->enrollment_id ?? null) !== null && $r->enrollment_id !== $enrollmentId)
                || ($studentOnly && ($r->student_id ?? null) === null)) {
                continue;
            }
            $score = (($r->enrollment_id ?? null) !== null ? 16 : 0) + (($r->student_id ?? null) !== null ? 8 : 0) + ($r->course_id !== null ? 4 : 0) + ($r->program_id !== null ? 2 : 0) + ($r->branch_id !== null ? 1 : 0);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$r, $score];
            }
        }

        return $best;
    }

    /** Rules of an unscoped kind overlapping [from, to]. @return list<object> */
    public function overlapping(string $profileId, string $kind, string $from, string $to): array
    {
        return array_values(array_filter($this->rules[$profileId] ?? [], fn ($r) => $r->kind === $kind
            && $r->effective_from <= $to && ($r->effective_to === null || $r->effective_to >= $from)));
    }

    /** The unscoped rule of $kind active on $date (latest start wins). */
    public function on(string $profileId, string $kind, string $date): ?object
    {
        $hit = null;
        foreach ($this->rules[$profileId] ?? [] as $r) {
            if ($r->kind === $kind && self::activeOn($r, $date)) {
                $hit = $r;
            }
        }

        return $hit;
    }

    /** Has the person any rule of these kinds at all (cheap pre-check)? @param list<string> $kinds */
    public function has(string $profileId, array $kinds): bool
    {
        foreach ($this->rules[$profileId] ?? [] as $r) {
            if (in_array($r->kind, $kinds, true)) {
                return true;
            }
        }

        return false;
    }

    private static function activeOn(object $r, string $date): bool
    {
        return $r->effective_from <= $date && ($r->effective_to === null || $r->effective_to >= $date);
    }
}
