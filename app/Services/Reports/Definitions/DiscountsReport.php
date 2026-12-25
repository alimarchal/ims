<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;

class DiscountsReport extends Report
{
    public function key(): string
    {
        return 'discounts';
    }

    public function title(): array
    {
        return ['en' => 'Discounts given', 'ur' => 'دی گئی رعایتیں'];
    }

    public function description(): array
    {
        return ['en' => 'Every discounted invoice line with the scheme used.', 'ur' => 'ہر رعایتی انوائس لائن اور اسکیم۔'];
    }

    public function icon(): string
    {
        return 'discounts';
    }

    public function defaultSort(): string
    {
        return '-date';
    }

    public function period(ReportContext $c): ?array
    {
        [$from, $to] = $c->period();

        return [$from->toDateString(), $to->toDateString()];
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'date', 'label' => ['en' => 'Invoice date', 'ur' => 'تاریخ'], 'type' => 'date'],
            ['key' => 'number', 'label' => ['en' => 'Invoice', 'ur' => 'انوائس'], 'type' => 'text'],
            ['key' => 'student', 'label' => ['en' => 'Student', 'ur' => 'طالب علم'], 'type' => 'text'],
            ['key' => 'scheme', 'label' => ['en' => 'Scheme', 'ur' => 'اسکیم'], 'type' => 'text'],
            ['key' => 'description', 'label' => ['en' => 'Fee', 'ur' => 'فیس'], 'type' => 'text'],
            ['key' => 'gross', 'label' => ['en' => 'Gross', 'ur' => 'کل'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'discount', 'label' => ['en' => 'Discount', 'ur' => 'رعایت'], 'type' => 'money', 'align' => 'end', 'total' => true],
        ];
    }

    public function filters(ReportContext $c): array
    {
        $schemes = [['value' => 'manual', 'label' => __('Manual discount')], ...$c->c('discount_schemes as ds')->orderBy('ds.name')->get(['ds.id', 'ds.name'])->map(fn ($s) => ['value' => $s->id, 'label' => $s->name])->all()];

        return [
            ['key' => 'period', 'type' => 'dateRange', 'label' => ['en' => 'Invoice date', 'ur' => 'تاریخ'], 'fromKey' => 'from', 'toKey' => 'to'],
            ['key' => 'scheme', 'type' => 'select', 'label' => ['en' => 'Scheme', 'ur' => 'اسکیم'], 'options' => $schemes],
            ...$this->branchFilter($c),
            ['key' => 'q', 'type' => 'text', 'label' => ['en' => 'Search', 'ur' => 'تلاش']],
        ];
    }

    public function query(ReportContext $c): Builder
    {
        [$from, $to] = $c->period();
        $q = $c->q('invoices as i')->join('invoice_lines as il', 'il.invoice_id', '=', 'i.id')->join('students as st', 'st.id', '=', 'i.student_id')
            ->leftJoin('enrollment_discounts as ed', 'ed.id', '=', 'il.enrollment_discount_id')->leftJoin('discount_schemes as ds', 'ds.id', '=', 'ed.discount_scheme_id')
            ->where('il.company_id', $c->scope()->companyId)->where('i.status', '<>', 'void')->where('il.discount_amount', '>', 0)
            ->whereBetween('i.issue_date', [$from->toDateString(), $to->toDateString()]);

        if ($s = $c->filter('scheme')) {
            $s === 'manual' ? $q->whereNull('ed.discount_scheme_id') : $q->where('ed.discount_scheme_id', $s);
        }
        if ($term = $c->filter('q')) {
            $q->where(fn ($w) => $w->whereRaw("lower(st.first_name || ' ' || coalesce(st.last_name, '')) like ?", [ReportContext::like($term)])
                ->orWhereRaw('lower(i.number) like ?', [ReportContext::like($term, true)]));
        }

        return $q->selectRaw(Sql::text('il.id')." as row_key, i.issue_date as date, i.number, st.first_name || ' ' || coalesce(st.last_name, '') as student, coalesce(ds.name, 'Manual discount') as scheme, il.description,
            il.qty * il.unit_amount as gross, il.discount_amount as discount");
    }
}
