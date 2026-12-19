<?php

namespace App\Services\Certificates\Assessment;

use App\Models\Academic\EnrollmentItem;

/** Marks of an enrolment are frozen while a valid certificate exists for it. */
final class AccessLock
{
    public static function locked(EnrollmentItem $item): bool
    {
        return ItemAccess::enrollmentHasValidCertificate($item->enrollment_id);
    }
}
