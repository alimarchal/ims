<?php

namespace App\Services\Lifecycle;

use App\Models\Academic\Enrollment;
use App\Models\Lifecycle\LifecycleEvent;
use App\Models\Lookup\StudentStatus;
use App\Models\Student\Student;
use App\Models\Student\StudentStatusHistory;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Writes the lifecycle history (table lifecycle_events) and keeps the STUDENT status in step with the enrolments.
 *
 *  - Every student status change, wherever it happens (admission, "Change status", a lifecycle action), creates a
 *    student_status_history row; LifecycleServiceProvider mirrors that row here with from/to, branch, reason and who.
 *  - syncStudent() derives the student status from all enrolments (any branch): active > frozen > inactive > completed >
 *    dropped > transferred. Only system statuses are moved automatically; a hand-set status such as expelled is kept.
 */
final class LifecycleRecorder
{
    /** Student statuses the enrolments may overwrite. */
    public const SYNCABLE = ['applicant', 'active', 'frozen', 'inactive', 'completed', 'dropped', 'transferred'];

    /** Enrolment status -> student status, in priority order. */
    private const PRIORITY = ['active', 'frozen', 'inactive', 'completed', 'dropped', 'transferred'];

    /** From-status hint for the next mirrored history row (set by syncStudent, consumed by mirror()). */
    private static ?string $fromHint = null;

    private static bool $hinted = false;

    /** True while LifecycleService writes an enrolment status itself (the model hook must not log it a second time). */
    public static bool $quiet = false;

    /** @var array<string, ?string> student id => status code before its last status_id update (set by the model hook) */
    public static array $previous = [];

    public function __construct(private readonly CurrentTenant $tenant) {}

    /** Enrolment-level row. */
    public function enrollmentEvent(Enrollment $e, string $event, ?string $from, ?string $to, string $effectiveOn, ?string $reason, array $meta = [], ?int $actorId = null): LifecycleEvent
    {
        $row = new LifecycleEvent([
            'student_id' => $e->student_id,
            'enrollment_id' => $e->id,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'effective_on' => $effectiveOn,
            'reason' => $reason !== null ? mb_substr($reason, 0, 255) : null,
            'meta' => (object) $meta,
        ]);
        $row->company_id = $e->company_id;
        $row->branch_id = $e->branch_id;
        $row->created_by = $actorId ?? $this->tenant->user()?->id;
        $row->save();

        return $row;
    }

    /**
     * Re-derive the student's status from the enrolments. Returns the new status code when it changed, else null.
     * Runs inside the caller's transaction (locks the student row).
     */
    public function syncStudent(string $studentId, ?string $reason, ?int $actorId = null): ?string
    {
        /** @var Student $student */
        $student = Student::allBranches()->withTrashed()->whereKey($studentId)->lockForUpdate()->firstOrFail();
        $current = DB::table('student_statuses')->where('id', $student->status_id)->value('code');

        if ($current !== null && ! in_array($current, self::SYNCABLE, true)) {
            return null;
        }

        $codes = Enrollment::allBranches()->where('student_id', $studentId)->distinct()->pluck('status')
            ->map(fn ($s) => $s instanceof \BackedEnum ? $s->value : (string) $s)->all();
        $target = null;
        foreach (self::PRIORITY as $code) {
            if (in_array($code, $codes, true)) {
                $target = $code;
                break;
            }
        }

        if ($target === null || $target === $current) {
            return null;
        }

        $statusId = StudentStatus::idFor($target);
        if ($statusId === null) {
            return null;
        }

        $student->status_id = $statusId;
        $student->save();

        self::$fromHint = $current;
        self::$hinted = true;
        try {
            $h = new StudentStatusHistory(['student_id' => $student->id, 'status_id' => $statusId, 'reason' => $reason !== null ? mb_substr($reason, 0, 255) : null]);
            $h->company_id = $student->company_id;
            $h->changed_by = $actorId ?? $this->tenant->user()?->id;
            $h->save();
        } finally {
            self::$fromHint = null;
            self::$hinted = false;
        }

        return $target;
    }

    /** Copy a new student_status_history row into lifecycle_events (called from the model's `created` hook). */
    public function mirror(StudentStatusHistory $h): void
    {
        $to = DB::table('student_statuses')->where('id', $h->status_id)->value('code');

        if (self::$hinted) {
            $from = self::$fromHint;
        } elseif (array_key_exists($h->student_id, self::$previous)) {
            $from = self::$previous[$h->student_id];
        } else {
            $prev = DB::table('student_status_history as h')->join('student_statuses as s', 's.id', '=', 'h.status_id')
                ->where('h.student_id', $h->student_id)->where('h.id', '<>', $h->id)
                ->orderByDesc('h.changed_at')->orderByDesc('h.id')->value('s.code');
            $from = $prev;
        }

        $row = new LifecycleEvent([
            'student_id' => $h->student_id,
            'enrollment_id' => null,
            'event' => self::studentEvent($from, $to),
            'from_status' => $from,
            'to_status' => $to,
            'effective_on' => CarbonImmutable::now()->toDateString(),
            'reason' => $h->reason,
            'meta' => (object) [],
        ]);
        $row->company_id = $h->company_id;
        $row->branch_id = DB::table('students')->where('id', $h->student_id)->value('branch_id');
        $row->created_by = $h->changed_by;
        $row->save();
        unset(self::$previous[$h->student_id]);
    }

    public static function studentEvent(?string $from, ?string $to): string
    {
        return match (true) {
            $from === null => 'admitted',
            $to === 'active' && in_array($from, ['frozen', 'inactive'], true) => 'rejoined',
            $to === 'active' && in_array($from, ['completed', 'dropped', 'expelled'], true) => 'readmitted',
            $to === 'completed' => 'graduated',
            in_array($to, ['frozen', 'inactive', 'dropped', 'transferred'], true) => (string) $to,
            default => 'status_changed',
        };
    }
}
