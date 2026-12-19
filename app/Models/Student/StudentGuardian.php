<?php

namespace App\Models\Student;

use App\Enums\GuardianRelationship;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot student <-> guardian with the relationship and primary / emergency flags.
 *
 * Table `student_guardians`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class StudentGuardian extends Pivot
{
    use BelongsToCompany, HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'student_guardians';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'student_id',
        'guardian_id',
        'relationship',
        'is_primary',
        'is_emergency',
    ];

    protected function casts(): array
    {
        return [
            'relationship' => GuardianRelationship::class,
            'is_primary' => 'boolean',
            'is_emergency' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
