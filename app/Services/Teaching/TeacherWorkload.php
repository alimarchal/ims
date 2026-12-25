<?php

namespace App\Services\Teaching;

use App\Models\Academic\EnrollmentItem;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Certificates\Assessment\AttendanceService;
use App\Services\Certificates\Assessment\ResultCalculator;
use App\Services\Enrollment\ItemSlots;
use App\Services\Enrollment\TeacherLinks;
use App\Services\Students\ContactNormalizer;
use App\Services\Students\StudentAccess;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The teacher portal: a teacher's own classes (course runs where they are lead or co-teacher, through TeacherLinks),
 * today's work and what is pending. A "class" = one course in one room and time slot. Everything is company + branch
 * scoped by the tenant and limited to the teacher's runs, so another teacher's students never appear.
 */
final class TeacherWorkload
{
    /** Done runs stay on the list this long (for marks entry). */
    public const RECENT_DAYS = 30;

    public function __construct(private readonly CurrentTenant $tenant, private readonly ResultCalculator $results) {}

    /** Base query of the teacher's live and recently finished runs of open / completed enrolments. */
    public function items(User $teacher, ?CarbonImmutable $today = null)
    {
        $today ??= CarbonImmutable::today();

        return EnrollmentItem::query()
            ->whereIn('enrollment_items.id', TeacherLinks::itemIds((int) $teacher->id))
            ->whereHas('enrollment', fn ($q) => $q->whereIn('status', ['active', 'completed']))
            ->where(fn ($q) => $q->whereIn('enrollment_items.status', ['planned', 'running'])
                ->orWhere(fn ($w) => $w->where('enrollment_items.status', 'done')->where('enrollment_items.ends_on', '>=', $today->subDays(self::RECENT_DAYS)->toDateString())));
    }

