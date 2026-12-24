<?php

namespace App\Services\Lifecycle;

use App\Enums\PaymentMethod;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Certificates\Assessment\ResultCalculator;
use App\Services\Enrollment\TeacherLinks;
use App\Services\Students\StudentAccess;
use App\Services\Teaching\TeacherWorkload;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Everything that happened to one student, from every module, in one list (the profile Timeline tab and the printed
 * history report), plus the marks history (which teacher entered which marks, for which course, when) and the fee dues.
 * All rows are read across the student's branches of the institute (a transferred student keeps their history).
 * Teachers who may not see fees (teaching.fees) get no payment, refund, message or dues rows; teachers without
 * marks.any_teacher see only the marks of their own course runs.
 */
final class StudentHistory
{
    public const TYPES = ['lifecycle', 'enrolment', 'payment', 'marks', 'certificate', 'message', 'transfer', 'document'];

    public const LIMIT = 500;

    public function __construct(private readonly ResultCalculator $results) {}

    /**
     * @param  array{types?: list<string>, enrollment?: ?string, from?: ?string, to?: ?string}  $filters
     * @return list<array<string, mixed>>
     */
    public function timeline(Student $s, User $user, array $filters = []): array
    {
        $types = array_values(array_intersect($filters['types'] ?? self::TYPES, self::TYPES)) ?: self::TYPES;
        $fees = TeacherWorkload::canSee($user, 'fees');
        if (! $fees) {
            $types = array_values(array_diff($types, ['payment', 'message']));
        }
        $enr = $filters['enrollment'] ?? null;
        $sid = $s->id;
        $cid = $s->company_id;
        $events = [];
        $names = fn (array $ids) => DB::table('users')->whereIn('id', array_filter($ids))->pluck('name', 'id');
        $programs = DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->where('e.company_id', $cid)->where('e.student_id', $sid)->pluck('p.name', 'e.id');

        if (in_array('lifecycle', $types, true)) {
            $rows = DB::table('lifecycle_events as l')->leftJoin('branches as b', 'b.id', '=', 'l.branch_id')->leftJoin('users as u', 'u.id', '=', 'l.created_by')
                ->where('l.company_id', $cid)->where('l.student_id', $sid)->where('l.event', '<>', 'enrolled')
                ->when($enr, fn ($q) => $q->where('l.enrollment_id', $enr))
                ->orderByDesc('l.created_at')->limit(200)->get(['l.*', 'b.name as branch', 'u.name as by']);
            foreach ($rows as $r) {
                $meta = json_decode((string) $r->meta, true) ?: [];
                $events[] = ['type' => 'lifecycle', 'event' => $r->event, 'at' => self::iso($r->created_at), 'date' => $r->effective_on, 'by' => $r->by, 'branch' => $r->branch,
                    'from' => $r->from_status, 'to' => $r->to_status, 'reason' => $r->reason, 'enrollment_id' => $r->enrollment_id,
                    'program' => $r->enrollment_id ? ($programs[$r->enrollment_id] ?? null) : null,
                    'counts' => ['runs' => count($meta['items'] ?? []), 'held' => count($meta['held'] ?? []), 'voided' => count($meta['voided'] ?? []), 'released' => count($meta['released'] ?? []), 'refunds' => count($meta['refunds'] ?? [])],
                    'return_on' => $meta['return_on'] ?? null];
            }
        }

        if (in_array('enrolment', $types, true)) {
            $rows = DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->join('branches as b', 'b.id', '=', 'e.branch_id')
                ->leftJoin('users as u', 'u.id', '=', 'e.created_by')->where('e.company_id', $cid)->where('e.student_id', $sid)
                ->when($enr, fn ($q) => $q->where('e.id', $enr))->limit(100)
                ->get(['e.id', 'e.enrolled_on', 'e.joining_date', 'e.status', 'e.created_at', 'p.name as program', 'b.name as branch', 'u.name as by']);
            foreach ($rows as $r) {
                $events[] = ['type' => 'enrolment', 'event' => 'enrolled', 'at' => self::iso($r->created_at), 'date' => $r->enrolled_on, 'by' => $r->by, 'branch' => $r->branch,
                    'program' => $r->program, 'enrollment_id' => $r->id, 'status' => $r->status, 'joining_date' => $r->joining_date];
            }
        }

        if (in_array('marks', $types, true)) {
            $items = $this->itemScope($s, $user)->when($enr, fn ($q) => $q->where('enrollment_items.enrollment_id', $enr))->pluck('enrollment_items.id')->all();
            if ($items !== []) {
                $rows = DB::table('enrollment_marks as m')->join('enrollment_items as i', 'i.id', '=', 'm.enrollment_item_id')->join('courses as c', 'c.id', '=', 'i.course_id')
                    ->where('m.company_id', $cid)->whereIn('m.enrollment_item_id', $items)
                    ->groupBy('m.enrollment_item_id', 'm.entered_by', 'c.name', 'i.enrollment_id')
                    ->selectRaw('m.enrollment_item_id, m.entered_by, c.name as course, i.enrollment_id, sum(m.obtained) as obtained, sum(m.max_marks) as max, max(m.updated_at) as at, count(*) as parts')
                    ->limit(200)->get();
                $who = $names($rows->pluck('entered_by')->all());
                foreach ($rows as $r) {
                    $events[] = ['type' => 'marks', 'event' => 'marks', 'at' => self::iso($r->at), 'date' => substr((string) $r->at, 0, 10), 'by' => $who[$r->entered_by] ?? null,
                        'course' => $r->course, 'program' => $programs[$r->enrollment_id] ?? null, 'enrollment_id' => $r->enrollment_id,
                        'obtained' => (string) $r->obtained, 'max' => (string) $r->max, 'parts' => (int) $r->parts];
                }
                $att = DB::table('enrollment_attempts as a')->join('enrollment_items as i', 'i.id', '=', 'a.enrollment_item_id')->join('courses as c', 'c.id', '=', 'i.course_id')
                    ->leftJoin('users as u', 'u.id', '=', 'a.recorded_by')->where('a.company_id', $cid)->whereIn('a.enrollment_item_id', $items)->limit(100)
                    ->get(['a.attempt_no', 'a.percent', 'a.grade', 'a.passed', 'a.created_at', 'c.name as course', 'i.enrollment_id', 'u.name as by']);
                foreach ($att as $r) {
                    $events[] = ['type' => 'marks', 'event' => 'attempt', 'at' => self::iso($r->created_at), 'date' => substr((string) $r->created_at, 0, 10), 'by' => $r->by,
                        'course' => $r->course, 'program' => $programs[$r->enrollment_id] ?? null, 'enrollment_id' => $r->enrollment_id,
                        'attempt' => (int) $r->attempt_no, 'percent' => $r->percent, 'grade' => $r->grade, 'passed' => (bool) $r->passed];
                }
            }
        }

        if (in_array('certificate', $types, true)) {
            $rows = DB::table('certificate_issues as c')->leftJoin('users as u', 'u.id', '=', 'c.issued_by')->where('c.company_id', $cid)
                ->where(fn ($q) => $q->where('c.student_id', $sid)->orWhereIn('c.enrollment_id', $programs->keys()->all() ?: ['00000000-0000-0000-0000-000000000000']))
                ->when($enr, fn ($q) => $q->where('c.enrollment_id', $enr))->limit(50)
                ->get(['c.serial', 'c.issued_on', 'c.revoked_at', 'c.revoke_reason', 'c.grade', 'c.created_at', 'c.enrollment_id', 'u.name as by']);
            foreach ($rows as $r) {
                $events[] = ['type' => 'certificate', 'event' => $r->revoked_at ? 'revoked' : 'issued', 'at' => self::iso($r->revoked_at ?? $r->created_at), 'date' => $r->issued_on, 'by' => $r->by,
                    'serial' => $r->serial, 'grade' => $r->grade, 'program' => $r->enrollment_id ? ($programs[$r->enrollment_id] ?? null) : null, 'enrollment_id' => $r->enrollment_id];
            }
        }

        if (in_array('payment', $types, true) && $enr === null) {
            // advance that moved between branches is no payment or refund: the transfer itself is in the history
            $rows = DB::table('payments as p')->leftJoin('users as u', 'u.id', '=', 'p.received_by')->where('p.company_id', $cid)->where('p.student_id', $sid)
                ->where('p.method', '<>', PaymentMethod::Transfer->value)
                ->orderByDesc('p.received_on')->limit(200)->get(['p.id', 'p.number', 'p.amount', 'p.method', 'p.status', 'p.received_on', 'p.created_at', 'u.name as by']);
            foreach ($rows as $r) {
                $events[] = ['type' => 'payment', 'event' => $r->status === 'void' ? 'payment_void' : 'payment', 'at' => self::iso($r->created_at), 'date' => $r->received_on, 'by' => $r->by,
                    'number' => $r->number, 'amount' => (string) $r->amount, 'method' => $r->method, 'href' => '/payments/'.$r->id];
            }
            $rows = DB::table('refunds as r')->join('payments as p', 'p.id', '=', 'r.payment_id')->leftJoin('users as u', 'u.id', '=', 'r.created_by')
                ->where('r.company_id', $cid)->where('p.student_id', $sid)->where('r.status', 'posted')->where('r.method', '<>', PaymentMethod::Transfer->value)->limit(100)
                ->get(['r.number', 'r.amount', 'r.refunded_on', 'r.created_at', 'u.name as by']);
            foreach ($rows as $r) {
                $events[] = ['type' => 'payment', 'event' => 'refund', 'at' => self::iso($r->created_at), 'date' => $r->refunded_on, 'by' => $r->by, 'number' => $r->number, 'amount' => (string) $r->amount];
            }
        }

        if (in_array('message', $types, true) && $enr === null) {
            $rows = DB::table('message_outbox')->where('company_id', $cid)->where('related_type', 'student')->where('related_id', $sid)
                ->orderByDesc('created_at')->limit(100)->get(['channel', 'status', 'template_key', 'subject', 'created_at']);
            foreach ($rows as $r) {
                $events[] = ['type' => 'message', 'event' => 'message', 'at' => self::iso($r->created_at), 'date' => substr((string) $r->created_at, 0, 10), 'by' => null,
                    'channel' => $r->channel, 'status' => $r->status, 'template' => $r->template_key, 'subject' => $r->subject];
            }
        }

        if (in_array('transfer', $types, true) && $enr === null) {
            $rows = DB::table('student_transfers as t')->leftJoin('branches as f', 'f.id', '=', 't.from_branch_id')->leftJoin('branches as b', 'b.id', '=', 't.to_branch_id')
                ->leftJoin('users as u', 'u.id', '=', 't.approved_by')->where('t.company_id', $cid)->where('t.student_id', $sid)->limit(50)
                ->get(['t.effective_on', 't.reason', 't.approved_at', 't.created_at', 'f.name as from', 'b.name as to', 'u.name as by']);
            foreach ($rows as $r) {
                $events[] = ['type' => 'transfer', 'event' => 'transfer', 'at' => self::iso($r->approved_at ?? $r->created_at), 'date' => $r->effective_on, 'by' => $r->by,
                    'from' => $r->from, 'to' => $r->to, 'reason' => $r->reason];
            }
        }

        if (in_array('document', $types, true) && $enr === null) {
            $rows = DB::table('student_documents')->where('company_id', $cid)->where('student_id', $sid)->limit(50)->get(['kind', 'created_at']);
            foreach ($rows as $r) {
                $events[] = ['type' => 'document', 'event' => 'document', 'at' => self::iso($r->created_at), 'date' => substr((string) $r->created_at, 0, 10), 'by' => null, 'kind' => $r->kind];
            }
        }

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $events = array_values(array_filter($events, fn ($e) => ($from === null || (string) $e['date'] >= $from) && ($to === null || (string) $e['date'] <= $to)));
        usort($events, fn ($a, $b) => [(string) $b['date'], (string) $b['at']] <=> [(string) $a['date'], (string) $a['at']]);

        return array_slice($events, 0, self::LIMIT);
    }

