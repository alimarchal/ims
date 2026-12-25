<?php

namespace App\Models\Fee;

use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Effective-dated amount of a fee head for a key (course | program | global) x pace (NULL = any) x branch (NULL = all).
 * Non-overlapping per key (DB EXCLUDE). Never edit amount in place: close (effective_to) and add a new row. Resolve with
 * App\Services\Fees\FeeRateResolver.
 *
 * Table `fee_rates`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class FeeRate extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'fee_rates';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'fee_type_id',
        'course_id',
        'program_id',
        'pace_plan_id',
        'branch_id',
        'amount',
        'effective_from',
        'effective_to',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
        ];
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function pacePlan(): BelongsTo
    {
        return $this->belongsTo(PacePlan::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(FeeRevision::class, 'fee_revision_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Rates whose fee type, course, programme and pace plan are all still in use (deactivated master data keeps its old rates as history). */
    public function scopeForActiveItems(Builder $query): Builder
    {
        $on = fn (string $model) => $model::query()->where('is_active', true)->select('id');
        $orNull = fn (string $column, string $model) => fn (Builder $q) => $q->whereNull($column)->orWhereIn($column, $on($model));

        return $query->whereIn('fee_type_id', $on(FeeType::class))
            ->where($orNull('course_id', Course::class))
            ->where($orNull('program_id', Program::class))
            ->where($orNull('pace_plan_id', PacePlan::class));
    }

    /** Rows in force on a date. */
    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query->where('effective_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date));
    }
}
