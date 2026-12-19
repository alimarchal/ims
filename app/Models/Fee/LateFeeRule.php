<?php

namespace App\Models\Fee;

use App\Enums\DiscountType;
use App\Models\Branch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Effective-dated late fine rule (grace days, percent/flat, cap) per company or branch.
 *
 * Table `late_fee_rules`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class LateFeeRule extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'late_fee_rules';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'branch_id',
        'fee_type_id',
        'grace_days',
        'type',
        'value',
        'cap',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'grace_days' => 'integer',
            'type' => DiscountType::class,
            'value' => 'decimal:2',
            'cap' => 'decimal:2',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
