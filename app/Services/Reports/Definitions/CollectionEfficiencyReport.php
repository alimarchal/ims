<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Fees that fell due in the period against what was collected on them, grouped by branch / programme / course / teacher.
 * Line level (so a two-course invoice splits correctly); a line's collected share = line amount x invoice paid / invoice total.
 */
class CollectionEfficiencyReport extends Report
{
    public const BY = ['branch', 'program', 'course', 'teacher'];

    public function key(): string
    {
        return 'collection-efficiency';
    }

    public function title(): array
    {
        return ['en' => 'Collection efficiency', 'ur' => 'وصولی کی کارکردگی'];
    }

    public function description(): array
    {
        return ['en' => 'Fees due in the period vs collected, by branch, programme, course or teacher.', 'ur' => 'مدت میں واجب فیس بمقابلہ وصولی، برانچ، پروگرام، کورس یا استاد کے لحاظ سے۔'];
    }

    public function permission(): string
    {
        return 'reports.finance';
    }

    public function icon(): string
    {
        return 'fees';
    }

    public function defaultSort(): string
    {
        return 'efficiency';
    }

    public function period(ReportContext $c): ?array
    {
        [$from, $to] = $c->period();

        return [$from->toDateString(), $to->toDateString()];
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'name', 'label' => match ($this->by($c)) {
                'branch' => ['en' => 'Branch', 'ur' => 'برانچ'], 'program' => ['en' => 'Programme', 'ur' => 'پروگرام'],
                'course' => ['en' => 'Course', 'ur' => 'کورس'], default => ['en' => 'Teacher', 'ur' => 'استاد']
            }, 'type' => 'text'],
            ['key' => 'students', 'label' => ['en' => 'Students', 'ur' => 'طلبہ'], 'type' => 'number', 'align' => 'end'],
            ['key' => 'billed', 'label' => ['en' => 'Fees due', 'ur' => 'واجب فیس'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'collected', 'label' => ['en' => 'Collected', 'ur' => 'وصول'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'outstanding', 'label' => ['en' => 'Outstanding', 'ur' => 'بقایا'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'overdue', 'label' => ['en' => 'Overdue', 'ur' => 'تاخیر شدہ'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'efficiency', 'label' => ['en' => 'Collected %', 'ur' => 'وصولی %'], 'type' => 'percent', 'align' => 'end'],
        ];
    }

    public function filters(ReportContext $c): array
    {
        return [
            ['key' => 'by', 'type' => 'select', 'label' => ['en' => 'Group by', 'ur' => 'گروپ'], 'options' => [
                ['value' => 'branch', 'label' => 'Branch'], ['value' => 'program', 'label' => 'Programme'],
                ['value' => 'course', 'label' => 'Course'], ['value' => 'teacher', 'label' => 'Teacher']]],
            ['key' => 'period', 'type' => 'dateRange', 'label' => ['en' => 'Due date', 'ur' => 'مقررہ تاریخ'], 'fromKey' => 'from', 'toKey' => 'to'],
            ...$this->branchFilter($c),
        ];
    }

    public function query(ReportContext $c): Builder
    {
        [$from, $to] = $c->period();
        $q = $c->q('invoices as i')->join('invoice_lines as il', 'il.invoice_id', '=', 'i.id')
            ->where('il.company_id', $c->scope()->companyId)->where('i.status', '<>', 'void')
            ->whereBetween('i.due_date', [$from->toDateString(), $to->toDateString()]);

        [$key, $name, $by] = match ($this->by($c)) {
            'branch' => (function () use ($q) {
                $q->join('branches as b', 'b.id', '=', 'i.branch_id');

                return [Sql::text('b.id'), 'b.name', ['b.id', 'b.name']];
            })(),
            'program' => (function () use ($q) {
                $q->leftJoin('enrollments as e', 'e.id', '=', 'i.enrollment_id')->leftJoin('programs as p', 'p.id', '=', 'e.program_id');

                return ['coalesce('.Sql::text('p.id').", 'other')", "coalesce(p.name, 'Other fees')", ['p.id', 'p.name']];
            })(),
            'course' => (function () use ($q) {
                $q->leftJoin('enrollment_items as ei', 'ei.id', '=', 'il.enrollment_item_id')->leftJoin('courses as co', 'co.id', '=', 'ei.course_id');

                return ['coalesce('.Sql::text('co.id').", 'other')", "coalesce(co.name, 'Admission & other fees')", ['co.id', 'co.name']];
            })(),
            default => (function () use ($q) {
                $q->leftJoin('enrollment_items as ei', 'ei.id', '=', 'il.enrollment_item_id')->leftJoin('enrollments as e', 'e.id', '=', 'i.enrollment_id')
                    ->leftJoin('users as u', 'u.id', '=', DB::raw('coalesce(ei.teacher_id, e.teacher_id)'));

                return ['coalesce('.Sql::text('u.id').", 'none')", "coalesce(u.name, 'No teacher')", ['u.id', 'u.name']];
            })(),
        };

        $paid = 'il.amount * i.paid_amount / nullif(i.total, 0)';
        $grouped = $q->groupBy($by)->selectRaw("$key as row_key, $name as name, count(distinct i.student_id) as students,
            sum(il.amount) as billed, coalesce(sum($paid), 0) as collected,
            coalesce(sum(case when i.due_date < ? then il.amount - coalesce($paid, 0) end), 0) as overdue", [$c->today()->toDateString()]);

        return DB::query()->fromSub($grouped, 'g')->selectRaw('g.row_key, g.name, g.students, round(g.billed, 2) as billed, round(g.collected, 2) as collected,
            round(g.billed - g.collected, 2) as outstanding, round(g.overdue, 2) as overdue, round(100 * g.collected / nullif(g.billed, 0), 1) as efficiency');
    }

    private function by(ReportContext $c): string
    {
        return in_array($c->filter('by'), self::BY, true) ? $c->filter('by') : 'branch';
    }
}
