<?php

namespace App\Http\Controllers\Crm;

use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\User;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/** Small helpers shared by the CRM controllers. */
trait CrmSupport
{
    /** @return list<string> */
    protected function accessibleBranches(Request $request): array
    {
        return app(CurrentTenant::class)->accessibleBranchIds($request->user());
    }

    /** @return array{current_page: int, last_page: int, per_page: int, total: int, from: ?int, to: ?int} */
    protected function meta(LengthAwarePaginator $p): array
    {
        return ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()];
    }

    protected function perPage(Request $request): int
    {
        return max(10, min(100, (int) $request->query('per_page', 25)));
    }

    /** Branches the user may pick when "all branches" is selected (empty otherwise: the current branch is used). */
    protected function branchChoices(Request $request): array
    {
        if (app(CurrentTenant::class)->branchId() !== null) {
            return [];
        }

        return Branch::query()->whereIn('id', $this->accessibleBranches($request))->orderBy('name')->get(['id', 'name', 'code'])->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->all();
    }

    /** Staff who can take work of the branch (current branch, or every branch of the company). @return list<array{id: int, name: string}> */
    protected function staff(string $permission, ?string $branchId = null): array
    {
        $tenant = app(CurrentTenant::class);

        return app(Notifier::class)->recipients($permission, (string) $tenant->companyId(), $branchId ?? $tenant->branchId())
            ->sortBy('name')->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all();
    }

    /** @return list<array{id: string, name: string, name_ur: ?string}> */
    protected function programs(): array
    {
        return Program::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_ur'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'name_ur' => $p->name_ur])->all();
    }
}
