<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\PacePlanRequest;
use App\Models\Academic\PacePlan;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PacePlanController extends CatalogController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Catalog/PacePlans/Index', [
            'plans' => PacePlan::query()->orderBy('sort')->orderBy('hours_per_day')->withCount('enrollments')
                ->get(['id', 'code', 'name', 'name_ur', 'hours_per_day', 'sort', 'is_active'])
                ->map(fn (PacePlan $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'name_ur' => $p->name_ur, 'hours_per_day' => (string) $p->hours_per_day,
                    'sort' => $p->sort, 'is_active' => $p->is_active, 'enrollments_count' => $p->enrollments_count]),
            'can' => ['manage' => $request->user()->can('catalog.manage')],
        ]);
    }

    public function store(PacePlanRequest $request, AuditLogger $audit): RedirectResponse
    {
        $plan = new PacePlan;
        $plan->fill($request->validated() + ['sort' => 0, 'is_active' => true])->save();
        $audit->log('pace_plan.created', $plan, $request->validated());

        return back()->with('success', __('Pace plan added.'));
    }

    public function update(PacePlanRequest $request, PacePlan $pacePlan, AuditLogger $audit): RedirectResponse
    {
        $old = $pacePlan->only(['code', 'name', 'hours_per_day', 'is_active']);
        $pacePlan->fill($request->validated())->save();
        $audit->log('pace_plan.updated', $pacePlan, ['old' => $old, 'new' => $request->validated()]);

        return back()->with('success', __('Pace plan saved.'));
    }

    public function destroy(PacePlan $pacePlan, AuditLogger $audit): RedirectResponse
    {
        try {
            $pacePlan->delete();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23503') {
                $this->inUse('pace_plan_in_use', __('This pace plan is used by enrolments or fee rates. Deactivate it instead.'));
            }
            throw $e;
        }
        $audit->log('pace_plan.deleted', $pacePlan, ['code' => $pacePlan->code]);

        return back()->with('success', __('Pace plan deleted.'));
    }
}
