<?php

namespace App\Services\Payroll;

use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Models\Payroll\PayrollRunLine;
use App\Models\Payroll\PayrollShareBasis;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ItemSlots;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Works out (again) every payslip of a DRAFT run. Automatic items are rebuilt from the rules, absences, advances, security
 * ledger and fee money; manual items (bonus / deduction / release, each with a reason) are kept. Must run inside a transaction
 * and inside the run's tenant (company + branch).
 *
 * Who gets a payslip in branch B: everyone whose HOME branch is B and who is employed in the month (fixed pay, deductions,
 * retention, advances are booked there), plus any teacher who earned a fee share or per-class pay on B's classes.
 */
final class PayrollCalculator
{
    public const EARN = ['base', 'share', 'per_class', 'per_hour', 'per_student', 'allowance', 'bonus', 'release'];

    public const DEDUCT = ['clawback', 'absence', 'fine', 'deduction'];

    private const ORDER = ['base' => 1, 'allowance' => 2, 'per_class' => 3, 'per_hour' => 4, 'per_student' => 5, 'share' => 6, 'bonus' => 7, 'release' => 8,
        'clawback' => 10, 'absence' => 11, 'fine' => 12, 'deduction' => 13, 'retention' => 20, 'advance' => 21];

    public static function order(string $kind): int
    {
        return self::ORDER[$kind] ?? 30;
    }

