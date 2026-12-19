<?php

namespace App\Models\Academic;

use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks of one component for one course run (max_marks is a snapshot).
 *
 * Table `enrollment_marks`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class EnrollmentMark extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'enrollment_marks';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'enrollment_item_id',
        'component_id',
        'obtained',
        'max_marks',
    ];

    protected function casts(): array
    {
        return [
            'obtained' => 'decimal:2',
            'max_marks' => 'decimal:2',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(EnrollmentItem::class, 'enrollment_item_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(AssessmentComponent::class, 'component_id');
    }

    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}
