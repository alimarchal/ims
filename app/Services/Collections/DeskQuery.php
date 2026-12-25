<?php

namespace App\Services\Collections;

use App\Enums\PaymentMethod;
use App\Models\Student\Student;
use App\Services\Enrollment\ItemSlots;
use App\Services\Students\StudentAccess;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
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
        $until = $through;
        $query = DB::table('invoices as i')->forCompany()->forBranch()
            ->join('students as s', fn ($j) => $j->on('s.id', '=', 'i.student_id')->on('s.company_id', '=', 'i.company_id'))
            ->leftJoin('enrollments as e', fn ($j) => $j->on('e.id', '=', 'i.enrollment_id')->on('e.company_id', '=', 'i.company_id'))
            ->leftJoinLateral(
                "SELECT ei.room_id, ei.slot_id, ei.slot_ids, ei.teacher_id FROM enrollment_items ei
                  WHERE ei.company_id = i.company_id AND ei.enrollment_id = i.enrollment_id
                  ORDER BY (EXISTS (SELECT 1 FROM invoice_lines il WHERE il.invoice_id = i.id AND il.enrollment_item_id = ei.id)) DESC,
                           CASE ei.status WHEN 'running' THEN 0 WHEN 'planned' THEN 1 ELSE 2 END, ei.starts_on LIMIT 1",
                'it'
            )
            ->leftJoinLateral(
                "SELECT max(fp.promised_date) AS promised_date, (array_agg(fp.id::text ORDER BY fp.promised_date DESC))[1] AS promise_id FROM fee_promises fp
                  WHERE fp.company_id = i.company_id AND fp.student_id = i.student_id AND fp.status = 'open'
                    AND (fp.invoice_id IS NULL OR fp.invoice_id = i.id)",
                'pr'
            )
            ->leftJoin('users as t', fn ($j) => $j->whereRaw('t.id = COALESCE(it.teacher_id, e.teacher_id)'))
            ->leftJoin('rooms as r', 'r.id', '=', 'it.room_id')
            ->leftJoin('time_slots as ts', 'ts.id', '=', 'it.slot_id')
            ->leftJoin('programs as p', 'p.id', '=', 'e.program_id')
            ->join('branches as b', 'b.id', '=', 'i.branch_id')
            ->whereIn('i.status', $statuses)->where('i.balance', '>', 0)
            ->where('i.due_date', '<=', $until)
            ->when($from !== null, fn ($w) => $w->where('i.due_date', '>=', $from))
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

        return $query->selectRaw(<<<'SQL'
            i.id AS invoice_id, i.student_id, i.branch_id, i.due_date, i.balance, i.status, i.number, pr.promised_date, pr.promise_id,
            s.admission_no, trim(s.first_name || ' ' || COALESCE(s.last_name, '')) AS sname,
            t.uuid::text AS teacher_key, t.name AS teacher_name,
            r.id::text AS room_key, r.name AS room_name,
            ts.id::text AS slot_key, ts.label AS slot_name, ts.starts_at AS slot_start, it.slot_ids,
            p.id::text AS program_key, COALESCE(p.name, '') AS program_name,
            i.branch_id::text AS branch_key, b.name AS branch_name
SQL);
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
                COALESCE(sum(balance) FILTER (WHERE due_date = ?), 0) AS due_today,
                COALESCE(sum(balance) FILTER (WHERE due_date < ?), 0) AS overdue", [$this->today, $this->today])
            ->groupBy(DB::raw("COALESCE({$key}, '".self::UNASSIGNED."')"))
            ->orderByRaw('sum(balance) DESC, 3 NULLS LAST')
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
            ->get(['teacher_key', 'teacher_name', 'room_key', 'room_name', 'slot_key', 'slot_name', 'slot_start', 'slot_ids', 'program_key', 'program_name', 'branch_key', 'branch_name']);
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
            'amount' => 'sum(balance) DESC, min(due_date)',
            'name' => 'min(sname), student_id',
            default => 'min(due_date), sum(balance) DESC, student_id',
        };

        return $d->selectRaw(<<<'SQL'
            student_id, count(*) AS invoices, sum(balance) AS amount, min(due_date) AS oldest_due, max(promised_date) AS promised_date, (array_agg(promise_id ORDER BY promised_date DESC NULLS LAST))[1] AS promise_id,
            bool_or(promised_date IS NOT NULL AND promised_date < ?) AS promise_broken,
            string_agg(DISTINCT teacher_name, ', ') AS teachers, string_agg(DISTINCT room_name, ', ') AS rooms,
            string_agg(DISTINCT slot_name, ', ') AS slots, string_agg(DISTINCT program_name, ', ') AS programs,
            string_agg(invoice_id::text, ',' ORDER BY due_date) AS invoice_ids, string_agg(DISTINCT number, ', ') AS numbers,
            bool_or(status = 'scheduled') AS has_scheduled,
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
            $groupBy = [DB::raw("COALESCE({$key}, '".self::UNASSIGNED."')")];
        }

        return $d->selectRaw("student_id, MAX(sname) AS sname, MAX(admission_no) AS admission_no, count(*) AS invoices, sum(balance) AS amount,
                min(due_date) AS oldest_due, string_agg(DISTINCT number, ', ') AS numbers")
            ->groupBy(array_merge($groupBy, ['student_id']))
            ->orderByRaw('MAX('.($group === null ? "''" : self::dimension($group)[1]).') NULLS LAST, MAX(sname)')
            ->limit(3000)->get()->all();
    }

    /** @return array{remaining: string, due_today: string, overdue: string, students: int, invoices: int, promised_amount: string, promised_students: int} */
    public function totals(?string $q = null): array
    {
        $open = DB::query()->fromSub($this->base(null, $this->today, promises: 'visible', q: $q), 'd')
            ->selectRaw('COALESCE(sum(balance), 0) AS remaining, COALESCE(sum(balance) FILTER (WHERE due_date = ?), 0) AS due_today,
                COALESCE(sum(balance) FILTER (WHERE due_date < ?), 0) AS overdue, count(DISTINCT student_id) AS students, count(*) AS invoices', [$this->today, $this->today])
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
            ->selectRaw('COALESCE(sum(pm.amount), 0) AS amount, count(*) AS receipts, COALESCE(sum(pm.amount) FILTER (WHERE pm.received_by = ?), 0) AS mine', [$userId ?? 0])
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
                COALESCE(sum(balance) FILTER (WHERE status = 'scheduled'), 0) AS scheduled")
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
            ->groupBy('due_date', DB::raw("COALESCE({$key}, '".self::UNASSIGNED."')"))
            ->orderBy('due_date')->orderByRaw('sum(balance) DESC')->get();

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
                   count(*) FILTER (WHERE runs.starts_on = ?) AS starting, count(*) FILTER (WHERE runs.ends_on = ?) AS ending,
                   COALESCE(string_agg(DISTINCT u.name, ', '), '') AS teachers, COALESCE(string_agg(DISTINCT co.name, ', '), '') AS courses
            FROM runs
            JOIN slots c ON c.branch_id = runs.branch_id AND {$covers}
            JOIN rooms ro ON ro.id = runs.room_id
            JOIN branches b ON b.id = runs.branch_id
            LEFT JOIN users u ON u.id = runs.teacher_id
            LEFT JOIN courses co ON co.id = runs.course_id
            GROUP BY ro.id, ro.name, ro.capacity, c.id, c.label, c.starts_at, c.ends_at, b.name
            ORDER BY c.starts_at, ro.name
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
            ->leftJoinLateral(
                "SELECT max(fp.promised_date) AS promised_date FROM fee_promises fp
                  WHERE fp.company_id = i.company_id AND fp.student_id = i.student_id AND fp.status = 'open' AND (fp.invoice_id IS NULL OR fp.invoice_id = i.id)",
                'pr'
            )
            ->selectRaw("DISTINCT ON (i.student_id) i.student_id, i.id AS invoice_id, i.number, i.status, i.paid_amount, i.balance, i.due_date, s.admitted_on,
                s.admission_no, trim(s.first_name || ' ' || COALESCE(s.last_name, '')) AS student_name, pr.promised_date")
            ->orderByRaw('i.student_id, i.issue_date, i.due_date, i.created_at');

        $q = DB::query()->fromSub($first, 'f')->where('status', 'issued')->where('paid_amount', 0);
        $count = (int) (clone $q)->count();
        $rows = $q->orderBy('due_date')->orderBy('admitted_on', 'desc')->limit($limit)->get();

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
            ->selectRaw('DISTINCT ON (m.related_id) m.related_id, m.channel, m.status, m.created_at')->orderByRaw('m.related_id, m.created_at DESC')
            ->get()->keyBy('related_id');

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
