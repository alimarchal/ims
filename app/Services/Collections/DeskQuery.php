<?php

namespace App\Services\Collections;

use App\Enums\PaymentMethod;
use App\Models\Student\Student;
use App\Services\Enrollment\ItemSlots;
use App\Services\Students\StudentAccess;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read model of the Today desk: every number is ONE aggregate SQL over the billing tables, scoped to the company and branch
 * (`forCompany()` / `forBranch()`: "all branches" for head office, nothing for a user locked out of every branch).
 *
 * The base query `d` has one row per open invoice with its academic context:
 *   teacher  = the course run named by the invoice line (tuition) else the running / next run of the enrolment, else the enrolment teacher
 *   room, slot = the same course run;  program = the enrolment's program;  branch = the invoice's branch
 *   promised_date = the latest open promise-to-pay of the invoice or of the whole student
 * Promises hide a row while promised_date > today ("hidden until the date"); afterwards it returns flagged as a broken promise.
 */
final class DeskQuery
{
    public const GROUPS = ['teacher', 'room', 'slot', 'program', 'branch'];

    public const UNASSIGNED = '-';

    public function __construct(public readonly string $today) {}

    public static function make(?string $today = null): self
    {
        return new self($today ?? CarbonImmutable::today()->toDateString());
    }

    /**
     * Open invoices due in [$from, $through] (null from = no lower bound = also everything overdue).
     *
     * @param  list<string>  $statuses
     * @param  string  $promises  'visible' (promise not in the future) | 'hidden' (promised for later) | 'all'
     * @param  array<string, list<string>>  $only  dimension (GROUPS) => wanted ids
     */
    public function base(?string $from, string $through, array $statuses = ['issued', 'partial'], string $promises = 'visible', ?string $q = null, array $only = []): Builder
    {
        // rows of `iv` are the invoices of this list: the course run and the promise of each are looked up for them only
        $open = fn (string $as) => DB::table("invoices as {$as}")->forCompany()->forBranch()
            ->whereIn("{$as}.status", $statuses)->where("{$as}.balance", '>', 0)->where("{$as}.due_date", '<=', $through)
            ->when($from !== null, fn ($w) => $w->where("{$as}.due_date", '>=', $from));
        $query = $open('i')
            ->join('students as s', fn ($j) => $j->on('s.id', '=', 'i.student_id')->on('s.company_id', '=', 'i.company_id'))
            ->leftJoin('enrollments as e', fn ($j) => $j->on('e.id', '=', 'i.enrollment_id')->on('e.company_id', '=', 'i.company_id'))
            ->leftJoinSub($this->runs($open), 'it', fn ($j) => $j->on('it.invoice_id', '=', 'i.id')->where('it.nth', 1))
            ->leftJoinSub($this->promises($open), 'pr', fn ($j) => $j->on('pr.invoice_id', '=', 'i.id')->where('pr.nth', 1))
            ->leftJoin('users as t', fn ($j) => $j->whereRaw('t.id = COALESCE(it.teacher_id, e.teacher_id)'))
            ->leftJoin('rooms as r', 'r.id', '=', 'it.room_id')
            ->leftJoin('time_slots as ts', 'ts.id', '=', 'it.slot_id')
            ->leftJoin('programs as p', 'p.id', '=', 'e.program_id')
            ->join('branches as b', 'b.id', '=', 'i.branch_id')
            ->when($promises === 'visible', fn ($w) => $w->whereRaw('(pr.promised_date IS NULL OR pr.promised_date <= ?)', [$this->today]))
            ->when($promises === 'hidden', fn ($w) => $w->whereRaw('pr.promised_date > ?', [$this->today]))
            ->when(array_intersect_key(array_filter($only), array_flip(self::GROUPS)), function ($w, array $chosen) {
                foreach ($chosen as $dimension => $ids) {
                    if ($dimension === 'slot') { // any hour of the run; the invoice stays one row, grouped under the first hour
                        $w->whereExists(fn ($x) => $x->selectRaw('1')->from('time_slots as fs')->whereIn('fs.id', $ids)->whereRaw(ItemSlots::covers('it', 'fs.id')));

                        continue;
                    }
                    $w->whereIn(['teacher' => 't.uuid', 'room' => 'r.id', 'program' => 'p.id', 'branch' => 'i.branch_id'][$dimension], $ids);
                }
            })
            ->when($q !== null && trim($q) !== '', fn ($w) => $w->whereIn('i.student_id', StudentAccess::ofDocuments()->search($q)->select('id')));

        [$teacher, $room, $slot, $program, $branch] = array_map(Sql::text(...), ['t.uuid', 'r.id', 'ts.id', 'p.id', 'i.branch_id']);

        return $query->selectRaw(<<<SQL
            i.id AS invoice_id, i.student_id, i.branch_id, i.due_date, i.balance, i.status, i.number, pr.promised_date, pr.promise_id,
            s.admission_no, trim(s.first_name || ' ' || COALESCE(s.last_name, '')) AS sname,
            {$teacher} AS teacher_key, t.name AS teacher_name,
            {$room} AS room_key, r.name AS room_name,
            {$slot} AS slot_key, ts.label AS slot_name, ts.starts_at AS slot_start, it.slot_ids,
            {$program} AS program_key, COALESCE(p.name, '') AS program_name,
            {$branch} AS branch_key, b.name AS branch_name
SQL);
    }

