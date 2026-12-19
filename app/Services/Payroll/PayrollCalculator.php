<?php

namespace App\Services\Payroll;

use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Models\Payroll\PayrollRunLine;
use App\Models\Payroll\PayrollShareBasis;
use App\Services\Calendar\WorkingCalendar;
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

    public function calculate(PayrollRun $run): void
    {
        $companyId = (string) $run->company_id;
        $branchId = (string) $run->branch_id;
        $start = CarbonImmutable::parse($run->period)->startOfMonth();
        $end = $start->endOfMonth();
        [$s, $e] = [$start->toDateString(), $end->toDateString()];
        $daysInMonth = $start->daysInMonth;

        $profiles = DB::table('payroll_profiles')->where('company_id', $companyId)->get()->keyBy('id');
        $rules = new RuleBook($companyId, $profiles->keys()->all());

        // ---- fee share deltas
        // late-entered money (received before share_from, keyed in after it) is caught only once an earlier payroll exists:
        // the first payroll of a branch starts clean from its own month
        $hasEarlier = DB::table('payroll_runs')->where('company_id', $companyId)->where('branch_id', $branchId)->where('period', '<', $s)->exists();
        $basis = (new ShareCalculator)->compute($companyId, $branchId, $run->share_from->toDateString(), $e, $run->basis, PayrollSettings::feeKinds($companyId),
            function (string $profileId, string $branch, ?string $course, ?string $program, string $date) use ($rules): ?array {
                $r = $rules->scoped($profileId, 'fee_share', $branch, $course, $program, $date);

                return $r === null ? null : [(string) $r->id, Paisa::pct($r->percent)];
            }, $hasEarlier);

        // ---- who is paid in this run
        $home = $profiles->filter(fn ($p) => $p->branch_id === $branchId && $p->joined_on <= $e && ($p->left_on === null || $p->left_on >= $s)
            && ($p->is_active || $p->left_on !== null));
        $teaching = $this->teaching($companyId, $branchId, $s, $e, $profiles, $rules);
        $ids = collect($home->keys())->merge(array_column($basis, 'profile_id'))->merge(array_keys($teaching))->unique()->values();

        // ---- reset automatic content, keep manual items
        $lines = PayrollRunLine::query()->where('run_id', $run->id)->get()->keyBy('profile_id');
        PayrollShareBasis::query()->where('run_id', $run->id)->delete();
        PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->where('is_manual', false)->delete();
        $manual = PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->get()->groupBy('line_id');

        $ids = $ids->merge($lines->filter(fn ($l) => $manual->has($l->id))->keys())->unique();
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
                $empFrom = max($s, (string) $p->joined_on);
                $empTo = min($e, (string) ($p->left_on ?? $e));
                $items = array_merge($items,
                    $this->monthly($rules, $profileId, 'base_salary', 'base', $empFrom, $empTo, $daysInMonth),
                    $this->monthly($rules, $profileId, 'allowance', 'allowance', $empFrom, $empTo, $daysInMonth),
                    $this->monthly($rules, $profileId, 'monthly_fine', 'fine', $empFrom, $empTo, $daysInMonth),
                    $this->absenceItems($rules, $profileId, $absences->get($profileId, collect())));
            }

            $items = array_merge($items, $teaching[$profileId] ?? [], $this->shareItems($basisBy->get($profileId, collect()), $courseNames));

            $line = $lines->get($profileId);
            $manualItems = $line ? $manual->get($line->id, collect()) : collect();

            if ($items === [] && $manualItems->isEmpty()) {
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

            // retention and advance recovery come last: they depend on the totals above (manual items included)
            $sum = fn (array $kinds) => array_sum(array_map(fn ($i) => in_array($i['kind'], $kinds, true) ? $i['amount'] : 0, $items))
                + $manualItems->filter(fn ($m) => in_array($m->kind, $kinds, true))->sum(fn ($m) => Paisa::of($m->amount));
            $earn = $sum(self::EARN);
            $deduct = $sum(self::DEDUCT);
            $retain = $this->retention($rules, $companyId, $profileId, $e, $earn - $deduct, $sum(['share']) - $sum(['clawback']));
            if ($retain !== null) {
                $items[] = $retain;
            }
            $available = $earn - $deduct - ($retain['amount'] ?? 0);
            if ($isHome) {
                foreach ($this->advanceItems($companyId, $branchId, $profileId, $e, (string) $run->id, $available) as $adv) {
                    $items[] = $adv;
                    $available -= $adv['amount'];
                }
            }

            foreach ($items as $item) {
                $model = new PayrollRunItem(['line_id' => $line->id, 'sort' => self::ORDER[$item['kind']] ?? 30, 'amount' => Paisa::money($item['amount'])] + $item);
                $model->save();
            }

            foreach ($basisBy->get($profileId, collect()) as $b) {
                PayrollShareBasis::query()->create([
                    'branch_id' => $branchId, 'run_id' => $run->id, 'line_id' => $line->id, 'profile_id' => $profileId, 'source' => $b['source'],
                    'source_key' => $b['source_key'], 'allocation_id' => $b['allocation_id'], 'invoice_line_id' => $b['invoice_line_id'], 'invoice_id' => $b['invoice_id'],
                    'payment_id' => $b['payment_id'], 'student_id' => $b['student_id'], 'course_id' => $b['course_id'], 'program_id' => $b['program_id'],
                    'basis_on' => $b['basis_on'], 'fee_amount' => Paisa::money($b['fee']), 'weight_share' => $b['weight_share'],
                    'percent' => Paisa::money($b['percent']), 'share_amount' => Paisa::money($b['share']), 'rule_id' => $b['rule_id'],
                ]);
            }

            self::refreshTotals($line);
        }

        $run->forceFill(['computed_at' => now()])->save();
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

    /** Monthly amounts (base salary, allowance, monthly fine) pro-rated by the days each rule and the employment cover. @return list<array<string, mixed>> */
    private function monthly(RuleBook $rules, string $profileId, string $ruleKind, string $itemKind, string $from, string $to, int $daysInMonth): array
    {
        $out = [];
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
                'qty' => (string) $days, 'rate' => $r->amount, 'rule_id' => $r->id, 'meta' => ['from' => $a, 'to' => $b, 'days_in_month' => $daysInMonth]];
        }

        return $out;
    }

    /** @param Collection<int, object> $absences @return list<array<string, mixed>> */
    private function absenceItems(RuleBook $rules, string $profileId, $absences): array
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
                'amount' => $cents, 'qty' => (string) ($rule?->unit === 'per_class' ? $a->classes_missed : 1), 'rate' => $rule?->amount, 'rule_id' => $rule?->id, 'meta' => ['date' => $a->absent_on, 'absence_kind' => $a->kind]];
        }

        return $out;
    }

    /** Fee share and clawback items, one per course and percent. @param \Illuminate\Support\Collection<int, array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function shareItems($rows, $courseNames): array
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
    private function teaching(string $companyId, string $branchId, string $s, string $e, $profiles, RuleBook $rules): array
    {
        $byUser = $profiles->filter(fn ($p) => $p->user_id !== null && $p->is_active && $rules->has($p->id, ['per_class', 'per_hour', 'per_student']))->keyBy('user_id');
        if ($byUser->isEmpty()) {
            return [];
        }

        $share = new ShareCalculator;
        $runs = $share->linkQuery($companyId)->whereIn('l.teacher_id', $byUser->keys())
            ->join('enrollment_items as ei', 'ei.id', '=', 'l.enrollment_item_id')
            ->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->leftJoin('time_slots as ts', 'ts.id', '=', 'ei.slot_id')
            ->where('e.branch_id', $branchId)->where('ei.status', '<>', 'skipped')->whereNotIn('e.status', ['dropped'])
            ->where('ei.starts_on', '<=', $e)->where('ei.ends_on', '>=', $s)
            ->get(['l.teacher_id', 'ei.id as item_id', 'ei.course_id', 'e.program_id', 'e.student_id', 'ei.slot_id', 'ei.room_id', 'ei.slot_count', 'ei.starts_on', 'ei.ends_on',
                'ts.starts_at', 'ts.ends_at']);
        if ($runs->isEmpty()) {
            return [];
        }

        $calendar = WorkingCalendar::for($companyId, $branchId);
        $absent = DB::table('teacher_absences')->where('company_id', $companyId)->whereIn('profile_id', $byUser->pluck('id'))->whereBetween('absent_on', [$s, $e])
            ->get(['profile_id', 'absent_on'])->groupBy('profile_id')->map(fn ($g) => $g->pluck('absent_on')->flip());
        $courseNames = DB::table('courses')->where('company_id', $companyId)->pluck('name', 'id');
        $out = [];

        foreach ($runs->groupBy('teacher_id') as $userId => $items) {
            $p = $byUser->get((int) $userId);
            $off = $absent->get($p->id, collect());
            $classes = [];   // key => [course, program, minutes, date]
            foreach ($items as $it) {
                $minutes = $it->starts_at && $it->ends_at ? (int) ((strtotime($it->ends_at) - strtotime($it->starts_at)) / 60) * max(1, (int) $it->slot_count) : 60 * max(1, (int) $it->slot_count);
                for ($d = CarbonImmutable::parse(max($s, (string) $it->starts_on)); $d->toDateString() <= min($e, (string) $it->ends_on); $d = $d->addDay()) {
                    $day = $d->toDateString();
                    if ($off->has($day) || ! $calendar->isWorkingDay($d)) {
                        continue;
                    }
                    $key = $day.'|'.($it->slot_id ?? 'x').'|'.($it->room_id ?? $it->course_id);
                    $classes[$key] ??= ['course' => $it->course_id, 'program' => $it->program_id, 'minutes' => $minutes, 'date' => $day];
                }
            }

            $groups = [];
            foreach ($classes as $c) {
                foreach (['per_class', 'per_hour'] as $kind) {
                    $r = $rules->scoped($p->id, $kind, $branchId, $c['course'], $c['program'], $c['date']);
                    if ($r === null) {
                        continue;
                    }
                    $g = &$groups[$kind.'|'.$c['course'].'|'.$r->id];
                    $g ??= ['kind' => $kind, 'course' => $c['course'], 'rule' => $r, 'qty' => 0, 'minutes' => 0];
                    $g['qty']++;
                    $g['minutes'] += $c['minutes'];
                    unset($g);
                }
            }
            foreach ($items->groupBy('course_id') as $courseId => $courseItems) {
                $r = $rules->scoped($p->id, 'per_student', $branchId, $courseId, $courseItems->first()->program_id, $e)
                    ?? $rules->scoped($p->id, 'per_student', $branchId, $courseId, $courseItems->first()->program_id, $s);
                if ($r !== null) {
                    $groups['per_student|'.$courseId.'|'.$r->id] = ['kind' => 'per_student', 'course' => $courseId, 'rule' => $r, 'qty' => $courseItems->pluck('student_id')->unique()->count(), 'minutes' => 0];
                }
            }

            foreach ($groups as $g) {
                $rate = Paisa::of($g['rule']->amount);
                $name = $courseNames[$g['course']] ?? 'Course';
                [$cents, $label, $qty] = match ($g['kind']) {
                    'per_hour' => [Paisa::prorate($rate, $g['minutes'], 60), 'Teaching hours: '.$name.' · '.round($g['minutes'] / 60, 2).' h', (string) round($g['minutes'] / 60, 2)],
                    'per_student' => [$rate * $g['qty'], 'Per student: '.$name.' · '.$g['qty'].' student'.($g['qty'] === 1 ? '' : 's'), (string) $g['qty']],
                    default => [$rate * $g['qty'], 'Classes taught: '.$name.' · '.$g['qty'], (string) $g['qty']],
                };
                if ($cents > 0) {
                    $out[$p->id][] = ['kind' => $g['kind'], 'label' => $label, 'amount' => $cents, 'qty' => $qty, 'rate' => $g['rule']->amount, 'course_id' => $g['course'], 'rule_id' => $g['rule']->id];
                }
            }
        }

        return $out;
    }

    /** Security retention (rule active at month end), limited by the cap. @return ?array<string, mixed> */
    private function retention(RuleBook $rules, string $companyId, string $profileId, string $end, int $pay, int $share): ?array
    {
        $r = $rules->on($profileId, 'security_retention', $end);
        if ($r === null) {
            return null;
        }
        $base = $r->unit === 'share' ? $share : $pay;
        if ($base <= 0) {
            return null;
        }
        $cents = Paisa::percentOf($base, Paisa::pct($r->percent));
        if ($r->cap !== null) {
            $cents = min($cents, max(0, Paisa::of($r->cap) - SecurityLedger::balanceCents($companyId, $profileId)));
        }
        if ($cents <= 0) {
            return null;
        }
        $pct = rtrim(rtrim((string) $r->percent, '0'), '.');

        return ['kind' => 'retention', 'label' => 'Security deposit held: '.$pct.'% of '.($r->unit === 'share' ? 'fee share' : 'pay').' Rs '.number_format($base / 100, 2),
            'amount' => $cents, 'percent' => $r->percent, 'basis' => Paisa::money($base), 'rule_id' => $r->id];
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
