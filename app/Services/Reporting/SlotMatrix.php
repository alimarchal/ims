<?php

namespace App\Services\Reporting;

use App\Enums\RoomKind;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Dashboard\DashboardScope;
use App\Services\Enrollment\ItemSlots;
use App\Services\Reports\ReportContext;
use App\Services\Students\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The printable "who teaches how many students at what hour" matrix and its capacity twins, for ONE day:
 *
 *  - teachers:          teachers down the side, hourly slots across, cell = students in that hour (co-teachers count too);
 *  - teacher_capacity:  same rows, cell = free places of the teacher in that hour (setting reporting.teacher_capacity, default 15);
 *  - rooms:             classes / labs down the side, cell = seats used / capacity / free in that hour;
 *  - courses:           courses down the side, cell = students of the course in that hour + free seats in rooms that suit it.
 *
 * A run of 2 or 4 hours (Fast track / Crash) counts in every hour it covers. Only live runs of the day count (planned / running /
 * done covering the date, enrolment active or completed). Every query starts from ReportContext (company + branch scope). A user who
 * is only a teacher sees only their own row and only the teacher views.
 */
final class SlotMatrix
{
    public const VIEWS = ['teachers', 'teacher_capacity', 'rooms', 'courses'];

    public const TEACHER_VIEWS = ['teachers', 'teacher_capacity'];

    public const DEFAULT_TEACHER_CAPACITY = 15;

    public readonly string $view;

    public readonly bool $ownOnly;

    public readonly CarbonImmutable $date;

    private ReportContext $ctx;

    /** @var Collection<int, object>|null runs x teacher x student, expanded to one row per covered slot */
    private ?Collection $cells = null;

    /** @var Collection<int, object>|null */
    private ?Collection $slots = null;

