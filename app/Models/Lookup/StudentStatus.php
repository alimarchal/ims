<?php

namespace App\Models\Lookup;

use App\Enums\StudentStatusCode;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Student status with a stable `code` (see App\Enums\StudentStatusCode for the system rows).
 *
 * Table `student_statuses`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class StudentStatus extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'student_statuses';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'label_en',
        'label_ur',
        'color',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort')->orderBy('label_en');
    }

    /** Id of the status with this code in the current company (one indexed probe). */
    public static function idFor(StudentStatusCode|string $code): ?string
    {
        return static::query()->where('code', $code instanceof StudentStatusCode ? $code->value : $code)->value('id');
    }
}