    public function calculate(PayrollRun $run): void
    {
        $companyId = (string) $run->company_id;
        $branchId = (string) $run->branch_id;
        [$s, $e] = [$run->starts_on->toDateString(), $run->ends_on->toDateString()];
        $months = PayPeriod::months($s, $e);

        $profiles = DB::table('payroll_profiles')->where('company_id', $companyId)->get()->keyBy('id');
        $rules = new RuleBook($companyId, $profiles->keys()->all());

        // ---- fee share deltas
        $basis = $this->shares($run, $profiles, $rules)[0];

        // students left out of this payroll by hand: shown, not paid, and offered again by the next payroll
        $holds = DB::table('payroll_share_holds')->where('run_id', $run->id)->get()->keyBy(fn ($h) => $h->profile_id.'|'.$h->student_id);
        $basis = array_map(fn (array $b) => $b + ['left_out' => $b['fee'] > 0 && $holds->has($b['profile_id'].'|'.$b['student_id'])], $basis);

        // ---- who is paid in this run
        // days a payslip approved alone paid already are left out, wherever they lie in this payroll (fees need no such rule: they are counted once anyway)
        $alone = DB::table('payroll_runs')->where('company_id', $companyId)->where('branch_id', $branchId)->whereNotNull('only_profile_id')->where('status', '<>', 'draft')
            ->where('starts_on', '<=', $e)->where('ends_on', '>=', $s)->orderBy('starts_on')->get(['only_profile_id', 'starts_on', 'ends_on'])->groupBy('only_profile_id');
        /** @var array<string, list<array{string, string}>> $open profile id => the days still to pay, employment included */
        $open = $profiles->map(fn ($p) => PayPeriod::without(max($s, (string) $p->joined_on), min($e, (string) ($p->left_on ?? $e)), $alone->get($p->id, collect())->all()))->all();
        $home = $profiles->filter(fn ($p) => $p->branch_id === $branchId && $open[$p->id] !== [] && self::payable($p));
        $anchor = $this->monthAnchor($run);
        $leaves = DB::table('payroll_leaves')->where('company_id', $companyId)->where('starts_on', '<=', $e)->where('ends_on', '>=', $anchor)->orderBy('starts_on')->get()->groupBy('profile_id');
        $teaching = $this->teaching($companyId, $branchId, $s, $e, $profiles, $rules, $anchor, $alone, $leaves);
        // one-off items whose month is over and that no approved payslip holds yet, whoever has left meanwhile
        $extras = DB::table('payroll_extras as x')->leftJoin('students as st', 'st.id', '=', 'x.student_id')
            ->where('x.company_id', $companyId)->where('x.branch_id', $branchId)->where('x.period', '<=', CarbonImmutable::parse($e)->addDay()->startOfMonth()->subMonth()->toDateString())
            ->whereNotIn('x.id', self::paidExtras($companyId))->orderBy('x.created_at')
            ->get(['x.id', 'x.profile_id', 'x.direction', 'x.label', 'x.amount', 'x.reason', 'x.student_id', 'st.first_name', 'st.last_name', 'st.admission_no'])
            ->filter(fn ($x) => self::payable($profiles[$x->profile_id]))->groupBy('profile_id');
        $owed = CarryForward::balances($companyId, $branchId, null, $run);
        $ids = collect($home->keys())->merge(array_column($basis, 'profile_id'))->merge(array_keys($teaching))->merge(array_keys($owed))->merge($extras->keys())->unique()->values();

        // ---- reset automatic content, keep manual items
        $lines = PayrollRunLine::query()->where('run_id', $run->id)->get()->keyBy('profile_id');
        PayrollShareBasis::query()->where('run_id', $run->id)->delete();
        PayrollRunItem::query()->whereIn('line_id', $lines->where('by_hand', false)->pluck('id'))->where('is_manual', false)->delete();
        // on a payslip made by hand: only the adjustments that were there before (at their own amount), to know what "automatic" would be
        $byHand = $lines->where('by_hand', true)->pluck('id')->flip();
        $manual = PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->where('is_manual', true)->get()
            ->reject(fn ($m) => $byHand->has($m->line_id) && $m->auto_amount === null)->groupBy('line_id');

        $ids = $ids->merge($lines->filter(fn ($l) => $l->by_hand || $manual->has($l->id))->keys())->unique();
        $absences = DB::table('teacher_absences')->where('company_id', $companyId)->whereIn('profile_id', $ids)->whereBetween('absent_on', [$s, $e])
            ->orderBy('absent_on')->get()->groupBy('profile_id');
        $basisBy = collect($basis)->groupBy('profile_id');
        $courseNames = DB::table('courses')->where('company_id', $companyId)->pluck('name', 'id');

        foreach ($ids as $profileId) {
            $p = $profiles->get($profileId);
            if ($p === null) {
                continue;
            }
            $isHome = $home->has($profileId);
            $items = [];

            if ($isHome) {
                $away = $leaves->get($profileId, collect());
                foreach ([['base_salary', 'base'], ['allowance', 'allowance'], ['monthly_fine', 'fine']] as [$rule, $kind]) {
                    foreach ($open[$profileId] as [$from, $to]) {
                        $items = array_merge($items, $this->monthly($rules, $profileId, $rule, $kind, $from, $to, $months));
                    }
                }
                // a day inside an absence from - to is already dealt with there
                $items = array_merge($items, $this->absenceItems($rules, $profileId, $absences->get($profileId, collect())->filter(fn ($a) => self::within($open[$profileId], $a->absent_on)
                    && ! $away->contains(fn ($l) => $l->starts_on <= $a->absent_on && $l->ends_on >= $a->absent_on))));
            }

            $items = array_merge($items, $this->extraItems($extras->get($profileId, collect())), $teaching[$profileId] ?? [],
                $this->shareItems($basisBy->get($profileId, collect())->where('left_out', false), $courseNames));
            if ($isHome) {
                $items = array_merge($items, $this->leaveItems($rules, $profileId, $away, $open[$profileId], $months, PayPeriod::days($s, $e), $items));
            }

            $line = $lines->get($profileId);
            $manualItems = $line ? $manual->get($line->id, collect()) : collect();

            if (! $line?->by_hand && $items === [] && $manualItems->isEmpty() && ! $basisBy->get($profileId, collect())->contains('left_out', true) && ! isset($owed[$profileId])) {
                if ($line !== null) {
                    $line->delete();
                }

                continue;
            }

            if ($line === null) {
                $line = new PayrollRunLine(['run_id' => $run->id, 'profile_id' => $profileId, 'name' => $p->name, 'designation' => $p->designation]);
                $line->save();
            } else {
                $line->forceFill(['name' => $p->name, 'designation' => $p->designation]);
            }

            // retention, money brought forward and advance recovery come last: they depend on the totals above (manual items included)
            $all = array_merge($items, $manualItems->map(fn ($m) => ['kind' => $m->kind, 'amount' => Paisa::of($m->auto_amount ?? $m->amount)])->all());
            $retain = $this->retentionItem($rules, $profileId, $e, $all, fn () => SecurityLedger::balanceCents($companyId, $profileId));
            if ($retain !== null) {
                $items[] = $retain;
            }
            $available = self::sum($all, self::EARN) - self::sum($all, self::DEDUCT) - ($retain['amount'] ?? 0);
            if (($carried = CarryForward::item($owed[$profileId] ?? 0, $available)) !== null) {
                $items[] = $carried;
                $available -= $carried['amount'];
            }
            if ($isHome) {
                foreach ($this->advanceItems($companyId, $branchId, $profileId, $e, (string) $run->id, $available) as $adv) {
                    $items[] = $adv;
                    $available -= $adv['amount'];
                }
            }

            // what the payslip is, or would be, when worked out: shown beside a payslip made by hand
            $line->forceFill(['auto_net' => Paisa::money($available)]);
            foreach ($line->by_hand ? [] : $items as $item) {
                $model = new PayrollRunItem(['line_id' => $line->id, 'sort' => $item['sort'] ?? self::ORDER[$item['kind']] ?? 30, 'amount' => Paisa::money($item['amount'])] + $item);
                $model->save();
            }

            foreach ($basisBy->get($profileId, collect()) as $b) {
                PayrollShareBasis::query()->create([
                    'branch_id' => $branchId, 'run_id' => $run->id, 'line_id' => $line->id, 'profile_id' => $profileId, 'source' => $b['source'],
                    'source_key' => $b['source_key'], 'allocation_id' => $b['allocation_id'], 'invoice_line_id' => $b['invoice_line_id'], 'invoice_id' => $b['invoice_id'],
                    'payment_id' => $b['payment_id'], 'student_id' => $b['student_id'], 'course_id' => $b['course_id'], 'program_id' => $b['program_id'],
                    'basis_on' => $b['basis_on'], 'fee_amount' => Paisa::money($b['fee']), 'weight_share' => $b['weight_share'],
                    'percent' => Paisa::money($b['percent']), 'share_amount' => Paisa::money($b['share']), 'rule_id' => $b['rule_id'], 'left_out' => $b['left_out'],
                ]);
            }

            self::refreshTotals($line);
        }

        $run->forceFill(['computed_at' => now()])->save();
    }

