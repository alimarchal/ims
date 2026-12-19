<?php

namespace App\Services\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Branch;
use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Models\Payroll\PayrollRunLine;
use App\Models\Payroll\PayrollSecurityEntry;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Accounting\AccountingBridge;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\Notifier;
use App\Services\NumberSequenceService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Monthly payroll run of one branch: create (compute) -> adjust -> post (one journal entry through AccountingBridge) -> pay each
 * payslip (cash / bank voucher) ; a posted run with nothing paid can be unposted (entry reversed) and recalculated.
 * Runs are sequential per branch: the fee share window of a run starts the day after the previous run's month.
 */
final class PayrollRunService
{
    public function __construct(
        private readonly CurrentTenant $tenant,
        private readonly AccountingBridge $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Branch $branch, string $month, ?User $actor = null, ?string $notes = null): PayrollRun
    {
        $period = CarbonImmutable::parse($month.'-01')->startOfMonth();
        if ($period->gt(CarbonImmutable::now()->startOfMonth())) {
            throw new RuleViolation('payroll_future', __('A payroll can be made for the current or an earlier month only.'));
        }

        return $this->tenant->runAs($branch->company_id, $branch->id, fn () => $this->locked($branch->id, function () use ($branch, $period, $actor, $notes) {
            $runs = PayrollRun::query()->where('branch_id', $branch->id)->orderByDesc('period')->get(['id', 'period', 'status']);
            if ($runs->contains(fn ($r) => $r->period->equalTo($period))) {
                throw new RuleViolation('payroll_exists', __('This branch already has a payroll for :m.', ['m' => $period->format('F Y')]));
            }
            $last = $runs->first();
            if ($last !== null && $last->period->gt($period)) {
                throw new RuleViolation('payroll_order', __('Payrolls are made month by month: :m already exists.', ['m' => $last->period->format('F Y')]));
            }
            if ($last !== null && $last->status === 'draft') {
                throw new RuleViolation('payroll_previous_draft', __('Post or delete the payroll of :m first.', ['m' => $last->period->format('F Y')]));
            }

            $run = new PayrollRun(['period' => $period->toDateString(), 'notes' => $notes]);
            $run->forceFill([
                'branch_id' => $branch->id,
                'number' => app(NumberSequenceService::class)->next('payroll_run', $branch, $period),
                'status' => 'draft',
                'basis' => PayrollSettings::basis($branch->company_id),
                'share_from' => $last !== null ? $last->period->endOfMonth()->addDay()->toDateString() : $period->toDateString(),
                'created_by' => $actor?->id,
            ])->save();
            app(PayrollCalculator::class)->calculate($run);
            $this->audit->log('payroll.run_created', $run, ['number' => $run->number, 'period' => $period->format('Y-m')]);

            return $run->refresh();
        }));
    }

    public function recalculate(PayrollRun $run): PayrollRun
    {
        return $this->inRun($run, function (PayrollRun $r) {
            $this->assertDraft($r);
            app(PayrollCalculator::class)->calculate($r);

            return $r->refresh();
        });
    }

    /** Manual item (bonus, one-off allowance, deduction, security release) with a reason. Draft only. */
    public function addAdjustment(PayrollRun $run, PayrollRunLine $line, string $kind, string $amount, string $reason, ?User $actor = null): PayrollRunItem
    {
        if (! in_array($kind, ['bonus', 'allowance', 'deduction', 'release'], true)) {
            throw new RuleViolation('payroll_kind', __('Choose bonus, allowance, deduction or security release.'));
        }
        $cents = Paisa::of($amount);
        if ($cents <= 0) {
            throw new RuleViolation('amount_invalid', __('Enter an amount greater than zero.'));
        }

        return $this->inRun($run, function (PayrollRun $r) use ($line, $kind, $cents, $reason, $actor) {
            $this->assertDraft($r);
            abort_unless($line->run_id === $r->id, 404);
            if ($kind === 'release') {
                $pending = Paisa::of(PayrollRunItem::query()->where('line_id', $line->id)->where('kind', 'release')->sum('amount'));
                if ($cents + $pending > SecurityLedger::balanceCents($r->company_id, $line->profile_id, $r->branch_id)) {
                    throw new RuleViolation('payroll_release', __('More than the security deposit held in this branch (Rs :b).', ['b' => number_format(SecurityLedger::balanceCents($r->company_id, $line->profile_id, $r->branch_id) / 100, 2)]));
                }
            }
            $labels = ['bonus' => 'Bonus', 'allowance' => 'Allowance (one-off)', 'deduction' => 'Deduction', 'release' => 'Security deposit released'];
            $item = new PayrollRunItem(['line_id' => $line->id, 'kind' => $kind, 'label' => $labels[$kind].': '.mb_substr($reason, 0, 120), 'amount' => Paisa::money($cents),
                'is_manual' => true, 'reason' => mb_substr($reason, 0, 255), 'sort' => 15]);
            $item->forceFill(['created_by' => $actor?->id])->save();
            // retention / advance recovery depend on the totals: recompute the automatic part
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.adjusted', $r, ['line' => $line->name, 'kind' => $kind, 'amount' => Paisa::money($cents), 'reason' => $reason]);

            return $item;
        });
    }