    /**
     * Marks per enrolment and course run (components with who entered them and when, the result, failed attempts,
     * attendance) and the fee dues (what is due when), when the user may see fees.
     *
     * @return array<string, mixed>
     */
    public function academics(Student $s, User $user): array
    {
        $items = $this->itemScope($s, $user)
            ->with(['course:id,name,code', 'teacher:id,name', 'enrollment:id,program_id,status,teacher_id', 'enrollment.program:id,name', 'enrollment.teacher:id,name',
                'marks', 'attendance' => fn ($q) => $q->select('id', 'company_id', 'enrollment_item_id', 'status')])
            ->orderBy('enrollment_items.starts_on')->limit(200)->get();
        $componentNames = DB::table('assessment_components')->where('company_id', $s->company_id)->pluck('name', 'id');
        $userIds = $items->flatMap(fn ($i) => $i->marks->pluck('entered_by'))->filter()->unique()->all();
        $users = $userIds === [] ? collect() : DB::table('users')->whereIn('id', $userIds)->pluck('name', 'id');
        $attempts = DB::table('enrollment_attempts as a')->leftJoin('users as u', 'u.id', '=', 'a.recorded_by')->where('a.company_id', $s->company_id)
            ->whereIn('a.enrollment_item_id', $items->pluck('id')->all() ?: ['00000000-0000-0000-0000-000000000000'])
            ->orderBy('a.attempt_no')->get(['a.enrollment_item_id', 'a.attempt_no', 'a.percent', 'a.grade', 'a.passed', 'a.created_at', 'u.name as by'])->groupBy('enrollment_item_id');

        $courses = $items->map(function (EnrollmentItem $i) use ($componentNames, $users, $attempts) {
            $result = $this->results->course($i);
            $att = $i->attendance;

            return [
                'item_id' => $i->id,
                'enrollment_id' => $i->enrollment_id,
                'program' => $i->enrollment?->program?->name,
                'course' => $i->course?->name,
                'teacher' => $i->teacher?->name ?? $i->enrollment?->teacher?->name,
                'status' => $i->status->value,
                'starts_on' => $i->starts_on->toDateString(),
                'ends_on' => $i->ends_on->toDateString(),
                'marks' => $i->marks->map(fn ($m) => [
                    'component' => $componentNames[$m->component_id] ?? '—',
                    'obtained' => (string) $m->obtained,
                    'max' => (string) $m->max_marks,
                    'by' => $users[$m->entered_by] ?? null,
                    'at' => $m->updated_at?->toIso8601String(),
                ])->values()->all(),
                'result' => $result ? ['percent' => $result['percent'], 'grade' => $result['grade'], 'passed' => $result['passed'], 'obtained' => $result['obtained'], 'max' => $result['max']] : null,
                'attempts' => ($attempts[$i->id] ?? collect())->map(fn ($a) => ['no' => (int) $a->attempt_no, 'percent' => $a->percent, 'grade' => $a->grade, 'passed' => (bool) $a->passed, 'by' => $a->by, 'at' => self::iso($a->created_at)])->values()->all(),
                'attendance' => ['total' => $att->count(), 'present' => $att->filter(fn ($a) => in_array($a->status->value, ['present', 'late'], true))->count(), 'absent' => $att->filter(fn ($a) => $a->status->value === 'absent')->count()],
            ];
        })->values()->all();

        $dues = null;
        if (TeacherWorkload::canSee($user, 'fees')) {
            $today = CarbonImmutable::today()->toDateString();
            $rows = DB::table('invoices as i')->leftJoin('enrollments as e', 'e.id', '=', 'i.enrollment_id')->leftJoin('programs as p', 'p.id', '=', 'e.program_id')
                ->where('i.company_id', $s->company_id)->where('i.student_id', $s->id)->where('i.status', '<>', 'void')
                ->orderBy('i.due_date')->orderBy('i.id')->limit(200)
                ->get(['i.id', 'i.number', 'i.status', 'i.issue_date', 'i.due_date', 'i.total', 'i.paid_amount', 'i.balance', 'i.held_at', 'p.name as program']);
            $dues = [
                'rows' => $rows->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'issue_date' => $r->issue_date, 'due_date' => $r->due_date,
                    'total' => (string) $r->total, 'paid' => (string) $r->paid_amount, 'balance' => (string) $r->balance, 'held' => $r->held_at !== null, 'program' => $r->program,
                    'overdue' => in_array($r->status, ['issued', 'partial'], true) && $r->due_date < $today])->all(),
                'next' => $rows->first(fn ($r) => in_array($r->status, ['issued', 'partial', 'scheduled'], true) && $r->held_at === null && (float) $r->balance > 0)?->due_date,
            ];
        }

        return ['courses' => $courses, 'dues' => $dues];
    }

    /** Course runs of the student the user may read marks of (teachers: their own runs unless marks.any_teacher). */
    private function itemScope(Student $s, User $user)
    {
        $q = EnrollmentItem::query()->whereIn('enrollment_items.enrollment_id', Enrollment::allBranches()->select('id')->where('student_id', $s->id));
        if (StudentAccess::teacherOnly($user) && ! $user->can('marks.any_teacher')) {
            $q->whereIn('enrollment_items.id', TeacherLinks::itemIds((int) $user->id, $s->company_id));
        }

        return $q;
    }

    private static function iso(mixed $v): ?string
    {
        return $v === null ? null : CarbonImmutable::parse((string) $v)->toIso8601String();
    }
}