    /** Total paisa of the items of some kinds. @param list<array<string, mixed>> $items @param list<string> $kinds */
    public static function sum(array $items, array $kinds): int
    {
        return array_sum(array_map(fn ($i) => in_array($i['kind'], $kinds, true) ? $i['amount'] : 0, $items));
    }

    /** Is the person on the payroll at all? Somebody who left still gets what they earned; "switched off" without a last day means not paid. */
    public static function payable(object $profile): bool
    {
        return (bool) $profile->is_active || $profile->left_on !== null;
    }

    /** @param Collection<string, object> $profiles @return array{0: list<array<string, mixed>>, 1: ShareCalculator} basis rows of the run and the calculator that made them */
    private function shares(PayrollRun $run, Collection $profiles, RuleBook $rules): array
    {
        $end = $run->ends_on->toDateString();
        $earlier = DB::table('payroll_runs')->where('company_id', $run->company_id)->where('branch_id', $run->branch_id)->whereNull('only_profile_id')->where('starts_on', '<', $run->starts_on->toDateString())
            ->orderBy('starts_on')->get(['starts_on', 'share_from', 'ends_on', 'basis', 'computed_at']);
        $picks = array_map(fn (array $who) => array_values(array_filter($who, fn (array $w) => $profiles->has($w['profile']) && self::payable($profiles->get($w['profile'])))), $rules->picks());
        $calc = new ShareCalculator;
        $basis = $calc->compute((string) $run->company_id, (string) $run->branch_id, $run->share_from->toDateString(), $end, $run->basis, PayrollSettings::feeKinds((string) $run->company_id),
            function (string $profileId, string $branch, ?string $course, ?string $program, string $date, ?string $student, ?string $enrollment, bool $outside) use ($rules): ?array {
                $r = $rules->scoped($profileId, 'fee_share', $branch, $course, $program, $date, $student, $enrollment, $outside);

                return $r === null ? null : [(string) $r->id, Paisa::pct($r->percent)];
            }, $picks, $earlier);

        return [$basis, $calc];
    }

    /**
     * New fees of this payroll that give nobody a share although they may have to: a teacher without a pay record (or switched off), a class
     * without a teacher, or somebody with a share of fees that does not cover this class or day. People on other pay are not listed.
     *
     * @return list<array{who: string, why: string, fee: string}> why: no_record | no_teacher | no_rule
     */
    public function unshared(PayrollRun $run): array
    {
        $companyId = (string) $run->company_id;
        $profiles = DB::table('payroll_profiles')->where('company_id', $companyId)->get()->keyBy('id');
        $rules = new RuleBook($companyId, $profiles->keys()->all());
        if (! $profiles->contains(fn ($p) => $rules->has($p->id, ['fee_share']))) {
            return [];
        }
        [, $calc] = $this->shares($run, $profiles, $rules);
        $sum = [];
        foreach ($calc->unshared() as $u) {
            if ($u['profile'] !== null) {
                $who = $rules->has($u['profile'], ['fee_share']) ? [$profiles->get($u['profile'])->name, 'no_rule'] : null;
            } else {
                $missing = array_keys(array_filter($calc->teachersOf($companyId, $u['item']), fn (array $t) => $t['profile'] === null && $t['weight'] > 0));
                $who = $missing === [] ? ['', 'no_teacher'] : [DB::table('users')->whereIn('id', $missing)->orderBy('name')->pluck('name')->implode(', '), 'no_record'];
            }
            if ($who !== null) {
                $sum[implode('|', array_reverse($who))] = ($sum[implode('|', array_reverse($who))] ?? 0) + $u['fee'];
            }
        }
        arsort($sum);

        return array_map(fn (string $k, int $fee) => ['who' => explode('|', $k, 2)[1], 'why' => explode('|', $k, 2)[0], 'fee' => Paisa::money($fee)], array_keys($sum), $sum);
    }

    /** Recompute the cached totals of a payslip from its items (same transaction). */
    public static function refreshTotals(PayrollRunLine $line): void
    {
        $rows = DB::table('payroll_run_items')->where('line_id', $line->id)->groupBy('kind')->selectRaw('kind, SUM(amount) AS total')->pluck('total', 'kind');
        $sum = fn (array $kinds) => array_sum(array_map(fn ($k) => Paisa::of($rows[$k] ?? 0), $kinds));
        $line->forceFill([
            'earnings' => Paisa::money($sum(self::EARN)),
            'deductions' => Paisa::money($sum(self::DEDUCT)),
            'retention' => Paisa::money($sum(['retention'])),
            'recovery' => Paisa::money($sum(['advance'])),
        ])->save();
    }

