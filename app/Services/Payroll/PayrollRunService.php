<?php

namespace App\Services\Payroll;

use App\Exceptions\RuleViolation;
use App\Models\Branch;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Models\Payroll\PayrollRunLine;
use App\Models\Payroll\PayrollSecurityEntry;
use App\Models\Payroll\PayrollShareHold;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Accounting\AccountingBridge;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\Notifier;
use App\Services\NumberSequenceService;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monthly payroll run of one branch: create (compute) -> adjust -> post (one journal entry through AccountingBridge) -> pay each
 * payslip (cash / bank voucher) ; a posted run with nothing paid can be unposted (entry reversed) and recalculated.
 * Runs are sequential per branch: the fee share window of a run starts the day after the previous run ends. One payslip can be made by hand
 * (setByHand) or approved before the others (approveAlone).
 */
final class PayrollRunService
{
    public function __construct(
        private readonly CurrentTenant $tenant,
        private readonly AccountingBridge $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * New draft for a month (by the institute's pay period), or for the days $days = [from, to]. Payrolls of a branch follow each other:
     * no day twice, and no day left out unless $skipGap says nothing is due for the days between.
     *
     * @param  ?array{0: string, 1: string}  $days
     */
    public function create(Branch $branch, ?string $month, ?User $actor = null, ?string $notes = null, ?array $days = null, bool $skipGap = false): PayrollRun
    {
        [$from, $to] = $days ?? PayPeriod::ofMonth((string) $month, PayrollSettings::startDay($branch->company_id));
        if ($from > CarbonImmutable::today()->toDateString()) {
            throw new RuleViolation('payroll_future', __('A payroll can be made for the current or an earlier month only.'));
        }
        if ($to < $from || PayPeriod::days($from, $to) > PayPeriod::MAX_DAYS) {
            throw new RuleViolation('payroll_days', __('A payroll covers at least one and at most :n days.', ['n' => PayPeriod::MAX_DAYS]));
        }

        return $this->tenant->runAs($branch->company_id, $branch->id, fn () => $this->locked($branch->id, function () use ($branch, $from, $to, $actor, $notes, $skipGap) {
            $runs = PayrollRun::query()->where('branch_id', $branch->id)->whereNull('only_profile_id')->orderByDesc('starts_on')->get(['id', 'starts_on', 'ends_on', 'status']);
            if (($same = $runs->first(fn ($r) => $r->starts_on->toDateString() === $from)) !== null) {
                throw new RuleViolation('payroll_exists', __('This branch already has a payroll for :m.', ['m' => $same->title()]));
            }
            $last = $runs->first();
            if ($last !== null && $last->starts_on->toDateString() > $from) {
                throw new RuleViolation('payroll_order', __('Payrolls are made month by month: :m already exists.', ['m' => $last->title()]));
            }
            if ($last !== null && $last->status === 'draft') {
                throw new RuleViolation('payroll_previous_draft', __('Post or delete the payroll of :m first.', ['m' => $last->title()]));
            }
            $open = $last?->ends_on->addDay()->toDateString();
            if ($last !== null && $from < $open) {
                throw new RuleViolation('payroll_overlap', __('The payroll of :m already pays some of these days. Start on :d.', ['m' => $last->title(), 'd' => CarbonImmutable::parse($open)->format('d-M-Y')]));
            }
            if ($last !== null && $from > $open && ! $skipGap) {
                throw new RuleViolation('payroll_gap', __('The days :d are in no payroll yet. Make a payroll for them first, or say that nothing is due for them.',
                    ['d' => PayPeriod::title($open, CarbonImmutable::parse($from)->subDay()->toDateString())]));
            }

            $run = new PayrollRun(['period' => PayPeriod::label($from), 'notes' => $notes]);
            $run->forceFill([
                'branch_id' => $branch->id,
                'number' => app(NumberSequenceService::class)->next('payroll_run', $branch, CarbonImmutable::parse($from)->startOfMonth()),
                'status' => 'draft',
                'basis' => PayrollSettings::basis($branch->company_id),
                'starts_on' => $from, 'ends_on' => $to,
                // fees received in skipped days still count
                'share_from' => $open ?? $from,
                'created_by' => $actor?->id,
            ])->save();
            app(PayrollCalculator::class)->calculate($run);
            $this->audit->log('payroll.run_created', $run, ['number' => $run->number, 'period' => $run->title(), 'from' => $from, 'to' => $to] + ($open !== null && $from > $open ? ['skipped_from' => $open] : []));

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

    /** Manual item (bonus, one-off allowance, deduction, security release) with a reason; $name = the institute's own name for it. Draft only. */
    public function addAdjustment(PayrollRun $run, PayrollRunLine $line, string $kind, string $amount, string $reason, ?User $actor = null, ?string $name = null): PayrollRunItem
    {
        if (! in_array($kind, ['bonus', 'allowance', 'deduction', 'release'], true)) {
            throw new RuleViolation('payroll_kind', __('Choose bonus, allowance, deduction or security release.'));
        }
        $cents = Paisa::of($amount);
        if ($cents <= 0) {
            throw new RuleViolation('amount_invalid', __('Enter an amount greater than zero.'));
        }

        return $this->inRun($run, function (PayrollRun $r) use ($line, $kind, $cents, $reason, $actor, $name) {
            $this->assertDraft($r);
            abort_unless($line->run_id === $r->id, 404);
            $this->assertAutomatic($line);
            if ($kind === 'release') {
                $pending = Paisa::of(PayrollRunItem::query()->where('line_id', $line->id)->where('kind', 'release')->sum('amount'));
                if ($cents + $pending > SecurityLedger::balanceCents($r->company_id, $line->profile_id, $r->branch_id)) {
                    throw new RuleViolation('payroll_release', __('More than the security deposit held in this branch (Rs :b).', ['b' => number_format(SecurityLedger::balanceCents($r->company_id, $line->profile_id, $r->branch_id) / 100, 2)]));
                }
            }
            $labels = ['bonus' => 'Bonus', 'allowance' => 'Allowance (one-off)', 'deduction' => 'Deduction', 'release' => 'Security deposit released'];
            $item = new PayrollRunItem(['line_id' => $line->id, 'kind' => $kind, 'label' => ($kind !== 'release' && $name ? mb_substr($name, 0, 80) : $labels[$kind]).': '.mb_substr($reason, 0, $name ? 70 : 120), 'amount' => Paisa::money($cents),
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
            $this->assertAutomatic($line);
            $item->delete();
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.adjustment_removed', $r, ['line' => $line->name, 'kind' => $item->kind, 'amount' => (string) $item->amount]);
        });
    }

    /** Leave a student out of a person's fee share in this draft; the money is offered again by the next payroll. */
    public function leaveOut(PayrollRun $run, PayrollRunLine $line, string $studentId, string $reason, ?User $actor): void
    {
        $this->inRun($run, function (PayrollRun $r) use ($line, $studentId, $reason, $actor) {
            $this->assertDraft($r);
            $rows = DB::table('payroll_share_basis')->where('run_id', $r->id)->where('line_id', $line->id)->where('student_id', $studentId)->where('fee_amount', '>', 0)->where('left_out', false);
            if (! $rows->exists()) {
                throw new RuleViolation('payroll_share_student', __('This student has no fee share here to leave out.'));
            }
            $amount = (string) (clone $rows)->sum('share_amount');
            $hold = new PayrollShareHold(['run_id' => $r->id, 'profile_id' => $line->profile_id, 'student_id' => $studentId, 'reason' => $reason]);
            $hold->forceFill(['created_by' => $actor?->id])->save();
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.share_left_out', $r, ['line' => $line->name, 'student' => $studentId, 'amount' => $amount, 'reason' => $reason]);
        });
    }

    public function putBack(PayrollRun $run, PayrollRunLine $line, string $studentId): void
    {
        $this->inRun($run, function (PayrollRun $r) use ($line, $studentId) {
            $this->assertDraft($r);
            $hold = PayrollShareHold::query()->where('run_id', $r->id)->where('profile_id', $line->profile_id)->where('student_id', $studentId)->firstOrFail();
            $hold->delete();
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.share_put_back', $r, ['line' => $line->name, 'student' => $studentId, 'reason' => $hold->reason]);
        });
    }

    /**
     * Make a payslip by hand. $items = the lines wanted: {id, amount} for a line that is there, {id: null, kind, name, amount, advance_id} for a
     * new one; a calculated line that is missing or 0 is not paid (its calculated amount stays visible). Working the payroll out again keeps it.
     * All fees behind the share still count as settled when approved (book()); students left out stay for later.
     *
     * @param  list<array{id?: ?string, kind?: ?string, name?: ?string, amount: string, advance_id?: ?string}>  $items
     */
    public function setByHand(PayrollRun $run, PayrollRunLine $line, array $items, string $reason, ?User $actor): PayrollRunLine
    {
        return $this->inRun($run, function (PayrollRun $r) use ($line, $items, $reason, $actor) {
            $this->assertDraft($r);
            $l = PayrollRunLine::query()->whereKey($line->id)->where('run_id', $r->id)->lockForUpdate()->firstOrFail();
            $old = PayrollRunItem::query()->where('line_id', $l->id)->get()->keyBy('id');
            $wanted = collect($items)->filter(fn (array $i) => ! empty($i['id']))->keyBy('id');
            if ($wanted->keys()->diff($old->keys())->isNotEmpty()) {
                throw new RuleViolation('payroll_changed', __('This payslip was worked out again meanwhile. Close it, open it again and check.'));
            }
            $was = (string) $l->net;
            foreach ($old as $id => $item) {
                $auto = $l->by_hand ? $item->auto_amount : $item->amount;
                $cents = Paisa::of($wanted->get($id)['amount'] ?? 0);
                if ($auto === null && $cents === 0) {
                    $item->delete();

                    continue;
                }
                $item->forceFill(['auto_amount' => $auto, 'amount' => Paisa::money($cents)])->save();
            }
            foreach ($items as $i) {
                if (empty($i['id']) && Paisa::of($i['amount']) > 0) {
                    $this->addHandItem($r, $l, $i, $reason, $actor);
                }
            }
            $l->forceFill(['by_hand' => true, 'hand_reason' => mb_substr($reason, 0, 255), 'hand_by' => $actor?->id, 'hand_auto_net' => $l->auto_net ?? $l->net])->save();
            PayrollCalculator::refreshTotals($l);
            $this->assertLimits($r, collect([$l]));
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.made_by_hand', $r, ['line' => $l->name, 'old_net' => $was, 'net' => (string) $l->refresh()->net, 'calculated' => (string) $l->auto_net, 'reason' => $reason]);

            return $l;
        });
    }

    /** @param array{kind?: ?string, name?: ?string, amount: string, advance_id?: ?string} $i */
    private function addHandItem(PayrollRun $r, PayrollRunLine $l, array $i, string $reason, ?User $actor): void
    {
        $labels = ['base' => 'Basic salary', 'share' => 'Fee share', 'allowance' => 'Allowance', 'bonus' => 'Bonus', 'deduction' => 'Deduction', 'retention' => 'Security deposit held',
            'release' => 'Security deposit released', 'advance' => 'Advance repayment'];
        $kind = (string) ($i['kind'] ?? '');
        if (! isset($labels[$kind])) {
            throw new RuleViolation('payroll_kind', __('Choose what this line is.'));
        }
        $advance = null;
        if ($kind === 'advance') {
            $advance = DB::table('payroll_advances')->where('company_id', $r->company_id)->where('branch_id', $r->branch_id)->where('profile_id', $l->profile_id)
                ->where('status', 'active')->where('id', $i['advance_id'] ?? null)->value('id') ?? throw new RuleViolation('payroll_advance', __('Choose an advance of this person that is still open.'));
        }
        $item = new PayrollRunItem(['line_id' => $l->id, 'kind' => $kind, 'label' => in_array($kind, ['allowance', 'bonus', 'deduction'], true) && ! empty($i['name']) ? mb_substr($i['name'], 0, 80) : $labels[$kind],
            'amount' => Paisa::money(Paisa::of($i['amount'])), 'advance_id' => $advance, 'is_manual' => true, 'reason' => mb_substr($reason, 0, 255), 'sort' => PayrollCalculator::order($kind)]);
        $item->forceFill(['created_by' => $actor?->id])->save();
    }

    /** Drop what was typed: the payslip is worked out again; adjustments made before keep their own amount. */
    public function backToAutomatic(PayrollRun $run, PayrollRunLine $line): void
    {
        $this->inRun($run, function (PayrollRun $r) use ($line) {
            $this->assertDraft($r);
            $l = PayrollRunLine::query()->whereKey($line->id)->where('run_id', $r->id)->where('by_hand', true)->lockForUpdate()->firstOrFail();
            $was = (string) $l->net;
            PayrollRunItem::query()->where('line_id', $l->id)->where(fn ($q) => $q->where('is_manual', false)->orWhereNull('auto_amount'))->delete();
            DB::table('payroll_run_items')->where('line_id', $l->id)->update(['amount' => DB::raw('auto_amount'), 'auto_amount' => null]);
            $l->forceFill(['by_hand' => false, 'hand_reason' => null, 'hand_by' => null, 'hand_auto_net' => null])->save();
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.back_to_automatic', $r, ['line' => $l->name, 'old_net' => $was]);
        });
    }

    /** An empty payslip by hand for somebody of the branch who has none in this payroll. */
    public function addByHand(PayrollRun $run, string $profileId, string $reason, ?User $actor): PayrollRunLine
    {
        return $this->inRun($run, function (PayrollRun $r) use ($profileId, $reason, $actor) {
            $this->assertDraft($r);
            $p = PayrollProfile::query()->whereKey($profileId)->where('branch_id', $r->branch_id)->firstOrFail();
            if (PayrollRunLine::query()->where('run_id', $r->id)->where('profile_id', $p->id)->exists()) {
                throw new RuleViolation('payroll_line_exists', __(':name already has a payslip in this payroll.', ['name' => $p->name]));
            }
            $l = new PayrollRunLine(['run_id' => $r->id, 'profile_id' => $p->id, 'name' => $p->name, 'designation' => $p->designation]);
            $l->forceFill(['by_hand' => true, 'hand_reason' => mb_substr($reason, 0, 255), 'hand_by' => $actor?->id, 'auto_net' => '0.00', 'hand_auto_net' => '0.00'])->save();
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.made_by_hand', $r, ['line' => $l->name, 'reason' => $reason]);

            return $l->refresh();
        });
    }

    /**
     * Approve one payslip of a draft now: it moves into a payroll of its own (same days, own voucher) and can be paid at once. The draft is
     * worked out again: the days are paid (PayrollCalculator: $alone) and the fees counted, so it holds neither again.
     */
    public function approveAlone(PayrollRun $run, PayrollRunLine $line, User $actor, array $cutsOk = []): PayrollRun
    {
        $mine = fn () => DB::table('payroll_run_lines')->where('run_id', $run->id)->where('profile_id', $line->profile_id)->first(['net', 'earnings', 'deductions', 'auto_net']);
        $before = $mine();
        $this->recalculate($run);
        if ($before != $mine()) {
            throw new RuleViolation('payroll_changed', __('Fees or rules changed since this preview. The payroll was recalculated: check it and approve again.'));
        }

        $posted = $this->inRun($run, function (PayrollRun $r) use ($line, $actor, $cutsOk) {
            $this->assertDraft($r);
            $l = PayrollRunLine::query()->whereKey($line->id)->where('run_id', $r->id)->lockForUpdate()->firstOrFail();
            if (PayrollRunLine::query()->where('run_id', $r->id)->count() < 2) {
                throw new RuleViolation('payroll_alone_only', __('This is the only payslip: approve the payroll.'));
            }
            // one single payslip per person and day (payroll_runs_only_no_overlap): money received since is paid by the branch payroll
            if (PayrollRun::query()->where('branch_id', $r->branch_id)->where('only_profile_id', $l->profile_id)->where('starts_on', '<=', $r->ends_on->toDateString())->where('ends_on', '>=', $r->starts_on->toDateString())->exists()) {
                throw new RuleViolation('payroll_alone_twice', __(':name already has a payslip approved alone for these days. What came in since is paid with the payroll of the branch.', ['name' => $l->name]));
            }
            $own = new PayrollRun(['period' => $r->period->toDateString()]);
            $own->forceFill([
                'branch_id' => $r->branch_id, 'number' => app(NumberSequenceService::class)->next('payroll_run', Branch::query()->findOrFail($r->branch_id), $r->period),
                'status' => 'draft', 'basis' => $r->basis, 'starts_on' => $r->starts_on->toDateString(), 'ends_on' => $r->ends_on->toDateString(),
                'share_from' => $r->share_from->toDateString(), 'computed_at' => $r->computed_at, 'only_profile_id' => $l->profile_id, 'created_by' => $actor->id,
            ])->save();
            $this->moveLine($l, $r, $own);
            $own = $this->book($own, $actor, $cutsOk);
            app(PayrollCalculator::class)->calculate($r);
            $this->audit->log('payroll.approved_alone', $own, ['line' => $l->name, 'from' => $r->number, 'number' => $own->number]);

            return $own;
        });
        $this->announce($posted);

        return $posted;
    }

    private function moveLine(PayrollRunLine $l, PayrollRun $from, PayrollRun $to): void
    {
        $l->forceFill(['run_id' => $to->id])->save();
        DB::table('payroll_share_basis')->where('line_id', $l->id)->update(['run_id' => $to->id]);
        DB::table('payroll_share_holds')->where('run_id', $to->id)->where('profile_id', $l->profile_id)->delete();
        DB::table('payroll_share_holds')->where('run_id', $from->id)->where('profile_id', $l->profile_id)->update(['run_id' => $to->id]);
    }

    /** A payslip approved alone and undone goes back into the draft of the same days; without one it becomes that draft. */
    private function mergeBack(PayrollRun $own): PayrollRun
    {
        $draft = PayrollRun::query()->where('branch_id', $own->branch_id)->whereNull('only_profile_id')->where('starts_on', '<=', $own->ends_on->toDateString())
            ->where('ends_on', '>=', $own->starts_on->toDateString())->lockForUpdate()->first();
        if ($draft === null) {
            $own->forceFill(['only_profile_id' => null])->save();
            app(PayrollCalculator::class)->calculate($own);

            return $own;
        }
        if (! $draft->starts_on->equalTo($own->starts_on) || ! $draft->ends_on->equalTo($own->ends_on)) {
            throw new RuleViolation('payroll_alone_days', __('The draft payroll has other days than this payslip: delete the draft first.'));
        }
        $l = PayrollRunLine::query()->where('run_id', $own->id)->firstOrFail();
        $other = PayrollRunLine::query()->where('run_id', $draft->id)->where('profile_id', $l->profile_id)->first();
        if ($other?->by_hand) {
            throw new RuleViolation('payroll_alone_hand', __('This person also has a payslip by hand in the draft: put that one back to automatic first.'));
        }
        if ($other !== null) {
            PayrollRunItem::query()->where('line_id', $other->id)->where('is_manual', true)->update(['line_id' => $l->id]);
            $other->delete();
        }
        $this->moveLine($l, $own, $draft);
        $own->delete();
        app(PayrollCalculator::class)->calculate($draft);

        return $draft;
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
     *
     * @param  list<string>  $cutsOk  payslips (line ids) confirmed although the cuts are higher than the pay; the rest is taken off later payrolls
     */
    public function post(PayrollRun $run, User $actor, array $cutsOk = []): PayrollRun
    {
        $before = $this->fingerprint($run);
        $this->recalculate($run);
        if ($this->fingerprint($run) !== $before) {
            throw new RuleViolation('payroll_changed', __('Fees or rules changed since this preview. The payroll was recalculated: check it and approve again.'));
        }

        $posted = $this->inRun($run, fn (PayrollRun $r) => $this->book($r, $actor, $cutsOk));
        $this->announce($posted);

        return $posted;
    }

    /** Check, book and close one draft (inside inRun()). */
    private function book(PayrollRun $r, User $actor, array $cutsOk = []): PayrollRun
    {
        $this->assertDraft($r);
        $lines = PayrollRunLine::query()->where('run_id', $r->id)->orderBy('name')->get();
        // everybody may have been approved alone already
        if ($lines->isEmpty() && ! PayrollRun::query()->where('branch_id', $r->branch_id)->whereNotNull('only_profile_id')->where('starts_on', '<=', $r->ends_on->toDateString())->where('ends_on', '>=', $r->starts_on->toDateString())->exists()) {
            throw new RuleViolation('payroll_empty', __('Nobody is paid in this payroll.'));
        }
        // below zero because fees were cancelled: carried to the next payroll (CarryForward); cuts above the pay: only when confirmed for that payslip
        $over = self::cutsAbovePay($lines->pluck('id')->all());
        if (($names = $lines->filter(fn ($l) => isset($over[$l->id]) && ! in_array($l->id, $cutsOk, true)))->isNotEmpty()) {
            throw new RuleViolation('payroll_negative', __('Net pay is below zero for: :names. Reduce a deduction or add an adjustment.', ['names' => $names->pluck('name')->implode(', ')]));
        }

        $this->assertLimits($r, $lines);

        if (($shared = ShareTotals::overInRun($r)) !== null) {
            throw ShareTotals::violation($shared);
        }

        $this->settleFees($r);
        $by = DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')->where('l.run_id', $r->id)
            ->groupBy('it.kind')->selectRaw('it.kind, SUM(it.amount) AS total')->pluck('total', 'kind')->map(fn ($v) => Paisa::of($v));
        $k = fn (string ...$kinds) => array_sum(array_map(fn ($x) => $by[$x] ?? 0, $kinds));
        $carried = Paisa::of(PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->whereRaw(Sql::json('meta', 'carried')." = 'true'")->sum('amount'));
        // cut for absent days, taken from the fee share instead of the salary
        $shareCut = Paisa::of(PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->where('kind', 'absence')->whereRaw(Sql::json('meta', 'cut')." = 'share'")->sum('amount'));
        $net = array_sum($lines->map(fn ($l) => Paisa::of($l->net))->all());
        $month = $r->title();
        $book = [
            ['role' => 'salary', 'cents' => $k('base', 'allowance', 'bonus', 'per_class', 'per_hour', 'per_student') - $k('absence') + $shareCut, 'description' => 'Salaries and allowances '.$month],
            ['role' => 'share', 'cents' => $k('share') - $k('clawback') - $shareCut, 'description' => 'Teacher fee share '.$month],
            ['role' => 'fines', 'cents' => $carried - $k('fine', 'deduction'), 'description' => 'Staff fines and deductions '.$month],
            ['role' => 'security', 'cents' => $k('release') - $k('retention'), 'description' => 'Staff security deposits '.$month],
            ['role' => 'advances', 'cents' => -$k('advance'), 'description' => 'Advance / loan recovery '.$month],
            // a net below zero is a debit (owed by the person); taking it off later credits it again
            ['role' => 'payable', 'cents' => -$net - $carried, 'description' => 'Net salaries payable '.$month],
        ];
        // nothing to book (e.g. every student left out): approved without a voucher
        $entry = array_filter($book, fn (array $b) => $b['cents'] !== 0) === [] ? ['id' => null, 'number' => null]
            : $this->ledger->payrollEntry($r->company_id, $r->branch_id, 'run:'.$r->id.':'.($r->post_count + 1), 'JV', null, $r->ends_on->toDateString(),
                'Payroll '.$month.' ('.$r->number.')', $book, $r->number);

        DB::table('payroll_share_basis')->where('run_id', $r->id)->where('left_out', false)->update(['counted' => true]);
        foreach (PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->whereIn('kind', ['retention', 'release'])->where('amount', '>', 0)->get() as $item) {
            $line = $lines->firstWhere('id', $item->line_id);
            $sec = new PayrollSecurityEntry(['profile_id' => $line->profile_id, 'kind' => $item->kind === 'retention' ? 'retain' : 'release', 'amount' => $item->amount,
                'entry_on' => $r->ends_on->toDateString(), 'run_id' => $r->id, 'line_id' => $line->id, 'note' => $r->number]);
            $sec->forceFill(['journal_entry_id' => $entry['id'], 'voucher_number' => $entry['number'], 'created_by' => $actor->id])->save();
        }
        $r->forceFill(['status' => 'posted', 'posted_at' => now(), 'posted_by' => $actor->id, 'journal_entry_id' => $entry['id'], 'voucher_number' => $entry['number'],
            'post_count' => $r->post_count + 1])->save();
        $this->syncAdvances($r);
        $this->audit->log('payroll.run_posted', $r, ['number' => $r->number, 'voucher' => $entry['number'], 'net' => Paisa::money($net)]
            + ($over === [] ? [] : ['cuts_above_pay' => $lines->whereIn('id', array_keys($over))->pluck('name')->implode(', ')]));

        return $r->refresh();
    }

    private function announce(PayrollRun $posted): void
    {
        Notifier::safely(fn () => app(Notifier::class)->toPermission('payroll.pay', $posted->company_id, $posted->branch_id, new ImsNotification(
            'info', ['en' => 'Payroll ready to pay', 'ur' => 'تنخواہیں ادائیگی کے لیے تیار'],
            ['en' => 'Payroll '.$posted->title().' ('.$posted->number.') was approved.', 'ur' => $posted->title(true).' کی تنخواہیں منظور ہو گئیں۔'],
            '/payroll/runs/'.$posted->id, 'payroll', $posted->company_id, $posted->branch_id, 'payroll-posted:'.$posted->id.':'.$posted->post_count)));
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
            $later = PayrollRun::query()->where('branch_id', $r->branch_id)->whereKeyNot($r->id)->where(fn ($q) => $q->where('starts_on', '>', $r->ends_on->toDateString())
                // the branch payroll of the same days was approved after a payslip approved alone
                ->when($r->only_profile_id !== null, fn ($w) => $w->orWhere(fn ($o) => $o->whereNull('only_profile_id')->where('status', '<>', 'draft')
                    ->where('starts_on', '<=', $r->ends_on->toDateString())->where('ends_on', '>=', $r->starts_on->toDateString()))));
            if ($later->exists()) {
                throw new RuleViolation('payroll_not_latest', __('Only the latest payroll of the branch can be undone.'));
            }
            foreach (PayrollSecurityEntry::query()->where('run_id', $r->id)->get()->groupBy('profile_id') as $profileId => $entries) {
                $mine = $entries->sum(fn ($e) => ($e->kind === 'retain' ? 1 : -1) * Paisa::of($e->amount));
                if (SecurityLedger::balanceCents($r->company_id, (string) $profileId, $r->branch_id) - $mine < 0) {
                    throw new RuleViolation('payroll_security_refunded', __('A security deposit held by this payroll was refunded already.'));
                }
            }
            $reversal = $r->journal_entry_id === null ? null : $this->ledger->reversePayrollEntry($r->company_id, $r->branch_id, (int) $r->journal_entry_id, $reason);
            DB::table('payroll_share_basis')->where('run_id', $r->id)->update(['counted' => false]);
            PayrollSecurityEntry::query()->where('run_id', $r->id)->delete();
            $r->forceFill(['status' => 'draft', 'journal_entry_id' => null, 'voucher_number' => null, 'posted_at' => null, 'posted_by' => null])->save();
            $this->syncAdvances($r);
            $this->audit->log('payroll.run_unposted', $r, ['number' => $r->number, 'reversal' => $reversal, 'reason' => $reason, 'by' => $actor->id]);
            if ($r->only_profile_id !== null) {
                return $this->mergeBack($r)->refresh();
            }
            app(PayrollCalculator::class)->calculate($r);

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
            if ($date < $r->starts_on->toDateString()) {
                throw new RuleViolation('payroll_pay_date', __('The payment date cannot be before the payroll month.'));
            }
            $net = Paisa::of($l->net);
            if ($net < 0) {
                throw new RuleViolation('payroll_nothing_to_pay', __(':name has nothing to receive: the amount is taken off the next payroll.', ['name' => $l->name]));
            }
            $entry = null;
            if ($net > 0) {
                $entry = $this->ledger->payrollEntry($r->company_id, $r->branch_id, 'pay:'.$l->id, 'PV', $method, $date,
                    'Salary '.$r->title().': '.$l->name, [
                        ['role' => 'payable', 'cents' => $net, 'description' => 'Salary paid: '.$l->name],
                        ['role' => 'money', 'cents' => -$net, 'description' => 'Salary paid: '.$l->name],
                    ], $reference ?: $r->number);
            }
            $l->forceFill(['paid_on' => $date, 'paid_method' => $method, 'paid_reference' => $reference, 'paid_by' => $actor->id,
                'payment_entry_id' => $entry['id'] ?? null, 'payment_voucher' => $entry['number'] ?? null])->save();
            if (! PayrollRunLine::query()->where('run_id', $r->id)->whereNull('paid_on')->where('net', '>=', 0)->exists()) {
                $r->forceFill(['status' => 'paid'])->save();
            }
            $this->audit->log('payroll.salary_paid', $r, ['line' => $l->name, 'net' => (string) $l->net, 'method' => $method, 'voucher' => $entry['number'] ?? null]);

            return $l->refresh();
        });

        Notifier::safely(function () use ($paid, $run) {
            $userId = DB::table('payroll_profiles')->where('id', $paid->profile_id)->value('user_id');
            if ($userId !== null && ($user = User::query()->find($userId)) !== null) {
                app(Notifier::class)->toUsers([$user], new ImsNotification('success', ['en' => 'Salary paid', 'ur' => 'تنخواہ ادا ہو گئی'],
                    ['en' => 'Your salary for '.$run->title().' (Rs '.number_format((float) $paid->net, 2).') was paid.', 'ur' => $run->title(true).' کی تنخواہ ادا ہو گئی۔'],
                    '/payroll/my', 'payroll', $run->company_id, $run->branch_id, 'payroll-paid:'.$paid->id));
            }
        });

        return $paid;
    }

    /** Totals that must not move between preview and approval. */
    private function fingerprint(PayrollRun $run): string
    {
        return DB::table('payroll_run_lines')->where('run_id', $run->id)->orderBy('profile_id')->get(['profile_id', 'net', 'earnings', 'deductions', 'auto_net'])
            ->map(fn ($l) => $l->profile_id.'='.$l->net.'/'.$l->earnings.'/'.$l->deductions.'/'.$l->auto_net)->implode(';');
    }

    /** Payslips below zero by more than the fees taken back: line id => paisa cut above the pay. @param list<string> $lineIds @return array<string, int> */
    public static function cutsAbovePay(array $lineIds): array
    {
        $back = DB::table('payroll_run_items')->whereIn('line_id', $lineIds)->where('kind', 'clawback')->groupBy('line_id')->selectRaw('line_id, SUM(amount) AS total')->pluck('total', 'line_id');

        return DB::table('payroll_run_lines')->whereIn('id', $lineIds)->where('net', '<', 0)->pluck('net', 'id')
            ->map(fn ($net, $id) => -Paisa::of($net) - Paisa::of($back[$id] ?? 0))->filter(fn (int $c) => $c > 0)->all();
    }

    /** Security paid back is held, advances taken back are still owed, money brought forward is not taken twice. @param Collection<int, PayrollRunLine> $lines */
    private function assertLimits(PayrollRun $r, Collection $lines): void
    {
        $items = PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->where('amount', '>', 0)->get();
        // a deposit may have been refunded in cash after the release was put on the draft
        foreach ($items->where('kind', 'release')->groupBy('line_id') as $lineId => $released) {
            $held = SecurityLedger::balanceCents($r->company_id, $lines->firstWhere('id', $lineId)->profile_id, $r->branch_id);
            if ($released->sum(fn ($i) => Paisa::of($i->amount)) > $held) {
                throw new RuleViolation('payroll_release', __('More than the security deposit held in this branch (Rs :b).', ['b' => number_format($held / 100, 2)]));
            }
        }
        foreach ($items->whereNotNull('advance_id')->groupBy('advance_id') as $id => $taken) {
            $open = AdvanceLedger::state($r->company_id, DB::table('payroll_advances')->where('id', $id)->first(['id', 'amount']))['outstanding'];
            if ($taken->sum(fn ($i) => Paisa::of($i->amount)) > $open) {
                throw new RuleViolation('payroll_advance', __('More than what is still owed of this advance (Rs :b).', ['b' => number_format($open / 100, 2)]));
            }
        }
        foreach ($items->filter(fn ($i) => $i->meta['carried'] ?? false) as $i) {
            if (Paisa::of($i->amount) > Paisa::of($i->basis)) {
                throw new RuleViolation('payroll_carried', __('More than what is still owed from earlier payrolls (Rs :b).', ['b' => number_format((float) $i->basis, 2)]));
            }
        }
    }

    /**
     * Every fee behind a payslip counts as settled. When less than the calculated share is paid for it (made by hand, or cut for absent
     * days) the lower amount is noted per fee, so a fee cancelled later takes back what was paid and never more. A higher amount by hand
     * is the institute's own decision, not tied to a fee.
     */
    private function settleFees(PayrollRun $r): void
    {
        $paid = DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')->where('l.run_id', $r->id)->groupBy('l.id', 'l.by_hand')
            ->selectRaw("l.id, l.by_hand, COALESCE(SUM(CASE WHEN it.kind = 'share' THEN it.amount END), 0) AS share,
                COALESCE(SUM(CASE WHEN it.kind = 'absence' AND ".Sql::json('it.meta', 'cut')." = 'share' THEN it.amount END), 0) AS cut")->get()->keyBy('id');
        foreach (DB::table('payroll_run_lines')->where('run_id', $r->id)->get(['id', 'by_hand']) as $l) {
            $p = $paid->get($l->id);
            if (! $l->by_hand && Paisa::of($p->cut ?? 0) === 0) {
                continue;
            }
            $rows = DB::table('payroll_share_basis')->where('line_id', $l->id)->where('left_out', false)->where('share_amount', '>', 0)->orderBy('id')->pluck('share_amount', 'id')->map(fn ($v) => Paisa::of($v))->all();
            $target = max(0, Paisa::of($p->share ?? 0) - Paisa::of($p->cut ?? 0));
            if ($rows !== [] && $target < array_sum($rows)) {
                foreach (Paisa::split($target, $rows) as $id => $cents) {
                    DB::table('payroll_share_basis')->where('id', $id)->update(['share_amount' => Paisa::money($cents)]);
                }
            }
        }
    }

    private function assertAutomatic(PayrollRunLine $line): void
    {
        if (PayrollRunLine::query()->whereKey($line->id)->where('by_hand', true)->exists()) {
            throw new RuleViolation('payroll_by_hand', __('This payslip is made by hand: change its lines instead.'));
        }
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
            Sql::lock('payroll:'.$branchId);

            return $fn();
        });
    }
}
