<?php

namespace App\Http\Controllers\Catalog;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;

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

    /**
     * Master data is never deleted, only switched off: inactive rows leave every picker, price list and report while history keeps
     * its names. `is_active` true = back in use.
     */
    protected function setActive(Request $request, Model $model, string $event, AuditLogger $audit): RedirectResponse
    {
        $active = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];

        if ((bool) $model->getAttribute('is_active') !== $active) {
            $model->forceFill(['is_active' => $active])->save();
            $audit->log($event.($active ? '.activated' : '.deactivated'), $model, ['is_active' => $active]);
        }
        $name = (string) ($model->getAttribute('name') ?? $model->getAttribute('label'));

        return back()->with('success', $active ? __(':name is active again.', ['name' => $name]) : __(':name is now inactive. Old records keep showing it.', ['name' => $name]));
    }

    /** `filter[status]` = active (default) | inactive | all. */
    protected function statusFilter(): AllowedFilter
    {
        return AllowedFilter::callback('status', fn ($q, $v) => match ($v) {
            'all' => $q,
            'inactive' => $q->where('is_active', false),
            default => $q->where('is_active', true),
        })->default('active');
    }
}
