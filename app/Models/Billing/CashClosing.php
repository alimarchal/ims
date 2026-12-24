<?php

namespace App\Models\Billing;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * End-of-day cash close of one branch (owner: billing). The database refuses updates and deletes, except opening the day again once
 * (reopened_*): the row then stays as history and a new closing is a new row. active() = the closings that still count.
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
            'reopened_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<self> $q */
    public function scopeActive(Builder $q): void
    {
        $q->whereNull('reopened_at');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
