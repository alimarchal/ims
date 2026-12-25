<?php

namespace App\Models\Lookup;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Mobile network (Jazz, Zong, Telenor, Ufone, SCOM, other).
 *
 * Table `phone_networks`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PhoneNetwork extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'phone_networks';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'code',
        'name',
        'name_ur',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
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
        return $query->orderBy('sort')->orderBy('name');
    }
}