    /**
     * Monthly amounts (base salary, allowance, monthly fine) pro-rated by the days each rule and the employment cover.
     *
     * @param  list<array{from: string, to: string, days: int}>  $months  PayPeriod::months()
     * @return list<array<string, mixed>>
     */
    public function monthly(RuleBook $rules, string $profileId, string $ruleKind, string $itemKind, string $from, string $to, array $months): array
    {
        return array_merge(...array_map(fn (array $m) => max($from, $m['from']) > min($to, $m['to']) ? []
            : $this->oneMonth($rules, $profileId, $ruleKind, $itemKind, max($from, $m['from']), min($to, $m['to']), $m['days']), $months));
    }

    /** @return list<array<string, mixed>> */
    private function oneMonth(RuleBook $rules, string $profileId, string $ruleKind, string $itemKind, string $from, string $to, int $daysInMonth): array
    {
        $out = [];
        $hours = $ruleKind === 'base_salary' ? $rules->on($profileId, 'work_hours', $to) : null;
        foreach ($rules->overlapping($profileId, $ruleKind, $from, $to) as $r) {
            $a = max($from, (string) $r->effective_from);
            $b = min($to, (string) ($r->effective_to ?? $to));
            $days = (int) CarbonImmutable::parse($a)->diffInDays(CarbonImmutable::parse($b)) + 1;
            $full = Paisa::of($r->amount);
            $cents = $days >= $daysInMonth ? $full : Paisa::prorate($full, (int) $days, $daysInMonth);
            if ($cents <= 0) {
                continue;
            }
            $name = match ($ruleKind) {
                'base_salary' => 'Basic salary',
                'allowance' => $r->label ?: 'Allowance',
                default => $r->label ?: 'Monthly fine',
            };
            $out[] = ['kind' => $itemKind, 'label' => $name.($days < $daysInMonth ? ' ('.(int) $days.'/'.$daysInMonth.' days)' : ''), 'amount' => $cents,
                'qty' => (string) $days, 'rate' => $r->amount, 'rule_id' => $r->id, 'meta' => ['from' => $a, 'to' => $b, 'days_in_month' => $daysInMonth]
                    + ($hours === null ? [] : ['hours' => (string) $hours->amount, 'time_from' => $hours->time_from, 'time_to' => $hours->time_to])];
        }

        return $out;
    }

    /** @param Collection<int, object> $absences @return list<array<string, mixed>> */
    public function absenceItems(RuleBook $rules, string $profileId, $absences): array
    {
        $out = [];
        foreach ($absences as $a) {
            if ($a->is_paid) {
                continue;
            }
            $rule = $rules->on($profileId, 'absence_deduction', (string) $a->absent_on);
            if ($a->deduct_amount !== null) {
                $cents = Paisa::of($a->deduct_amount);
            } elseif ($rule !== null) {
                $cents = $rule->unit === 'per_class' ? Paisa::of($rule->amount) * max(0, (int) $a->classes_missed) : Paisa::of($rule->amount);
            } else {
                continue;
            }
            if ($cents <= 0) {
                continue;
            }
            $what = ['leave' => 'Unpaid leave', 'absent' => 'Absent', 'missed_class' => 'Missed class'][$a->kind] ?? 'Absence';
            $out[] = ['kind' => 'absence', 'label' => $what.' '.CarbonImmutable::parse($a->absent_on)->format('d-M').($a->kind === 'missed_class' ? ' ('.$a->classes_missed.')' : '').($a->reason ? ': '.mb_substr($a->reason, 0, 60) : ''),
                'amount' => $cents, 'qty' => (string) ($rule?->unit === 'per_class' ? $a->classes_missed : 1), 'rate' => $rule?->amount, 'rule_id' => $rule?->id, 'meta' => ['date' => $a->absent_on, 'absence_kind' => $a->kind, 'fixed' => $a->deduct_amount !== null]];
        }

        return $out;
    }

