<?php

namespace App\Services\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Payroll\PayrollAdvance;
use App\Models\Payroll\PayrollItemWeight;
use App\Models\Payroll\PayrollLeave;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRule;
use App\Models\Payroll\PayrollSecurityEntry;
use App\Models\Payroll\TeacherAbsence;
use App\Models\User;
use App\Services\Accounting\AccountingBridge;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * People and their pay inputs: profiles, effective-dated rules (a new rule closes the open one of the same key the day before,
 * like fee rates), absences, advances / loans, security refunds and the teacher split of shared classes.
 */
final class PayrollStaffService
{
    public function __construct(private readonly CurrentTenant $tenant, private readonly AccountingBridge $ledger, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function saveProfile(?PayrollProfile $profile, array $data, string $branchId, ?User $actor): PayrollProfile
    {
        return $this->tenant->runAs($this->tenant->companyId(), $profile?->branch_id ?? $branchId, function () use ($profile, $data, $branchId, $actor) {
            $p = $profile ?? new PayrollProfile;
            if (! empty($data['user_id'])) {
                $user = User::query()->forCompany($this->tenant->companyId())->whereKey($data['user_id'])->first()
                    ?? throw new RuleViolation('payroll_user', __('Choose a staff member of this institute.'));
                $data['name'] = $data['name'] ?: $user->name;
            }
            $p->fill($data);
            if ($profile === null) {
                $p->forceFill(['branch_id' => $branchId, 'created_by' => $actor?->id]);
            }

            try {
                $p->save();
            } catch (QueryException $e) {
                if (str_contains($e->getMessage(), 'payroll_profiles_user_uq')) {
                    throw new RuleViolation('payroll_profile_exists', __('This staff member already has a payroll profile.'));
                }
                throw $e;
            }
            $this->audit->log($profile ? 'payroll.profile_updated' : 'payroll.profile_created', $p, ['name' => $p->name]);

            return $p;
        });
    }

    /**
     * Add a rule from a date. The open rule of the same key that started earlier is closed the day before; a rule that starts on or
     * after the new date for the same key is refused (overlap).
     *
     * @param  array<string, mixed>  $data
     */
    public function addRule(PayrollProfile $profile, array $data, ?User $actor): PayrollRule
    {
        return DB::transaction(function () use ($profile, $data, $actor) {
            $from = (string) $data['effective_from'];
            $key = fn ($q) => $q->where('profile_id', $profile->id)->where('kind', $data['kind'])
                ->where(fn ($w) => ($data['branch_id'] ?? null) ? $w->where('branch_id', $data['branch_id']) : $w->whereNull('branch_id'))
                ->where(fn ($w) => ($data['course_id'] ?? null) ? $w->where('course_id', $data['course_id']) : $w->whereNull('course_id'))
                ->where(fn ($w) => ($data['program_id'] ?? null) ? $w->where('program_id', $data['program_id']) : $w->whereNull('program_id'))
                ->where(fn ($w) => ($data['student_id'] ?? null) ? $w->where('student_id', $data['student_id']) : $w->whereNull('student_id'))
                ->where(fn ($w) => ($data['enrollment_id'] ?? null) ? $w->where('enrollment_id', $data['enrollment_id']) : $w->whereNull('enrollment_id'))
                ->where(fn ($w) => ($data['label'] ?? null) ? $w->where('label', $data['label']) : $w->whereNull('label'));

            $open = PayrollRule::query()->where($key)->where('effective_from', '<', $from)
                ->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>=', $from))->lockForUpdate()->first();
            if ($open !== null) {
                $open->forceFill(['effective_to' => CarbonImmutable::parse($from)->subDay()->toDateString()])->save();
            }
            if (PayrollRule::query()->where($key)->where('effective_from', '>=', $from)->exists()) {
                throw new RuleViolation('payroll_rule_overlap', __('A rule of this kind already starts on or after :d. End or delete it first.', ['d' => CarbonImmutable::parse($from)->format('d-M-Y')]));
            }

            $rule = new PayrollRule(['profile_id' => $profile->id] + $data);
            $rule->forceFill(['created_by' => $actor?->id])->save();
            $this->audit->log('payroll.rule_added', $profile, ['kind' => $rule->kind, 'amount' => $rule->amount, 'percent' => $rule->percent, 'from' => $from,
                'closed_previous' => $open?->id, 'reason' => $data['reason'] ?? null]);

            return $rule;
        });
    }

    /** Did an approved payroll use this rule? Then its values and start are history. */
    public static function ruleUsed(string $ruleId): bool
    {
        return DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')->join('payroll_runs as r', 'r.id', '=', 'l.run_id')
            ->where('it.rule_id', $ruleId)->where('r.status', '<>', 'draft')->exists()
            || DB::table('payroll_share_basis')->where('rule_id', $ruleId)->where('counted', true)->exists();
    }

    /** End a rule on a date (or delete it when it never applied: ends before it starts and no posted payroll used it). */
    public function endRule(PayrollRule $rule, string $on): void
    {
        DB::transaction(function () use ($rule, $on) {
            $used = self::ruleUsed((string) $rule->id);
            if ($on < $rule->effective_from->toDateString()) {
                if ($used) {
                    throw new RuleViolation('payroll_rule_used', __('This rule was used by an approved payroll: end it on a later date instead.'));
                }
                $this->audit->log('payroll.rule_deleted', null, ['rule' => $rule->id, 'kind' => $rule->kind]);
                $rule->delete();

                return;
            }
            $rule->forceFill(['effective_to' => $on])->save();
            $this->audit->log('payroll.rule_ended', null, ['rule' => $rule->id, 'kind' => $rule->kind, 'to' => $on]);
        });
    }

    /** @param array<string, mixed> $data */
    public function saveAbsence(PayrollProfile $profile, array $data, ?User $actor): TeacherAbsence
    {
        return $this->tenant->runAs($this->tenant->companyId(), $profile->branch_id, fn () => DB::transaction(function () use ($profile, $data, $actor) {
            Sql::lock('payroll:'.$profile->branch_id);
            $this->assertOpen($profile->branch_id, $profile->id, (string) $data['absent_on'], (string) $data['absent_on']);
            $away = PayrollLeave::query()->where('profile_id', $profile->id)->where('starts_on', '<=', $data['absent_on'])->where('ends_on', '>=', $data['absent_on'])->first();
            if ($away !== null) {
                throw new RuleViolation('payroll_leave_overlap', __('An absence from :a to :b is entered already. Remove it first.', ['a' => $away->starts_on->format('d-M-Y'), 'b' => $away->ends_on->format('d-M-Y')]));
            }
            $a = TeacherAbsence::query()->where('profile_id', $profile->id)->where('absent_on', $data['absent_on'])->first() ?? new TeacherAbsence;
            $a->fill(['profile_id' => $profile->id] + $data);
            $a->forceFill(['created_by' => $a->created_by ?? $actor?->id])->save();
            $this->audit->log('payroll.absence_saved', $profile, ['date' => $data['absent_on'], 'kind' => $data['kind'], 'paid' => $data['is_paid'] ?? false]);

            return $a;
        }));
    }

    public function deleteAbsence(TeacherAbsence $absence): void
    {
        DB::transaction(function () use ($absence) {
            Sql::lock('payroll:'.$absence->branch_id);
            $this->assertOpen($absence->branch_id, $absence->profile_id, $absence->absent_on->toDateString(), $absence->absent_on->toDateString());
            $absence->delete();
        });
    }

    /** @param array{profile_id: string, kind: string, amount: string, instalment: string, given_on: string, method: string, reason?: ?string} $data */
    public function giveAdvance(PayrollProfile $profile, array $data, User $actor): PayrollAdvance
    {
        return $this->tenant->runAs($this->tenant->companyId(), $profile->branch_id, fn () => DB::transaction(function () use ($profile, $data, $actor) {
            $a = new PayrollAdvance(['profile_id' => $profile->id] + $data);
            $a->forceFill(['branch_id' => $profile->branch_id, 'created_by' => $actor->id])->save();
            $cents = Paisa::of($a->amount);
            $entry = $this->ledger->payrollEntry($profile->company_id, $profile->branch_id, 'adv:'.$a->id, 'PV', $a->method, $a->given_on->toDateString(),
                ucfirst($a->kind).' to '.$profile->name.($a->reason ? ': '.$a->reason : ''), [
                    ['role' => 'advances', 'cents' => $cents, 'description' => ucfirst($a->kind).': '.$profile->name],
                    ['role' => 'money', 'cents' => -$cents, 'description' => ucfirst($a->kind).': '.$profile->name],
                ]);
            $a->forceFill(['journal_entry_id' => $entry['id'], 'voucher_number' => $entry['number']])->save();
            $this->audit->log('payroll.advance_given', $profile, ['amount' => (string) $a->amount, 'voucher' => $entry['number']]);

            return $a;
        }));
    }

    public function voidAdvance(PayrollAdvance $advance, string $reason): void
    {
        $this->tenant->runAs($advance->company_id, $advance->branch_id, fn () => DB::transaction(function () use ($advance, $reason) {
            Sql::lock('payroll:'.$advance->branch_id);
            $a = PayrollAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            if ($a->status === 'void') {
                return;
            }
            if (DB::table('payroll_run_items')->where('advance_id', $a->id)->exists()) {
                throw new RuleViolation('payroll_advance_used', __('A payroll already recovers this advance: remove it from that payroll first.'));
            }
            if ($a->journal_entry_id !== null) {
                $this->ledger->reversePayrollEntry($a->company_id, $a->branch_id, (int) $a->journal_entry_id, $reason);
            }
            $a->forceFill(['status' => 'void', 'voided_at' => now()])->save();
            $this->audit->log('payroll.advance_voided', $a, ['reason' => $reason]);
        }));
    }

    /** Pay back (part of) the security deposit held in a branch, e.g. when the teacher leaves. */
    public function refundSecurity(PayrollProfile $profile, string $branchId, string $amount, string $method, string $date, ?string $note, User $actor): PayrollSecurityEntry
    {
        return $this->tenant->runAs($profile->company_id, $branchId, fn () => DB::transaction(function () use ($profile, $branchId, $amount, $method, $date, $note, $actor) {
            Sql::lock('payroll:'.$branchId);
            $cents = Paisa::of($amount);
            $held = SecurityLedger::balanceCents($profile->company_id, $profile->id, $branchId);
            if ($cents <= 0 || $cents > $held) {
                throw new RuleViolation('payroll_refund_amount', __('Enter an amount up to the deposit held (Rs :b).', ['b' => number_format($held / 100, 2)]));
            }
            $e = new PayrollSecurityEntry(['profile_id' => $profile->id, 'kind' => 'refund', 'amount' => Paisa::money($cents), 'entry_on' => $date, 'method' => $method, 'note' => $note]);
            $e->forceFill(['created_by' => $actor->id])->save();
            $entry = $this->ledger->payrollEntry($profile->company_id, $branchId, 'sec:'.$e->id, 'PV', $method, $date, 'Security deposit refunded: '.$profile->name, [
                ['role' => 'security', 'cents' => $cents, 'description' => 'Security deposit refunded: '.$profile->name],
                ['role' => 'money', 'cents' => -$cents, 'description' => 'Security deposit refunded: '.$profile->name],
            ]);
            $e->forceFill(['journal_entry_id' => $entry['id'], 'voucher_number' => $entry['number']])->save();
            $this->audit->log('payroll.security_refunded', $profile, ['amount' => Paisa::money($cents), 'voucher' => $entry['number']]);

            return $e;
        }));
    }

    /** Teacher weights of one course run (only its own teachers). @param array<int, int> $weights user id => weight */
    public function saveWeights(string $itemId, array $weights): void
    {
        $companyId = $this->tenant->companyId();
        $teachers = (new ShareCalculator)->teachersOf($companyId, $itemId);
        DB::transaction(function () use ($itemId, $weights, $teachers) {
            foreach ($weights as $userId => $w) {
                if (! array_key_exists((int) $userId, $teachers)) {
                    throw new RuleViolation('payroll_weight_teacher', __('That teacher does not teach this class.'));
                }
                PayrollItemWeight::query()->updateOrCreate(['enrollment_item_id' => $itemId, 'teacher_id' => (int) $userId], ['weight' => max(0, min(100, (int) $w))]);
            }
            $this->audit->log('payroll.weights_saved', null, ['item' => $itemId, 'weights' => $weights]);
        });
    }

    /** Days of an approved payroll that pays this person (the branch's, or their own approved alone) can no longer change. */
    private function assertOpen(string $branchId, string $profileId, string $from, string $to): void
    {
        $r = DB::table('payroll_runs')->where('branch_id', $branchId)->where('status', '<>', 'draft')->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)
            ->where(fn ($q) => $q->whereNull('only_profile_id')->orWhere('only_profile_id', $profileId))->orderByDesc('starts_on')->first(['starts_on', 'ends_on']);
        if ($r !== null) {
            throw new RuleViolation('payroll_month_closed', __('The payroll of :m is approved: undo it first to change absences.', ['m' => PayPeriod::title($r->starts_on, $r->ends_on)]));
        }
    }