    /** @param array<string, mixed> $filters raw `filter[...]` values */
    public function __construct(private readonly User $user, array $filters, string $view = 'teachers')
    {
        $this->ownOnly = StudentAccess::teacherOnly($user);
        $view = in_array($view, self::VIEWS, true) ? $view : 'teachers';
        $this->view = $this->ownOnly && ! in_array($view, self::TEACHER_VIEWS, true) ? 'teachers' : $view;

        $clean = [];
        $d = (string) ($filters['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && CarbonImmutable::createFromFormat('!Y-m-d', $d)?->format('Y-m-d') === $d) {
            $clean['date'] = $d;
        }
        foreach (['branch', 'course', 'room'] as $k) {
            $v = (string) ($filters[$k] ?? '');
            if (preg_match('/^[0-9a-f-]{36}$/i', $v)) {
                $clean[$k] = strtolower($v);
            }
        }
        $kind = (string) ($filters['room_kind'] ?? '');
        if (in_array($kind, RoomKind::values(), true)) {
            $clean['room_kind'] = $kind;
        }
        $teacher = (string) ($filters['teacher'] ?? '');
        if ($this->ownOnly) {
            $clean['teacher'] = (string) $user->id;
        } elseif (ctype_digit($teacher)) {
            $clean['teacher'] = $teacher;
        }
        if (($filters['only_busy'] ?? '') === '1') {
            $clean['only_busy'] = '1';
        }

        $this->ctx = new ReportContext(DashboardScope::forUser($user), $clean, $user);
        $this->date = $this->ctx->date('date');
    }

    public function context(): ReportContext
    {
        return $this->ctx;
    }

    /** @return array<string, string> */
    public function applied(): array
    {
        return $this->ctx->filters + ['date' => $this->date->toDateString()];
    }

    /** Branch ids the matrix covers (the selected one, or every visible branch). @return list<string> */
    public function branchIds(): array
    {
        $s = $this->ctx->scope();

        return $s->branchId !== null ? [$s->branchId] : $s->branchIds;
    }

    /** Active hourly columns across the branches in scope, keyed "HH:MM-HH:MM". @return list<array{key: string, from: string, to: string, label: string}> */
    public function columns(): array
    {
        return $this->slots()->map(fn ($s) => $s->key)->unique()->sort()->values()
            ->map(function (string $k) {
                [$from, $to] = explode('-', $k);
                $label = $this->slots()->firstWhere('key', $k)?->label;

                return ['key' => $k, 'from' => $from, 'to' => $to, 'label' => (string) $label];
            })->all();
    }

    /**
     * The matrix.
     *
     * @return array{columns: list<array<string, string>>, rows: list<array<string, mixed>>, totals: array<string, array<string, int>>, summary: array<string, mixed>, off_day: ?string, mode: string}
     */
    public function build(): array
    {
        $cols = $this->columns();
        $rows = match ($this->view) {
            'teacher_capacity' => $this->teacherRows(true),
            'rooms' => $this->roomRows(),
            'courses' => $this->courseRows(),
            default => $this->teacherRows(false),
        };
        if (($this->ctx->filter('only_busy') ?? '') === '1') {
            $rows = array_values(array_filter($rows, fn ($r) => $r['total'] > 0));
        }

        $totals = [];
        $cells = $this->cells();
        foreach ($cols as $c) {
            $inSlot = $cells->where('slot_key', $c['key']);
            $t = ['n' => $inSlot->pluck('student_id')->unique()->count()];
            if ($this->view !== 'teachers') {
                $t['cap'] = array_sum(array_map(fn ($r) => $r['cells'][$c['key']]['cap'] ?? 0, $rows));
                $t['free'] = array_sum(array_map(fn ($r) => $r['cells'][$c['key']]['free'] ?? 0, $rows));
            }
            $totals[$c['key']] = $t;
        }

        $busiest = collect($totals)->sortByDesc('n')->keys()->first();
        $full = 0;
        foreach ($rows as $r) {
            foreach ($r['cells'] as $cell) {
                if (isset($cell['cap']) && $cell['cap'] > 0 && $cell['free'] === 0) {
                    $full++;
                }
            }
        }

        return [
            'mode' => $this->view === 'teachers' ? 'count' : 'capacity',
            'columns' => $cols,
            'rows' => $rows,
            'totals' => $totals,
            'summary' => [
                'students' => $cells->pluck('student_id')->unique()->count(),
                'classes' => $cells->pluck('item_id')->unique()->count(),
                'teachers' => $cells->pluck('teacher_id')->filter()->unique()->count(),
                'busiest' => $busiest !== null && ($totals[$busiest]['n'] ?? 0) > 0 ? ['slot' => $busiest, 'students' => $totals[$busiest]['n']] : null,
                'free' => $this->view === 'teachers' ? null : array_sum(array_column($totals, 'free')),
                'full' => $full,
            ],
            'off_day' => $this->offDay(),
        ];
    }

    /** Students behind one cell (drill-down). @return list<array<string, mixed>> */
    public function cell(string $rowKey, string $slotKey): array
    {
        $cells = $this->cells()->where('slot_key', $slotKey);
        $cells = match ($this->view) {
            'rooms' => $cells->where('room_id', $rowKey),
            'courses' => $cells->where('course_id', $rowKey),
            default => $cells->where('teacher_id', (int) $rowKey),
        };

        return $cells->unique(fn ($r) => $r->student_id.'|'.$r->item_id)->sortBy('student')->values()->map(fn ($r) => [
            'student_id' => $r->student_id, 'admission_no' => $r->admission_no, 'name' => $r->student, 'course' => $r->course,
            'room' => $r->room, 'teacher' => $r->teacher, 'time' => $r->time,
            'from' => CarbonImmutable::parse($r->starts_on)->toDateString(), 'to' => CarbonImmutable::parse($r->ends_on)->toDateString(),
            'enrollment_id' => $r->enrollment_id, 'role' => $r->is_lead ? null : ($r->role ?: 'co-teacher'),
        ])->all();
    }

    /** Filter options (hidden behind the Filters button). @return array<string, list<array{value: string, label: string}>> */
    public function options(): array
    {
        $c = $this->ctx;
        $companyId = $c->scope()->companyId;

        return [
            'branches' => $c->scope()->branchId === null && count($c->scope()->branchIds) > 1
                ? $c->c('branches as b')->whereIn('b.id', $c->scope()->branchIds)->orderBy('b.code')->get(['b.id', 'b.name'])->map(fn ($b) => ['value' => $b->id, 'label' => $b->name])->all()
                : [],
            'courses' => $c->c('courses as c')->where('c.is_active', true)->orderBy('c.name')->limit(400)->get(['c.id', 'c.name'])->map(fn ($x) => ['value' => $x->id, 'label' => $x->name])->all(),
            'room_kinds' => DB::table('rooms')->where('company_id', $companyId)->whereIn('branch_id', $this->branchIds())->where('is_active', true)
                ->distinct()->orderBy('kind')->pluck('kind')->filter()->map(fn ($k) => ['value' => (string) $k, 'label' => (string) $k])->values()->all(),
            'rooms' => $c->q('rooms as r')->where('r.is_active', true)->orderBy('r.name')->get(['r.id', 'r.name'])->map(fn ($r) => ['value' => $r->id, 'label' => $r->name])->all(),
            'teachers' => $this->ownOnly ? [] : $this->teachers()->map(fn ($t) => ['value' => (string) $t->id, 'label' => $t->name])->values()->all(),
        ];
    }

    public function teacherCapacity(?string $branchId = null): int
    {
        $v = (int) Setting::lookup('reporting.teacher_capacity', self::DEFAULT_TEACHER_CAPACITY, $this->ctx->scope()->companyId, $branchId);

        return max(1, min(500, $v));
    }

    private function offDay(): ?string
    {
        $branches = $this->branchIds();
        if ($branches === []) {
            return null;
        }
        $cal = WorkingCalendar::for($this->ctx->scope()->companyId, $branches[0]);
        if ($cal->isWorkingDay($this->date)) {
            return null;
        }
        $holiday = DB::table('holidays')->where('company_id', $this->ctx->scope()->companyId)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branches[0]))
            ->whereDate('date', $this->date->toDateString())->value('name');

