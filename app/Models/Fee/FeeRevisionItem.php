<?php

namespace App\Models\Fee;

use App\Models\Billing\InvoiceLine;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Preview/audit row: one affected invoice line, old -> new unit amount, selectable.
 *
 * Table `fee_revision_items`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class FeeRevisionItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'fee_revision_items';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'fee_revision_id',
        'invoice_line_id',
        'old_fee_rate_id',
        'old_unit_amount',
        'new_fee_rate_id',
        'new_unit_amount',
        'is_selected',
    ];

    protected function casts(): array
    {
        return [
            'old_unit_amount' => 'decimal:2',
            'new_unit_amount' => 'decimal:2',
            'is_selected' => 'boolean',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(FeeRevision::class, 'fee_revision_id');
    }

    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class);
    }

    public function oldRate(): BelongsTo
    {
        return $this->belongsTo(FeeRate::class, 'old_fee_rate_id');
    }

    public function newRate(): BelongsTo
    {
        return $this->belongsTo(FeeRate::class, 'new_fee_rate_id');
    }
}
