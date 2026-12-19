<?php

namespace App\Services\Catalog;

use App\Exceptions\RuleViolation;
use App\Models\Fee\FeeRate;
use App\Models\Fee\LateFeeRule;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Fees\FeeRateResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Effective-dated fee changes. A rate is NEVER edited to change a price: the rate in force on the new date is closed the day
 * before and the new one starts that day (one transaction), so "what did course X cost on date D" always has one answer.
 * The database EXCLUDE constraint is the final guard; its failure is turned into a friendly rule violation.
 */
class FeeRateService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $key  fee_type_id, course_id, program_id, pace_plan_id, branch_id (null = any / all)
     */
    public function add(array $key, string $amount, string $effectiveFrom, ?string $effectiveTo, ?string $reason, ?User $actor = null): FeeRate
    {
        $key = RateKey::normalise($key);
        $from = CarbonImmutable::parse($effectiveFrom)->startOfDay();
        $to = $effectiveTo !== null && $effectiveTo !== '' ? CarbonImmutable::parse($effectiveTo)->startOfDay() : null;

        if ($to !== null && $to->lt($from)) {
            throw new RuleViolation('fee_rate_period', __('The end date cannot be before the start date.'));
        }
        if ($key['course_id'] !== null && $key['program_id'] !== null) {
            throw new RuleViolation('fee_rate_scope', __('A rate belongs to a course or to a program, not both.'));
        }

        $rate = $this->guard(function () use ($key, $amount, $from, $to, $reason, $actor) {
            return DB::transaction(function () use ($key, $amount, $from, $to, $reason, $actor) {
                $history = RateKey::constrain(FeeRate::query(), $key)->orderBy('effective_from')->lockForUpdate()->get();

                $covering = $history->first(fn (FeeRate $r) => $r->effective_from->lte($from) && ($r->effective_to === null || $r->effective_to->gte($from)));
                $next = $history->first(fn (FeeRate $r) => $r->effective_from->gt($from));

                if ($covering !== null) {
                    if ($covering->effective_from->equalTo($from)) {
                        throw new RuleViolation('fee_rate_same_start', __('A rate already starts on :date. Choose another date, or edit that rate while it is not used yet.', ['date' => $from->format('d-M-Y')]));
                    }
                    // the new rate inherits the end of the one it interrupts, the interrupted one stops the day before
                    $newTo = $to ?? $covering->effective_to;
                    $covering->forceFill(['effective_to' => $from->subDay()->toDateString()])->save();
                } else {
                    // a gap: run until the day before the next scheduled rate
                    $newTo = $to ?? $next?->effective_from->subDay();
                }

                $rate = new FeeRate;
                $rate->fill([
                    'fee_type_id' => $key['fee_type_id'], 'course_id' => $key['course_id'], 'program_id' => $key['program_id'],
                    'pace_plan_id' => $key['pace_plan_id'], 'branch_id' => $key['branch_id'], 'amount' => $amount,
                    'effective_from' => $from->toDateString(), 'effective_to' => $newTo?->toDateString(), 'reason' => $reason,
                ]);
                $rate->forceFill(['created_by' => $actor?->getKey()])->save();

                $this->audit->log('fee_rate.added', $rate, ['key' => $key, 'amount' => $amount, 'effective_from' => $from->toDateString(),
                    'closed_previous' => $covering?->id, 'reason' => $reason]);

                return $rate;
            });
        });

        app(FeeRateResolver::class)->flush();

        return $rate;
    }

    /** Change the amount / note of a rate that no invoice has used yet (a typing mistake). Used rates are history. */
    public function correct(FeeRate $rate, string $amount, ?string $reason): FeeRate
    {
        if ($this->isUsed($rate)) {
            throw new RuleViolation('fee_rate_in_use', __('This rate was already used on invoices, so it is history and cannot be changed. Add a new rate with a new start date instead.'));
        }

        $old = $rate->amount;
        $rate->forceFill(['amount' => $amount, 'reason' => $reason])->save();
        $this->audit->log('fee_rate.corrected', $rate, ['old' => $old, 'new' => $amount]);
        app(FeeRateResolver::class)->flush();

        return $rate;
    }

    /** Remove a SCHEDULED (future) rate nobody used and reopen the rate before it. */
    public function remove(FeeRate $rate): void
    {
        if ($rate->effective_from->lte(today())) {
            throw new RuleViolation('fee_rate_started', __('Only a rate that has not started yet can be removed. Add a new rate to change today\'s fee.'));
        }
        if ($this->isUsed($rate)) {
            throw new RuleViolation('fee_rate_in_use', __('This rate was already used, so it cannot be removed.'));
        }

        DB::transaction(function () use ($rate) {
            $key = RateKey::of($rate);
            $previous = RateKey::constrain(FeeRate::query(), $rate->only(RateKey::COLUMNS))
                ->where('effective_to', $rate->effective_from->subDay()->toDateString())->lockForUpdate()->first();
            $until = $rate->effective_to;

            $rate->delete();
            $previous?->forceFill(['effective_to' => $until?->toDateString()])->save();
            $this->audit->log('fee_rate.removed', $rate, ['key' => $key, 'amount' => $rate->amount, 'effective_from' => $rate->effective_from->toDateString()]);
        });
        app(FeeRateResolver::class)->flush();
    }

    public function isUsed(FeeRate $rate): bool
    {
        $id = $rate->getKey();

        return DB::table('invoice_lines')->where('company_id', $rate->company_id)->where('fee_rate_id', $id)->exists()
            || DB::table('fee_revision_rates')->where('company_id', $rate->company_id)->where(fn ($q) => $q->where('previous_rate_id', $id)->orWhere('new_rate_id', $id))->exists();
    }

    /** New late-fee rule from a date: the rule in force for the same branch scope is closed the day before. */
    public function addLateFeeRule(array $data, ?User $actor = null): LateFeeRule
    {
        $from = CarbonImmutable::parse($data['effective_from'])->startOfDay();
        $branchId = $data['branch_id'] ?? null;

        $rule = $this->guard(fn () => DB::transaction(function () use ($data, $from, $branchId, $actor) {
            $history = LateFeeRule::query()->when($branchId, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
                ->orderBy('effective_from')->lockForUpdate()->get();
            $covering = $history->first(fn (LateFeeRule $r) => $r->effective_from->lte($from) && ($r->effective_to === null || $r->effective_to->gte($from)));
            $next = $history->first(fn (LateFeeRule $r) => $r->effective_from->gt($from));

            if ($covering !== null) {
                if ($covering->effective_from->equalTo($from)) {
                    throw new RuleViolation('late_fee_same_start', __('A late-fee rule already starts on :date.', ['date' => $from->format('d-M-Y')]));
                }
                $newTo = $covering->effective_to;
                $covering->forceFill(['effective_to' => $from->subDay()->toDateString()])->save();
            } else {
                $newTo = $next?->effective_from->subDay();
            }

            $rule = new LateFeeRule;
            $rule->fill([
                'branch_id' => $branchId, 'fee_type_id' => $data['fee_type_id'], 'grace_days' => $data['grace_days'], 'type' => $data['type'],
                'value' => $data['value'], 'cap' => $data['cap'] ?? null, 'effective_from' => $from->toDateString(), 'effective_to' => $newTo?->toDateString(),
            ]);
            $rule->forceFill(['created_by' => $actor?->getKey()])->save();
            $this->audit->log('late_fee_rule.added', $rule, ['type' => $data['type'], 'value' => $data['value'], 'effective_from' => $from->toDateString()]);

            return $rule;
        }));

        return $rule;
    }

    /** Run a write and turn the exclusion-constraint failure (23P01) into the friendly modal. */
    private function guard(callable $write): mixed
    {
        try {
            return $write();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? $e->getCode()) === '23P01' || str_contains($e->getMessage(), '_no_overlap')) {
                throw new RuleViolation('fee_rate_overlap', __('Another rate already covers part of this period for the same fee. Dates of one fee never overlap: pick a start date after the previous rate, or leave the end date empty.'));
            }
            throw $e;
        }
    }
}
