<?php

namespace App\Models\Fee;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rate change inside a revision: previous rate -> new amount (new_rate_id set on apply).
 *
 * Table `fee_revision_rates`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class FeeRevisionRate extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'fee_revision_rates';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'fee_revision_id',
        'previous_rate_id',
        'new_amount',
    ];

    protected function casts(): array
    {
        return [
            'new_amount' => 'decimal:2',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(FeeRevision::class, 'fee_revision_id');
    }

    public function previousRate(): BelongsTo
    {
        return $this->belongsTo(FeeRate::class, 'previous_rate_id');
    }

    public function newRate(): BelongsTo
    {
        return $this->belongsTo(FeeRate::class, 'new_rate_id');
    }
}