    /**
     * Absence from one day to another: the fixed salary of those calendar days is cut (all, half or a typed amount); the fee share only
     * when asked for, by days of the whole payroll. Never more than there is to cut.
     *
     * @param  Collection<int, object>  $leaves
     * @param  list<array{string, string}>  $parts  the days to pay
     * @param  list<array{from: string, to: string, days: int}>  $months
     * @param  list<array<string, mixed>>  $items  the payslip so far
     * @return list<array<string, mixed>>
     */
    public function leaveItems(RuleBook $rules, string $profileId, Collection $leaves, array $parts, array $months, int $periodDays, array $items): array
    {
        $out = [];
        $left = ['pay' => self::sum($items, ['base']), 'share' => max(0, self::sum($items, ['share']) - self::sum($items, ['clawback']))];
        $share = $left['share'];
        $cut = function (string $of, int $cents, array $item) use (&$out, &$left): void {
            $cents = min($cents, $left[$of]);
            if ($cents > 0) {
                $left[$of] -= $cents;
                $out[] = ['kind' => 'absence', 'amount' => $cents] + $item;
            }
        };
        foreach ($leaves->crossJoin($parts) as [$l, [$from, $to]]) {
            [$a, $b] = [max($from, $l->starts_on), min($to, $l->ends_on)];
            if ($a > $b || $l->pay === 'paid') {
                continue;
            }
            $days = PayPeriod::days($a, $b);
            $half = $l->pay === 'half';
            $label = ['unpaid' => 'Not paid', 'half' => 'Half paid', 'custom' => 'Absence'][$l->pay].' '.PayPeriod::title($a, $b).' ('.$days.' day'.($days === 1 ? '' : 's').')'.($l->reason ? ': '.mb_substr($l->reason, 0, 60) : '');
            $meta = ['leave_id' => $l->id, 'from' => $a, 'to' => $b, 'half' => $half];
            if ($l->pay === 'custom') {
                // spread over the payrolls it touches; the parts add up to the typed amount
                $all = PayPeriod::days($l->starts_on, $l->ends_on);
                $upTo = fn (int $n) => Paisa::prorate(Paisa::of($l->amount), $n, $all);
                $before = PayPeriod::days($l->starts_on, $a) - 1;
                $cents = $upTo($before + $days) - $upTo($before);
                if ($cents > 0) {
                    $out[] = ['kind' => 'absence', 'label' => $label, 'amount' => $cents, 'qty' => (string) $days, 'meta' => $meta + ['fixed' => true]];
                }

                continue;
            }
            foreach ($months as $m) {
                [$x, $y] = [max($a, $m['from']), min($b, $m['to'])];
                foreach ($x > $y ? [] : $rules->overlapping($profileId, 'base_salary', $x, $y) as $r) {
                    $n = PayPeriod::days(max($x, (string) $r->effective_from), min($y, (string) ($r->effective_to ?? $y)));
                    $cents = Paisa::prorate(Paisa::of($r->amount), $n, $m['days']);
                    $cut('pay', $half ? intdiv($cents + 1, 2) : $cents, ['label' => $label, 'qty' => (string) $n, 'rate' => $r->amount, 'rule_id' => $r->id, 'meta' => $meta + ['days_in_month' => $m['days']]]);
                }
            }
            if ($l->cut_share && $share > 0) {
                $cents = Paisa::prorate($share, $days, $periodDays);
                $cut('share', $half ? intdiv($cents + 1, 2) : $cents, ['label' => mb_substr('Fee share, '.lcfirst($label), 0, 160), 'qty' => (string) $days, 'basis' => Paisa::money($share),
                    'meta' => $meta + ['cut' => 'share', 'days_in_month' => $periodDays]]);
            }
        }

        return $out;
    }

    /** One-off earnings and deductions entered for the month. @param Collection<int, object> $extras @return list<array<string, mixed>> */
    private function extraItems(Collection $extras): array
    {
        return $extras->map(function ($x) {
            $student = $x->student_id === null ? '' : trim($x->first_name.' '.$x->last_name).' ('.$x->admission_no.')';
            $detail = implode(' - ', array_filter([$student, (string) $x->reason]));

            return ['kind' => $x->direction === 'earning' ? 'bonus' : 'deduction', 'label' => mb_substr($x->label.($detail === '' ? '' : ': '.$detail), 0, 160),
                'amount' => Paisa::of($x->amount), 'meta' => ['extra_id' => $x->id, 'type' => $x->label, 'detail' => $detail]];
        })->all();
    }

    /** Fee share and clawback items, one per course and percent. @param \Illuminate\Support\Collection<int, array<string, mixed>> $rows @return list<array<string, mixed>> */
    public function shareItems($rows, $courseNames): array
    {
        $out = [];
        foreach ($rows->groupBy(fn ($r) => ($r['share'] < 0 || $r['fee'] < 0 ? 'c' : 's').'|'.($r['course_id'] ?? '-').'|'.$r['percent']) as $group) {
            $first = $group->first();
            $claw = $first['share'] < 0 || $first['fee'] < 0;
            $share = abs((int) $group->sum('share'));
            $fee = abs((int) $group->sum('fee'));
            if ($share === 0) {
                continue;
            }
            $course = $first['course_id'] ? ($courseNames[$first['course_id']] ?? 'Course') : 'Fees';
            $students = $group->pluck('student_id')->unique()->count();
            $pct = rtrim(rtrim(Paisa::money($first['percent']), '0'), '.');
            $out[] = ['kind' => $claw ? 'clawback' : 'share', 'label' => ($claw ? 'Share returned (voided / refunded fees): ' : 'Fee share: ').$course.' · '.$students.' student'.($students === 1 ? '' : 's').' · '.$pct.'%',
                'amount' => $share, 'qty' => (string) $students, 'percent' => Paisa::money($first['percent']), 'basis' => Paisa::money($fee), 'course_id' => $first['course_id'],
                'rule_id' => $first['rule_id'], 'meta' => ['students' => $students, 'pieces' => $group->count()]];
        }

        return $out;
    }