        return $holiday ?: $this->date->format('l');
    }

    /** @return Collection<int, object> active slots of the scope with `key` HH:MM-HH:MM */
    private function slots(): Collection
    {
        return $this->slots ??= $this->ctx->q('time_slots as t')->where('t.is_active', true)
            ->orderBy('t.starts_at')->get(['t.id', 't.branch_id', 't.label', 't.starts_at', 't.ends_at', 't.sort'])
            ->map(function ($s) {
                $s->key = substr((string) $s->starts_at, 0, 5).'-'.substr((string) $s->ends_at, 0, 5);

                return $s;
            });
    }

    /** @return Collection<int, object> active teachers of the branches in scope (plus anyone teaching that day) */
    private function teachers(): Collection
    {
        $c = $this->ctx;
        $branches = $this->branchIds();
        $q = DB::table('users as u')->where('u.company_id', $c->scope()->companyId)->where('u.is_active', true)
            ->where(fn ($w) => $w->where('u.account_type', 'teacher')->orWhereExists(fn ($r) => $r->selectRaw('1')->from('model_has_roles as mr')
                ->join('roles as ro', 'ro.id', '=', 'mr.role_id')->whereColumn('mr.model_id', 'u.id')->where('mr.model_type', User::class)->where('ro.name', 'teacher')))
            ->whereExists(fn ($b) => $b->selectRaw('1')->from('branch_user as bu')->whereColumn('bu.user_id', 'u.id')->whereIn('bu.branch_id', $branches));
        if ($t = $c->filter('teacher')) {
            $q->where('u.id', (int) $t);
        }

        return $q->orderBy('u.name')->limit(300)->get(['u.id', 'u.name']);
    }

    /**
     * Live runs on the date x teacher (lead or co-teacher; LEFT so runs without a teacher still fill rooms / courses) x student,
     * one row per covered hourly slot.
     *
     * @return Collection<int, object>
     */
    private function cells(): Collection
    {
        if ($this->cells !== null) {
            return $this->cells;
        }
        $c = $this->ctx;
        $q = $c->q('enrollments as e')
            ->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')
            ->leftJoin('enrollment_item_teacher_links as l', fn ($j) => $j->on('l.enrollment_item_id', '=', 'ei.id')->where('l.company_id', $c->scope()->companyId))
            ->leftJoin('users as u', 'u.id', '=', 'l.teacher_id')
            ->join('courses as c', 'c.id', '=', 'ei.course_id')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->join('time_slots as ts', 'ts.id', '=', 'ei.slot_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'ei.room_id')
            ->where('ei.company_id', $c->scope()->companyId)
            ->whereNull('s.deleted_at');
        self::liveOn($q, $this->date);

        if ($t = $c->filter('teacher')) {
            $q->where('l.teacher_id', (int) $t);
        }
        if ($course = $c->filter('course')) {
            $q->where('ei.course_id', $course);
        }
        if ($room = $c->filter('room')) {
            $q->where('ei.room_id', $room);
        }
        if ($kind = $c->filter('room_kind')) {
            $q->where('r.kind', $kind);
        }

        // the lead teacher's row first: a student listed once is shown with the lead
        $rows = $q->orderByDesc('l.is_lead')->orderBy('ei.id')->limit(20000)->get([
            'l.teacher_id', 'u.name as teacher', 'l.is_lead', 'l.role', 'ei.id as item_id', 'ei.slot_id', 'ei.slot_count', 'ei.slot_ids', 'ei.starts_on', 'ei.ends_on',
            'e.id as enrollment_id', 'e.branch_id', 's.id as student_id', 's.admission_no', DB::raw("trim(s.first_name || ' ' || coalesce(s.last_name, '')) as student"),
            'c.id as course_id', 'c.name as course', 'r.id as room_id', 'r.name as room',
        ]);

        $hours = app(ItemSlots::class);
        $out = collect();
        foreach ($rows as $r) {
            $r->time = $hours->label($r->branch_id, $r);
            foreach ($hours->of($r->branch_id, $r) as $slot) {
                $copy = clone $r;
                $copy->teacher_id = $r->teacher_id !== null ? (int) $r->teacher_id : null;
                $copy->slot_key = substr((string) $slot->starts_at, 0, 5).'-'.substr((string) $slot->ends_at, 0, 5);
                $out->push($copy);
            }
        }

        return $this->cells = $out;
    }

    /**
     * Runs attended on a date (aliases `e` and `ei`): the enrolment is active or completed. Today and later only runs that hold
     * their seat (as CapacityService); a past day also shows the finished ones. The class reports count with the same rule.
     */
    public static function liveOn(Builder $q, CarbonImmutable $date): Builder
    {
        return $q->whereIn('ei.status', $date->lt(CarbonImmutable::today()) ? ['planned', 'running', 'done'] : ['planned', 'running'])
            ->whereIn('e.status', ['active', 'completed'])
            ->whereRaw('CAST(? AS date) between ei.starts_on and ei.ends_on', [$date->toDateString()]);
    }

    /** @return list<array<string, mixed>> */
    private function teacherRows(bool $capacity): array
    {
        $cells = $this->cells()->whereNotNull('teacher_id');
        $byTeacher = $cells->groupBy('teacher_id');
        $teachers = $this->ownOnly
            ? collect([(object) ['id' => (int) $this->user->id, 'name' => $this->user->name]])
            : $this->teachers()->keyBy('id');
        // anyone teaching that day is listed even when not assigned to the branch as a teacher
        foreach ($byTeacher as $tid => $rs) {
            if (! $teachers->contains(fn ($t) => (int) $t->id === (int) $tid)) {
                $teachers->push((object) ['id' => (int) $tid, 'name' => $rs[0]->teacher]);
            }
        }
        if ($this->ownOnly) {
            $teachers = $teachers->filter(fn ($t) => (int) $t->id === (int) $this->user->id);
        } elseif (($t = $this->ctx->filter('teacher')) !== null) {
            $teachers = $teachers->filter(fn ($x) => (int) $x->id === (int) $t);
        }
        $branch = count($this->branchIds()) === 1 ? $this->branchIds()[0] : null;
        $cap = $this->teacherCapacity($branch);
        $cols = $this->columns();

        $rows = [];
        foreach ($teachers->sortBy('name') as $t) {
            $mine = $byTeacher->get((int) $t->id, collect());
            $cellsOut = [];
            foreach ($cols as $col) {
                $n = $mine->where('slot_key', $col['key'])->pluck('student_id')->unique()->count();
                if ($capacity) {
                    $cellsOut[$col['key']] = ['n' => $n, 'cap' => $cap, 'free' => max(0, $cap - $n)];
                } elseif ($n > 0) {
                    $cellsOut[$col['key']] = ['n' => $n];
                }
            }
            $rows[] = [
                'key' => (string) $t->id, 'label' => $t->name,
                'sub' => $mine->isEmpty() ? null : $mine->pluck('room')->filter()->unique()->sort()->implode(', '),
                'cells' => $cellsOut,
                'total' => $mine->pluck('student_id')->unique()->count(),
                'hours' => $mine->pluck('slot_key')->unique()->count(),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function roomRows(): array
    {
        $c = $this->ctx;
        $q = $c->q('rooms as r')->where('r.is_active', true)->orderBy('r.name');
        if ($kind = $c->filter('room_kind')) {
            $q->where('r.kind', $kind);
        }
        if ($room = $c->filter('room')) {
            $q->where('r.id', $room);
        }
        $rooms = $q->get(['r.id', 'r.name', 'r.kind', 'r.capacity', 'r.branch_id']);
        // several branches on screen: name the branch, rooms often share names ("Lab 1")
        $codes = $rooms->pluck('branch_id')->unique()->count() > 1
            ? DB::table('branches')->whereIn('id', $rooms->pluck('branch_id')->unique()->all())->pluck('code', 'id') : collect();
        $rooms = $rooms->sortBy(fn ($r) => ($codes[$r->branch_id] ?? '').' '.$r->name)->values();
        $cells = $this->cells()->whereNotNull('room_id')->groupBy('room_id');
        $slotIds = $this->slotIdsByBranch();
        $cols = $this->columns();
        $rows = [];
        foreach ($rooms as $room) {
            $mine = $cells->get($room->id, collect());
            $cap = (int) $room->capacity;
            $out = [];
            foreach ($cols as $col) {
                if (! isset($slotIds[$room->branch_id][$col['key']])) {
                    continue; // this branch does not teach in that hour
                }
                $n = $mine->where('slot_key', $col['key'])->pluck('student_id')->unique()->count();
                $out[$col['key']] = ['n' => $n, 'cap' => $cap, 'free' => max(0, $cap - $n), 'slot_id' => $slotIds[$room->branch_id][$col['key']]];
            }
            $rows[] = ['key' => $room->id, 'label' => $room->name, 'sub' => trim((isset($codes[$room->branch_id]) ? $codes[$room->branch_id].' · ' : '').str_replace('_', ' ', (string) $room->kind).' · '.$cap), 'cells' => $out,
                'total' => $mine->pluck('student_id')->unique()->count(), 'capacity' => $cap, 'branch_id' => $room->branch_id, 'room_id' => $room->id];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function courseRows(): array
    {
        $c = $this->ctx;
        $cells = $this->cells()->groupBy('course_id');
        $q = $c->c('courses as c')->where('c.is_active', true)->orderBy('c.name');
        if ($course = $c->filter('course')) {
            $q->where('c.id', $course);
        } else {
            // courses taught that day, else every course would make a very long list
            $q->whereIn('c.id', $cells->keys()->all() ?: ['00000000-0000-0000-0000-000000000000']);
        }
        $courses = $q->get(['c.id', 'c.name', 'c.code', 'c.room_kind']);

        // free seats per room kind and hour (rooms of the scope): a course "has room" where a room of its kind has a free seat
        $roomRows = $this->roomRows();
        $roomKinds = $c->q('rooms as r')->where('r.is_active', true)->pluck('r.kind', 'r.id');
        $freeByKind = [];
        foreach ($roomRows as $r) {
            $kind = (string) ($roomKinds[$r['key']] ?? '');
            foreach ($r['cells'] as $k => $cell) {
                $freeByKind[$kind][$k] = ($freeByKind[$kind][$k] ?? 0) + $cell['free'];
                $freeByKind['*'][$k] = ($freeByKind['*'][$k] ?? 0) + $cell['free'];
            }
        }

        $rows = [];
        foreach ($courses as $course) {
            $mine = $cells->get($course->id, collect());
            // rooms that suit the course: compatible kinds count too (lab = computer lab ...)
            $need = $course->room_kind ? RoomKind::tryFrom((string) $course->room_kind) : null;
            $suited = $need === null ? ['*'] : array_values(array_filter(RoomKind::values(), fn ($k) => $need->accepts(RoomKind::from($k))));
            $out = [];
            foreach ($this->columns() as $col) {
                $n = $mine->where('slot_key', $col['key'])->pluck('student_id')->unique()->count();
                $free = array_sum(array_map(fn ($k) => $freeByKind[$k][$col['key']] ?? 0, $suited));
                $out[$col['key']] = ['n' => $n, 'cap' => $n + $free, 'free' => $free];
            }
            $rows[] = ['key' => $course->id, 'label' => $course->name, 'sub' => $course->code.($course->room_kind ? ' · '.str_replace('_', ' ', (string) $course->room_kind) : ''),
                'cells' => $out, 'total' => $mine->pluck('student_id')->unique()->count(), 'course_id' => $course->id];
        }

        return $rows;
    }

    /** @return array<string, array<string, string>> branch => slot key => slot id */
    private function slotIdsByBranch(): array
    {
        $out = [];
        foreach ($this->slots() as $s) {
            $out[$s->branch_id][$s->key] = $s->id;
        }

        return $out;
    }
}
