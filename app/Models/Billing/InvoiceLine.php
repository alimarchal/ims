<?php

namespace App\Models\Billing;

use App\Models\Academic\EnrollmentItem;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Fee\EnrollmentDiscount;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invoice line; unit_amount is a snapshot of the rate (fee_rate_id); amount is generated. Frozen once the invoice is paid/void.
 *
 * Table `invoice_lines`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class InvoiceLine extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'invoice_lines';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'fee_type_id',
        'enrollment_item_id',
        'enrollment_discount_id',
        'fee_rate_id',
        'description',
        'qty',
        'unit_amount',
        'discount_amount',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'sort' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function enrollmentItem(): BelongsTo
    {
        return $this->belongsTo(EnrollmentItem::class);
    }

    public function enrollmentDiscount(): BelongsTo
    {
        return $this->belongsTo(EnrollmentDiscount::class);
    }

    public function feeRate(): BelongsTo
    {
        return $this->belongsTo(FeeRate::class);
    }
}
