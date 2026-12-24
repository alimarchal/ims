<?php

namespace App\Models\Billing;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Proof of a payment (deposit slip, cheque photo, transfer screenshot) on the PRIVATE disk.
 *
 * Table `payment_attachments`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PaymentAttachment extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'payment_attachments';

    /** Mass-assignable whitelist. company_id/branch_id come from the payment; the uploader is set by the service. */
    protected $fillable = [
        'payment_id',
        'disk',
        'path',
        'original_name',
        'mime',
        'size_bytes',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
