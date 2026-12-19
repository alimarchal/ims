<?php

namespace App\Models\Student;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Father / mother / husband ... of one or more students.
 *
 * Table `guardians`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Guardian extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'guardians';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'name',
        'cnic',
        'occupation',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardians')->using(StudentGuardian::class)
            ->withPivot(['id', 'company_id', 'relationship', 'is_primary', 'is_emergency'])->withTimestamps();
    }

    public function contactPoints(): HasMany
    {
        return $this->hasMany(ContactPoint::class);
    }
}