    /** Course runs per invoice, the best one first (nth = 1): on the invoice, else running, else next. */
    private function runs(Closure $open): Builder
    {
        return $open('iv')->join('enrollment_items as ei', fn ($j) => $j->on('ei.company_id', '=', 'iv.company_id')->on('ei.enrollment_id', '=', 'iv.enrollment_id'))
            ->leftJoin('invoice_lines as il', fn ($j) => $j->on('il.company_id', '=', 'iv.company_id')->on('il.invoice_id', '=', 'iv.id')->on('il.enrollment_item_id', '=', 'ei.id'))
            ->selectRaw("iv.id AS invoice_id, ei.room_id, ei.slot_id, ei.slot_ids, ei.teacher_id, row_number() OVER (PARTITION BY iv.id ORDER BY CASE WHEN il.id IS NULL THEN 1 ELSE 0 END,
                CASE ei.status WHEN 'running' THEN 0 WHEN 'planned' THEN 1 ELSE 2 END, ei.starts_on, ei.sequence) AS nth");
    }

    /** Open promises per invoice (its own or of the whole student), the latest date first (nth = 1). */
    private function promises(Closure $open): Builder
    {
        return $open('iv')->join('fee_promises as fp', fn ($j) => $j->on('fp.company_id', '=', 'iv.company_id')->on('fp.student_id', '=', 'iv.student_id')->where('fp.status', 'open')
            ->where(fn ($w) => $w->whereNull('fp.invoice_id')->orWhereColumn('fp.invoice_id', 'iv.id')))
            ->selectRaw('iv.id AS invoice_id, fp.promised_date, '.Sql::text('fp.id').' AS promise_id, row_number() OVER (PARTITION BY iv.id ORDER BY fp.promised_date DESC, fp.id DESC) AS nth');
    }

    /** SQL of the group dimension: [key column, label column, sort column]. @return array{0: string, 1: string, 2: string} */
    public static function dimension(string $group): array
    {
        return match ($group) {
            'teacher' => ['teacher_key', 'teacher_name', 'teacher_name'],
            'room' => ['room_key', 'room_name', 'room_name'],
            'slot' => ['slot_key', 'slot_name', 'slot_start'],
            'program' => ['program_key', 'program_name', 'program_name'],
            default => ['branch_key', 'branch_name', 'branch_name'],
        };
    }

    /** Wrap a base query as `d` and apply the chosen group key (`-` = the unassigned bucket). */
    public function wrapped(Builder $base, ?string $group, ?string $key): Builder
    {
        $d = DB::query()->fromSub($base, 'd');

        if ($group !== null && $key !== null && $key !== '' && in_array($group, self::GROUPS, true)) {
            [$col] = self::dimension($group);
            $key === self::UNASSIGNED ? $d->whereNull($col) : $d->where($col, $key);
        }

        return $d;
    }

