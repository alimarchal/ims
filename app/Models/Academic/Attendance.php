<?php

namespace App\Models\Academic;

use App\Enums\AttendanceStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Attendance of one course run on one date.
 *
 * Table `attendance`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Attendance extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'attendance';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'enrollment_item_id',
        'date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'status' => AttendanceStatus::class,
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(EnrollmentItem::class, 'enrollment_item_id');
    }

    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
