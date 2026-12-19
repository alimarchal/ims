<?php

namespace App\Models\Billing;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * End-of-day cash close of one branch (owner: billing). Final: the database refuses updates and deletes.
 * expected_cash is the snapshot of the system cash total at closing; difference is generated (counted - expected).
 *
 * Table `cash_closings`.
 */
class CashClosing extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    protected $table = 'cash_closings';

    protected $fillable = ['business_date', 'expected_cash', 'counted_cash', 'note'];

    protected function casts(): array
    {
        return [
            'business_date' => 'immutable_date',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
