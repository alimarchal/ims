<?php

namespace Tests\Feature\Schema;

use App\Exceptions\RuleViolation;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;
use App\Services\Fees\FeeRateResolver;
use Illuminate\Support\Facades\DB;

class FeeRateResolverTest extends SchemaTestCase
{
    private function rate(array $attributes): FeeRate
    {
        $rate = new FeeRate;
        $rate->forceFill($attributes)->save();

        return $rate;
    }

    public function test_most_specific_rate_wins_course_over_program_over_pace_over_branch(): void
    {
        $i = $this->institute();
        $c = $i['company']->id;
        $branchB = $this->branch($i['company'], 'B2');

        $this->as($i['company'], null, function () use ($c, $i, $branchB) {
            $type = new FeeType;
            $type->forceFill(['code' => 'lab_fee', 'name' => 'Lab fee', 'kind' => 'other'])->save();
            $course = $this->idOf('courses', $c, 'WORD');
            $program = $this->idOf('programs', $c, 'DIT');
            $fast = $this->idOf('pace_plans', $c, 'fast_track');

            $global = $this->rate(['fee_type_id' => $type->id, 'amount' => 1000, 'effective_from' => '2026-01-01']);
            $branch = $this->rate(['fee_type_id' => $type->id, 'branch_id' => $branchB->id, 'amount' => 900, 'effective_from' => '2026-01-01']);
            $pace = $this->rate(['fee_type_id' => $type->id, 'pace_plan_id' => $fast, 'amount' => 1100, 'effective_from' => '2026-01-01']);
            $prog = $this->rate(['fee_type_id' => $type->id, 'program_id' => $program, 'amount' => 1200, 'effective_from' => '2026-01-01']);
            $crs = $this->rate(['fee_type_id' => $type->id, 'course_id' => $course, 'amount' => 1300, 'effective_from' => '2026-01-01']);

            $r = new FeeRateResolver;
            $on = '2026-05-01';
            $this->assertSame($global->id, $r->resolve($type, null, null, null, $i['branch'], $on)->id);
            $this->assertSame($branch->id, $r->resolve($type, null, null, null, $branchB, $on)->id, 'branch override');
            $this->assertSame($pace->id, $r->resolve($type, null, null, $fast, $branchB, $on)->id, 'pace beats branch');
            $this->assertSame($prog->id, $r->resolve($type, null, $program, $fast, $branchB, $on)->id, 'program beats pace');
            $this->assertSame($crs->id, $r->resolve($type, $course, $program, $fast, $branchB, $on)->id, 'course beats program');
            // a rate for another course / program is never a candidate
            $this->assertSame($prog->id, $r->resolve($type, $this->idOf('courses', $c, 'PS'), $program, null, null, $on)->id);
            $this->assertSame('1000.00', $r->resolve($type, null, $this->idOf('programs', $c, 'CIT'), null, null, $on)->amount);
        });
    }

    public function test_rate_change_with_effective_dates_and_future_increase(): void
    {
        $i = $this->institute();
        $c = $i['company']->id;

        $this->as($i['company'], null, function () use ($c, $i) {
            $tuition = $this->idOf('fee_types', $c, 'tuition');
            $r = new FeeRateResolver;

            // seeded catalogue: 3000 until the day before the future increase, 3500 from then on
            $this->assertSame('3000.00', $r->resolve($tuition, null, null, null, $i['branch'], '2026-12-19')->amount);
            $this->assertSame('3000.00', $r->resolve($tuition, null, null, null, $i['branch'], '2027-01-31')->amount);
            $this->assertSame('3500.00', $r->resolve($tuition, null, null, null, $i['branch'], '2027-02-01')->amount);
            $this->assertNull($r->resolve($tuition, null, null, null, null, '2025-06-30'), 'nothing before the first rate');

            // change: close the open rate and start a new one the next day (one transaction)
            DB::transaction(function () use ($tuition) {
                $open = FeeRate::query()->where('fee_type_id', $tuition)->whereNull('course_id')->whereNull('program_id')
                    ->whereNull('pace_plan_id')->whereNull('branch_id')->whereNull('effective_to')->firstOrFail();
                $open->forceFill(['effective_to' => '2027-06-30'])->save();
                $this->rate(['fee_type_id' => $tuition, 'amount' => 4000, 'effective_from' => '2027-07-01', 'reason' => 'Annual revision']);
            });

            $r->flush();
            $this->assertSame('3500.00', $r->resolve($tuition, null, null, null, null, '2027-06-30')->amount);
            $this->assertSame('4000.00', $r->resolve($tuition, null, null, null, null, '2027-07-01')->amount);

            $this->expectException(RuleViolation::class);
            $r->resolveOrFail($tuition, null, null, null, null, '2020-01-01');
        });
    }

