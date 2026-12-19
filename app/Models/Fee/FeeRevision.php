<?php

namespace App\Models\Fee;

use App\Enums\FeeRevisionScope;
use App\Enums\FeeRevisionStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fee revision wizard header (preview -> apply atomically -> reversible).
 *
 * Table `fee_revisions`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class FeeRevision extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'fee_revisions';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'title',
        'reason',
        'effective_from',
        'apply_to',
        'honour_price_lock',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'apply_to' => FeeRevisionScope::class,
            'honour_price_lock' => 'boolean',
            'status' => FeeRevisionStatus::class,
            'applied_at' => 'immutable_datetime',
            'reversed_at' => 'immutable_datetime',
        ];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(FeeRevisionRate::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeeRevisionItem::class);
    }

    public function createdRates(): HasMany
    {
        return $this->hasMany(FeeRate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
