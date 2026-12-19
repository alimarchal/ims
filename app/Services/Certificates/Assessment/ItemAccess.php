<?php

namespace App\Services\Certificates\Assessment;

use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Certificate\CertificateIssue;
use App\Models\User;
use App\Services\Enrollment\TeacherLinks;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which course runs a staff member may touch on the marks and attendance screens.
 * Company/branch isolation comes from the global scopes (an item is reached through its enrolment, which is branch scoped);
 * on top of that, users WITHOUT `marks.any_teacher` (teachers) only see runs where they are the teacher.
 */
final class ItemAccess
{
    /** Base query: items of the current company/branch, optionally limited to the user's own runs. @return Builder<EnrollmentItem> */
    public static function query(User $user): Builder
    {
        $q = EnrollmentItem::query()->whereHas('enrollment');

        if (! $user->can('marks.any_teacher')) {
            // lead (item teacher, else the enrolment's teacher) or co-teacher of the run
            $q->whereIn('enrollment_items.id', TeacherLinks::itemIds((int) $user->id));
        }

        return $q;
    }

    /** One item or 404 (foreign branch, foreign company and other teachers' runs all look the same). */
    public static function find(User $user, string $uuid): EnrollmentItem
    {
        return self::query($user)->whereKey($uuid)->firstOrFail();
    }

    public static function enrollmentHasValidCertificate(Enrollment|string $enrollment): bool
    {
        $id = $enrollment instanceof Enrollment ? $enrollment->id : $enrollment;

        return CertificateIssue::query()->where('enrollment_id', $id)->whereNull('revoked_at')->exists();
    }
}