    /**
     * Totals per group value (count of students / invoices, amount, due today vs overdue).
     *
     * @return list<array{key: string, label: string, branch: string, students: int, invoices: int, amount: string, due_today: string, overdue: string}>
     */
    public function groups(Builder $base, string $group): array
    {
        [$key, $label, $sort] = self::dimension($group);

        $rows = DB::query()->fromSub($base, 'd')
            ->selectRaw("COALESCE({$key}, '".self::UNASSIGNED."') AS gkey, COALESCE(MAX({$label}), '') AS glabel, MIN({$sort}) AS gsort, MAX(branch_name) AS gbranch,
                count(DISTINCT student_id) AS students, count(*) AS invoices, COALESCE(sum(balance), 0) AS amount,
                COALESCE(sum(CASE WHEN due_date = ? THEN balance END), 0) AS due_today,
                COALESCE(sum(CASE WHEN due_date < ? THEN balance END), 0) AS overdue", [$this->today, $this->today])
            ->groupBy('gkey')
            ->orderByRaw("sum(balance) DESC, MIN({$sort}) IS NULL, MIN({$sort})")
            ->limit(200)->get();

        return $rows->map(fn ($r) => [
            'key' => (string) $r->gkey, 'label' => (string) $r->glabel, 'branch' => (string) $r->gbranch, 'students' => (int) $r->students, 'invoices' => (int) $r->invoices,
            'amount' => self::money($r->amount), 'due_today' => self::money($r->due_today), 'overdue' => self::money($r->overdue),
        ])->all();
    }

    /** Amount and students of exactly what a base query lists. @return array{amount: string, students: int} */
    public function sum(Builder $base): array
    {
        $r = DB::query()->fromSub($base, 'd')->selectRaw('COALESCE(sum(balance), 0) AS amount, count(DISTINCT student_id) AS students')->first();

        return ['amount' => self::money($r->amount), 'students' => (int) $r->students];
    }

    /** Filter choices: the teachers, rooms, hours, programs and branches that have something to collect today. @return array<string, list<array{value: string, label: string}>> */
    public function choices(): array
    {
        $rows = DB::query()->fromSub($this->base(null, $this->today, promises: 'all'), 'd')->distinct()
            ->get(['teacher_key', 'teacher_name', 'room_key', 'room_name', 'slot_key', 'slot_name', 'slot_start', 'slot_ids', 'program_key', 'program_name', 'branch_key', 'branch_name'])->sortBy('branch_name');
        $out = [];
        foreach (self::GROUPS as $group) {
            [$key, $label, $sort] = self::dimension($group);
            $out[$group] = $rows->whereNotNull($key)->unique($key)->sortBy($sort)
                ->map(fn ($r) => ['value' => (string) $r->{$key}, 'label' => (string) $r->{$label}.($group === 'room' || $group === 'slot' ? ($rows->pluck('branch_key')->unique()->count() > 1 ? ' · '.$r->branch_name : '') : '')])->values()->all();
        }
        // every hour of a run is a choice, not only the first (the group list keeps one hour per invoice, so its amounts add up)
        $hours = $rows->flatMap(fn ($r) => ItemSlots::decode($r->slot_ids) ?? array_filter([$r->slot_key]))->unique()->values();
        $slots = DB::table('time_slots as ts')->forCompany()->join('branches as b', 'b.id', '=', 'ts.branch_id')->whereIn('ts.id', $hours)
            ->orderBy('ts.starts_at')->orderBy('b.name')->get(['ts.id', 'ts.label', 'b.name as branch']);
        $many = $rows->pluck('branch_key')->unique()->count() > 1;
        $out['slot'] = $slots->map(fn ($s) => ['value' => (string) $s->id, 'label' => $s->label.($many ? ' · '.$s->branch : '')])->all();

        return $out;
    }

    /** One row per student of the (already wrapped) base: totals, oldest due date, invoice ids. */
    public function studentRows(Builder $d, string $sort = 'oldest'): Builder
    {
        $order = match ($sort) {
            'amount' => 'sum(balance) DESC, min(due_date), student_id',
            'name' => 'min(sname), student_id',
            default => 'min(due_date), sum(balance) DESC, student_id',
        };

        [$teachers, $rooms, $slots, $programs, $numbers] = array_map(fn ($c) => Sql::join($c, distinct: true), ['teacher_name', 'room_name', 'slot_name', 'program_name', 'number']);
        $invoices = Sql::join('invoice_id', ',', 'due_date, invoice_id');
        $day = Sql::text('promised_date');

        // the promise of the latest date: "2026-12-25 <id>" sorts by date, the id starts at character 12
        return $d->selectRaw(<<<SQL
            student_id, count(*) AS invoices, sum(balance) AS amount, min(due_date) AS oldest_due, max(promised_date) AS promised_date, substr(max({$day} || ' ' || promise_id), 12) AS promise_id,
            max(CASE WHEN promised_date < ? THEN 1 ELSE 0 END) AS promise_broken,
            {$teachers} AS teachers, {$rooms} AS rooms, {$slots} AS slots, {$programs} AS programs, {$invoices} AS invoice_ids, {$numbers} AS numbers,
            max(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS has_scheduled,
            min(branch_name) AS branch_name
SQL, [$this->today])->groupBy('student_id')->orderByRaw($order);
    }

    /**
     * Collection sheet rows: one line per student inside each group (group = none puts everyone in one section).
     *
     * @return list<object{gkey: string, glabel: string, student_id: string, sname: string, admission_no: string, invoices: int, amount: string, oldest_due: string, numbers: ?string}>
     */
    public function sheetRows(Builder $base, ?string $group): array
    {
        $d = DB::query()->fromSub($base, 'd');
        if ($group === null) {
            $d->selectRaw("'' AS gkey, '' AS glabel");
            $groupBy = [];
        } else {
            [$key, $label] = self::dimension($group);
            $d->selectRaw("COALESCE({$key}, '".self::UNASSIGNED."') AS gkey, COALESCE(MAX({$label}), '') AS glabel");
            $groupBy = ['gkey'];
        }

        return $d->selectRaw('student_id, MAX(sname) AS sname, MAX(admission_no) AS admission_no, count(*) AS invoices, sum(balance) AS amount,
                min(due_date) AS oldest_due, '.Sql::join('number', distinct: true).' AS numbers')
            ->groupBy(array_merge($groupBy, ['student_id']))
            ->when($group !== null, fn ($w) => $w->orderByRaw("MAX({$label}) IS NULL, MAX({$label})"))->orderByRaw('MAX(sname), student_id')
            ->limit(3000)->get()->all();
    }

    /** @return array{remaining: string, due_today: string, overdue: string, students: int, invoices: int, promised_amount: string, promised_students: int} */
    public function totals(?string $q = null): array
    {
        $open = DB::query()->fromSub($this->base(null, $this->today, promises: 'visible', q: $q), 'd')
            ->selectRaw('COALESCE(sum(balance), 0) AS remaining, COALESCE(sum(CASE WHEN due_date = ? THEN balance END), 0) AS due_today,
                COALESCE(sum(CASE WHEN due_date < ? THEN balance END), 0) AS overdue, count(DISTINCT student_id) AS students, count(*) AS invoices', [$this->today, $this->today])
            ->first();
        $promised = DB::query()->fromSub($this->base(null, $this->today, promises: 'hidden', q: $q), 'd')
            ->selectRaw('COALESCE(sum(balance), 0) AS amount, count(DISTINCT student_id) AS students')->first();

        return [
            'remaining' => self::money($open->remaining), 'due_today' => self::money($open->due_today), 'overdue' => self::money($open->overdue),
            'students' => (int) $open->students, 'invoices' => (int) $open->invoices,
            'promised_amount' => self::money($promised->amount), 'promised_students' => (int) $promised->students,
        ];
    }

    /** Money received today (posted receipts of the day), in total and by the signed-in user. @return array{amount: string, receipts: int, mine: string} */
    public function collectedToday(?int $userId): array
    {
        $r = DB::table('payments as pm')->forCompany()->forBranch()->where('pm.status', 'posted')->where('pm.method', '<>', PaymentMethod::Transfer->value)->where('pm.received_on', $this->today)
            ->selectRaw('COALESCE(sum(pm.amount), 0) AS amount, count(*) AS receipts, COALESCE(sum(CASE WHEN pm.received_by = ? THEN pm.amount END), 0) AS mine', [$userId ?? 0])
            ->first();

        return ['amount' => self::money($r->amount), 'receipts' => (int) $r->receipts, 'mine' => self::money($r->mine)];
    }

    /**
     * Fees falling due per day from $from to $through (open + not yet issued invoices), with the amount of the busiest day for the heat strip.
     *
     * @return list<array{date: string, students: int, invoices: int, amount: string, scheduled: string}>
     */
    public function perDay(string $from, string $through): array
    {
        $rows = DB::query()->fromSub($this->base($from, $through, ['scheduled', 'issued', 'partial'], 'all'), 'd')
            ->selectRaw("due_date, count(DISTINCT student_id) AS students, count(*) AS invoices, sum(balance) AS amount,
                COALESCE(sum(CASE WHEN status = 'scheduled' THEN balance END), 0) AS scheduled")
            ->groupBy('due_date')->orderBy('due_date')->get()->keyBy(fn ($r) => (string) $r->due_date);

        $out = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $through; $d = $d->addDay()) {
            $r = $rows[$d->toDateString()] ?? null;
            $out[] = [
                'date' => $d->toDateString(), 'students' => (int) ($r->students ?? 0), 'invoices' => (int) ($r->invoices ?? 0),
                'amount' => self::money($r->amount ?? 0), 'scheduled' => self::money($r->scheduled ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Per day and group value breakdown for the agenda.
     *
     * @return array<string, list<array{key: string, label: string, students: int, amount: string}>> date => groups
     */
    public function perDayGroups(string $from, string $through, string $group): array
    {
        [$key, $label] = self::dimension($group);

        $rows = DB::query()->fromSub($this->base($from, $through, ['scheduled', 'issued', 'partial'], 'all'), 'd')
            ->selectRaw("due_date, COALESCE({$key}, '".self::UNASSIGNED."') AS gkey, COALESCE(MAX({$label}), '') AS glabel, count(DISTINCT student_id) AS students, sum(balance) AS amount")
            ->groupBy('due_date', 'gkey')
            ->orderBy('due_date')->orderByRaw("sum(balance) DESC, MAX({$label}), gkey")->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->due_date][] = ['key' => (string) $r->gkey, 'label' => (string) $r->glabel, 'students' => (int) $r->students, 'amount' => self::money($r->amount)];
        }

        return $out;
    }

    /**
     * Course runs of today by room and slot: students expected, free seats, who teaches, how many start / end today.
     * A run counts in every hour it holds (ItemSlots).
     *
     * @return list<array{room: string, room_id: string, slot: string, starts_at: string, ends_at: string, branch: string, capacity: int, students: int, free: int, starting: int, ending: int, teachers: string, courses: string}>
     */
    public function classesToday(): array
    {
        $tenant = app(CurrentTenant::class);
        if ($tenant->failClosed() || $tenant->isBranchLocked()) {
            return [];
        }
        $company = $tenant->companyId();
        $branch = $tenant->branchId();
        $bindings = [$company];
        $branchSql = '';
        if ($branch !== null) {
            $branchSql = 'AND ts.branch_id = ?';
            $bindings[] = $branch;
        }
        $bindings = array_merge($bindings, [$company, $this->today, $this->today, $this->today, $this->today]);

        $covers = ItemSlots::covers('runs', 'c.id');
        [$teachers, $courses] = [Sql::join('u.name', distinct: true), Sql::join('co.name', distinct: true)];

        $rows = DB::select(<<<SQL
            WITH slots AS (
                SELECT ts.id, ts.branch_id, ts.label, ts.starts_at, ts.ends_at
                FROM time_slots ts WHERE ts.company_id = ? AND ts.is_active {$branchSql}
            ), runs AS (
                SELECT ei.id, ei.room_id, ei.teacher_id, ei.starts_on, ei.ends_on, ei.slot_id, ei.slot_ids, ei.course_id, e.branch_id
                FROM enrollment_items ei
                JOIN enrollments e ON e.company_id = ei.company_id AND e.id = ei.enrollment_id AND e.status = 'active'
                WHERE ei.company_id = ? AND ei.status IN ('planned', 'running') AND ei.starts_on <= ? AND ei.ends_on >= ?
            )
            SELECT ro.id AS room_id, ro.name AS room, ro.capacity, c.label AS slot, c.starts_at, c.ends_at, b.name AS branch,
                   count(*) AS students,
                   count(CASE WHEN runs.starts_on = ? THEN 1 END) AS "starting", count(CASE WHEN runs.ends_on = ? THEN 1 END) AS "ending",
                   COALESCE({$teachers}, '') AS teachers, COALESCE({$courses}, '') AS courses
            FROM runs
            JOIN slots c ON c.branch_id = runs.branch_id AND {$covers}
            JOIN rooms ro ON ro.id = runs.room_id
            JOIN branches b ON b.id = runs.branch_id
            LEFT JOIN users u ON u.id = runs.teacher_id
            LEFT JOIN courses co ON co.id = runs.course_id
            GROUP BY ro.id, ro.name, ro.capacity, c.id, c.label, c.starts_at, c.ends_at, b.name
            ORDER BY c.starts_at, ro.name, b.name, c.id
SQL, $bindings);

        return array_map(fn ($r) => [
            'room' => (string) $r->room, 'room_id' => (string) $r->room_id, 'slot' => (string) $r->slot,
            'starts_at' => substr((string) $r->starts_at, 0, 5), 'ends_at' => substr((string) $r->ends_at, 0, 5), 'branch' => (string) $r->branch,
            'capacity' => (int) $r->capacity, 'students' => (int) $r->students, 'free' => max(0, (int) $r->capacity - (int) $r->students),
            'starting' => (int) $r->starting, 'ending' => (int) $r->ending, 'teachers' => (string) $r->teachers, 'courses' => (string) $r->courses,
        ], $rows);
    }

    /**
     * New admissions (last $days days) whose FIRST invoice is issued and has no payment at all: the desk phones them.
     *
     * @return array{count: int, rows: list<array<string, mixed>>}
     */
    public function newAdmissions(int $days = 30, int $limit = 12): array
    {
        $first = DB::table('invoices as i')->forCompany()->forBranch()
            ->join('students as s', fn ($j) => $j->on('s.id', '=', 'i.student_id')->on('s.company_id', '=', 'i.company_id'))
            ->where('s.admitted_on', '>=', CarbonImmutable::parse($this->today)->subDays($days)->toDateString())
            ->where('i.status', '<>', 'void')
            ->selectRaw("row_number() OVER (PARTITION BY i.student_id ORDER BY i.issue_date, i.due_date, i.created_at, i.id) AS nth, i.student_id, i.id AS invoice_id, i.number, i.status, i.paid_amount, i.balance, i.due_date, s.admitted_on,
                s.admission_no, trim(s.first_name || ' ' || COALESCE(s.last_name, '')) AS student_name,
                (SELECT max(fp.promised_date) FROM fee_promises fp WHERE fp.company_id = i.company_id AND fp.student_id = i.student_id AND fp.status = 'open'
                    AND (fp.invoice_id IS NULL OR fp.invoice_id = i.id)) AS promised_date");

        $q = DB::query()->fromSub($first, 'f')->where('nth', 1)->where('status', 'issued')->where('paid_amount', 0);
        $count = (int) (clone $q)->count();
        $rows = $q->orderBy('due_date')->orderBy('admitted_on', 'desc')->orderBy('student_id')->limit($limit)->get();

        return ['count' => $count, 'rows' => $rows->map(fn ($r) => [
            'student_id' => (string) $r->student_id, 'invoice_id' => (string) $r->invoice_id, 'name' => (string) $r->student_name, 'admission_no' => (string) $r->admission_no,
            'number' => $r->number, 'amount' => self::money($r->balance), 'due_date' => (string) $r->due_date, 'admitted_on' => (string) $r->admitted_on,
            'days_since' => (int) CarbonImmutable::parse($r->admitted_on)->diffInDays($this->today),
            'overdue' => (string) $r->due_date < $this->today, 'promised_date' => $r->promised_date ? (string) $r->promised_date : null,
        ])->all()];
    }

    /**
     * Name, phone and consent of students (own mobile, else a guardian's) and the last reminder queued for each.
     *
     * @param  list<string>  $studentIds
     * @return array<string, array{name: string, admission_no: string, phone: ?string, phone_of: string, wa: bool, sms: bool, email: bool, last_reminder: ?array{at: string, channel: string, status: string}}>
     */
    public function people(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $students = DB::table('students as s')->forCompany()->whereIn('s.id', $studentIds)
            ->selectRaw("s.id, s.admission_no, trim(s.first_name || ' ' || COALESCE(s.last_name, '')) AS name")->get()->keyBy('id');

        // contacts only of the current branch's students: one who moved away keeps the name here, not the number
        $here = Student::withTrashed()->whereIn('id', $studentIds)->pluck('id')->all();
        $own = DB::table('contact_points as c')->forCompany()->where('c.is_active', true)->whereIn('c.student_id', $here)
            ->get(['c.student_id', 'c.kind', 'c.value', 'c.is_primary', 'c.sms_opt_in', 'c.whatsapp_opt_in', 'c.email_opt_in'])->groupBy('student_id');

        $guardians = DB::table('student_guardians as sg')->where('sg.company_id', app(CurrentTenant::class)->companyId())->whereIn('sg.student_id', $here)
            ->join('contact_points as c', fn ($j) => $j->on('c.guardian_id', '=', 'sg.guardian_id')->where('c.is_active', true))
            ->get(['sg.student_id', 'c.kind', 'c.value', 'c.is_primary', 'c.sms_opt_in', 'c.whatsapp_opt_in', 'c.email_opt_in'])->groupBy('student_id');

        $last = DB::table('message_outbox as m')->forCompany()->where('m.related_type', 'student')->whereIn('m.related_id', $studentIds)
            ->whereIn('m.status', ['queued', 'sent'])->whereIn('m.template_key', ['fee_overdue', 'fee_due_soon'])
            ->selectRaw('m.related_id, m.channel, m.status, m.created_at, row_number() OVER (PARTITION BY m.related_id ORDER BY m.created_at DESC, m.id DESC) AS nth');
        $last = DB::query()->fromSub($last, 'l')->where('nth', 1)->get()->keyBy('related_id');

        $out = [];
        foreach ($students as $id => $s) {
            $mine = $own[$id] ?? collect();
            $theirs = $guardians[$id] ?? collect();
            $pick = fn (Collection $set) => $set->where('kind', 'mobile')->sortByDesc('is_primary')->first();
            $mobile = $pick($mine);
            $phoneOf = 'student';
            if ($mobile === null && ($g = $pick($theirs)) !== null) {
                $mobile = $g;
                $phoneOf = 'guardian';
            }
            $all = $mine->concat($theirs);
            $l = $last[$id] ?? null;
            $out[(string) $id] = [
                'name' => (string) $s->name, 'admission_no' => (string) $s->admission_no, 'phone' => $mobile?->value, 'phone_of' => $phoneOf,
                'wa' => $all->where('kind', 'mobile')->where('whatsapp_opt_in', true)->isNotEmpty(),
                'sms' => $all->where('kind', 'mobile')->where('sms_opt_in', true)->isNotEmpty(),
                'email' => $all->where('kind', 'email')->where('email_opt_in', true)->isNotEmpty(),
                'last_reminder' => $l ? ['at' => CarbonImmutable::parse($l->created_at)->toIso8601String(), 'channel' => (string) $l->channel, 'status' => (string) $l->status] : null,
            ];
        }

        return $out;
    }

    public static function money(mixed $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }
}