    /**
     * Absence from one day to another. Single days inside it stay on file but are not cut again (PayrollCalculator).
     *
     * @param  array{starts_on: string, ends_on: string, pay: string, amount?: ?string, cut_share?: bool, reason?: ?string}  $data
     */
    public function saveLeave(PayrollProfile $profile, array $data, ?User $actor): PayrollLeave
    {
        return $this->tenant->runAs($this->tenant->companyId(), $profile->branch_id, fn () => DB::transaction(function () use ($profile, $data, $actor) {
            // the lock of the payroll: an approval cannot slip between the check and the write
            Sql::lock('payroll:'.$profile->branch_id);
            $this->assertOpen($profile->branch_id, $profile->id, $data['starts_on'], $data['ends_on']);
            $other = PayrollLeave::query()->where('profile_id', $profile->id)->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->first();
            if ($other !== null) {
                throw new RuleViolation('payroll_leave_overlap', __('An absence from :a to :b is entered already. Remove it first.', ['a' => $other->starts_on->format('d-M-Y'), 'b' => $other->ends_on->format('d-M-Y')]));
            }
            $l = new PayrollLeave(['profile_id' => $profile->id, 'amount' => $data['pay'] === 'custom' ? $data['amount'] : null,
                'cut_share' => ($data['cut_share'] ?? false) && in_array($data['pay'], ['unpaid', 'half'], true)] + $data);
            $l->forceFill(['created_by' => $actor?->id])->save();
            $this->audit->log('payroll.leave_saved', $profile, ['from' => $data['starts_on'], 'to' => $data['ends_on'], 'pay' => $data['pay'], 'amount' => $l->amount, 'fee_share' => $l->cut_share, 'reason' => $l->reason]);

            return $l;
        }));
    }

    public function deleteLeave(PayrollLeave $leave): void
    {
        DB::transaction(function () use ($leave) {
            Sql::lock('payroll:'.$leave->branch_id);
            $this->assertOpen($leave->branch_id, $leave->profile_id, $leave->starts_on->toDateString(), $leave->ends_on->toDateString());
            $this->audit->log('payroll.leave_removed', PayrollProfile::query()->find($leave->profile_id), ['from' => $leave->starts_on->toDateString(), 'to' => $leave->ends_on->toDateString(), 'pay' => $leave->pay]);
            $leave->delete();
        });
    }
}