    public function removeAdjustment(PayrollRun $run, PayrollRunItem $item): void
    {
        $this->inRun($run, function (PayrollRun $r) use ($item) {
            $this->assertDraft($r);
            $line = PayrollRunLine::query()->whereKey($item->line_id)->where('run_id', $r->id)->firstOrFail();
            abort_unless($item->is_manual, 404);
            $item->delete();
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.adjustment_removed', $r, ['line' => $line->name, 'kind' => $item->kind, 'amount' => (string) $item->amount]);
        });
    }

    public function delete(PayrollRun $run): void
    {
        $this->inRun($run, function (PayrollRun $r) {
            $this->assertDraft($r);
            $this->audit->log('payroll.run_deleted', $r, ['number' => $r->number]);
            $r->delete();
        });
    }

    /**
     * Approve and post. Fee money is re-read first: if anything changed since the preview, the draft is recalculated and the
     * approver is asked to look again (nothing is posted). Idempotent: the journal key is the run id + its post counter.
     */
    public function post(PayrollRun $run, User $actor): PayrollRun
    {
        $before = $this->fingerprint($run);
        $this->recalculate($run);
        if ($this->fingerprint($run) !== $before) {
            throw new RuleViolation('payroll_changed', __('Fees or rules changed since this preview. The payroll was recalculated: check it and approve again.'));
        }

        $posted = $this->inRun($run, function (PayrollRun $r) use ($actor) {
            $this->assertDraft($r);
            $lines = PayrollRunLine::query()->where('run_id', $r->id)->orderBy('name')->get();
            if ($lines->isEmpty()) {
                throw new RuleViolation('payroll_empty', __('Nobody is paid in this payroll.'));
            }
            $negative = $lines->filter(fn ($l) => Paisa::of($l->net) < 0);
            if ($negative->isNotEmpty()) {
                throw new RuleViolation('payroll_negative', __('Net pay is below zero for: :names. Reduce a deduction or add an adjustment.', ['names' => $negative->pluck('name')->implode(', ')]));
            }

            $by = DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')->where('l.run_id', $r->id)
                ->groupBy('it.kind')->selectRaw('it.kind, SUM(it.amount) AS total')->pluck('total', 'kind')->map(fn ($v) => Paisa::of($v));
            $k = fn (string ...$kinds) => array_sum(array_map(fn ($x) => $by[$x] ?? 0, $kinds));
            $net = array_sum($lines->map(fn ($l) => Paisa::of($l->net))->all());
            $month = $r->period->format('F Y');
            $entry = $this->ledger->payrollEntry($r->company_id, $r->branch_id, 'run:'.$r->id.':'.($r->post_count + 1), 'JV', null, $r->period->endOfMonth()->toDateString(),
                'Payroll '.$month.' ('.$r->number.')', [
                    ['role' => 'salary', 'cents' => $k('base', 'allowance', 'bonus', 'per_class', 'per_hour', 'per_student') - $k('absence'), 'description' => 'Salaries and allowances '.$month],
                    ['role' => 'share', 'cents' => $k('share') - $k('clawback'), 'description' => 'Teacher fee share '.$month],
                    ['role' => 'fines', 'cents' => -$k('fine', 'deduction'), 'description' => 'Staff fines and deductions '.$month],
                    ['role' => 'security', 'cents' => $k('release') - $k('retention'), 'description' => 'Staff security deposits '.$month],
                    ['role' => 'advances', 'cents' => -$k('advance'), 'description' => 'Advance / loan recovery '.$month],
                    ['role' => 'payable', 'cents' => -$net, 'description' => 'Net salaries payable '.$month],
                ], $r->number);

            DB::table('payroll_share_basis')->where('run_id', $r->id)->update(['counted' => true]);
            foreach (PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->whereIn('kind', ['retention', 'release'])->get() as $item) {
                $line = $lines->firstWhere('id', $item->line_id);
                $sec = new PayrollSecurityEntry(['profile_id' => $line->profile_id, 'kind' => $item->kind === 'retention' ? 'retain' : 'release', 'amount' => $item->amount,
                    'entry_on' => $r->period->endOfMonth()->toDateString(), 'run_id' => $r->id, 'line_id' => $line->id, 'note' => $r->number]);
                $sec->forceFill(['journal_entry_id' => $entry['id'], 'voucher_number' => $entry['number'], 'created_by' => $actor->id])->save();
            }
            $r->forceFill(['status' => 'posted', 'posted_at' => now(), 'posted_by' => $actor->id, 'journal_entry_id' => $entry['id'], 'voucher_number' => $entry['number'],
                'post_count' => $r->post_count + 1])->save();
            $this->syncAdvances($r);
            $this->audit->log('payroll.run_posted', $r, ['number' => $r->number, 'voucher' => $entry['number'], 'net' => Paisa::money($net)]);

            return $r->refresh();
        });

        Notifier::safely(fn () => app(Notifier::class)->toPermission('payroll.pay', $posted->company_id, $posted->branch_id, new ImsNotification(
            'info', ['en' => 'Payroll ready to pay', 'ur' => 'تنخواہیں ادائیگی کے لیے تیار'],
            ['en' => 'Payroll '.$posted->period->format('F Y').' ('.$posted->number.') was approved.', 'ur' => $posted->period->format('m-Y').' کی تنخواہیں منظور ہو گئیں۔'],
            '/payroll/runs/'.$posted->id, 'payroll', $posted->company_id, $posted->branch_id, 'payroll-posted:'.$posted->id.':'.$posted->post_count)));

        return $posted;
    }

