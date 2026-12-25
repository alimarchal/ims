<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AdmissionsReport extends Report
{
    public function key(): string
    {
        return 'admissions';
    }

    public function title(): array
    {
        return ['en' => 'Admissions', 'ur' => 'داخلے'];
    }

    public function description(): array
    {
        return ['en' => 'Students admitted in a period, with program, district and status.', 'ur' => 'مدت میں داخل ہونے والے طلبہ۔'];
    }

    public function icon(): string
    {
        return 'admission';
    }

    public function defaultSort(): string
    {
        return '-admitted_on';
    }

    public function period(ReportContext $c): ?array
    {
        [$from, $to] = $c->period();

        return [$from->toDateString(), $to->toDateString()];
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'admitted_on', 'label' => ['en' => 'Admitted', 'ur' => 'داخلہ'], 'type' => 'date'],
            ['key' => 'admission_no', 'label' => ['en' => 'Adm. no', 'ur' => 'داخلہ نمبر'], 'type' => 'text'],
            ['key' => 'name', 'label' => ['en' => 'Student', 'ur' => 'طالب علم'], 'type' => 'text'],
            ['key' => 'gender', 'label' => ['en' => 'Gender', 'ur' => 'جنس'], 'type' => 'text', 'names' => $this->genders()],
            ['key' => 'district', 'label' => ['en' => 'District', 'ur' => 'ضلع'], 'type' => 'text'],
            ['key' => 'program', 'label' => ['en' => 'Program', 'ur' => 'پروگرام'], 'type' => 'text'],
            ['key' => 'branch', 'label' => ['en' => 'Branch', 'ur' => 'برانچ'], 'type' => 'text'],
            ['key' => 'status', 'label' => ['en' => 'Status', 'ur' => 'حالت'], 'type' => 'text'],
            ['key' => 'n', 'label' => ['en' => 'Count', 'ur' => 'تعداد'], 'type' => 'number', 'align' => 'end', 'total' => true],
        ];
    }

    /** @return array<string, string> */
    private function genders(): array
    {
        return ['male' => __('Male'), 'female' => __('Female'), 'other' => __('Other')];
    }

    private function statusLabel(string $table): string
    {
        return app()->getLocale() === 'ur' ? "coalesce({$table}.label_ur, {$table}.label_en)" : "{$table}.label_en";
    }

    public function filters(ReportContext $c): array
    {
        $programs = $c->c('programs as p')->orderBy('p.name')->get(['p.id', 'p.name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all();
        $statuses = $c->c('student_statuses as s')->orderBy('s.sort')->get(['s.code', DB::raw($this->statusLabel('s').' as label')])->map(fn ($s) => ['value' => $s->code, 'label' => $s->label])->all();

        return [
            ['key' => 'period', 'type' => 'dateRange', 'label' => ['en' => 'Admitted between', 'ur' => 'داخلے کی مدت'], 'fromKey' => 'from', 'toKey' => 'to'],
            ['key' => 'status', 'type' => 'multiselect', 'label' => ['en' => 'Status', 'ur' => 'حالت'], 'options' => $statuses],
            ['key' => 'gender', 'type' => 'select', 'label' => ['en' => 'Gender', 'ur' => 'جنس'], 'options' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($this->genders()), $this->genders())],
            ['key' => 'program', 'type' => 'select', 'label' => ['en' => 'Program', 'ur' => 'پروگرام'], 'options' => $programs],
            ...$this->branchFilter($c),
            ['key' => 'q', 'type' => 'text', 'label' => ['en' => 'Search', 'ur' => 'تلاش']],
        ];
    }

    public function query(ReportContext $c): Builder
    {
        [$from, $to] = $c->period();
        $q = $c->q('students as s')->join('student_statuses as ss', 'ss.id', '=', 's.status_id')->join('branches as b', 'b.id', '=', 's.branch_id')
            ->leftJoin('districts as d', 'd.id', '=', 's.district_id')
            ->whereNull('s.deleted_at')->whereBetween('s.admitted_on', [$from->toDateString(), $to->toDateString()]);

        if ($statuses = $c->list('status')) {
            $q->whereIn('ss.code', $statuses);
        }
        if ($g = $c->filter('gender')) {
            $q->where('s.gender', $g);
        }
        if ($program = $c->filter('program')) {
            $q->whereExists(fn ($e) => $e->selectRaw('1')->from('enrollments as pe')->whereColumn('pe.student_id', 's.id')->where('pe.company_id', $c->scope()->companyId)->where('pe.program_id', $program));
        }
        if ($term = $c->filter('q')) {
            $q->where(fn ($w) => $w->whereRaw("lower(s.first_name || ' ' || coalesce(s.last_name, '')) like ?", [ReportContext::like($term)])
                ->orWhereRaw('lower(s.admission_no) like ?', [ReportContext::like($term, true)]));
        }

        return $q->selectRaw(
            Sql::text('s.id')." as row_key, s.admitted_on, s.admission_no, s.first_name || ' ' || coalesce(s.last_name, '') as name, s.gender, coalesce(d.name, '') as district,
             (select p.name from enrollments e join programs p on p.id = e.program_id where e.company_id = s.company_id and e.student_id = s.id order by e.enrolled_on desc, e.id desc limit 1) as program,
             b.name as branch, {$this->statusLabel('ss')} as status, 1 as n",
        );
    }
}