    /**
     * Classes (course + room + slot) with counts, by time of day. A run of several hours belongs to the class of every hour, so
     * adding the counts up counts such a student more than once: see students().
     *
     * @return list<array<string, mixed>>
     */
    public function classes(User $teacher): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $working = WorkingCalendar::for((string) $this->tenant->companyId(), $this->tenant->branchId())->isWorkingDay($today);
        $rows = $this->items($teacher)
            ->join('courses as c', 'c.id', '=', 'enrollment_items.course_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'enrollment_items.room_id')
            ->leftJoin('time_slots as ts', fn ($j) => $j->on('ts.company_id', '=', 'enrollment_items.company_id')->whereRaw(ItemSlots::covers('enrollment_items')))
            ->groupBy('c.id', 'c.name', 'c.code', 'r.id', 'r.name', 'ts.id', 'ts.label', 'ts.starts_at', 'ts.ends_at')
            ->selectRaw('c.id as course_id, c.name as course, c.code as course_code, r.id as room_id, r.name as room, ts.id as slot_id, ts.label as slot,
                '.Sql::hourMinute('ts.starts_at').' as starts_at, '.Sql::hourMinute('ts.ends_at')." as ends_at,
                count(case when enrollment_items.status = 'running' then 1 end) as running,
                count(case when enrollment_items.status = 'planned' then 1 end) as planned,
                count(case when enrollment_items.status = 'done' then 1 end) as done,
                count(case when ? between enrollment_items.starts_on and enrollment_items.ends_on and enrollment_items.status = 'running' then 1 end) as today,
                min(enrollment_items.starts_on) as first_day, max(enrollment_items.ends_on) as last_day", [$today])
            ->orderByRaw(Sql::order('ts.starts_at'))->orderBy('c.name')
            ->toBase()->get();

        return $rows->map(fn ($r) => [
            'key' => implode('.', [$r->course_id, $r->room_id ?? '0', $r->slot_id ?? '0']),
            'course_id' => $r->course_id, 'course' => $r->course, 'course_code' => $r->course_code,
            'room_id' => $r->room_id, 'room' => $r->room, 'slot_id' => $r->slot_id, 'slot' => $r->slot,
            'starts_at' => $r->starts_at, 'ends_at' => $r->ends_at,
            'running' => (int) $r->running, 'planned' => (int) $r->planned, 'done' => (int) $r->done, 'today' => $working ? (int) $r->today : 0,
            'first_day' => $r->first_day, 'last_day' => $r->last_day,
        ])->all();
    }

    /** Students of the teacher's running and planned classes, each once. */
    public function students(User $teacher): int
    {
        return $this->items($teacher)->whereIn('enrollment_items.status', ['planned', 'running'])
            ->join('enrollments as se', 'se.id', '=', 'enrollment_items.enrollment_id')->distinct()->count('se.student_id');
    }

    /**
     * What the teacher still has to do.
     *
     * @return array{attendance: list<array<string, mixed>>, marks: list<array<string, mixed>>, retake: list<array<string, mixed>>, ending: list<array<string, mixed>>, starting: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function pending(User $teacher, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $d = $today->toDateString();
        $branch = $this->tenant->branchId();
        $working = WorkingCalendar::for((string) $this->tenant->companyId(), $branch)->isWorkingDay($today);

        $base = fn () => $this->items($teacher, $today)->with(['enrollment:id,student_id,status', 'enrollment.student:id,first_name,last_name,admission_no', 'course:id,name', 'room:id,name', 'slot:id,label,starts_at']);

        // attendance not marked today (running today, working day, no row for today)
        $attendance = $working ? $base()->where('enrollment_items.status', 'running')->where('enrollment_items.starts_on', '<=', $d)->where('enrollment_items.ends_on', '>=', $d)
            ->whereNotExists(fn ($q) => $q->from('attendance as a')->whereColumn('a.enrollment_item_id', 'enrollment_items.id')->where('a.date', $d))
            ->limit(300)->get() : collect();

        // marks missing: finished (or ending within 3 days) and no marks yet, no valid certificate
        $marks = $base()->where(fn ($q) => $q->where('enrollment_items.status', 'done')
            ->orWhere(fn ($w) => $w->where('enrollment_items.status', 'running')->where('enrollment_items.ends_on', '<=', $today->addDays(3)->toDateString())))
            ->whereNotExists(fn ($q) => $q->from('enrollment_marks as m')->whereColumn('m.enrollment_item_id', 'enrollment_items.id'))
            ->whereNotExists(fn ($q) => $q->from('certificate_issues as ci')->whereColumn('ci.enrollment_id', 'enrollment_items.enrollment_id')->whereNull('ci.revoked_at'))
            ->orderBy('enrollment_items.ends_on')->limit(300)->get();

        // failed results needing a retake
        $graded = $base()->whereExists(fn ($q) => $q->from('enrollment_marks as m')->whereColumn('m.enrollment_item_id', 'enrollment_items.id'))
            ->with('marks')->limit(500)->get();
        $retake = $graded->filter(function (EnrollmentItem $i) {
            $r = $this->results->course($i);

            return $r !== null && ! $r['passed'] && $i->status->value === 'done';
        })->values();

        $ending = $base()->where('enrollment_items.status', 'running')->whereBetween('enrollment_items.ends_on', [$d, $today->addDays(7)->toDateString()])
            ->orderBy('enrollment_items.ends_on')->limit(200)->get();
        $starting = $base()->where('enrollment_items.status', 'planned')->whereBetween('enrollment_items.starts_on', [$d, $today->addDays(7)->toDateString()])
            ->orderBy('enrollment_items.starts_on')->limit(200)->get();

        $row = fn (EnrollmentItem $i) => [
            'item_id' => $i->id,
            'student_id' => $i->enrollment?->student_id,
            'student' => $i->enrollment?->student ? trim($i->enrollment->student->first_name.' '.($i->enrollment->student->last_name ?? '')) : '—',
            'admission_no' => $i->enrollment?->student?->admission_no,
            'course' => $i->course?->name,
            'room' => $i->room?->name,
            'room_id' => $i->room_id,
            'slot' => $i->slot?->label,
            'slot_id' => $i->slot_id,
            'starts_on' => $i->starts_on->toDateString(),
            'ends_on' => $i->ends_on->toDateString(),
            'status' => $i->status->value,
        ];

        $out = [
            'attendance' => $attendance->map($row)->values()->all(),
            'marks' => $marks->map($row)->values()->all(),
            'retake' => $retake->map(fn ($i) => $row($i) + ['result' => $this->results->course($i)])->values()->all(),
            'ending' => $ending->map($row)->values()->all(),
            'starting' => $starting->map($row)->values()->all(),
        ];
        $out['counts'] = array_map('count', $out);

        return $out;
    }

    /**
     * Students of one class of this teacher. Contacts and fee status only when allowed.
     *
     * @return list<array<string, mixed>>
     */
    public function roster(User $teacher, string $courseId, ?string $roomId, ?string $slotId, bool $contacts, bool $fees): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $items = $this->items($teacher)->where('enrollment_items.course_id', $courseId)
            ->when($roomId !== null, fn ($q) => $q->where('enrollment_items.room_id', $roomId), fn ($q) => $q->whereNull('enrollment_items.room_id'))
            ->when($slotId !== null, fn ($q) => $q->whereRaw(ItemSlots::covers('enrollment_items', '?'), [$slotId]), fn ($q) => $q->whereNull('enrollment_items.slot_id'))
            ->with(['enrollment:id,student_id,status', 'enrollment.student:id,first_name,last_name,admission_no', 'marks', 'attendance' => fn ($q) => $q->select('id', 'company_id', 'enrollment_item_id', 'date', 'status')])
            ->orderBy('enrollment_items.starts_on')->limit(200)->get();

        $studentIds = $items->pluck('enrollment.student_id')->filter()->unique()->values()->all();
        $phones = $contacts && $studentIds !== [] ? DB::table('contact_points')->forCompany()->whereIn('student_id', Student::query()->select('id')->whereIn('id', $studentIds))->where('kind', 'mobile')
            ->where('is_active', true)->orderByDesc('is_primary')->get(['student_id', 'value'])->groupBy('student_id') : collect();
        $dues = $fees && $studentIds !== [] ? DB::table('invoices')->forCompany()->whereIn('student_id', $studentIds)->whereIn('status', ['issued', 'partial'])
            ->groupBy('student_id')->selectRaw('student_id, sum(balance) as due, sum(case when due_date < ? then balance end) as overdue', [$today])->get()->keyBy('student_id') : collect();

        return $items->map(function (EnrollmentItem $i) use ($today, $phones, $dues, $contacts, $fees) {
            $att = $i->attendance;
            $sid = $i->enrollment?->student_id;
            $result = $this->results->course($i);

            return [
                'item_id' => $i->id,
                'student_id' => $sid,
                'student' => $i->enrollment?->student ? trim($i->enrollment->student->first_name.' '.($i->enrollment->student->last_name ?? '')) : '—',
                'admission_no' => $i->enrollment?->student?->admission_no,
                'status' => $i->status->value,
                'enrollment_status' => $i->enrollment?->status->value,
                'starts_on' => $i->starts_on->toDateString(),
                'ends_on' => $i->ends_on->toDateString(),
                'today' => $att->first(fn ($a) => $a->date->toDateString() === $today)?->status->value,
                'attendance_percent' => ($pct = AttendanceService::percent($i)) === null ? null : (int) round($pct),
                'result' => $result ? ['percent' => $result['percent'], 'grade' => $result['grade'], 'passed' => $result['passed']] : null,
                'mobile' => $contacts && isset($phones[$sid]) ? ContactNormalizer::display($phones[$sid]->first()->value) : null,
                'fees' => $fees ? ['due' => (string) ($dues[$sid]->due ?? '0'), 'overdue' => (string) ($dues[$sid]->overdue ?? '0')] : null,
            ];
        })->values()->all();
    }

    /** May this user see contacts / fee status of their students? Office roles always may. */
    public static function canSee(User $user, string $what): bool
    {
        if (! StudentAccess::teacherOnly($user)) {
            return true;
        }

        return $user->can($what === 'fees' ? 'teaching.fees' : 'teaching.contacts');
    }

    /** @return Collection<int, object> */
    public static function teachersOfItems(array $itemIds, string $companyId): Collection
    {
        if ($itemIds === []) {
            return collect();
        }

        return DB::table('enrollment_item_teacher_links')->where('company_id', $companyId)->whereIn('enrollment_item_id', $itemIds)
            ->distinct()->pluck('teacher_id');
    }
}
