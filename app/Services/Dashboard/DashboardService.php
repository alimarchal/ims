<?php

namespace App\Services\Dashboard;

use App\Enums\PaymentMethod;
use App\Models\User;
use App\Services\Enrollment\ItemSlots;
use App\Services\Enrollment\TeacherLinks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Role based dashboards. Every number is one aggregate query on an indexed, tenant-scoped table (see docs/database.md section 5);
 * a dashboard costs 8 to 14 queries and the whole payload is cached for 60 s per company + branch + dashboard kind (+ user for the
 * personal receptionist/teacher views). Money is returned as decimal strings, never floats.
 */
class DashboardService
{
    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $scope = DashboardScope::forUser($user);
        $ttl = (int) config('modules.dashboard.cache_seconds', 60);

        // the marker changes when an enrolment is frozen, dropped, re-joined ... (LifecycleServiceProvider), so freed seats show at once
        return Cache::remember($scope->cacheKey(':'.Cache::get('dash:seats:'.$scope->companyId, '0')), $ttl, fn () => $this->build($scope, $user));
    }

    /** Uncached build (tests and the cache miss path). @return array<string, mixed> */
    public function build(DashboardScope $s, ?User $user = null): array
    {
        $out = ['kind' => $s->kind, 'generated_at' => now()->toIso8601String(), 'today' => $s->today->toDateString(), 'branch_id' => $s->branchId];

        return $out + match ($s->kind) {
            'owner', 'manager' => $this->management($s, $user),
            'accountant' => $this->accountant($s),
            'teacher' => $this->teacher($s),
            default => $this->reception($s),
        };
    }

    // ------------------------------------------------------------------ dashboards per role

    /** @return array<string, mixed> */
    private function management(DashboardScope $s, ?User $user): array
    {
        $students = $this->students($s);
        $money = $this->money($s);
        $ageing = $this->ageing($s);
        $adm = $this->admissions($s);
        $thisMonth = collect($adm['months'])->last()['n'] ?? 0;
        $lastMonth = collect($adm['months'])->slice(-2, 1)->first()['n'] ?? 0;
        $cert = $this->certificates($s);

        $data = [
            'kpis' => [
                'active_students' => $students['status']['active'] ?? 0,
                'total_students' => array_sum($students['status']),
                'admissions_today' => $adm['today'],
                'admissions_month' => $thisMonth,
                'admissions_prev_month' => $lastMonth,
                'due_month' => $money['due_month'],
                'collected_month' => $money['collected_month'],
                'collected_today' => $money['collected_today'],
                'collected_year' => $money['collected_year'],
                'due_year' => $money['due_year'],
                'overdue_amount' => $ageing['overdue_amount'],
                'overdue_count' => $ageing['overdue_count'],
                'receivable' => $ageing['receivable'],
                'certificates_month' => $cert['month'],
                'certificates_total' => $cert['valid'],
            ],
            'students' => $students,
            'admissions' => $adm,
            'fees' => ['months' => $money['months']],
            'ageing' => $ageing['buckets'],
            'today_by_method' => $money['today_by_method'],
            'top_programs' => $this->topPrograms($s),
            'top_courses' => $this->topCourses($s),
            'new_returning' => $this->newReturning($s),
            'occupancy' => $this->occupancy($s),
            'upcoming' => $this->upcoming($s, 8),
        ];

        if ($user !== null && $s->kind === 'owner' && count($s->branchIds) > 1 && $user->can('reports.branch_comparison')) {
            $data['branches'] = $this->branchComparison($s);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function accountant(DashboardScope $s): array
    {
        $money = $this->money($s);
        $ageing = $this->ageing($s);

        return [
            'kpis' => [
                'receivable' => $ageing['receivable'],
                'overdue_amount' => $ageing['overdue_amount'],
                'overdue_count' => $ageing['overdue_count'],
                'collected_today' => $money['collected_today'],
                'collected_month' => $money['collected_month'],
                'collected_year' => $money['collected_year'],
                'due_month' => $money['due_month'],
                'refunds_month' => $this->refundsMonth($s),
                'discounts_month' => $this->discountsMonth($s),
            ],
            'fees' => ['months' => $money['months']],
            'ageing' => $ageing['buckets'],
            'today_by_method' => $money['today_by_method'],
            'month_by_method' => $money['month_by_method'],
            'year_by_method' => $money['year_by_method'],
            'defaulters' => $this->dues($s, 8),
        ];
    }

    /** @return array<string, mixed> */
    private function reception(DashboardScope $s): array
    {
        $adm = $this->admissions($s);
        $money = $this->money($s, withMine: true);
        $ageing = $this->ageing($s);

        return [
            'kpis' => [
                'admissions_today' => $adm['today'],
                'admissions_month' => collect($adm['months'])->last()['n'] ?? 0,
                'collected_today' => $money['collected_today'],
                'collected_mine_today' => $money['mine_today'],
                'overdue_amount' => $ageing['overdue_amount'],
                'overdue_count' => $ageing['overdue_count'],
            ],
            'today_by_method' => $money['today_by_method'],
            'dues' => $this->dues($s, 10),
            'starting_today' => $this->classes($s, startingToday: true),
            'upcoming' => $this->upcoming($s, 8),
        ];
    }

    /** @return array<string, mixed> */
    private function teacher(DashboardScope $s): array
    {
        $classes = $this->classes($s, teacher: $s->userId, people: $people);

        return [
            'kpis' => [
                'classes_today' => count($classes),
                'students_today' => $people, // a student who comes for two hours is one student
            ],
            'classes' => $classes,
        ];
    }

    // ------------------------------------------------------------------ metrics

    /**
     * Students by status / gender / branch / district / age band in ONE scan (GROUPING SETS).
     *
     * @return array{status: array<string,int>, status_labels: array<string,array<string,string>>, gender: array<string,int>, branch: list<array<string,mixed>>, district: list<array<string,mixed>>, age: array<string,int>}
     */
    private function students(DashboardScope $s): array
    {
        $inner = $s->q('students as s')
            ->join('student_statuses as st', 'st.id', '=', 's.status_id')
            ->join('branches as b', 'b.id', '=', 's.branch_id')
            ->leftJoin('districts as d', 'd.id', '=', 's.district_id')
            ->whereNull('s.deleted_at')
            ->selectRaw(<<<'SQL'
                st.code as status, st.label_en, st.label_ur, s.gender, s.branch_id, b.name as branch, b.code as branch_code, s.district_id, d.name as district, d.name_ur as district_ur,
                case when s.dob is null then 'unknown'
                     when extract(year from age(?::date, s.dob)) < 15 then 'u15'
                     when extract(year from age(?::date, s.dob)) < 18 then '15-17'
                     when extract(year from age(?::date, s.dob)) < 25 then '18-24'
                     when extract(year from age(?::date, s.dob)) < 35 then '25-34'
                     else '35+' end as band
                SQL, [$s->today->toDateString(), $s->today->toDateString(), $s->today->toDateString(), $s->today->toDateString()]);

        $rows = DB::query()->fromSub($inner, 'x')
            ->selectRaw('grouping(status, gender, branch_id, district_id, band) as g, status, min(label_en) as label_en, min(label_ur) as label_ur, gender, branch_id, min(branch) as branch, min(branch_code) as branch_code, district_id, min(district) as district, min(district_ur) as district_ur, band, count(*) as n')
            ->groupByRaw('grouping sets ((status), (gender), (branch_id), (district_id), (band))')
            ->get();

        $out = ['status' => [], 'status_labels' => [], 'gender' => [], 'branch' => [], 'district' => [], 'age' => []];

        foreach ($rows as $r) {
            $n = (int) $r->n;
            match ((int) $r->g) {
                15 => [$out['status'][$r->status] = $n, $out['status_labels'][$r->status] = ['en' => $r->label_en, 'ur' => $r->label_ur]],
                23 => $out['gender'][$r->gender ?? 'unknown'] = $n,
                27 => $out['branch'][] = ['id' => $r->branch_id, 'name' => $r->branch, 'code' => $r->branch_code, 'n' => $n],
                29 => $out['district'][] = ['id' => $r->district_id, 'name' => $r->district ?? '—', 'name_ur' => $r->district_ur ?? $r->district ?? '—', 'n' => $n],
                30 => $out['age'][$r->band] = $n,
                default => null,
            };
        }

        usort($out['district'], fn ($a, $b) => $b['n'] <=> $a['n']);
        $out['district'] = array_slice($out['district'], 0, 8);
        usort($out['branch'], fn ($a, $b) => $b['n'] <=> $a['n']);

        return $out;
    }

    /**
     * Admissions per month (12) and per day (30).
     *
     * @return array{today: int, months: list<array{month: string, n: int}>, days: list<array{date: string, n: int}>}
     */
    private function admissions(DashboardScope $s): array
    {
        $inner = $s->q('students as s')->whereNull('s.deleted_at')
            ->whereBetween('s.admitted_on', [$s->windowStart()->toDateString(), $s->today->toDateString()])
            ->selectRaw("date_trunc('month', s.admitted_on)::date as m, s.admitted_on as d");

        $rows = DB::query()->fromSub($inner, 'x')
            ->selectRaw('grouping(m) as gm, m, d, count(*) as n')
            ->groupByRaw('grouping sets ((m), (d))')
            ->get();

        $byMonth = [];
        $byDay = [];
        foreach ($rows as $r) {
            if ((int) $r->gm === 0) {
                $byMonth[(string) $r->m] = (int) $r->n;
            } else {
                $byDay[(string) $r->d] = (int) $r->n;
            }
        }

        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $s->windowStart()->addMonths($i)->toDateString();
            $months[] = ['month' => $m, 'n' => $byMonth[$m] ?? 0];
        }
        $days = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = $s->today->subDays($i)->toDateString();
            $days[] = ['date' => $d, 'n' => $byDay[$d] ?? 0];
        }

        return ['today' => $byDay[$s->today->toDateString()] ?? 0, 'months' => $months, 'days' => $days];
    }

    /**
     * Fee due vs collected. Due = invoices falling due in the month (not void); collected = receipts received in the month.
     * Two aggregate queries (invoices by due month, payments by month + method).
     *
     * @return array<string, mixed>
     */
    private function money(DashboardScope $s, bool $withMine = false): array
    {
        $start = $s->windowStart();
        $end = $s->today->endOfMonth();

        $inv = $s->q('invoices as i')->where('i.status', '<>', 'void')
            ->whereBetween('i.due_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("date_trunc('month', i.due_date)::date as m, sum(i.total) as due, sum(i.paid_amount) as paid")
            ->groupByRaw('1')->get()->keyBy(fn ($r) => (string) $r->m);

        $pay = $s->q('payments as p')->where('p.status', 'posted')->where('p.method', '<>', PaymentMethod::Transfer->value)->where('p.received_on', '>=', $start->toDateString())->where('p.received_on', '<=', $s->today->toDateString())
            ->selectRaw(
                "date_trunc('month', p.received_on)::date as m, p.method, sum(p.amount) as amt, count(*) as n,
                 coalesce(sum(p.amount) filter (where p.received_on = ?::date), 0) as today_amt, count(*) filter (where p.received_on = ?::date) as today_n,
                 coalesce(sum(p.amount) filter (where p.received_on = ?::date and p.received_by = ?), 0) as mine_amt",
                [$s->today->toDateString(), $s->today->toDateString(), $s->today->toDateString(), $s->userId],
            )->groupByRaw('1, 2')->get();

        $monthTotals = [];
        $todayByMethod = [];
        $monthByMethod = [];
        $yearByMethod = [];
        $mine = '0';
        $ym = $s->monthStart()->toDateString();
        $yStart = $s->yearStart()->toDateString();
        foreach ($pay as $r) {
            $monthTotals[(string) $r->m] = $this->add($monthTotals[(string) $r->m] ?? '0', $r->amt);
            $mine = $this->add($mine, $r->mine_amt);
            if ((float) $r->today_amt > 0) {
                $todayByMethod[] = ['method' => $r->method, 'amount' => $this->dec($r->today_amt), 'n' => (int) $r->today_n];
            }
            if ((string) $r->m === $ym) {
                $monthByMethod[$r->method] = ['method' => $r->method, 'amount' => $this->dec($r->amt), 'n' => (int) $r->n];
            }
            if ((string) $r->m >= $yStart) {
                $yearByMethod[$r->method] = ['method' => $r->method, 'amount' => $this->add($yearByMethod[$r->method]['amount'] ?? '0', $r->amt), 'n' => ($yearByMethod[$r->method]['n'] ?? 0) + (int) $r->n];
            }
        }

        $months = [];
        $dueYear = '0';
        $collectedYear = '0';
        for ($i = 0; $i < 12; $i++) {
            $m = $start->addMonths($i)->toDateString();
            $due = $this->dec($inv[$m]->due ?? 0);
            $months[] = ['month' => $m, 'due' => $due, 'paid_on_due' => $this->dec($inv[$m]->paid ?? 0), 'collected' => $this->dec($monthTotals[$m] ?? 0)];
            if ($m >= $yStart) {
                $dueYear = $this->add($dueYear, $due);
                $collectedYear = $this->add($collectedYear, $monthTotals[$m] ?? 0);
            }
        }

        usort($todayByMethod, fn ($a, $b) => (float) $b['amount'] <=> (float) $a['amount']);

        return [
            'months' => $months,
            'due_month' => $this->dec($inv[$ym]->due ?? 0),
            'collected_month' => $this->dec($monthTotals[$ym] ?? 0),
            'due_year' => $dueYear,
            'collected_year' => $collectedYear,
            'collected_today' => $this->dec(array_reduce($todayByMethod, fn ($c, $r) => $this->add($c, $r['amount']), '0')),
            'mine_today' => $withMine ? $this->dec($mine) : '0.00',
            'today_by_method' => $todayByMethod,
            'month_by_method' => array_values($monthByMethod),
            'year_by_method' => array_values($yearByMethod),
        ];
    }

    /**
     * Receivables and overdue ageing buckets (index-only on invoices_outstanding_idx).
     *
     * @return array{buckets: list<array<string,mixed>>, receivable: string, overdue_amount: string, overdue_count: int}
     */
    private function ageing(DashboardScope $s): array
    {
        $t = $s->today->toDateString();
        $r = $s->q('invoices as i')->whereIn('i.status', ['issued', 'partial'])->selectRaw(
            "coalesce(sum(i.balance), 0) as receivable,
             coalesce(sum(i.balance) filter (where i.due_date >= '".$t."'::date), 0) as b0, count(*) filter (where i.due_date >= '".$t."'::date) as n0,
             coalesce(sum(i.balance) filter (where i.due_date < '".$t."'::date and i.due_date >= ('".$t."'::date - 30)), 0) as b1, count(*) filter (where i.due_date < '".$t."'::date and i.due_date >= ('".$t."'::date - 30)) as n1,
             coalesce(sum(i.balance) filter (where i.due_date < ('".$t."'::date - 30) and i.due_date >= ('".$t."'::date - 60)), 0) as b2, count(*) filter (where i.due_date < ('".$t."'::date - 30) and i.due_date >= ('".$t."'::date - 60)) as n2,
             coalesce(sum(i.balance) filter (where i.due_date < ('".$t."'::date - 60) and i.due_date >= ('".$t."'::date - 90)), 0) as b3, count(*) filter (where i.due_date < ('".$t."'::date - 60) and i.due_date >= ('".$t."'::date - 90)) as n3,
             coalesce(sum(i.balance) filter (where i.due_date < ('".$t."'::date - 90)), 0) as b4, count(*) filter (where i.due_date < ('".$t."'::date - 90)) as n4",
        )->first();

        $buckets = [
            ['key' => 'current', 'amount' => $this->dec($r->b0), 'n' => (int) $r->n0],
            ['key' => '1-30', 'amount' => $this->dec($r->b1), 'n' => (int) $r->n1],
            ['key' => '31-60', 'amount' => $this->dec($r->b2), 'n' => (int) $r->n2],
            ['key' => '61-90', 'amount' => $this->dec($r->b3), 'n' => (int) $r->n3],
            ['key' => '90+', 'amount' => $this->dec($r->b4), 'n' => (int) $r->n4],
        ];
        $overdue = array_slice($buckets, 1);

        return [
            'buckets' => $buckets,
            'receivable' => $this->dec($r->receivable),
            'overdue_amount' => $this->dec(array_reduce($overdue, fn ($c, $b) => $this->add($c, $b['amount']), '0')),
            'overdue_count' => array_sum(array_column($overdue, 'n')),
        ];
    }

    /** @return list<array{id: string, name: string, n: int}> */
    private function topPrograms(DashboardScope $s): array
    {
        return $s->q('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')
            ->where('e.enrolled_on', '>=', $s->windowStart()->toDateString())->where('e.status', '<>', 'dropped')
            ->selectRaw('p.id, p.name, p.name_ur, count(*) as n')->groupBy('p.id', 'p.name', 'p.name_ur')
            ->orderByDesc('n')->orderBy('p.name')->limit(6)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'name_ur' => $r->name_ur ?: $r->name, 'n' => (int) $r->n])->all();
    }

    /** @return list<array{id: string, name: string, n: int}> */
    private function topCourses(DashboardScope $s): array
    {
        return $s->q('enrollments as e')->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')->join('courses as c', 'c.id', '=', 'ei.course_id')
            ->where('ei.company_id', $s->companyId)->where('ei.starts_on', '>=', $s->windowStart()->toDateString())->where('ei.status', '<>', 'skipped')
            ->selectRaw('c.id, c.name, c.name_ur, count(*) as n')->groupBy('c.id', 'c.name', 'c.name_ur')
            ->orderByDesc('n')->orderBy('c.name')->limit(6)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'name_ur' => $r->name_ur ?: $r->name, 'n' => (int) $r->n])->all();
    }

    /** New (first ever enrolment) vs returning (earlier enrolment exists) students in the last 12 months and this month. @return array<string,int> */
    private function newReturning(DashboardScope $s): array
    {
        $returning = 'exists (select 1 from enrollments e2 where e2.company_id = e.company_id and e2.student_id = e.student_id and (e2.enrolled_on, e2.id) < (e.enrolled_on, e.id))';
        $r = $s->q('enrollments as e')->where('e.enrolled_on', '>=', $s->windowStart()->toDateString())
            ->selectRaw("count(*) filter (where not $returning) as new_y, count(*) filter (where $returning) as ret_y,
                count(*) filter (where e.enrolled_on >= ?::date and not $returning) as new_m, count(*) filter (where e.enrolled_on >= ?::date and $returning) as ret_m",
                [$s->monthStart()->toDateString(), $s->monthStart()->toDateString()])->first();

        return ['new_year' => (int) $r->new_y, 'returning_year' => (int) $r->ret_y, 'new_month' => (int) $r->new_m, 'returning_month' => (int) $r->ret_m];
    }

    /**
     * Seat occupancy per room x time slot today (heat map). A course run counts in every hour it holds (ItemSlots).
     *
     * @return array{slots: list<array{id: string, label: string}>, rooms: list<array<string,mixed>>}
     */
    private function occupancy(DashboardScope $s): array
    {
        $d = $s->today->toDateString();
        $used = $s->q('rooms as r2')
            ->join('enrollment_items as ei', 'ei.room_id', '=', 'r2.id')
            ->join('time_slots as ts2', fn ($j) => $j->on('ts2.branch_id', '=', 'r2.branch_id')->whereRaw(ItemSlots::covers('ei', 'ts2.id')))
            ->where('ei.company_id', $s->companyId)->whereIn('ei.status', ['planned', 'running'])
            ->whereRaw('?::date between ei.starts_on and ei.ends_on', [$d])
            ->selectRaw('r2.id as room_id, ts2.id as slot_id, count(*) as used')->groupBy('r2.id', 'ts2.id');

        $rows = $s->q('rooms as r')->join('branches as b', 'b.id', '=', 'r.branch_id')
            ->join('time_slots as ts', fn ($j) => $j->on('ts.branch_id', '=', 'r.branch_id')->where('ts.is_active', true))
            ->leftJoinSub($used, 'u', fn ($j) => $j->on('u.room_id', '=', 'r.id')->on('u.slot_id', '=', 'ts.id'))
            ->where('r.is_active', true)
            ->selectRaw('r.id as room_id, r.name as room, r.capacity, b.code as branch, ts.id as slot_id, ts.label, ts.starts_at, coalesce(u.used, 0) as used')
            ->orderBy('b.code')->orderBy('r.name')->orderBy('ts.starts_at')->limit(600)->get();

        $slots = [];
        $rooms = [];
        foreach ($rows as $r) {
            $slots[$r->starts_at.'|'.$r->label] = ['id' => $r->slot_id, 'label' => $r->label];
            $rooms[$r->room_id] ??= ['id' => $r->room_id, 'name' => $r->room, 'branch' => $r->branch, 'capacity' => (int) $r->capacity, 'cells' => []];
            $rooms[$r->room_id]['cells'][$r->label] = (int) $r->used;
        }
        ksort($slots);

        return [
            'slots' => array_values(array_slice($slots, 0, 14)),
            'rooms' => array_slice(array_values($rooms), 0, 16),
        ];
    }

    /** Course runs starting in the next 7 days. @return array{total: int, items: list<array<string,mixed>>} */
    private function upcoming(DashboardScope $s, int $limit): array
    {
        $hours = app(ItemSlots::class);
        $rows = $s->q('enrollments as e')
            ->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')
            ->join('students as st', 'st.id', '=', 'e.student_id')->join('courses as c', 'c.id', '=', 'ei.course_id')
            ->leftJoin('time_slots as ts', 'ts.id', '=', 'ei.slot_id')
            ->where('ei.company_id', $s->companyId)->where('ei.status', 'planned')
            ->whereBetween('ei.starts_on', [$s->today->toDateString(), $s->today->addDays(7)->toDateString()])
            ->selectRaw("st.id as student_id, st.first_name || ' ' || coalesce(st.last_name, '') as student, c.name as course, c.name_ur as course_ur, ei.starts_on, e.branch_id, ei.slot_id, ei.slot_count, ei.slot_ids, count(*) over () as total")
            ->orderBy('ei.starts_on')->orderBy('ts.starts_at')->orderBy('ei.id')->limit($limit)->get();

        return [
            'total' => (int) ($rows->first()->total ?? 0),
            'items' => $rows->map(fn ($r) => ['student_id' => $r->student_id, 'student' => trim($r->student), 'course' => $r->course, 'course_ur' => $r->course_ur ?: $r->course, 'starts_on' => $r->starts_on, 'slot' => $hours->label($r->branch_id, $r)])->all(),
        ];
    }

    /** @return array{valid: int, month: int, year: int} */
    private function certificates(DashboardScope $s): array
    {
        $r = $s->q('certificate_issues as ci')->whereNull('ci.revoked_at')->selectRaw(
            'count(*) as valid, count(*) filter (where ci.issued_on >= ?::date) as month, count(*) filter (where ci.issued_on >= ?::date) as year',
            [$s->monthStart()->toDateString(), $s->yearStart()->toDateString()],
        )->first();

        return ['valid' => (int) $r->valid, 'month' => (int) $r->month, 'year' => (int) $r->year];
    }

    /** Overdue invoices to follow up, oldest first, with the primary mobile number. @return list<array<string,mixed>> */
    private function dues(DashboardScope $s, int $limit): array
    {
        $t = $s->today->toDateString();

        return $s->q('invoices as i')->join('students as st', 'st.id', '=', 'i.student_id')
            ->whereIn('i.status', ['issued', 'partial'])->where('i.due_date', '<', $t)->where('i.balance', '>', 0)
            ->selectRaw(
                "i.id, i.number, st.id as student_id, st.admission_no, st.first_name || ' ' || coalesce(st.last_name, '') as student, i.balance, i.due_date, (?::date - i.due_date) as days,
                 (select cp.value from contact_points cp where cp.company_id = st.company_id and cp.student_id = st.id and st.branch_id = any(?::uuid[]) and cp.kind = 'mobile' and cp.is_active order by cp.is_primary desc, cp.created_at limit 1) as phone",
                [$t, $s->branchArray()],
            )->orderBy('i.due_date')->orderByDesc('i.balance')->orderBy('i.id')->limit($limit)->get()
            ->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'student_id' => $r->student_id, 'admission_no' => $r->admission_no, 'student' => trim($r->student),
                'balance' => $this->dec($r->balance), 'due_date' => $r->due_date, 'days' => (int) $r->days, 'phone' => $r->phone])->all();
    }

    /**
     * Today's classes (course runs in progress or starting today) grouped by course + room + slot; a run of several hours is
     * listed at each of them.
     *
     * @return list<array<string,mixed>>
     */
    private function classes(DashboardScope $s, bool $startingToday = false, ?int $teacher = null, ?int &$people = null): array
    {
        $d = $s->today->toDateString();
        $q = $s->q('enrollments as e')
            ->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')
            ->join('courses as c', 'c.id', '=', 'ei.course_id')->join('students as st', 'st.id', '=', 'e.student_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'ei.room_id')
            ->leftJoin('time_slots as ts', fn ($j) => $j->on('ts.branch_id', '=', 'e.branch_id')->whereRaw(ItemSlots::covers()))
            ->where('ei.company_id', $s->companyId)->whereIn('ei.status', ['planned', 'running']);

        if ($startingToday) {
            $q->where('ei.starts_on', $d);
        } else {
            $q->whereRaw('?::date between ei.starts_on and ei.ends_on', [$d]);
        }
        if ($teacher !== null) {
            $q->whereIn('ei.id', TeacherLinks::itemIds($teacher, $s->companyId));
        }

        if ($teacher !== null) {
            $people = $q->clone()->distinct()->count('e.student_id');
        }

        return $q->selectRaw(
            "c.id as course_id, c.name as course, c.name_ur as course_ur, r.name as room, ts.label as slot, to_char(ts.starts_at, 'HH24:MI') as starts_at, to_char(ts.ends_at, 'HH24:MI') as ends_at,
             count(distinct e.student_id) as students, (array_agg(st.first_name || ' ' || coalesce(st.last_name, '') order by st.first_name))[1:5] as sample",
        )->groupBy('c.id', 'c.name', 'c.name_ur', 'r.name', 'ts.label', 'ts.starts_at', 'ts.ends_at')
            ->orderBy('ts.starts_at')->orderBy('c.name')->limit(60)->get()
            ->map(fn ($r) => ['course_id' => $r->course_id, 'course' => $r->course, 'course_ur' => $r->course_ur ?: $r->course, 'room' => $r->room, 'slot' => $r->slot,
                'starts_at' => $r->starts_at, 'ends_at' => $r->ends_at, 'students' => (int) $r->students,
                'sample' => array_map('trim', $this->pgArray($r->sample))])->all();
    }

    private function refundsMonth(DashboardScope $s): string
    {
        return $this->dec($s->q('refunds as rf')->where('rf.status', 'posted')->where('rf.method', '<>', PaymentMethod::Transfer->value)->where('rf.refunded_on', '>=', $s->monthStart()->toDateString())->sum('rf.amount'));
    }

    private function discountsMonth(DashboardScope $s): string
    {
        return $this->dec($s->q('invoices as i')->join('invoice_lines as il', 'il.invoice_id', '=', 'i.id')
            ->where('il.company_id', $s->companyId)->where('i.status', '<>', 'void')->where('i.issue_date', '>=', $s->monthStart()->toDateString())->where('i.issue_date', '<=', $s->today->toDateString())
            ->sum('il.discount_amount'));
    }

    /**
     * Branch comparison (head office): one row per branch, 3 aggregate sub-queries joined in a single statement.
     *
     * @return list<array<string,mixed>>
     */
    private function branchComparison(DashboardScope $s): array
    {
        $m = $s->monthStart()->toDateString();
        $t = $s->today->toDateString();

        $stu = $s->across('students as s')->join('student_statuses as st', 'st.id', '=', 's.status_id')->whereNull('s.deleted_at')
            ->selectRaw("s.branch_id, count(*) filter (where st.code = 'active') as active, count(*) filter (where s.admitted_on >= ?::date) as admitted", [$m])->groupBy('s.branch_id');
        $inv = $s->across('invoices as i')->where('i.status', '<>', 'void')
            ->selectRaw("i.branch_id, coalesce(sum(i.total) filter (where i.due_date >= ?::date and i.due_date <= (date_trunc('month', ?::date) + interval '1 month - 1 day')::date), 0) as due,
                coalesce(sum(i.balance) filter (where i.status in ('issued', 'partial') and i.due_date < ?::date), 0) as overdue", [$m, $m, $t])->groupBy('i.branch_id');
        $pay = $s->across('payments as p')->where('p.status', 'posted')->where('p.method', '<>', PaymentMethod::Transfer->value)->where('p.received_on', '>=', $m)
            ->selectRaw('p.branch_id, coalesce(sum(p.amount), 0) as collected')->groupBy('p.branch_id');

        return $s->c('branches as b')->whereIn('b.id', $s->branchIds)->where('b.is_active', true)
            ->leftJoinSub($stu, 'a', 'a.branch_id', '=', 'b.id')->leftJoinSub($inv, 'v', 'v.branch_id', '=', 'b.id')->leftJoinSub($pay, 'y', 'y.branch_id', '=', 'b.id')
            ->selectRaw('b.id, b.name, b.code, coalesce(a.active, 0) as active, coalesce(a.admitted, 0) as admitted, coalesce(v.due, 0) as due, coalesce(y.collected, 0) as collected, coalesce(v.overdue, 0) as overdue')
            ->orderBy('b.code')->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'code' => $r->code, 'active' => (int) $r->active, 'admitted' => (int) $r->admitted,
                'due' => $this->dec($r->due), 'collected' => $this->dec($r->collected), 'overdue' => $this->dec($r->overdue)])->all();
    }

    // ------------------------------------------------------------------ helpers

    /** numeric(14,2) values leave as 2-decimal strings; sums add whole paisa (integers) so there is no float drift. */
    private function dec(mixed $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    private function add(mixed $a, mixed $b): string
    {
        return number_format(((int) round((float) $a * 100) + (int) round((float) $b * 100)) / 100, 2, '.', '');
    }

    /** @return list<string> */
    private function pgArray(?string $v): array
    {
        if ($v === null || $v === '{}' || $v === '') {
            return [];
        }

        return array_map(fn ($x) => stripcslashes(trim($x, '"')), str_getcsv(trim($v, '{}'), ',', '"', '\\'));
    }
}
