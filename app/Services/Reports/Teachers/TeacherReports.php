<?php

namespace App\Services\Reports\Teachers;

use App\Models\User;
use App\Services\Dashboard\DashboardScope;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ItemSlots;
use App\Services\Reports\ReportContext;
use App\Services\Students\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Teacher-wise reporting (printable like the pathology reports): for a date range and optional branch / teacher / room / slot.
 *
 *  - slots:      teacher -> time slot (from-to) -> students (count, names on drill-down), courses, running vs completed;
 *  - timetable:  teacher x slot grid with student counts (a 2-hour run counts in both hourly slots), like a weekly timetable;
 *  - load:       students, runs, courses and teaching hours per day per teacher;
 *  - unassigned: live course runs without any teacher (office users only);
 *  - occupancy:  students per room and slot against the room capacity.
 *
 * ONE detail query (course run x teacher x student, through the view enrollment_item_teacher_links, so co-teachers count) feeds
 * every view; it is tenant-scoped by ReportContext and capped. A user who is only a teacher sees only their own runs.
 */
final class TeacherReports
{
    public const VIEWS = ['slots', 'timetable', 'load', 'unassigned', 'occupancy'];

    private const CAP = 20000;

    private ReportContext $ctx;

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly bool $ownOnly;

    /** @var Collection<int, object>|null */
    private ?Collection $rows = null;

    private ?ItemSlots $hours = null;

    /** @param array<string, mixed> $filters raw `filter[...]` values */
    public function __construct(private readonly User $user, array $filters)
    {
        $clean = [];
        foreach (['from', 'to'] as $k) {
            $v = (string) ($filters[$k] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false) {
                $clean[$k] = $v;
            }
        }
        foreach (['branch', 'room', 'slot'] as $k) {
            $v = (string) ($filters[$k] ?? '');
            if (preg_match('/^[0-9a-f-]{36}$/i', $v)) {
                $clean[$k] = $v;
            }
        }
        $this->ownOnly = StudentAccess::teacherOnly($user);
        $teacher = (string) ($filters['teacher'] ?? '');
        if ($this->ownOnly) {
            $clean['teacher'] = (string) $user->id;
        } elseif (ctype_digit($teacher)) {
            $clean['teacher'] = $teacher;
        }
        $this->ctx = new ReportContext(DashboardScope::forUser($user), $clean, $user);
        [$this->from, $this->to] = $this->ctx->period();
    }

    /** @return array<string, string> the applied (sanitised) filters */
    public function applied(): array
    {
        return $this->ctx->filters + ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }

    public function context(): ReportContext
    {
        return $this->ctx;
    }

