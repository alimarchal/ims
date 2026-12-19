<?php

namespace App\Http\Controllers\Catalog;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Shared helpers of the catalog / calendar / fees controllers. */
abstract class CatalogController extends Controller
{
    protected function tenant(): CurrentTenant
    {
        return app(CurrentTenant::class);
    }

    protected function companyId(): string
    {
        return $this->tenant()->companyId() ?? abort(403, __('No institute selected.'));
    }

    protected function perPage(Request $request, int $default = 25): int
    {
        return max(5, min(100, (int) $request->query('per_page', $default)));
    }

    /** A concrete branch is needed to create rooms / slots (they belong to one branch). */
    protected function requireBranch(): string
    {
        return $this->tenant()->branchId() ?? throw new RuleViolation('branch_required', __('Choose a branch in the top bar first: rooms and time slots belong to one branch.'));
    }

    /** Company-wide changes (branch NULL) need head office rights; a branch change needs access to that branch. */
    protected function authorizeScope(Request $request, ?string $branchId): void
    {
        $user = $request->user();

        if ($branchId === null) {
            abort_unless($user->can('branches.view_all'), 403, __('Only head office can change settings of all branches. Choose your branch.'));

            return;
        }

        abort_unless(in_array($branchId, $this->tenant()->accessibleBranchIds($user), true), 403, __('You cannot change another branch.'));
    }

    /** @return array{data: list<mixed>, meta: array<string, int|null>} */
    protected function page(LengthAwarePaginator $p, callable $map): array
    {
        return [
            'data' => collect($p->items())->map($map)->values()->all(),
            'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()],
        ];
    }

    /** Delete a row; a foreign-key violation (row still referenced) becomes the "in use" modal instead of a 500. */
    protected function deleteOrExplain(Model $model, string $reason, string $message): void
    {
        try {
            DB::transaction(fn () => $model->delete()); // own (savepoint) transaction: a failed statement must not poison an outer one
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23503') {
                throw new RuleViolation($reason, $message);
            }
            throw $e;
        }
    }
}
