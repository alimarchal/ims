<?php

namespace App\Services\Catalog;

use App\Models\Fee\FeeRate;
use Illuminate\Support\Collection;

/**
 * All fee rates in force on ONE date, resolved in memory with exactly the ranking of FeeRateResolver
 * (course > program > global, then pace-specific, then branch override). One query instead of one per lookup: used by the
 * price list and by the fee revision preview. Test: tests/Feature/Catalog/RateBookTest compares it with FeeRateResolver.
 */
final class RateBook
{
    /** @param Collection<int, FeeRate> $rates */
    private function __construct(private readonly Collection $rates) {}

    public static function forDate(string $date, ?string $branchId = null): self
    {
        $rates = FeeRate::query()
            ->effectiveOn($date)
            ->where(fn ($q) => $branchId === null ? $q->whereNull('branch_id') : $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->get();

        return new self($rates);
    }

    public function resolve(string $feeTypeId, ?string $courseId, ?string $programId, ?string $paceId): ?FeeRate
    {
        return $this->rates
            ->filter(fn (FeeRate $r) => $r->fee_type_id === $feeTypeId
                && ($r->course_id === null || $r->course_id === $courseId)
                && ($r->program_id === null || $r->program_id === $programId)
                && ($r->pace_plan_id === null || $r->pace_plan_id === $paceId))
            ->sortByDesc(fn (FeeRate $r) => ($r->course_id !== null ? 8 : 0) + ($r->program_id !== null ? 4 : 0) + ($r->pace_plan_id !== null ? 2 : 0) + ($r->branch_id !== null ? 1 : 0))
            ->first();
    }
}
