<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** New enrolments per month and programme, with completions, drop-outs and the fee value booked. */
class EnrolmentTrendReport extends Report
{
    public function key(): string
    {
        return 'enrolment-trend';
    }

    public function title(): array
    {
        return ['en' => 'Enrolment trend', 'ur' => 'داخلوں کا رجحان'];
    }

    public function description(): array
    {
        return ['en' => 'Enrolments per month and programme, with completed and dropped.', 'ur' => 'ہر ماہ اور پروگرام کے داخلے، مکمل اور چھوڑے گئے۔'];
    }

    public function icon(): string
    {
        return 'enrollments';
    }

    public function defaultSort(): string
    {
        return '-month';
    }

    public function period(ReportContext $c): ?array
    {
        [$from, $to] = $this->months($c);

        return [$from, $to];
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'month', 'label' => ['en' => 'Month', 'ur' => 'مہینہ'], 'type' => 'text'],
            ['key' => 'program', 'label' => ['en' => 'Programme', 'ur' => 'پروگرام'], 'type' => 'text'],
            ['key' => 'enrolled', 'label' => ['en' => 'Enrolled', 'ur' => 'داخلے'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'completed', 'label' => ['en' => 'Completed', 'ur' => 'مکمل'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'dropped', 'label' => ['en' => 'Dropped', 'ur' => 'چھوڑ دیا'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'fees', 'label' => ['en' => 'Fees booked', 'ur' => 'طے شدہ فیس'], 'type' => 'money', 'align' => 'end', 'total' => true],
        ];
    }

    public function filters(ReportContext $c): array
    {
        $programs = $c->c('programs as p')->orderBy('p.name')->get(['p.id', 'p.name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all();

        return [
            ['key' => 'period', 'type' => 'dateRange', 'label' => ['en' => 'Enrolled between', 'ur' => 'داخلہ کی مدت'], 'fromKey' => 'from', 'toKey' => 'to'],
            ['key' => 'program', 'type' => 'select', 'label' => ['en' => 'Programme', 'ur' => 'پروگرام'], 'options' => $programs],
            ...$this->branchFilter($c),
        ];
    }

    public function query(ReportContext $c): Builder
    {
        [$from, $to] = $this->months($c);
        $fees = DB::table('invoices')->where('company_id', $c->scope()->companyId)->where('status', '<>', 'void')->whereNotNull('enrollment_id')->groupBy('enrollment_id')->selectRaw('enrollment_id, sum(total) as total');
        $q = $c->q('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->leftJoinSub($fees, 'f', 'f.enrollment_id', '=', 'e.id')
            ->whereBetween('e.enrolled_on', [$from, $to])
            ->when($c->filter('program'), fn ($q, $p) => $q->where('e.program_id', $p));

        return $q->groupByRaw("to_char(e.enrolled_on, 'YYYY-MM'), p.id, p.name")
            ->selectRaw("to_char(e.enrolled_on, 'YYYY-MM') || ':' || p.id::text as row_key, to_char(e.enrolled_on, 'YYYY-MM') as month, p.name as program,
                count(*) as enrolled, count(*) filter (where e.status = 'completed') as completed, count(*) filter (where e.status = 'dropped') as dropped,
                coalesce(sum(f.total), 0) as fees");
    }

    /** Default: the last 12 months. @return array{0: string, 1: string} */
    private function months(ReportContext $c): array
    {
        $to = $c->date('to', $c->today());
        $from = $c->date('from', $to->subMonths(11)->startOfMonth());

        return $from->greaterThan($to) ? [$to->toDateString(), $from->toDateString()] : [$from->toDateString(), $to->toDateString()];
    }
}
