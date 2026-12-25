<?php

namespace App\Services\Students;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Row-level access rules on top of the tenant scopes (company + current branch):
 *  - a TEACHER (role `teacher` without any office role) only sees students enrolled with them: enrolment teacher or the teacher
 *    of one of the enrolment's course runs;
 *  - archived (soft-deleted) students are visible only to holders of `students.delete`.
 */
final class StudentAccess
{
    /** Roles that see every student of their branch(es) even when the user is also a teacher. */
    private const OFFICE_ROLES = ['owner', 'super_admin', 'head_office_admin', 'branch_manager', 'receptionist', 'accountant', 'certificate_officer', 'viewer'];

    public static function teacherOnly(?User $user): bool
    {
        return $user !== null && $user->hasRole('teacher') && ! $user->hasAnyRole(self::OFFICE_ROLES);
    }

    /** Apply the teacher restriction to a Student query. */
    public static function scope(Builder $query, ?User $user): Builder
    {
        if (! self::teacherOnly($user)) {
            return $query;
        }

        $teacherId = (int) $user->id;

        return $query->whereExists(function (QueryBuilder $q) use ($teacherId): void {
            $q->selectRaw('1')->from('enrollments as e')
                ->whereColumn('e.student_id', 'students.id')
                ->whereColumn('e.company_id', 'students.company_id')
                ->where(function (QueryBuilder $w) use ($teacherId): void {
                    // lead or co-teacher of any run (enrollment_item_teacher_links), or the enrolment's default teacher
                    $w->where('e.teacher_id', $teacherId)
                        ->orWhereExists(fn (QueryBuilder $i) => $i->selectRaw('1')->from('enrollment_item_teacher_links as l')
                            ->join('enrollment_items as ei', 'ei.id', '=', 'l.enrollment_item_id')
                            ->whereColumn('ei.enrollment_id', 'e.id')->whereColumn('l.company_id', 'e.company_id')
                            ->where('l.teacher_id', $teacherId));
                });
        });
    }

    /** Find a student the user may see (404 otherwise). `$withTrashed` only for users who may archive/restore. */
    public static function find(string $uuid, ?User $user, bool $withTrashed = false): Student
    {
        $query = Student::query();

        if ($withTrashed && $user?->can('students.delete')) {
            $query->withTrashed();
        }

        return self::scope($query, $user)->whereKey($uuid)->firstOrFail();
    }

    /**
     * Every student of the institute, for looking up the student of an enrolment, invoice or receipt that the current branch owns: the
     * student may have moved to another branch or been archived since. Use it only as a filter on (or for the name of) such a document.
     */
    public static function ofDocuments(): Builder
    {
        return Student::allBranches()->withTrashed();
    }

    /**
     * The student whose fees the current branch handles: its own student, or one who left but has invoices or receipts here (those stay
     * with the branch that issued them). Everybody else is a 404. Gives the right to these documents only, not to profile or contacts.
     */
    public static function billed(string $uuid): Student
    {
        return Student::query()->find($uuid) ?? self::ofDocuments()->whereKey($uuid)
            ->where(fn (Builder $q) => $q->whereIn('id', Invoice::query()->select('student_id'))->orWhereIn('id', Payment::query()->select('student_id')))
            ->firstOrFail();
    }

    /** Mobile number of a student of the current branch (archived ones too); null for a student who moved to another branch. */
    public static function phone(string $uuid): ?string
    {
        return self::phones([$uuid])[$uuid] ?? null;
    }

    /** @param iterable<string> $uuids @return array<string, string> student id => primary mobile, see phone() */
    public static function phones(iterable $uuids): array
    {
        return ContactPoint::query()->whereIn('student_id', Student::withTrashed()->select('id')->whereIn('id', $uuids))->where('kind', 'mobile')->where('is_active', true)
            ->orderBy('is_primary')->pluck('value', 'student_id')->all(); // the primary one comes last and wins
    }

    /** Refuse an action that needs the student's contacts when they belong to another branch now. */
    public static function assertHere(Student $student): void
    {
        if (! Student::query()->whereKey($student->id)->exists()) {
            throw new RuleViolation('student_elsewhere', self::left($student));
        }
    }

    /** Why the profile does not open, for a student who has documents in the current branch; null for anybody else. */
    public static function leftMessage(string $uuid, User $user): ?string
    {
        $student = self::scope(self::ofDocuments(), $user)->whereKey($uuid)
            ->where(fn (Builder $q) => $q->whereIn('id', Enrollment::query()->select('student_id'))->orWhereIn('id', Invoice::query()->select('student_id'))
                ->orWhereIn('id', Payment::query()->select('student_id')))->first();

        return $student === null || Student::query()->whereKey($uuid)->exists() ? null : self::left($student);
    }

    private static function left(Student $student): string
    {
        return $student->trashed()
            ? __(':name is archived. Restore the student first.', ['name' => $student->full_name])
            : __(':name is now in another branch. That branch keeps the profile and the contact numbers.', ['name' => $student->full_name]);
    }
}
