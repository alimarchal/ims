<?php

namespace App\Models\Fee;

use App\Enums\FeeKind;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fee kind a discount scheme applies to.
 *
 * Table `discount_scheme_fee_kinds`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class DiscountSchemeFeeKind extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'discount_scheme_fee_kinds';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'discount_scheme_id',
        'fee_kind',
    ];

    protected function casts(): array
    {
        return [
            'fee_kind' => FeeKind::class,
        ];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(DiscountScheme::class, 'discount_scheme_id');
    }
}
