<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use Illuminate\Database\Query\Builder;

/** Overdue invoices with ageing bucket and a phone number to call. */
class DefaultersReport extends Report
{
    public function key(): string
    {
        return 'defaulters';
    }

    public function title(): array
    {
        return ['en' => 'Defaulters and overdue ageing', 'ur' => 'نادہندگان اور بقایا جات'];
    }

    public function description(): array
    {
        return ['en' => 'Unpaid invoices past their due date, oldest first, with ageing buckets.', 'ur' => 'مقررہ تاریخ کے بعد غیر ادا شدہ انوائسز، عمر کے لحاظ سے۔'];
    }

    public function icon(): string
    {
        return 'invoices';
    }

    public function defaultSort(): string
    {
        return 'due_date';
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'student', 'label' => ['en' => 'Student', 'ur' => 'طالب علم'], 'type' => 'text'],
            ['key' => 'phone', 'label' => ['en' => 'Phone', 'ur' => 'فون'], 'type' => 'text'],
            ['key' => 'number', 'label' => ['en' => 'Invoice', 'ur' => 'انوائس'], 'type' => 'text'],
            ['key' => 'due_date', 'label' => ['en' => 'Due date', 'ur' => 'مقررہ تاریخ'], 'type' => 'date'],
            ['key' => 'days', 'label' => ['en' => 'Days overdue', 'ur' => 'تاخیر کے دن'], 'type' => 'number', 'align' => 'end'],
            ['key' => 'bucket', 'label' => ['en' => 'Ageing', 'ur' => 'مدت'], 'type' => 'text'],
            ['key' => 'branch', 'label' => ['en' => 'Branch', 'ur' => 'برانچ'], 'type' => 'text'],
            ['key' => 'balance', 'label' => ['en' => 'Balance', 'ur' => 'بقایا'], 'type' => 'money', 'align' => 'end', 'total' => true],
        ];
    }

    public function filters(ReportContext $c): array
    {
        return [
            ['key' => 'bucket', 'type' => 'multiselect', 'label' => ['en' => 'Ageing', 'ur' => 'مدت'], 'options' => [
                ['value' => '1-30', 'label' => '1-30'], ['value' => '31-60', 'label' => '31-60'], ['value' => '61-90', 'label' => '61-90'], ['value' => '90+', 'label' => '90+']]],
            ['key' => 'min_balance', 'type' => 'number', 'label' => ['en' => 'Minimum balance', 'ur' => 'کم از کم بقایا']],
            ['key' => 'as_of', 'type' => 'date', 'label' => ['en' => 'As of date', 'ur' => 'تاریخ تک']],
            ...$this->branchFilter($c),
            ['key' => 'q', 'type' => 'text', 'label' => ['en' => 'Search', 'ur' => 'تلاش']],
        ];
    }

    public function query(ReportContext $c): Builder
    {
        $asOf = $c->date('as_of')->toDateString();
        $q = $c->q('invoices as i')->join('students as st', 'st.id', '=', 'i.student_id')->join('branches as b', 'b.id', '=', 'i.branch_id')
            ->whereIn('i.status', ['issued', 'partial'])->where('i.balance', '>', 0)->where('i.due_date', '<', $asOf);

        if ($buckets = $c->list('bucket')) {
            $q->where(function ($w) use ($buckets, $asOf) {
                foreach ($buckets as $b) {
                    [$lo, $hi] = match ($b) {
                        '1-30' => [1, 30], '31-60' => [31, 60], '61-90' => [61, 90], default => [91, 100000],
                    };
                    $w->orWhereRaw('(?::date - i.due_date) between ? and ?', [$asOf, $lo, $hi]);
                }
            });
        }
        if (($min = $c->filter('min_balance')) !== null) {
            $q->where('i.balance', '>=', (float) $min);
        }
        if ($term = $c->filter('q')) {
            $q->where(fn ($w) => $w->whereRaw("lower(st.first_name || ' ' || coalesce(st.last_name, '')) like ?", [ReportContext::like($term)])
                ->orWhereRaw('lower(st.admission_no) like ?', [ReportContext::like($term, true)])
                ->orWhereRaw('lower(i.number) like ?', [ReportContext::like($term, true)]));
        }

        return $q->selectRaw(
            "i.id::text as row_key, st.first_name || ' ' || coalesce(st.last_name, '') || ' (' || st.admission_no || ')' as student,
             (select cp.value from contact_points cp where cp.company_id = st.company_id and cp.student_id = st.id and st.branch_id = any(?::uuid[]) and cp.kind = 'mobile' and cp.is_active order by cp.is_primary desc, cp.created_at limit 1) as phone,
             i.number, i.due_date, (?::date - i.due_date) as days,
             case when ?::date - i.due_date <= 30 then '1-30' when ?::date - i.due_date <= 60 then '31-60' when ?::date - i.due_date <= 90 then '61-90' else '90+' end as bucket,
             b.name as branch, i.balance",
            [$c->scope()->branchArray(), $asOf, $asOf, $asOf, $asOf],
        );
    }
}
