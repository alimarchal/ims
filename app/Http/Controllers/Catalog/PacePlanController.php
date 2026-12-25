<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\PacePlanRequest;
use App\Models\Academic\PacePlan;
use App\Services\Audit\AuditLogger;
use App\Support\Database\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class PacePlanController extends CatalogController
{
    public function index(Request $request): Response
    {
        return Inertia::render('Catalog/PacePlans/Index', [
            'plans' => QueryBuilder::for(PacePlan::query()->withCount('enrollments'))
                ->allowedFilters([
                    AllowedFilter::callback('q', fn ($q, $v) => $q->where(fn ($w) => $w->where('name', Sql::ilike(), '%'.$v.'%')->orWhere('code', Sql::ilike(), '%'.$v.'%')->orWhere('name_ur', Sql::ilike(), '%'.$v.'%'))),
                    $this->statusFilter(),
                ])
                ->orderBy('sort')->orderBy('hours_per_day')
                ->get(['id', 'code', 'name', 'name_ur', 'hours_per_day', 'sort', 'is_active'])
                ->map(fn (PacePlan $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'name_ur' => $p->name_ur, 'hours_per_day' => (string) $p->hours_per_day,
                    'sort' => $p->sort, 'is_active' => $p->is_active, 'enrollments_count' => $p->enrollments_count]),
            'counts' => ['active' => PacePlan::query()->where('is_active', true)->count(), 'inactive' => PacePlan::query()->where('is_active', false)->count()],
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

    public function status(Request $request, PacePlan $pacePlan, AuditLogger $audit): RedirectResponse
    {
        return $this->setActive($request, $pacePlan, 'pace_plan', $audit);
    }
}
