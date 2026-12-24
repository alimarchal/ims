<?php

namespace App\Services\Reports\Definitions;

use App\Enums\PaymentMethod;
use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use Illuminate\Database\Query\Builder;

/** Head office only: branches side by side for a period. Confined to the branches the user may see. */
class BranchComparisonReport extends Report
{
    public function key(): string
    {
        return 'branch-comparison';
    }

    public function title(): array
    {
        return ['en' => 'Branch comparison', 'ur' => 'برانچوں کا موازنہ'];
    }

    public function description(): array
    {
        return ['en' => 'Admissions, fees due, collected and overdue per branch (head office).', 'ur' => 'ہر برانچ کے داخلے، واجبات، وصولی اور بقایا۔'];
    }

    public function permission(): string
    {
        return 'reports.branch_comparison';
    }

    public function icon(): string
    {
        return 'branches';
    }

    public function defaultSort(): string
    {
        return 'code';
    }

    public function period(ReportContext $c): ?array
    {
        [$from, $to] = $c->period();

        return [$from->toDateString(), $to->toDateString()];
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'code', 'label' => ['en' => 'Code', 'ur' => 'کوڈ'], 'type' => 'text'],
            ['key' => 'name', 'label' => ['en' => 'Branch', 'ur' => 'برانچ'], 'type' => 'text'],
            ['key' => 'active', 'label' => ['en' => 'Active students', 'ur' => 'فعال طلبہ'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'admitted', 'label' => ['en' => 'Admitted', 'ur' => 'نئے داخلے'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'due', 'label' => ['en' => 'Fees due', 'ur' => 'واجبات'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'collected', 'label' => ['en' => 'Collected', 'ur' => 'وصولی'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'discounts', 'label' => ['en' => 'Discounts', 'ur' => 'رعایت'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'overdue', 'label' => ['en' => 'Overdue now', 'ur' => 'موجودہ بقایا'], 'type' => 'money', 'align' => 'end', 'total' => true],
        ];
    }

    public function filters(ReportContext $c): array
    {
        return [['key' => 'period', 'type' => 'dateRange', 'label' => ['en' => 'Period', 'ur' => 'مدت'], 'fromKey' => 'from', 'toKey' => 'to']];
    }

    public function query(ReportContext $c): Builder
    {
        [$from, $to] = $c->period();
        $f = $from->toDateString();
        $t = $to->toDateString();
        $s = $c->scope();

        $stu = $s->across('students as s')->join('student_statuses as st', 'st.id', '=', 's.status_id')->whereNull('s.deleted_at')
            ->selectRaw("s.branch_id, count(*) filter (where st.code = 'active') as active, count(*) filter (where s.admitted_on between ?::date and ?::date) as admitted", [$f, $t])->groupBy('s.branch_id');
        $inv = $s->across('invoices as i')->where('i.status', '<>', 'void')
            ->selectRaw("i.branch_id, coalesce(sum(i.total) filter (where i.due_date between ?::date and ?::date), 0) as due,
                coalesce(sum(i.discount_total) filter (where i.issue_date between ?::date and ?::date), 0) as discounts,
                coalesce(sum(i.balance) filter (where i.status in ('issued', 'partial') and i.due_date < ?::date), 0) as overdue", [$f, $t, $f, $t, $c->today()->toDateString()])->groupBy('i.branch_id');
        $pay = $s->across('payments as p')->where('p.status', 'posted')->where('p.method', '<>', PaymentMethod::Transfer->value)->whereBetween('p.received_on', [$f, $t])
            ->selectRaw('p.branch_id, coalesce(sum(p.amount), 0) as collected')->groupBy('p.branch_id');

        // the branch list itself is confined to the viewer's branches, whatever filters were sent
        return $s->c('branches as b')->whereIn('b.id', $s->branchIds)->where('b.is_active', true)
            ->leftJoinSub($stu, 'a', 'a.branch_id', '=', 'b.id')->leftJoinSub($inv, 'v', 'v.branch_id', '=', 'b.id')->leftJoinSub($pay, 'y', 'y.branch_id', '=', 'b.id')
            ->selectRaw('b.id::text as row_key, b.code, b.name, coalesce(a.active, 0) as active, coalesce(a.admitted, 0) as admitted, coalesce(v.due, 0) as due,
                coalesce(y.collected, 0) as collected, coalesce(v.discounts, 0) as discounts, coalesce(v.overdue, 0) as overdue');
    }
}
