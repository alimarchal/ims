<?php

namespace App\Services\Students;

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
}