    /** Undo the posting of a run with nothing paid yet (latest run of the branch only): reversing entry, back to draft. */
    public function unpost(PayrollRun $run, string $reason, User $actor): PayrollRun
    {
        return $this->inRun($run, function (PayrollRun $r) use ($reason, $actor) {
            if ($r->status !== 'posted') {
                throw new RuleViolation('payroll_not_posted', __('Only a posted payroll with nothing paid can be undone.'));
            }
            if (PayrollRunLine::query()->where('run_id', $r->id)->whereNotNull('paid_on')->exists()) {
                throw new RuleViolation('payroll_paid', __('Some salaries of this payroll are already paid.'));
            }
            if (PayrollRun::query()->where('branch_id', $r->branch_id)->where('period', '>', $r->period)->exists()) {
                throw new RuleViolation('payroll_not_latest', __('Only the latest payroll of the branch can be undone.'));
            }
            foreach (PayrollSecurityEntry::query()->where('run_id', $r->id)->get()->groupBy('profile_id') as $profileId => $entries) {
                $mine = $entries->sum(fn ($e) => ($e->kind === 'retain' ? 1 : -1) * Paisa::of($e->amount));
                if (SecurityLedger::balanceCents($r->company_id, (string) $profileId, $r->branch_id) - $mine < 0) {
                    throw new RuleViolation('payroll_security_refunded', __('A security deposit held by this payroll was refunded already.'));
                }
            }
            $reversal = $this->ledger->reversePayrollEntry($r->company_id, $r->branch_id, (int) $r->journal_entry_id, $reason);
            DB::table('payroll_share_basis')->where('run_id', $r->id)->update(['counted' => false]);
            PayrollSecurityEntry::query()->where('run_id', $r->id)->delete();
            $r->forceFill(['status' => 'draft', 'journal_entry_id' => null, 'voucher_number' => null, 'posted_at' => null, 'posted_by' => null])->save();
            $this->syncAdvances($r);
            $this->audit->log('payroll.run_unposted', $r, ['number' => $r->number, 'reversal' => $reversal, 'reason' => $reason, 'by' => $actor->id]);

            return $r->refresh();
        });
    }

