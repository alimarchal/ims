<?php

namespace App\Services\Fees;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Picks the fee rate in force for a fee head on a date: the MOST SPECIFIC row whose period contains the date.
 *
 * Candidate rows match the fee type and, for every key column, either the requested value or NULL (= "any").
 * Ranking (first wins): course-specific > program-specific > global, then pace-specific > any pace,
 * then branch override > all branches. Effective ranges of one key never overlap (database EXCLUDE constraint),
 * so the ranking is total and the answer deterministic. One indexed query per call (memoised per instance).
 *
 *     $rate = app(FeeRateResolver::class)->resolve($tuition, $course, $program, $pace, $branch, '2027-01-15');
 *     $rate?->amount; // "3000.00"
 */
class FeeRateResolver
{
    /** @var array<string, FeeRate|null> */
    private array $memo = [];

    public function resolve(
        FeeType|string $feeType,
        Course|string|null $course,
        Program|string|null $program,
        PacePlan|string|null $pace,
        Branch|string|null $branch,
        CarbonInterface|string $asOf,
    ): ?FeeRate {
        $date = $asOf instanceof CarbonInterface ? $asOf->toDateString() : CarbonImmutable::parse($asOf)->toDateString();
        $ids = [self::id($feeType), self::id($course), self::id($program), self::id($pace), self::id($branch)];
        $key = implode('|', array_map(fn ($v) => $v ?? '-', $ids)).'|'.$date;

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        [$feeTypeId, $courseId, $programId, $paceId, $branchId] = $ids;

        $rate = FeeRate::query()
            ->where('fee_type_id', $feeTypeId)
            ->where(fn ($q) => $courseId === null ? $q->whereNull('course_id') : $q->whereNull('course_id')->orWhere('course_id', $courseId))
            ->where(fn ($q) => $programId === null ? $q->whereNull('program_id') : $q->whereNull('program_id')->orWhere('program_id', $programId))
            ->where(fn ($q) => $paceId === null ? $q->whereNull('pace_plan_id') : $q->whereNull('pace_plan_id')->orWhere('pace_plan_id', $paceId))
            ->where(fn ($q) => $branchId === null ? $q->whereNull('branch_id') : $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->effectiveOn($date)
            ->orderByRaw('(course_id IS NOT NULL) DESC, (program_id IS NOT NULL) DESC, (pace_plan_id IS NOT NULL) DESC, (branch_id IS NOT NULL) DESC')
            ->first();

        return $this->memo[$key] = $rate;
    }

    /** Same as resolve() but a missing rate is a business error shown to the user. */
    public function resolveOrFail(
        FeeType|string $feeType,
        Course|string|null $course,
        Program|string|null $program,
        PacePlan|string|null $pace,
        Branch|string|null $branch,
        CarbonInterface|string $asOf,
    ): FeeRate {
        return $this->resolve($feeType, $course, $program, $pace, $branch, $asOf)
            ?? throw new RuleViolation('fee_rate_missing', __('No fee rate is defined for this fee on :date. Add one in Fees > Rates.', [
                'date' => $asOf instanceof CarbonInterface ? $asOf->toDateString() : $asOf,
            ]), ['fee_type_id' => self::id($feeType)]);
    }

    /** Forget memoised answers (after a rate change in the same request). */
    public function flush(): void
    {
        $this->memo = [];
    }

    private static function id(mixed $value): ?string
    {
        return $value === null ? null : (is_string($value) ? $value : (string) $value->getKey());
    }
}
