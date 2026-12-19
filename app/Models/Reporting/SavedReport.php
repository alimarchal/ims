<?php

namespace App\Models\Reporting;

use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A custom report made in Overview > Custom reports: name + whitelisted definition (Services\Reporting\Builder\ReportBuilder).
 * Private to its author unless `shared`; a branch report is visible only to users of that branch. Running it always uses the
 * VIEWER's branch scope, so sharing never widens what anyone can see.
 *
 * Table `saved_reports`. uuid primary key (v7, app generated).
 */
class SavedReport extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'saved_reports';

    protected $fillable = ['name', 'source', 'definition', 'shared', 'branch_id'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'shared' => 'boolean'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Reports this user may open: own + shared ones of the user's branches (or institute-wide). @param list<string> $branchIds */
    public function scopeVisibleTo(Builder $q, User $user, array $branchIds): Builder
    {
        return $q->where(fn ($w) => $w->where('created_by', $user->id)
            ->orWhere(fn ($s) => $s->where('shared', true)->where(fn ($b) => $b->whereNull('branch_id')->orWhereIn('branch_id', $branchIds))));
    }

    public function editableBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id || ($this->shared && $user->can('branches.view_all'));
    }
}
