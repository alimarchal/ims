<?php

namespace App\Models\Academic;

use App\Enums\AssessmentComponentCode;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Marks component (theory, practical, viva, assignment, attendance, other).
 *
 * Table `assessment_components`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class AssessmentComponent extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'assessment_components';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'name_ur',
        'max_marks',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'code' => AssessmentComponentCode::class,
            'max_marks' => 'decimal:2',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
