<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(CurrentTenant::class);
        $branchId = $tenant->branchId();

        if ($branchId === null) {
            // a user with no usable branch (and no branches.view_all) sees no branch-level row at all, not every branch's
            if ($tenant->isBranchLocked()) {
                $builder->whereRaw('1 = 0');
            }

            return; // null branch = "all branches" (only reachable with branches.view_all, see ResolveTenant)
        }

        $column = $model->qualifyColumn('branch_id');

        if (property_exists($model, 'branchOptional') && $model->branchOptional) {
            $builder->where(fn (Builder $q) => $q->where($column, $branchId)->orWhereNull($column));

            return;
        }

        $builder->where($column, $branchId);
    }
}