    /**
     * Per class / per hour / per student pay on the branch's classes, per teacher with such a rule. A class = (date, time slot, room)
     * on a working day inside the course run, not on a day the teacher was absent.
     *
     * @return array<string, list<array<string, mixed>>> profile id => items
     */
    private function teaching(string $companyId, string $branchId, string $s, string $e, $profiles, RuleBook $rules, string $anchor, Collection $alone, Collection $leaves): array
    {
        $byUser = $profiles->filter(fn ($p) => $p->user_id !== null && self::payable($p) && $rules->has($p->id, ['per_class', 'per_hour', 'per_student']))->keyBy('user_id');
        if ($byUser->isEmpty()) {
            return [];
        }

        $share = new ShareCalculator;
        $runs = $share->linkQuery($companyId)->whereIn('l.teacher_id', $byUser->keys())
            ->join('enrollment_items as ei', 'ei.id', '=', 'l.enrollment_item_id')
            ->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->where('e.branch_id', $branchId)->where('ei.status', '<>', 'skipped')->whereNotIn('e.status', ['dropped'])
            ->where('ei.starts_on', '<=', $e)->where('ei.ends_on', '>=', $anchor)
            ->get(['l.teacher_id', 'ei.id as item_id', 'ei.course_id', 'e.program_id', 'e.student_id', 'ei.slot_id', 'ei.room_id', 'ei.slot_count', 'ei.slot_ids', 'ei.starts_on', 'ei.ends_on']);
        if ($runs->isEmpty()) {
            return [];
        }

        $calendar = WorkingCalendar::for($companyId, $branchId);
        $absent = DB::table('teacher_absences')->where('company_id', $companyId)->whereIn('profile_id', $byUser->pluck('id'))->whereBetween('absent_on', [$s, $e])->where('is_paid', false)
            ->get(['profile_id', 'absent_on'])->groupBy('profile_id')->map(fn ($g) => $g->pluck('absent_on')->flip());
        $courseNames = DB::table('courses')->where('company_id', $companyId)->pluck('name', 'id');
        $itemSlots = app(ItemSlots::class);
        $out = [];

        foreach ($runs->groupBy('teacher_id') as $userId => $items) {
            $p = $byUser->get((int) $userId);
            $parts = PayPeriod::without($s, min($e, (string) ($p->left_on ?? $e)), $alone->get($p->id, collect())->all());
            if ($parts === []) {
                continue;
            }
            $away = $leaves->get($p->id, collect());
            $off = $absent->get($p->id, collect());
            $classes = [];   // key => [course, program, minutes, date]
            $counted = [];   // day|slot|room => true: an hour with several students, or in two overlapping runs, is taught (and paid) once
            foreach ($items as $it) {
                // slot id => minutes of every hour of the run (chosen hours may have a gap); without a seat, 60 minutes per hour
                $hours = $itemSlots->of($branchId, $it)->mapWithKeys(fn ($s) => [$s->id => CapacityService::slotMinutes($s)])->all()
                    ?: ['x' => 60 * max(1, (int) $it->slot_count)];
                for ($d = CarbonImmutable::parse(max($parts[0][0], (string) $it->starts_on)); $d->toDateString() <= min(end($parts)[1], (string) $it->ends_on); $d = $d->addDay()) {
                    $day = $d->toDateString();
                    // a paid absence (or one with an own amount) pays the classes of the day as usual, half pays half, unpaid nothing
                    $pay = $away->first(fn ($l) => $l->starts_on <= $day && $l->ends_on >= $day)?->pay;
                    if (! self::within($parts, $day) || ($pay === null ? $off->has($day) : $pay === 'unpaid') || ! $calendar->isWorkingDay($d)) {
                        continue;
                    }
                    $place = $it->room_id ?? $it->course_id;
                    $key = $day.'|'.($it->slot_id ?? 'x').'|'.$place;
                    $classes[$key] ??= ['course' => $it->course_id, 'program' => $it->program_id, 'minutes' => 0, 'date' => $day, 'half' => $pay === 'half'];
                    foreach ($hours as $slotId => $minutes) {
                        if (! isset($counted["{$day}|{$slotId}|{$place}"])) {
                            $counted["{$day}|{$slotId}|{$place}"] = true;
                            $classes[$key]['minutes'] += $minutes;
                        }
                    }
                }
            }

            $groups = [];
            foreach ($classes as $c) {
                foreach (['per_class', 'per_hour'] as $kind) {
                    $r = $rules->scoped($p->id, $kind, $branchId, $c['course'], $c['program'], $c['date']);
                    if ($r === null) {
                        continue;
                    }
                    $g = &$groups[$kind.'|'.$c['course'].'|'.$r->id.($c['half'] ? '|half' : '')];
                    $g ??= ['kind' => $kind, 'course' => $c['course'], 'rule' => $r, 'qty' => 0, 'minutes' => 0, 'half' => $c['half']];
                    $g['qty']++;
                    $g['minutes'] += $c['minutes'];
                    unset($g);
                }
            }
            foreach ($groups as $g) {
                $item = $this->teachingItem($g['kind'], $g['rule'], $courseNames[$g['course']] ?? 'Course', $g['course'], $g['qty'], $g['minutes']);
                if ($item !== null && $g['half']) {
                    $item = ['amount' => intdiv($item['amount'], 2), 'label' => $item['label'].' (half paid)', 'meta' => ['half' => true]] + $item;
                }
                if ($item !== null && $item['amount'] > 0) {
                    $out[$p->id][] = $item;
                }
            }
            foreach ($this->perStudent($rules, $p, $branchId, $items, $parts, $anchor, $away, $courseNames) as $item) {
                $out[$p->id][] = $item;
            }
        }

        return $out;
    }