    public function test_database_rejects_overlapping_rates_for_the_same_key(): void
    {
        $i = $this->institute();
        $c = $i['company']->id;
        $branchB = $this->branch($i['company'], 'B2');

        $this->as($i['company'], null, function () use ($c, $branchB) {
            $tuition = $this->idOf('fee_types', $c, 'tuition');

            // overlaps the seeded open-ended 3500 rate (same key: global, any pace, all branches)
            $this->assertDbRejects('fee_rates_no_overlap', fn () => $this->rate(['fee_type_id' => $tuition, 'amount' => 3600, 'effective_from' => '2027-03-01']));
            // touching ranges are fine only when they do not share a day: effective_to is inclusive
            $this->assertDbRejects('fee_rates_no_overlap', fn () => $this->rate(['fee_type_id' => $tuition, 'amount' => 10, 'effective_from' => '2025-01-01', 'effective_to' => '2025-07-01']));
            $this->rate(['fee_type_id' => $tuition, 'amount' => 10, 'effective_from' => '2025-01-01', 'effective_to' => '2025-06-30']);

            // a different key (branch override) may cover the same dates
            $this->rate(['fee_type_id' => $tuition, 'branch_id' => $branchB->id, 'amount' => 2400, 'effective_from' => '2026-01-01']);
            $this->assertDbRejects('fee_rates_no_overlap', fn () => $this->rate(['fee_type_id' => $tuition, 'branch_id' => $branchB->id, 'amount' => 2450, 'effective_from' => '2026-06-01']));

            // course AND program on one row is not a valid scope; negative amounts are rejected
            $this->assertDbRejects('fee_rates_scope_chk', fn () => $this->rate(['fee_type_id' => $tuition, 'course_id' => $this->idOf('courses', $c, 'WORD'),
                'program_id' => $this->idOf('programs', $c, 'CIT'), 'amount' => 1, 'effective_from' => '2030-01-01']));
            $this->assertDbRejects('fee_rates_amount_check', fn () => $this->rate(['fee_type_id' => $tuition, 'course_id' => $this->idOf('courses', $c, 'WORD'),
                'amount' => -1, 'effective_from' => '2030-01-01']));
        });
    }

    public function test_exclusion_is_deferrable_so_a_change_can_insert_before_closing(): void
    {
        $i = $this->institute();
        $c = $i['company']->id;

        $this->as($i['company'], null, function () use ($c) {
            $exam = $this->idOf('fee_types', $c, 'exam');

            DB::transaction(function () use ($exam) {
                DB::statement('SET CONSTRAINTS fee_rates_no_overlap DEFERRED');
                $this->rate(['fee_type_id' => $exam, 'amount' => 600, 'effective_from' => '2027-01-01']);
                FeeRate::query()->where('fee_type_id', $exam)->where('amount', 500)->firstOrFail()->forceFill(['effective_to' => '2026-12-31'])->save();
                DB::statement('SET CONSTRAINTS fee_rates_no_overlap IMMEDIATE'); // checks now: must pass
            });

            $this->assertSame('600.00', (new FeeRateResolver)->resolve($exam, null, null, null, null, '2027-01-01')->amount);
        });
    }
}
