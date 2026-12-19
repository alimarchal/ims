<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\DiscountType;
use App\Enums\FeeKind;
use App\Http\Requests\Catalog\FeeTypeRequest;
use App\Http\Requests\Catalog\LateFeeRuleRequest;
use App\Models\Branch;
use App\Models\Fee\FeeType;
use App\Models\Fee\LateFeeRule;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\FeeRateService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Fee types (heads of income) and the effective-dated late-fee rules. */
class FeeTypeController extends CatalogController
{
    public function index(Request $request): Response
    {
        $today = today()->toDateString();
        $user = $request->user();

        return Inertia::render('Catalog/Fees/Types', [
            'types' => FeeType::query()->active()->get()->merge(FeeType::query()->where('is_active', false)->get())
                ->map(fn (FeeType $t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'name_ur' => $t->name_ur, 'kind' => $t->kind->value,
                    'income_account_role' => $t->income_account_role, 'sort' => $t->sort, 'is_active' => $t->is_active])->values(),
            'late_rules' => LateFeeRule::query()->with(['feeType:id,name', 'branch:id,name,code'])->orderByDesc('effective_from')->get()
                ->map(fn (LateFeeRule $r) => ['id' => $r->id, 'fee_type' => $r->feeType?->name, 'fee_type_id' => $r->fee_type_id, 'branch' => $r->branch?->only(['id', 'name', 'code']),
                    'grace_days' => $r->grace_days, 'type' => $r->type->value, 'value' => (string) $r->value, 'cap' => $r->cap === null ? null : (string) $r->cap,
                    'effective_from' => $r->effective_from->toDateString(), 'effective_to' => $r->effective_to?->toDateString(),
                    'status' => $r->effective_from->toDateString() > $today ? 'scheduled' : ($r->effective_to !== null && $r->effective_to->toDateString() < $today ? 'past' : 'current')]),
            'kinds' => FeeKind::values(),
            'discount_types' => DiscountType::values(),
            'branches' => Branch::query()->whereIn('id', $this->tenant()->accessibleBranchIds($user))->orderBy('name')->get(['id', 'name', 'code']),
            'can' => ['manage' => $user->can('fees.rates.manage'), 'all_branches' => $user->can('branches.view_all')],
        ]);
    }

    public function store(FeeTypeRequest $request, AuditLogger $audit): RedirectResponse
    {
        $type = new FeeType;
        $type->fill($request->validated() + ['sort' => 0, 'is_active' => true])->save();
        $audit->log('fee_type.created', $type, $request->validated());

        return back()->with('success', __('Fee type :name added.', ['name' => $type->name]));
    }

    public function update(FeeTypeRequest $request, FeeType $feeType, AuditLogger $audit): RedirectResponse
    {
        $old = $feeType->only(['code', 'name', 'kind', 'income_account_role', 'is_active']);
        $feeType->fill($request->validated())->save();
        $audit->log('fee_type.updated', $feeType, ['old' => $old, 'new' => $request->validated()]);

        return back()->with('success', __('Fee type saved.'));
    }

    public function destroy(FeeType $feeType, AuditLogger $audit): RedirectResponse
    {
        try {
            $feeType->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23503') {
                $this->inUse('fee_type_in_use', __('This fee type has rates or invoice lines. Deactivate it instead.'));
            }
            throw $e;
        }
        $audit->log('fee_type.deleted', $feeType, ['code' => $feeType->code]);

        return back()->with('success', __('Fee type deleted.'));
    }

    public function storeLateRule(LateFeeRuleRequest $request, FeeRateService $service): RedirectResponse
    {
        $data = $request->validated();
        $this->authorizeScope($request, $data['branch_id'] ?? null);
        $service->addLateFeeRule($data, $request->user());

        return back()->with('success', __('Late-fee rule saved. The previous rule ends the day before.'));
    }
}