    /**
     * Pay per student: one monthly rate for every student taught in a course during a month, however short. A month paid in parts is
     * paid by its days, and each part tops up to what the month has earned so far, so the parts add up to the whole month (a student who
     * finished early or started late included). Whoever leaves gets the rest of the month with the last payslip. Days of an unpaid
     * absence are cut by calendar days, half paid ones by half.
     *
     * @param  Collection<int, object>  $items  course runs of the teacher since $anchor
     * @param  list<array{string, string}>  $parts  the days to pay
     * @param  Collection<int, object>  $away
     * @param  Collection<string, string>  $courseNames
     * @return list<array<string, mixed>>
     */
    private function perStudent(RuleBook $rules, object $p, string $branchId, Collection $items, array $parts, string $anchor, Collection $away, Collection $courseNames): array
    {
        $out = [];
        // what the month has earned up to a day: [paisa, students, rule, half days that count]
        $earned = function (array $m, string $courseId, string $day) use ($rules, $p, $branchId, $items, $away): array {
            $last = min($day, (string) ($p->left_on ?? $day));
            $taught = $items->where('course_id', $courseId)->where('starts_on', '<=', $last)->where('ends_on', '>=', $m['from']);
            if ($day < $m['from'] || $taught->isEmpty()) {
                return [0, 0, null, 0];
            }
            $program = $taught->first()->program_id;
            $r = $rules->scoped($p->id, 'per_student', $branchId, $courseId, $program, $last) ?? $rules->scoped($p->id, 'per_student', $branchId, $courseId, $program, $m['from']);
            $half = 2 * ($p->left_on !== null && $p->left_on <= $day ? $m['days'] : PayPeriod::days($m['from'], $day));
            foreach ($away as $l) {
                $half -= PayPeriod::days(max($m['from'], $l->starts_on), min($last, $l->ends_on)) * (['unpaid' => 2, 'half' => 1][$l->pay] ?? 0);
            }
            $n = $taught->pluck('student_id')->unique()->count();

            return [$r === null ? 0 : Paisa::prorate(Paisa::of($r->amount) * $n, $half, 2 * $m['days']), $n, $r, $half];
        };
        foreach ($parts as [$from, $to]) {
            foreach (PayPeriod::months($anchor, $to) as $m) {
                [$x, $y] = [max($from, $m['from']), min($to, $m['to'])];
                foreach ($x > $y ? [] : $items->pluck('course_id')->unique() as $courseId) {
                    [$now, $n, $r, $half] = $earned($m, $courseId, $y);
                    [$before] = $earned($m, $courseId, CarbonImmutable::parse($x)->subDay()->toDateString());
                    if ($now > $before) {
                        $days = rtrim(rtrim(number_format($half / 2, 1, '.', ''), '0'), '.');
                        $out[] = ['amount' => $now - $before, 'meta' => ($half < 2 * $m['days'] ? ['part' => [$days, $m['days']]] : []) + ($before > 0 ? ['before' => Paisa::money($before)] : [])]
                            + $this->teachingItem('per_student', $r, $courseNames[$courseId] ?? 'Course', $courseId, $n, 0);
                    }
                }
            }
        }

        return $out;
    }

    /** First day of the pay month a payroll is in: its own first day, unless earlier payrolls of the branch paid only a part of the month. */
    private function monthAnchor(PayrollRun $run): string
    {
        $startDay = PayrollSettings::startDay((string) $run->company_id);
        $anchor = null;
        foreach (DB::table('payroll_runs')->where('branch_id', $run->branch_id)->whereNull('only_profile_id')->where('starts_on', '<', $run->starts_on->toDateString())->orderBy('starts_on')->get(['starts_on', 'ends_on']) as $r) {
            $from = $anchor === null || (int) substr($r->starts_on, 8) === $startDay ? $r->starts_on : $anchor;
            $months = PayPeriod::months($from, $r->ends_on);
            $last = end($months);
            $anchor = PayPeriod::days($last['from'], $last['to']) === $last['days'] ? null : $last['from'];
        }

        return $anchor === null || $run->starts_on->day === $startDay ? $run->starts_on->toDateString() : $anchor;
    }