    /** Course run x teacher x student rows of the period. @return Collection<int, object> */
    public function rows(): Collection
    {
        if ($this->rows !== null) {
            return $this->rows;
        }
        $c = $this->ctx;
        $q = $c->q('enrollments as e')
            ->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')
            ->join('enrollment_item_teacher_links as l', 'l.enrollment_item_id', '=', 'ei.id')
            ->join('users as u', 'u.id', '=', 'l.teacher_id')
            ->join('courses as c', 'c.id', '=', 'ei.course_id')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('branches as b', 'b.id', '=', 'e.branch_id')
            ->leftJoin('time_slots as ts', 'ts.id', '=', 'ei.slot_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'ei.room_id')
            ->where('ei.company_id', $c->scope()->companyId)->where('l.company_id', $c->scope()->companyId)
            ->whereIn('ei.status', ['planned', 'running', 'done'])->whereIn('e.status', ['active', 'completed', 'frozen'])
            ->whereNull('s.deleted_at')
            ->whereRaw("daterange(ei.starts_on, ei.ends_on, '[]') && daterange(?::date, ?::date, '[]')", [$this->from->toDateString(), $this->to->toDateString()]);
        $this->narrow($q);

        $rows = $q->orderBy('u.name')->orderBy('ts.starts_at')->orderBy('s.first_name')->limit(self::CAP)->get([
            'l.teacher_id', 'u.name as teacher', 'l.is_lead', 'l.role', 'ei.id as item_id', 'ei.status', 'ei.starts_on', 'ei.ends_on', 'ei.slot_count', 'ei.slot_ids',
            'e.branch_id', 'b.name as branch', 's.id as student_id', 's.admission_no', DB::raw("trim(s.first_name || ' ' || coalesce(s.last_name, '')) as student"),
            'c.name as course', 'r.id as room_id', 'r.name as room', 'r.capacity', 'ts.id as slot_id', 'ts.label as slot_label',
        ]);
        foreach ($rows as $r) {
            $r->time = $this->hours()->label($r->branch_id, $r);
        }

        return $this->rows = $rows->filter(fn ($r) => $this->inSlot($r))->values();
    }

    private function narrow($q): void
    {
        $c = $this->ctx;
        if ($t = $c->filter('teacher')) {
            $q->where('l.teacher_id', (int) $t);
        }
        if ($r = $c->filter('room')) {
            $q->where('ei.room_id', $r);
        }
    }

    private function hours(): ItemSlots
    {
        return $this->hours ??= app(ItemSlots::class);
    }

    /** Slot filter: a run counts for every hour it covers, not only its first one. */
    private function inSlot(object $row): bool
    {
        $slot = $this->ctx->filter('slot');

        return $slot === null || in_array($slot, $this->hours()->ids($row->branch_id, $row), true);
    }

    private static function running(string $status): bool
    {
        return $status !== 'done';
    }

    /**
     * Teacher -> slot -> students.
     *
     * @return list<array{teacher_id: int, teacher: string, slots: list<array<string, mixed>>, students: int, running: int, completed: int}>
     */
    public function bySlot(): array
    {
        $out = [];
        foreach ($this->rows()->groupBy('teacher_id') as $tid => $rows) {
            $slots = [];
            foreach ($rows->groupBy(fn ($r) => $r->time ?? '—') as $time => $sr) {
                $students = $sr->unique(fn ($r) => $r->student_id.'|'.$r->item_id)->values();
                $slots[] = [
                    'time' => $time, 'rooms' => $sr->pluck('room')->filter()->unique()->values()->all(),
                    'courses' => $sr->pluck('course')->unique()->values()->all(),
                    'students' => $sr->pluck('student_id')->unique()->count(),
                    'running' => $students->filter(fn ($r) => self::running($r->status))->pluck('student_id')->unique()->count(),
                    'completed' => $students->reject(fn ($r) => self::running($r->status))->pluck('student_id')->unique()->count(),
                    'list' => $students->map(fn ($r) => ['admission_no' => $r->admission_no, 'name' => $r->student, 'course' => $r->course,
                        'from' => CarbonImmutable::parse($r->starts_on)->toDateString(), 'to' => CarbonImmutable::parse($r->ends_on)->toDateString(),
                        'status' => $r->status, 'room' => $r->room, 'role' => $r->is_lead ? null : ($r->role ?: 'co-teacher')])->all(),
                ];
            }
            usort($slots, fn ($a, $b) => strcmp($a['time'], $b['time']));
            $out[] = ['teacher_id' => (int) $tid, 'teacher' => $rows[0]->teacher, 'slots' => $slots,
                'students' => $rows->pluck('student_id')->unique()->count(),
                'running' => $rows->filter(fn ($r) => self::running($r->status))->pluck('student_id')->unique()->count(),
                'completed' => $rows->reject(fn ($r) => self::running($r->status))->pluck('student_id')->unique()->count()];
        }

        return $out;
    }

    /**
     * Base slots each row covers (a 2-hour run covers two hourly slots). @return Collection<int, object> rows with `cell_slot`
     */
    private function expanded(): Collection
    {
        $out = collect();
        foreach ($this->rows() as $r) {
            foreach ($this->hours()->of($r->branch_id, $r) as $slot) {
                $copy = clone $r;
                $copy->cell_slot = substr((string) $slot->starts_at, 0, 5).'-'.substr((string) $slot->ends_at, 0, 5);
                $copy->cell_minutes = CapacityService::slotMinutes($slot);
                $out->push($copy);
            }
        }

        return $out;
    }

    /** @return array{slots: list<string>, rows: list<array{teacher: string, cells: array<string, int>, total: int}>, totals: array<string, int>} */
    public function timetable(): array
    {
        $x = $this->expanded();
        $slots = $x->pluck('cell_slot')->unique()->sort()->values()->all();
        $rows = [];
        $totals = array_fill_keys($slots, 0);
        foreach ($x->groupBy('teacher_id') as $rs) {
            $cells = [];
            foreach ($rs->groupBy('cell_slot') as $slot => $cs) {
                $cells[$slot] = $cs->pluck('student_id')->unique()->count();
                $totals[$slot] += $cells[$slot];
            }
            $rows[] = ['teacher' => $rs[0]->teacher, 'cells' => $cells, 'total' => $rs->pluck('student_id')->unique()->count()];
        }
        usort($rows, fn ($a, $b) => strcmp($a['teacher'], $b['teacher']));

        return ['slots' => $slots, 'rows' => $rows, 'totals' => $totals];
    }

    /** @return list<array{teacher: string, students: int, runs: int, courses: int, slots: int, hours_per_day: string, running: int, completed: int}> */
    public function load(): array
    {
        $x = $this->expanded()->groupBy('teacher_id');
        $out = [];
        foreach ($this->rows()->groupBy('teacher_id') as $tid => $rs) {
            $cells = ($x[$tid] ?? collect())->unique(fn ($r) => $r->branch_id.'|'.$r->cell_slot);
            $out[] = ['teacher' => $rs[0]->teacher, 'students' => $rs->pluck('student_id')->unique()->count(), 'runs' => $rs->pluck('item_id')->unique()->count(),
                'courses' => $rs->pluck('course')->unique()->count(), 'slots' => $cells->count(),
                'hours_per_day' => number_format($cells->sum('cell_minutes') / 60, 1),
                'running' => $rs->filter(fn ($r) => self::running($r->status))->pluck('student_id')->unique()->count(),
                'completed' => $rs->reject(fn ($r) => self::running($r->status))->pluck('student_id')->unique()->count()];
        }
        usort($out, fn ($a, $b) => [$b['students'], $a['teacher']] <=> [$a['students'], $b['teacher']]);

        return $out;
    }

    /** Live runs of the period with no teacher at all. @return list<array<string, mixed>> */
    public function unassigned(): array
    {
        if ($this->ownOnly) {
            return [];
        }
        $c = $this->ctx;
        $q = $c->q('enrollments as e')->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')
            ->join('courses as c', 'c.id', '=', 'ei.course_id')->join('students as s', 's.id', '=', 'e.student_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'ei.room_id')
            ->where('ei.company_id', $c->scope()->companyId)->whereIn('ei.status', ['planned', 'running'])->whereIn('e.status', ['active', 'frozen'])
            ->whereNull('s.deleted_at')
            ->whereRaw("daterange(ei.starts_on, ei.ends_on, '[]') && daterange(?::date, ?::date, '[]')", [$this->from->toDateString(), $this->to->toDateString()])
            ->whereNotExists(fn ($w) => $w->selectRaw('1')->from('enrollment_item_teacher_links as l')->whereColumn('l.enrollment_item_id', 'ei.id'));
        if ($r = $c->filter('room')) {
            $q->where('ei.room_id', $r);
        }

        return $q->orderBy('ei.starts_on')->orderBy('s.first_name')->limit(2000)->get([
            's.admission_no', DB::raw("trim(s.first_name || ' ' || coalesce(s.last_name, '')) as student"), 'c.name as course', 'r.name as room',
            'ei.slot_id', 'ei.slot_count', 'ei.slot_ids', 'e.branch_id', 'ei.starts_on', 'ei.ends_on', 'ei.status', 'e.id as enrollment_id',
        ])->filter(fn ($r) => $this->inSlot($r))->map(fn ($r) => [
            'admission_no' => $r->admission_no, 'student' => $r->student, 'course' => $r->course, 'room' => $r->room, 'time' => $this->hours()->label($r->branch_id, $r),
            'starts_on' => CarbonImmutable::parse($r->starts_on)->toDateString(), 'ends_on' => CarbonImmutable::parse($r->ends_on)->toDateString(),
            'status' => $r->status, 'enrollment_id' => $r->enrollment_id,
        ])->values()->all();
    }

    /** Students per room and base slot (live runs) against capacity. @return list<array{room: string, slot: string, students: int, capacity: int, percent: int}> */
    public function occupancy(): array
    {
        $out = [];
        $live = $this->expanded()->filter(fn ($r) => self::running($r->status) && $r->room_id !== null);
        foreach ($live->groupBy(fn ($r) => $r->room_id.'|'.$r->cell_slot) as $rs) {
            $n = $rs->pluck('student_id')->unique()->count();
            $cap = (int) $rs[0]->capacity;
            $out[] = ['room' => $rs[0]->room, 'branch' => $rs[0]->branch, 'slot' => $rs[0]->cell_slot, 'students' => $n, 'capacity' => $cap,
                'percent' => $cap > 0 ? (int) round(100 * $n / $cap) : 0, 'teachers' => $rs->pluck('teacher')->unique()->values()->all()];
        }
        usort($out, fn ($a, $b) => [$a['room'], $a['slot']] <=> [$b['room'], $b['slot']]);

        return $out;
    }

    /** Filter option lists (teachers of the institute, rooms and slots of the visible branches). @return array<string, list<array{value: string, label: string}>> */
    public function options(): array
    {
        $c = $this->ctx;
        $teachers = $this->ownOnly ? [] : DB::table('users')->where('company_id', $c->scope()->companyId)->where('is_active', true)
            ->whereIn('id', DB::table('enrollment_item_teacher_links')->select('teacher_id')->where('company_id', $c->scope()->companyId))
            ->orderBy('name')->limit(300)->get(['id', 'name'])->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all();

        return [
            'teachers' => $teachers,
            'rooms' => $c->q('rooms as r')->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($r) => ['value' => $r->id, 'label' => $r->name])->all(),
            'slots' => $c->q('time_slots as t')->where('is_active', true)->orderBy('starts_at')->get(['id', 'label', 'starts_at'])
                ->map(fn ($s) => ['value' => $s->id, 'label' => $s->label.' ('.substr((string) $s->starts_at, 0, 5).')'])->all(),
            'branches' => $c->scope()->branchId === null && count($c->scope()->branchIds) > 1
                ? $c->c('branches as b')->whereIn('b.id', $c->scope()->branchIds)->orderBy('b.code')->get(['b.id', 'b.name'])->map(fn ($b) => ['value' => $b->id, 'label' => $b->name])->all()
                : [],
        ];
    }
}
