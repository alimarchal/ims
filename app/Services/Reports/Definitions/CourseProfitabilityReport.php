<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Per course: fees due in the period (after discounts), collected on them, and the teachers' pay booked for the course in payroll
 * runs of the same months (fee share, per class / hour / student items carry the course). Margin = collected - teacher pay.
 */
class CourseProfitabilityReport extends Report
{
    public function key(): string
    {
        return 'course-profitability';
    }

    public function title(): array
    {
        return ['en' => 'Course profitability', 'ur' => 'کورس کا منافع'];
    }

    public function description(): array
    {
        return ['en' => 'Fees and collections per course against the teachers\' pay for it (payroll).', 'ur' => 'ہر کورس کی فیس اور وصولی بمقابلہ اساتذہ کی تنخواہ (پے رول)۔'];
    }

    public function permission(): string
    {
        return 'reports.finance';
    }

    public function icon(): string
    {
        return 'courses';
    }

    public function defaultSort(): string
    {
        return '-margin';
    }

    public function period(ReportContext $c): ?array
    {
        [$from, $to] = $c->period();

        return [$from->toDateString(), $to->toDateString()];
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'course', 'label' => ['en' => 'Course', 'ur' => 'کورس'], 'type' => 'text'],
            ['key' => 'students', 'label' => ['en' => 'Students', 'ur' => 'طلبہ'], 'type' => 'number', 'align' => 'end'],
            ['key' => 'gross', 'label' => ['en' => 'Fee (list)', 'ur' => 'فیس (فہرست)'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'discount', 'label' => ['en' => 'Discounts', 'ur' => 'رعایت'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'collected', 'label' => ['en' => 'Collected', 'ur' => 'وصول'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'teacher_pay', 'label' => ['en' => 'Teacher pay', 'ur' => 'استاد کی تنخواہ'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'margin', 'label' => ['en' => 'Margin', 'ur' => 'منافع'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'margin_pct', 'label' => ['en' => 'Margin %', 'ur' => 'منافع %'], 'type' => 'percent', 'align' => 'end'],
        ];
    }

    public function filters(ReportContext $c): array
    {
        return [
            ['key' => 'period', 'type' => 'dateRange', 'label' => ['en' => 'Due date', 'ur' => 'مقررہ تاریخ'], 'fromKey' => 'from', 'toKey' => 'to'],
            ...$this->branchFilter($c),
        ];
    }

    public function query(ReportContext $c): Builder
    {
        [$from, $to] = $c->period();
        $s = $c->scope();
        $fees = $c->q('invoices as i')->join('invoice_lines as il', 'il.invoice_id', '=', 'i.id')->join('enrollment_items as ei', 'ei.id', '=', 'il.enrollment_item_id')
            ->where('il.company_id', $s->companyId)->where('i.status', '<>', 'void')->whereBetween('i.due_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('ei.course_id')
            ->selectRaw('ei.course_id, count(distinct i.student_id) as students, sum(il.qty * il.unit_amount) as gross, sum(il.discount_amount) as discount,
                coalesce(sum(il.amount * i.paid_amount / nullif(i.total, 0)), 0) as collected');
        $pay = $c->q('payroll_runs as r')->join('payroll_run_lines as l', 'l.run_id', '=', 'r.id')->join('payroll_run_items as it', 'it.line_id', '=', 'l.id')
            ->whereNotNull('it.course_id')->whereIn('it.kind', ['share', 'per_class', 'per_hour', 'per_student', 'clawback'])
            ->whereBetween('r.period', [$from->startOfMonth()->toDateString(), $to->toDateString()])
            ->groupBy('it.course_id')->selectRaw("it.course_id, sum(case when it.kind = 'clawback' then -it.amount else it.amount end) as teacher_pay");

        $grouped = $s->c('courses as co')->leftJoinSub($fees, 'f', 'f.course_id', '=', 'co.id')->leftJoinSub($pay, 'y', 'y.course_id', '=', 'co.id')
            ->where(fn ($w) => $w->whereNotNull('f.course_id')->orWhereNotNull('y.course_id'))
            ->selectRaw(Sql::text('co.id').' as row_key, co.name as course, coalesce(f.students, 0) as students, coalesce(f.gross, 0) as gross, coalesce(f.discount, 0) as discount,
                coalesce(f.collected, 0) as collected, coalesce(y.teacher_pay, 0) as teacher_pay');

        return DB::query()->fromSub($grouped, 'g')->selectRaw('g.row_key, g.course, g.students, round(g.gross, 2) as gross, round(g.discount, 2) as discount,
            round(g.collected, 2) as collected, round(g.teacher_pay, 2) as teacher_pay, round(g.collected - g.teacher_pay, 2) as margin,
            round(100 * (g.collected - g.teacher_pay) / nullif(g.collected, 0), 1) as margin_pct');
    }
}