    /** @param list<array{string, string}> $parts */
    private static function within(array $parts, string $day): bool
    {
        return array_filter($parts, fn (array $x) => $x[0] <= $day && $day <= $x[1]) !== [];
    }

    /** Ids of the one-off items an approved payslip holds (also when set to 0 by hand). @return list<string> */
    public static function paidExtras(string $companyId, ?string $profileId = null): array
    {
        return DB::table('payroll_run_items as it')->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')->join('payroll_runs as r', 'r.id', '=', 'l.run_id')
            ->where('l.company_id', $companyId)->when($profileId !== null, fn ($q) => $q->where('l.profile_id', $profileId))->where('r.status', '<>', 'draft')
            ->whereRaw(Sql::json('it.meta', 'extra_id').' IS NOT NULL')->selectRaw(Sql::json('it.meta', 'extra_id').' AS id')->pluck('id')->unique()->values()->all();
    }

    /** Payslip item of classes, hours or students at a rate. @return ?array<string, mixed> */
    public function teachingItem(string $kind, object $rule, string $course, ?string $courseId, int $qty, int $minutes): ?array
    {
        $rate = Paisa::of($rule->amount);
        $hours = (string) round($minutes / 60, 2);
        [$cents, $label, $shown] = match ($kind) {
            'per_hour' => [Paisa::prorate($rate, $minutes, 60), 'Teaching hours: '.$course.' · '.$hours.' h', $hours],
            'per_student' => [$rate * $qty, 'Per student: '.$course.' · '.$qty.' student'.($qty === 1 ? '' : 's'), (string) $qty],
            default => [$rate * $qty, 'Classes taught: '.$course.' · '.$qty, (string) $qty],
        };

        return $cents > 0 ? ['kind' => $kind, 'label' => $label, 'amount' => $cents, 'qty' => $shown, 'rate' => $rule->amount, 'course_id' => $courseId, 'rule_id' => $rule->id] : null;
    }

    /**
     * Security retention (rule active at month end), limited by the cap. Security paid back in the same payslip is not pay: nothing is
     * held from it again. $held() = paisa held so far (asked only when the rule has a cap).
     *
     * @param  list<array<string, mixed>>  $items  every other item of the payslip
     * @return ?array<string, mixed>
     */
    public function retentionItem(RuleBook $rules, string $profileId, string $end, array $items, callable $held): ?array
    {
        $r = $rules->on($profileId, 'security_retention', $end);
        if ($r === null) {
            return null;
        }
        $base = $r->unit === 'share'
            ? self::sum($items, ['share']) - self::sum($items, ['clawback']) - self::sum(array_filter($items, fn ($i) => ($i['meta']['cut'] ?? null) === 'share'), ['absence'])
            : self::sum($items, self::EARN) - self::sum($items, ['release']) - self::sum($items, self::DEDUCT);
        if ($base <= 0) {
            return null;
        }
        $cents = Paisa::percentOf($base, Paisa::pct($r->percent));
        if ($r->cap !== null) {
            $cents = min($cents, max(0, Paisa::of($r->cap) - $held()));
        }
        if ($cents <= 0) {
            return null;
        }
        $pct = rtrim(rtrim(Paisa::money(Paisa::pct($r->percent)), '0'), '.');

        return ['kind' => 'retention', 'label' => 'Security deposit held: '.$pct.'% of '.($r->unit === 'share' ? 'fee share' : 'pay').' Rs '.number_format($base / 100, 2),
            'amount' => $cents, 'percent' => $r->percent, 'basis' => Paisa::money($base), 'rule_id' => $r->id, 'meta' => ['unit' => $r->unit]];
    }

    /** Advance / loan instalments of the branch, never more than the pay left. @return list<array<string, mixed>> */
    private function advanceItems(string $companyId, string $branchId, string $profileId, string $end, string $runId, int $available): array
    {
        $out = [];
        $advances = DB::table('payroll_advances')->where('company_id', $companyId)->where('branch_id', $branchId)->where('profile_id', $profileId)
            ->where('status', 'active')->where('given_on', '<=', $end)->orderBy('given_on')->get();
        foreach ($advances as $a) {
            if ($available <= 0) {
                break;
            }
            $outstanding = Paisa::of($a->amount) - AdvanceLedger::recoveredCents($companyId, (string) $a->id, $runId);
            $take = min(Paisa::of($a->instalment), $outstanding, $available);
            if ($take <= 0) {
                continue;
            }
            $out[] = ['kind' => 'advance', 'label' => ($a->kind === 'loan' ? 'Loan' : 'Advance').' repayment (given '.CarbonImmutable::parse($a->given_on)->format('d-M-Y').', balance Rs '.number_format(($outstanding - $take) / 100, 2).' after this)',
                'amount' => $take, 'advance_id' => $a->id, 'basis' => Paisa::money($outstanding)];
            $available -= $take;
        }

        return $out;
    }

    public static function uuid(): string
    {
        return (string) Str::uuid7();
    }
}
