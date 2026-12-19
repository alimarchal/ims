<?php

namespace App\Models\Fee;

use App\Enums\FeeKind;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fee head (registration, tuition, diploma, exam, material, fine, other).
 *
 * Table `fee_types`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class FeeType extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'fee_types';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'name_ur',
        'kind',
        'income_account_role',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kind' => FeeKind::class,
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(FeeRate::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort');
    }
}
