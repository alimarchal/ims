<?php

namespace App\Services\Reports\Definitions;

use App\Services\Enrollment\ItemSlots;
use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use Illuminate\Database\Query\Builder;

/** Students attending per program and time slot on a given day. A run counts in every hour it takes, once in the total. */
class StrengthReport extends Report
{
    public function key(): string
    {
        return 'strength';
    }

    public function title(): array
    {
        return ['en' => 'Student strength by program and slot', 'ur' => 'پروگرام اور سلاٹ کے لحاظ سے طلبہ'];
    }

    public function description(): array
    {
        return ['en' => 'How many students attend each program in each time slot.', 'ur' => 'ہر پروگرام اور وقت کی سلاٹ میں طلبہ کی تعداد۔'];
    }

    public function icon(): string
    {
        return 'programs';
    }

    public function defaultSort(): string
    {
        return 'program';
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'program', 'label' => ['en' => 'Program', 'ur' => 'پروگرام'], 'type' => 'text'],
            ['key' => 'slot', 'label' => ['en' => 'Time slot', 'ur' => 'وقت'], 'type' => 'text'],
            ['key' => 'branch', 'label' => ['en' => 'Branch', 'ur' => 'برانچ'], 'type' => 'text'],
            ['key' => 'runs', 'label' => ['en' => 'Course runs', 'ur' => 'کورس رنز'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'students', 'label' => ['en' => 'Students', 'ur' => 'طلبہ'], 'type' => 'number', 'align' => 'end', 'total' => true],
        ];
    }

    public function filters(ReportContext $c): array
    {
        $programs = $c->c('programs as p')->orderBy('p.name')->get(['p.id', 'p.name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all();
        $slots = $c->q('time_slots as ts')->where('ts.is_active', true)->distinct()->orderBy('ts.label')->limit(40)->pluck('ts.label')->map(fn ($l) => ['value' => $l, 'label' => $l])->all();

        return [
            ['key' => 'as_of', 'type' => 'text', 'label' => ['en' => 'On date (YYYY-MM-DD)', 'ur' => 'تاریخ']],
            ['key' => 'program', 'type' => 'select', 'label' => ['en' => 'Program', 'ur' => 'پروگرام'], 'options' => $programs],
            ['key' => 'slot', 'type' => 'select', 'label' => ['en' => 'Time slot', 'ur' => 'وقت'], 'options' => $slots],
            ...$this->branchFilter($c),
        ];
    }

    public function ownTotals(ReportContext $c): array
    {
        $r = $this->runs($c)->selectRaw('count(distinct ei.id) as runs, count(distinct e.student_id) as students')->first();

        return ['runs' => (int) $r->runs, 'students' => (int) $r->students];
    }

    /** One row per course run and hour of the day. */
    private function runs(ReportContext $c): Builder
    {
        $d = $c->date('as_of')->toDateString();
        $q = $c->q('enrollments as e')->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')->join('programs as p', 'p.id', '=', 'e.program_id')
            ->join('branches as b', 'b.id', '=', 'e.branch_id')
            ->leftJoin('time_slots as ts', fn ($j) => $j->on('ts.branch_id', '=', 'e.branch_id')->whereRaw(ItemSlots::covers()))
            ->where('ei.company_id', $c->scope()->companyId)->whereIn('ei.status', ['planned', 'running'])->whereRaw('?::date between ei.starts_on and ei.ends_on', [$d]);

        if ($p = $c->filter('program')) {
            $q->where('e.program_id', $p);
        }
        if ($s = $c->filter('slot')) {
            $q->where('ts.label', $s);
        }

        return $q;
    }

    public function query(ReportContext $c): Builder
    {
        return $this->runs($c)->selectRaw("p.id::text || '|' || coalesce(ts.label, '') || '|' || b.id::text as row_key, p.name as program, coalesce(ts.label, '-') as slot, b.name as branch, count(*) as runs, count(distinct e.student_id) as students")
            ->groupBy('p.id', 'p.name', 'ts.label', 'b.id', 'b.name');
    }
}
