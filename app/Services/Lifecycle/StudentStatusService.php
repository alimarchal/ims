<?php

namespace App\Services\Lifecycle;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Lookup\StudentStatus;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Money;
use App\Services\Students\StudentAccess;
use App\Services\Students\StudentListQuery;
use App\Services\Students\StudentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Change status" for one student or many (students list, profile, enrolments list). It decides WHAT a choice means for a student and
 * hands the work to LifecycleService, so seats, schedules, held fees, history and audit are the same as in the profile's full dialog:
 *
 *  - open enrolments that allow the action: the action runs on each of them (one student = one transaction, all or nothing);
 *  - no enrolment at all: only the student's status changes (freeze, inactive, re-join, drop; nothing to complete);
 *  - the enrolment already has that status but the student shows another one: the student status is put back in step;
 *  - anything else is skipped with a reason. A hand-set status such as expelled is never overwritten here.
 *
 * This shortcut never refunds and never cancels an ISSUED invoice (the profile's full dialog does): fees not yet issued are put on hold,
 * released or cancelled as the action requires. Running the same request twice changes nothing the second time.
 */
final class StudentStatusService
{
    public const LIMIT = 200;

    /** Student status from which the plain change (no enrolment) makes sense. */
    private const PLAIN = [
        'freeze' => ['active'],
        'inactive' => ['applicant', 'active', 'frozen'],
        'rejoin' => ['frozen', 'inactive', 'dropped'],
        'drop' => ['applicant', 'active', 'frozen', 'inactive'],
        'complete' => [],
    ];

    /** Enrolment statuses that still hold (or may take back) a seat, strongest first. */
    private const OPEN = ['active', 'frozen', 'inactive'];

    public function __construct(
        private readonly LifecycleService $lifecycle,
        private readonly LifecycleRecorder $recorder,
        private readonly StudentService $students,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Ids of all students matching the list filters (same query as the Students list, incl. tenant and teacher rules).
     *
     * @param  array<string, string>  $filters
     * @return list<string>
     */
    public function matching(array $filters, User $user): array
    {
        $ids = StudentListQuery::build(Request::create('/students', 'GET', ['filter' => $filters]), $user)
            ->limit(self::LIMIT + 1)->pluck('students.id')->all();
        if (count($ids) > self::LIMIT) {
            throw new RuleViolation('bulk_too_many', __('More than :n students match. Use a filter to work on fewer at a time.', ['n' => self::LIMIT]));
        }

        return $ids;
    }

    /**
     * What can be done with these students and, when an action is given, what it would do. Writes nothing.
     *
     * @param  list<string>  $ids
     * @param  array{action?: ?string, effective_on?: ?string, enrollment_ids?: ?list<string>, room_id?: ?string, slot_ids?: ?list<string>}  $in
     * @return array<string, mixed>
     */
    public function preview(array $ids, array $in, User $user): array
    {
        [$students, $enrolments] = $this->load($ids, $user);
        abort_if($students->isEmpty(), 404);
        $one = count($ids) === 1 ? $students->first() : null;
        $picked = $one ? ($in['enrollment_ids'] ?? null) : null;

        $choices = [];
        foreach (LifecycleService::ACTIONS as $action) {
            $n = $students->filter(fn (Student $s) => $this->plan($s, $enrolments->get($s->id, collect()), $action)['kind'] !== 'skip')->count();
            if ($n > 0) {
                $choices[] = ['action' => $action, 'n' => $n];
            }
        }
        $out = ['total' => count($ids), 'student_ids' => $ids, 'choices' => $choices,
            'student' => $one ? $this->one($one, $enrolments->get($one->id, collect()), array_column($choices, 'action'), $user) : null, 'result' => null];

        $action = $in['action'] ?? null;
        if ($action === null) {
            return $out;
        }

        $plans = [];
        foreach ($students as $id => $student) {
            $plans[$id] = $this->plan($student, $enrolments->get($id, collect()), $action, $picked);
        }
        // one student: the full preview (with a proposal for another seat); many: the same rules on rows loaded in sets
        $many = $one ? [] : $this->lifecycle->previewMany(collect($plans)->flatMap(fn ($p) => $p['enrolments'])->values(), $action, $in, $user);
        $rejoin = null;
        $ready = $skipped = [];
        $sum = ['seats' => 0, 'held' => 0, 'released' => 0, 'cancelled' => 0, 'open' => 0, 'open_amount' => '0.00', 'credit' => '0.00'];
        foreach ($ids as $id) {
            $student = $students->get($id);
            if ($student === null) {
                $skipped[] = self::row($id, null, 'not_found', __('Not found or archived.'));

                continue;
            }
            $plan = $plans[$id];
            if ($plan['kind'] === 'skip') {
                $skipped[] = self::row($id, $student, $plan['reason'], $plan['message']);

                continue;
            }
            try {
                $mine = [];
                foreach ($plan['enrolments'] as $e) {
                    $p = $many[$e->id] ?? $this->lifecycle->preview($e, $action, ['effective_on' => $in['effective_on'] ?? null] + self::seat($in, $plan['enrolments']), $user);
                    if ($one && $action === 'rejoin' && count($plan['enrolments']) === 1) {
                        $rejoin = ['blocked' => $p['blocked'] === null ? null : ['reason' => $p['blocked']['reason'], 'message' => $p['blocked']['message']],
                            'seats' => $p['seats'], 'rebooked' => $p['rebooked']];
                    }
                    if ($p['blocked'] !== null) {
                        throw new RuleViolation($p['blocked']['reason'], $p['blocked']['message']);
                    }
                    $mine[] = $p;
                }
            } catch (RuleViolation $v) {
                $skipped[] = self::row($id, $student, $v->reason, $v->getMessage());

                continue;
            }
            $ready[] = $id;
            foreach ($mine as $p) {
                $sum['seats'] += $action === 'rejoin' ? 0 : $p['seats_released'];
                foreach ($p['invoices'] as $row) {
                    $do = $row['forced'] ? $row['default'] : 'keep';
                    match ($do) {
                        'hold' => $sum['held']++,
                        'release' => $sum['released']++,
                        'void' => $sum['cancelled']++,
                        default => null,
                    };
                    if ($do === 'void') {
                        $sum['credit'] = Money::add($sum['credit'], $row['paid']);   // paid in advance: goes back to the student as credit
                    }
                    if ($do === 'keep' && $row['status'] !== 'scheduled' && Money::positive($row['balance'])) {
                        $sum['open']++;
                        $sum['open_amount'] = Money::add($sum['open_amount'], $row['balance']);
                    }
                }
            }
        }

        $out['result'] = ['action' => $action, 'ready' => $ready, 'skipped' => $skipped] + $sum + ($one ? ['rejoin' => $rejoin] : []);

        return $out;
    }

    /**
     * Run the action. Every student has its own transaction, so one refusal never undoes the others.
     *
     * @param  list<string>  $ids
     * @param  array{action: string, reason: string, effective_on?: ?string, return_on?: ?string, enrollment_ids?: ?list<string>, room_id?: ?string, slot_ids?: ?list<string>}  $in
     * @return array{done: int, skipped: int, failed: int, rows: list<array<string, mixed>>}
     */
    public function apply(array $ids, array $in, User $user): array
    {
        [$students] = $this->load($ids, $user);
        abort_if($students->isEmpty(), 404);
        $picked = count($ids) === 1 ? ($in['enrollment_ids'] ?? null) : null;
        if (count($ids) > 1) {
            unset($in['room_id'], $in['slot_ids']);   // a seat is chosen for one student only
        }
        $done = 0;
        $rows = [];

        foreach ($ids as $id) {
            $student = $students->get($id);
            if ($student === null) {
                $rows[] = ['result' => 'skipped'] + self::row($id, null, 'not_found', __('Not found or archived.'));

                continue;
            }
            try {
                DB::transaction(fn () => $this->applyOne($id, $in, $picked, $user), 3);
                $done++;
            } catch (RuleViolation $v) {
                $rows[] = ['result' => 'skipped'] + self::row($id, $student, $v->reason, $v->getMessage());
            } catch (Throwable $e) {
                report($e);
                $rows[] = ['result' => 'failed'] + self::row($id, $student, 'error', __('Something went wrong. Nothing was changed for this student.'));
            }
        }

        $failed = count(array_filter($rows, fn ($r) => $r['result'] === 'failed'));
        if (count($ids) > 1) {
            $this->audit->log('students.bulk_status', null, ['action' => $in['action'], 'reason' => $in['reason'], 'students' => count($ids),
                'done' => $done, 'skipped' => count($rows) - $failed, 'failed' => $failed]);
        }

        return ['done' => $done, 'skipped' => count($rows) - $failed, 'failed' => $failed, 'rows' => $rows];
    }

    /**
     * Set a status by hand (one student). While an enrolment is open the student status follows it, so freeze / drop / ... must go
     * through apply(); expelling first drops the open enrolments, which frees the seats and stops future fees.
     */
    public function set(Student $student, string $statusId, string $reason, User $user): void
    {
        $status = StudentStatus::query()->whereKey($statusId)->where('is_active', true)->firstOrFail();
        DB::transaction(function () use ($student, $status, $reason, $user) {
            Student::hold($student->id);
            $student->refresh();
            $open = Enrollment::allBranches()->where('student_id', $student->id)->whereIn('status', self::OPEN)->get();
            if (! $this->maySet($status->code, $open)) {
                throw new RuleViolation('status_follows_enrolment', __('This student has an open enrolment. Use Freeze, Mark inactive, Re-join, Drop or Completed, so that seats and fees stay right.'));
            }
            if ($status->code === 'expelled' && $open->isNotEmpty()) {
                if (! $user->can('lifecycle.manage')) {
                    throw new RuleViolation('status_needs_lifecycle', __('Expelling also drops the open enrolment. Ask someone who may change enrolments.'));
                }
                $here = Enrollment::query()->whereKey($open->modelKeys())->count();
                if ($here !== $open->count()) {
                    throw new RuleViolation('enrolled_elsewhere', __('This student is enrolled in another branch. Change the status there.'));
                }
                foreach ($open as $e) {
                    $this->lifecycle->apply($e, 'drop', ['reason' => $reason, 'expected_status' => $e->status->value, 'void_invoice_ids' => []], $user);
                }
                $student->refresh();
            }
            $this->students->changeStatus($student, $status->id, $reason, $user);
        }, 3);
    }

    /** @param array<string, mixed> $in @param list<string>|null $picked */
    private function applyOne(string $id, array $in, ?array $picked, User $user): void
    {
        [$students, $enrolments] = $this->load([$id], $user);   // fresh: an earlier request may have changed it
        $student = $students->get($id) ?? throw new RuleViolation('not_found', __('Not found or archived.'));
        $action = $in['action'];
        $plan = $this->plan($student, $enrolments->get($id, collect()), $action, $picked);

        switch ($plan['kind']) {
            case 'skip':
                throw new RuleViolation($plan['reason'], $plan['message']);
            case 'enrolments':
                foreach ($plan['enrolments'] as $e) {
                    $this->lifecycle->apply($e, $action, [
                        'effective_on' => $in['effective_on'] ?? null, 'return_on' => $in['return_on'] ?? null, 'reason' => $in['reason'],
                        'expected_status' => $e->status->value, 'void_invoice_ids' => [],
                    ] + self::seat($in, $plan['enrolments']), $user);
                }

                return;
            case 'sync':
                $this->recorder->syncStudent($id, $in['reason'], $user->id);

                return;
            default:
                $locked = Student::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if ($locked->status_id !== $student->status_id) {
                    throw new RuleViolation('lifecycle_stale', __('The status was changed meanwhile.'));
                }
                $target = StudentStatus::idFor(LifecycleService::RULES[$action]['to'])
                    ?? throw new RuleViolation('status_missing', __('Student statuses are not set up for this institute.'));
                $this->students->changeStatus($locked, $target, $in['reason'], $user);
        }
    }

    /**
     * What an action means for one student.
     *
     * @param  Collection<int, Enrollment>  $enrolments  every enrolment of the student; `here` = in the branch the user works in
     * @param  list<string>|null  $picked  only these enrolments (null = all that allow it)
     * @return array{kind: string, enrolments: list<Enrollment>, reason: ?string, message: ?string}
     */
    private function plan(Student $s, Collection $enrolments, string $action, ?array $picked = null): array
    {
        $skip = fn (string $reason, string $message) => ['kind' => 'skip', 'enrolments' => [], 'reason' => $reason, 'message' => $message];
        $do = fn (string $kind, array $list = []) => ['kind' => $kind, 'enrolments' => $list, 'reason' => null, 'message' => null];
        $rule = LifecycleService::RULES[$action];
        $current = $s->status?->code;
        $to = __(ucfirst($rule['to']));

        if ($current !== null && ! in_array($current, LifecycleRecorder::SYNCABLE, true)) {
            return $skip('status_by_hand', __('The status is :status. Change it on the profile.', ['status' => $s->status->label_en]));
        }

        $fits = $enrolments->filter(fn (Enrollment $e) => in_array($e->status->value, $rule['from'], true));
        $mine = $fits->filter(fn (Enrollment $e) => $e->getAttribute('here') && ($picked === null || in_array($e->id, $picked, true)));
        if ($mine->isNotEmpty()) {
            return $do('enrolments', $mine->values()->all());
        }
        if ($picked !== null && $enrolments->isNotEmpty()) {
            return $skip('lifecycle_not_allowed', __('Nothing to change: choose an enrolment that allows it.'));
        }
        if ($fits->isNotEmpty()) {
            return $skip('enrolled_elsewhere', __('Enrolled in another branch. Change the status there.'));
        }
        if ($enrolments->isEmpty()) {
            return match (true) {
                in_array($current, self::PLAIN[$action], true) => $do('plain'),
                $current === $rule['to'] => $skip('already', __('Already :status.', ['status' => $to])),
                default => $skip('no_enrolment', __('Not enrolled in any program.')),
            };
        }

        $statuses = $enrolments->map(fn (Enrollment $e) => $e->status->value);
        $derived = collect([...self::OPEN, 'completed', 'dropped', 'transferred'])->first(fn ($x) => $statuses->contains($x));

        return match (true) {
            $derived === $rule['to'] && $current !== $derived => $do('sync'),
            $statuses->contains($rule['to']) => $skip('already', __('Already :status.', ['status' => $to])),
            default => $skip('no_open_enrolment', $action === 'rejoin' ? __('No paused enrolment. Enrol the student again instead.') : __('No open enrolment.')),
        };
    }

    /**
     * Students the user may see, and all their enrolments (any branch), keyed by student.
     *
     * @param  list<string>  $ids
     * @return array{0: Collection<string, Student>, 1: Collection<string, Collection<int, Enrollment>>}
     */
    private function load(array $ids, User $user): array
    {
        $students = StudentAccess::scope(Student::query(), $user)->whereIn('students.id', $ids)->with('status:id,code,label_en,label_ur')->get()->keyBy('id');
        $here = array_flip(Enrollment::query()->whereIn('student_id', $students->keys())->pluck('id')->all());
        $enrolments = Enrollment::allBranches()->whereIn('student_id', $students->keys())->with(['program:id,name', 'branch:id,name'])->orderBy('enrolled_on')->orderBy('id')->get()
            ->each(fn (Enrollment $e) => $e->setAttribute('here', isset($here[$e->id]))->syncOriginal());

        return [$students, $enrolments->groupBy('student_id')];
    }

    /**
     * @param  Collection<int, Enrollment>  $enrolments
     * @param  list<string>  $actions
     * @return array<string, mixed>
     */
    private function one(Student $s, Collection $enrolments, array $actions, User $user): array
    {
        $open = $enrolments->filter(fn (Enrollment $e) => in_array($e->status->value, self::OPEN, true));
        $covered = array_map(fn ($a) => LifecycleService::RULES[$a]['to'], $actions);

        return [
            'id' => $s->id, 'name' => $s->full_name,
            'status' => $s->status ? ['code' => $s->status->code, 'en' => $s->status->label_en, 'ur' => $s->status->label_ur ?: $s->status->label_en] : null,
            'enrolments' => $open->filter(fn (Enrollment $e) => $e->getAttribute('here'))->map(fn (Enrollment $e) => ['id' => $e->id, 'program' => $e->program?->name,
                'branch' => $e->branch?->name, 'status' => $e->status->value, 'actions' => LifecycleService::allowedActions($e)])->values()->all(),
            // statuses set by hand (expelled, the institute's own ones): one student only, and never one that a choice above covers
            'others' => ! $user->can('students.update') ? [] : StudentStatus::query()->active()->ordered()->get()
                ->filter(fn (StudentStatus $x) => $x->id !== $s->status_id && ! in_array($x->code, $covered, true) && $this->maySet($x->code, $open))
                ->map(fn (StudentStatus $x) => ['value' => $x->id, 'code' => $x->code, 'en' => $x->label_en, 'ur' => $x->label_ur ?: $x->label_en])->values()->all(),
        ];
    }

    /** With an open enrolment only hand-set statuses, or the one the enrolments stand for (back from expelled), may be set directly. */
    private function maySet(string $code, Collection $open): bool
    {
        if ($open->isEmpty() || ! in_array($code, LifecycleRecorder::SYNCABLE, true)) {
            return true;
        }
        $statuses = $open->map(fn (Enrollment $e) => $e->status->value);

        return $code === collect(self::OPEN)->first(fn ($x) => $statuses->contains($x));
    }

    /** Another seat for a re-join: only when it is about one enrolment. @param array<string, mixed> $in @param list<Enrollment> $enrolments @return array<string, mixed> */
    private static function seat(array $in, array $enrolments): array
    {
        if (empty($in['room_id'])) {
            return [];
        }
        if (count($enrolments) !== 1) {
            throw new RuleViolation('seat_one_enrolment', __('Choose one enrolment to give it another seat.'));
        }

        return ['room_id' => $in['room_id'], 'slot_ids' => $in['slot_ids'] ?? []];
    }

    /** @return array{id: string, name: ?string, admission_no: ?string, reason: string, message: string} */
    private static function row(string $id, ?Student $s, string $reason, string $message): array
    {
        return ['id' => $id, 'name' => $s?->full_name, 'admission_no' => $s?->admission_no, 'reason' => $reason, 'message' => $message];
    }
}