    /** Pay one payslip: Dr salary payable / Cr cash or bank (CPV / BPV of the branch). */
    public function pay(PayrollRun $run, PayrollRunLine $line, string $method, string $date, ?string $reference, User $actor): PayrollRunLine
    {
        $paid = $this->inRun($run, function (PayrollRun $r) use ($line, $method, $date, $reference, $actor) {
            if (! in_array($r->status, ['posted', 'paid'], true)) {
                throw new RuleViolation('payroll_not_posted', __('Approve the payroll before paying salaries.'));
            }
            $l = PayrollRunLine::query()->whereKey($line->id)->where('run_id', $r->id)->lockForUpdate()->firstOrFail();
            if ($l->paid_on !== null) {
                throw new RuleViolation('payroll_line_paid', __(':name is already paid.', ['name' => $l->name]));
            }
            if ($date < $r->period->toDateString()) {
                throw new RuleViolation('payroll_pay_date', __('The payment date cannot be before the payroll month.'));
            }
            $net = Paisa::of($l->net);
            $entry = null;
            if ($net > 0) {
                $entry = $this->ledger->payrollEntry($r->company_id, $r->branch_id, 'pay:'.$l->id, 'PV', $method, $date,
                    'Salary '.$r->period->format('F Y').': '.$l->name, [
                        ['role' => 'payable', 'cents' => $net, 'description' => 'Salary paid: '.$l->name],
                        ['role' => 'money', 'cents' => -$net, 'description' => 'Salary paid: '.$l->name],
                    ], $reference ?: $r->number);
            }
            $l->forceFill(['paid_on' => $date, 'paid_method' => $method, 'paid_reference' => $reference, 'paid_by' => $actor->id,
                'payment_entry_id' => $entry['id'] ?? null, 'payment_voucher' => $entry['number'] ?? null])->save();
            if (! PayrollRunLine::query()->where('run_id', $r->id)->whereNull('paid_on')->exists()) {
                $r->forceFill(['status' => 'paid'])->save();
            }
            $this->audit->log('payroll.salary_paid', $r, ['line' => $l->name, 'net' => (string) $l->net, 'method' => $method, 'voucher' => $entry['number'] ?? null]);

            return $l->refresh();
        });

        Notifier::safely(function () use ($paid, $run) {
            $userId = DB::table('payroll_profiles')->where('id', $paid->profile_id)->value('user_id');
            if ($userId !== null && ($user = User::query()->find($userId)) !== null) {
                app(Notifier::class)->toUsers([$user], new ImsNotification('success', ['en' => 'Salary paid', 'ur' => 'تنخواہ ادا ہو گئی'],
                    ['en' => 'Your salary for '.$run->period->format('F Y').' (Rs '.number_format((float) $paid->net, 2).') was paid.', 'ur' => $run->period->format('m-Y').' کی تنخواہ ادا ہو گئی۔'],
                    '/payroll/my', 'payroll', $run->company_id, $run->branch_id, 'payroll-paid:'.$paid->id));
            }
        });

        return $paid;
    }

    /** Totals that must not move between preview and approval. */
    private function fingerprint(PayrollRun $run): string
    {
        return DB::table('payroll_run_lines')->where('run_id', $run->id)->orderBy('profile_id')->get(['profile_id', 'net', 'earnings', 'deductions'])
            ->map(fn ($l) => $l->profile_id.'='.$l->net.'/'.$l->earnings.'/'.$l->deductions)->implode(';');
    }

    /** Close fully recovered advances, reopen the others. */
    private function syncAdvances(PayrollRun $run): void
    {
        $ids = DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')->where('l.run_id', $run->id)
            ->whereNotNull('it.advance_id')->pluck('it.advance_id')->unique();
        foreach (DB::table('payroll_advances')->whereIn('id', $ids)->where('status', '<>', 'void')->get() as $a) {
            $state = AdvanceLedger::state($run->company_id, $a);
            DB::table('payroll_advances')->where('id', $a->id)->update(['status' => $state['outstanding'] <= 0 ? 'closed' : 'active', 'updated_at' => now()]);
        }
    }

    private function assertDraft(PayrollRun $run): void
    {
        if ($run->status !== 'draft') {
            throw new RuleViolation('payroll_not_draft', __('This payroll is approved: undo the approval to change it.'));
        }
    }

    /**
     * Run $fn on the locked run inside its own tenant (company + branch) and a transaction.
     *
     * @template T
     *
     * @param  callable(PayrollRun): T  $fn
     * @return T
     */
    private function inRun(PayrollRun $run, callable $fn): mixed
    {
        return $this->tenant->runAs($run->company_id, $run->branch_id, fn () => $this->locked($run->branch_id, function () use ($run, $fn) {
            $locked = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            return $fn($locked);
        }));
    }

    /** One payroll operation per branch at a time (advisory lock inside a transaction). */
    private function locked(string $branchId, callable $fn): mixed
    {
        return DB::transaction(function () use ($branchId, $fn) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['payroll:'.$branchId]);

            return $fn();
        });
    }
}
