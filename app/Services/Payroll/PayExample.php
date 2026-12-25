<?php

namespace App\Services\Payroll;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The live worked example of the pay setup screen: one ordinary full month of a person paid as typed on the screen (nothing saved).
 * It only builds the inputs (one student's fee, some classes, absent days); every amount comes from the same PayrollCalculator
 * methods that work out the real payslip.
 */
final class PayExample
{
    public function __construct(private readonly PayrollCalculator $calculator) {}

    /**
     * $sample: fee (rupees), classes, hours per class, students, absent (days), held (paisa of security held already),
     * focus = index of the fee share component to show when there are several.
     *
     * @param  list<array<string, mixed>>  $components  as saved by PaySetupService
     * @param  array{fee: string, classes: int, hours: int, students: int, absent: int, held: int, focus: ?int}  $sample
     * @return array{items: list<array<string, mixed>>, earnings: string, cuts: string, net: string, alone: bool} alone = a fee share is shown as if this person taught the class alone
     */
    public function run(string $companyId, array $components, array $sample): array
    {
        $rows = self::rows($components, '2000-01-01');
        $id = 'example';
        $book = RuleBook::of([$id => $rows]);
        $start = CarbonImmutable::today()->startOfMonth();
        [$s, $e] = [$start->toDateString(), $start->endOfMonth()->toDateString()];
        $months = PayPeriod::months($s, $e);
        $courses = DB::table('courses')->where('company_id', $companyId)->whereIn('id', array_filter(array_column($components, 'course_id')))->pluck('name', 'id');
        $calc = $this->calculator;

        $absences = collect($sample['absent'] > 0 ? range(1, $sample['absent']) : [])->map(fn (int $d) => (object) ['is_paid' => false,
            'absent_on' => $start->addDays($d - 1)->toDateString(), 'deduct_amount' => null, 'classes_missed' => 1, 'kind' => 'absent', 'reason' => null]);

        $items = array_merge(
            $calc->monthly($book, $id, 'base_salary', 'base', $s, $e, $months),
            $calc->monthly($book, $id, 'allowance', 'allowance', $s, $e, $months),
        );
        foreach (['per_class' => $sample['classes'], 'per_hour' => $sample['classes'], 'per_student' => $sample['students']] as $kind => $qty) {
            $rule = $this->pick($rows, $kind, null);
            $item = $rule === null ? null : $calc->teachingItem($kind, $rule, $courses[$rule->course_id] ?? 'Course', $rule->course_id, $qty, $qty * $sample['hours'] * 60);
            if ($item !== null) {
                $items[] = $item;
            }
        }
        $share = $this->pick($rows, 'fee_share', $sample['focus']);
        if ($share !== null && ($fee = Paisa::of($sample['fee'])) > 0) {
            $pct = Paisa::pct($share->percent);
            $items = array_merge($items, $calc->shareItems(collect([['share' => Paisa::percentOf($fee, $pct), 'fee' => $fee, 'percent' => $pct,
                'course_id' => $share->course_id, 'student_id' => 'one', 'rule_id' => null]]), $courses));
        }
        $items = array_merge($items, $calc->monthly($book, $id, 'monthly_fine', 'fine', $s, $e, $months), $calc->absenceItems($book, $id, $absences));
        if (($retain = $calc->retentionItem($book, $id, $e, $items, fn () => $sample['held'])) !== null) {
            $items[] = $retain;
        }

        $earn = PayrollCalculator::sum($items, PayrollCalculator::EARN);
        $cuts = PayrollCalculator::sum($items, [...PayrollCalculator::DEDUCT, 'retention']);
        $urdu = app()->getLocale() === 'ur';

        return [
            'items' => array_map(fn (array $i) => ['kind' => $i['kind'], 'label' => $i['label'], 'amount' => Paisa::money($i['amount']), 'how' => PayExplain::how($i, $urdu)], $items),
            'earnings' => Paisa::money($earn), 'cuts' => Paisa::money($cuts), 'net' => Paisa::money($earn - $cuts), 'alone' => PayrollCalculator::sum($items, ['share']) > 0,
        ];
    }

    /** Typed components as rule rows (unsaved) in force from a day. @param list<array<string, mixed>> $components @return list<object> */
    public static function rows(array $components, string $from): array
    {
        return array_map(fn (array $c, int $i) => (object) ($c + ['id' => null, 'effective_from' => $from, 'effective_to' => null, 'index' => $i]), $components, array_keys($components));
    }

    /** The rule of a kind to show: the asked one, else the one for all classes, else the first. @param list<object> $rows */
    private function pick(array $rows, string $kind, ?int $focus): ?object
    {
        $own = array_values(array_filter($rows, fn (object $r) => $r->kind === $kind));
        foreach ($own as $r) {
            if ($r->index === $focus) {
                return $r;
            }
        }
        foreach ($own as $r) {
            if ($r->course_id === null && $r->program_id === null && $r->branch_id === null && $r->student_id === null) {
                return $r;
            }
        }

        return $own[0] ?? null;
    }
}
