<?php

namespace App\Services\Reports\Definitions;

use App\Enums\PaymentMethod;
use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;

/** Receipts by day / branch / method / collector, or the receipt-by-receipt detail. */
class FeeCollectionReport extends Report
{
    private const GROUPS = ['day', 'branch', 'method', 'collector'];

    public function key(): string
    {
        return 'fee-collection';
    }

    public function title(): array
    {
        return ['en' => 'Fee collection', 'ur' => 'فیس وصولی'];
    }

    public function description(): array
    {
        return ['en' => 'Receipts by day, branch, payment method or collector.', 'ur' => 'دن، برانچ، ادائیگی کے طریقے یا وصول کنندہ کے لحاظ سے رسیدیں۔'];
    }

    public function icon(): string
    {
        return 'payments';
    }

    public function defaultSort(): string
    {
        return 'date';
    }

    private function group(ReportContext $c): ?string
    {
        $g = $c->filter('group');

        return in_array($g, self::GROUPS, true) ? $g : null;
    }

    public function columns(ReportContext $c): array
    {
        $group = $this->group($c);
        $amount = ['key' => 'amount', 'label' => ['en' => 'Amount', 'ur' => 'رقم'], 'type' => 'money', 'align' => 'end', 'total' => true];

        return match ($group) {
            'day' => [['key' => 'date', 'label' => ['en' => 'Date', 'ur' => 'تاریخ'], 'type' => 'date'], ['key' => 'receipts', 'label' => ['en' => 'Receipts', 'ur' => 'رسیدیں'], 'type' => 'number', 'align' => 'end', 'total' => true], $amount],
            'branch', 'method', 'collector' => [['key' => 'label', 'label' => ['en' => ['branch' => 'Branch', 'method' => 'Method', 'collector' => 'Collector'][$group], 'ur' => ['branch' => 'برانچ', 'method' => 'طریقہ', 'collector' => 'وصول کنندہ'][$group]], 'type' => 'text'] + ($group === 'method' ? ['names' => $this->methodNames()] : []),
                ['key' => 'receipts', 'label' => ['en' => 'Receipts', 'ur' => 'رسیدیں'], 'type' => 'number', 'align' => 'end', 'total' => true], $amount],
            default => [
                ['key' => 'date', 'label' => ['en' => 'Date', 'ur' => 'تاریخ'], 'type' => 'date'],
                ['key' => 'number', 'label' => ['en' => 'Receipt', 'ur' => 'رسید'], 'type' => 'text'],
                ['key' => 'student', 'label' => ['en' => 'Student', 'ur' => 'طالب علم'], 'type' => 'text'],
                ['key' => 'method', 'label' => ['en' => 'Method', 'ur' => 'طریقہ'], 'type' => 'text', 'names' => $this->methodNames()],
                ['key' => 'branch', 'label' => ['en' => 'Branch', 'ur' => 'برانچ'], 'type' => 'text'],
                ['key' => 'collector', 'label' => ['en' => 'Collected by', 'ur' => 'وصول کنندہ'], 'type' => 'text'],
                $amount,
            ],
        };
    }

    /** @return array<string, string> */
    private function methodNames(): array
    {
        return array_column($this->methodOptions(), 'label', 'value');
    }

    public function filters(ReportContext $c): array
    {
        $collectors = $c->q('payments as p')->join('users as u', 'u.id', '=', 'p.received_by')->distinct()->orderBy('u.name')->limit(100)->get(['u.id', 'u.name'])
            ->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all();

        return [
            ['key' => 'period', 'type' => 'dateRange', 'label' => ['en' => 'Period', 'ur' => 'مدت'], 'fromKey' => 'from', 'toKey' => 'to'],
            ['key' => 'group', 'type' => 'select', 'label' => ['en' => 'Group by', 'ur' => 'گروپ'], 'options' => [
                ['value' => 'day', 'label' => 'Day'], ['value' => 'branch', 'label' => 'Branch'], ['value' => 'method', 'label' => 'Method'], ['value' => 'collector', 'label' => 'Collector']]],
            ['key' => 'method', 'type' => 'multiselect', 'label' => ['en' => 'Method', 'ur' => 'طریقہ'], 'options' => $this->methodOptions()],
            ...($collectors ? [['key' => 'collector', 'type' => 'select', 'label' => ['en' => 'Collected by', 'ur' => 'وصول کنندہ'], 'options' => $collectors]] : []),
            ...$this->branchFilter($c),
            ['key' => 'q', 'type' => 'text', 'label' => ['en' => 'Search', 'ur' => 'تلاش']],
        ];
    }

    public function period(ReportContext $c): ?array
    {
        [$from, $to] = $c->period();

        return [$from->toDateString(), $to->toDateString()];
    }

    public function query(ReportContext $c): Builder
    {
        [$from, $to] = $c->period();
        $q = $c->q('payments as p')->join('students as st', 'st.id', '=', 'p.student_id')->join('branches as b', 'b.id', '=', 'p.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.received_by')
            ->where('p.status', 'posted')->where('p.method', '<>', PaymentMethod::Transfer->value)->whereBetween('p.received_on', [$from->toDateString(), $to->toDateString()]);

        if ($methods = $c->list('method')) {
            $q->whereIn('p.method', $methods);
        }
        if ($by = $c->filter('collector')) {
            $q->where('p.received_by', (int) $by);
        }
        if ($term = $c->filter('q')) {
            $q->where(fn ($w) => $w->whereRaw('lower(p.number) like ?', [ReportContext::like($term)])
                ->orWhereRaw("lower(st.first_name || ' ' || coalesce(st.last_name, '')) like ?", [ReportContext::like($term)])
                ->orWhereRaw('lower(st.admission_no) like ?', [ReportContext::like($term, true)]));
        }

        return match ($this->group($c)) {
            'day' => $q->selectRaw(Sql::text('p.received_on').' as row_key, p.received_on as date, count(*) as receipts, sum(p.amount) as amount')->groupBy('p.received_on'),
            'branch' => $q->selectRaw(Sql::text('b.id').' as row_key, b.name as label, count(*) as receipts, sum(p.amount) as amount')->groupBy('b.id', 'b.name'),
            'method' => $q->selectRaw('p.method as row_key, p.method as label, count(*) as receipts, sum(p.amount) as amount')->groupBy('p.method'),
            'collector' => $q->selectRaw('coalesce('.Sql::text('u.id').", '-') as row_key, coalesce(u.name, '-') as label, count(*) as receipts, sum(p.amount) as amount")->groupBy('u.id', 'u.name'),
            default => $q->selectRaw(Sql::text('p.id')." as row_key, p.received_on as date, p.number, st.first_name || ' ' || coalesce(st.last_name, '') || ' (' || st.admission_no || ')' as student, p.method, b.name as branch, coalesce(u.name, '') as collector, p.amount"),
        };
    }
}
