<?php

namespace App\Services\Enrollment;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Many-to-many students <-> teachers. A teacher "teaches" a course run when they are its lead (enrollment_items.teacher_id, else
 * the enrolment's teacher) or one of its co-teachers (enrollment_item_teachers). The view `enrollment_item_teacher_links` holds
 * every pair; every teacher scope (student list, schedules, marks, dashboard, teacher reports) goes through here.
 */
final class TeacherLinks
{
    /** Sub-select of the enrollment_items ids a teacher is attached to (current company). */
    public static function itemIds(int $teacherId, ?string $companyId = null): Builder
    {
        $companyId ??= app(CurrentTenant::class)->companyId();

        return DB::table('enrollment_item_teacher_links')->select('enrollment_item_id')
            ->where('company_id', $companyId)->where('teacher_id', $teacherId);
    }

    /** Sub-select of the enrolment ids with at least one run of the teacher (or the teacher as the enrolment's default). */
    public static function enrollmentIds(int $teacherId, ?string $companyId = null): Builder
    {
        $companyId ??= app(CurrentTenant::class)->companyId();

        return DB::table('enrollment_items')->select('enrollment_id')->where('company_id', $companyId)
            ->whereIn('id', self::itemIds($teacherId, $companyId))
            ->union(DB::table('enrollments')->select('id')->where('company_id', $companyId)->where('teacher_id', $teacherId));
    }
}
