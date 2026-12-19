<?php

namespace App\Http\Controllers\Payroll;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Shared helpers of the payroll screens. Branch isolation comes from the BelongsToBranch scopes (a run / person / absence /
 * advance of another branch is a 404); writes name a concrete branch the user can access.
 */
abstract class PayrollController extends Controller
{
    protected function tenant(): CurrentTenant
    {
        return app(CurrentTenant::class);
    }

    protected function perPage(Request $request): int
    {
        return max(5, min(100, (int) $request->query('per_page', 25)));
    }

    /** @return array{data: list<mixed>, meta: array<string, int|null>} */
    protected function page(LengthAwarePaginator $p, callable $map): array
    {
        return [
            'data' => collect($p->items())->map($map)->values()->all(),
            'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(),
                'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()],
        ];
    }

    /** The branch a new record goes to: the requested one (must be accessible) or the current branch. */
    protected function targetBranch(Request $request, ?string $requested = null): Branch
    {
        $id = $requested ?: $this->tenant()->branchId();
        if ($id === null) {
            throw new RuleViolation('branch_required', __('Pick a branch first (top bar or the form).'));
        }
        abort_unless(in_array($id, $this->tenant()->accessibleBranchIds($request->user()), true), 404);
        $current = $this->tenant()->branchId();
        abort_if($current !== null && $current !== $id, 404);

        return Branch::query()->whereKey($id)->firstOrFail();
    }

    /** Branches the user may pick in payroll forms. @return list<array{value: string, label: string}> */
    protected function branchOptions(Request $request): array
    {
        $current = $this->tenant()->branchId();
        $ids = $current !== null ? [$current] : $this->tenant()->accessibleBranchIds($request->user());

        return Branch::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])->map(fn ($b) => ['value' => $b->id, 'label' => $b->name])->all();
    }

    /** Staff users of the institute (for linking a payroll profile). @return list<array{value: string, label: string}> */
    protected function staffUsers(): array
    {
        return User::query()->forCompany((string) $this->tenant()->companyId())->where('is_active', true)
            ->whereNotIn('id', DB::table('payroll_profiles')->where('company_id', $this->tenant()->companyId())->whereNotNull('user_id')->select('user_id'))
            ->orderBy('name')->limit(300)->get(['uuid', 'name'])->map(fn (User $u) => ['value' => $u->uuid, 'label' => $u->name])->all();
    }

    /** @return array<string, bool> */
    protected function can(Request $request): array
    {
        $u = $request->user();

        return ['manage' => $u->can('payroll.manage'), 'approve' => $u->can('payroll.approve'), 'pay' => $u->can('payroll.pay'), 'rules' => $u->can('payroll.rules.manage')];
    }
}
