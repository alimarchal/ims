<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\FeeRateRequest;
use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;
use App\Services\Catalog\FeeRateService;
use App\Services\Catalog\RateKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Rate cards: one card per fee x course|program|global x pace x branch with its past / current / scheduled timeline. */
class FeeRateController extends CatalogController
{
    private const PER_PAGE = 10;

    public function index(Request $request): Response
    {
        $filters = array_filter((array) $request->query('filter', []), 'is_string');
        foreach (['pace' => 'any', 'branch' => 'all', 'fee_type' => ''] as $key => $word) { // an id or that word; anything else in the address is ignored
            if (isset($filters[$key]) && $filters[$key] !== $word && ! Str::isUuid($filters[$key])) {
                unset($filters[$key]);
            }
        }
        $today = today()->toDateString();
        $user = $request->user();

        $keys = DB::table('fee_rates as r')->forCompany()
            ->leftJoin('courses as c', 'c.id', '=', 'r.course_id')
            ->leftJoin('programs as p', 'p.id', '=', 'r.program_id')
            ->join('fee_types as t', 't.id', '=', 'r.fee_type_id')
            ->leftJoin('pace_plans as pp', 'pp.id', '=', 'r.pace_plan_id')
            // deactivated fee types, courses, programmes and paces keep their old rates, shown only on request
            ->when(($filters['status'] ?? 'active') !== 'all', fn ($q) => $q->whereRaw(
                '(t.is_active and coalesce(c.is_active, true) and coalesce(p.is_active, true) and coalesce(pp.is_active, true)) = ?', [($filters['status'] ?? 'active') !== 'inactive']))
            ->when($filters['pace'] ?? null, fn ($q, $v) => $v === 'any' ? $q->whereNull('r.pace_plan_id') : $q->where('r.pace_plan_id', $v))
            ->when($filters['branch'] ?? null, fn ($q, $v) => $v === 'all' ? $q->whereNull('r.branch_id') : $q->where('r.branch_id', $v))
            ->when($filters['scheduled'] ?? null, fn ($q) => $q->whereExists(fn ($w) => $w->selectRaw('1')->from('fee_rates as n')->whereColumn('n.company_id', 'r.company_id')
                ->whereColumn('n.fee_type_id', 'r.fee_type_id')->whereRaw('n.course_id is not distinct from r.course_id and n.program_id is not distinct from r.program_id
                    and n.pace_plan_id is not distinct from r.pace_plan_id and n.branch_id is not distinct from r.branch_id')->where('n.effective_from', '>', $today)))
            ->when($filters['fee_type'] ?? null, fn ($q, $v) => $q->where('r.fee_type_id', $v))
            ->when($filters['target'] ?? null, fn ($q, $v) => match ($v) {
                'course' => $q->whereNotNull('r.course_id'),
                'program' => $q->whereNotNull('r.program_id'),
                'global' => $q->whereNull('r.course_id')->whereNull('r.program_id'),
                default => $q,
            })
            ->when(trim((string) ($filters['q'] ?? '')) !== '', fn ($q) => $q->where(fn ($w) => $w->where('c.name', 'ilike', '%'.trim($filters['q']).'%')
                ->orWhere('p.name', 'ilike', '%'.trim($filters['q']).'%')->orWhere('t.name', 'ilike', '%'.trim($filters['q']).'%')))
            ->groupBy('r.fee_type_id', 'r.course_id', 'r.program_id', 'r.pace_plan_id', 'r.branch_id', 't.sort', 'c.name', 'p.name')
            ->orderBy('t.sort')->orderByRaw("coalesce(c.name, p.name, '') asc")->orderBy('r.pace_plan_id')->orderBy('r.branch_id')
            ->get(['r.fee_type_id', 'r.course_id', 'r.program_id', 'r.pace_plan_id', 'r.branch_id']);

        $page = max(1, (int) $request->query('page', 1));
        $total = $keys->count();
        $pageKeys = $keys->forPage($page, self::PER_PAGE)->values();

        $types = FeeType::query()->get()->keyBy('id');
        $courses = Course::query()->pluck('name', 'id');
        $programs = Program::query()->pluck('name', 'id');
        $paces = PacePlan::query()->pluck('name', 'id');
        $branches = Branch::query()->pluck('name', 'id');

        $off = Course::query()->where('is_active', false)->pluck('id')->merge(Program::query()->where('is_active', false)->pluck('id'))
            ->merge(PacePlan::query()->where('is_active', false)->pluck('id'))->flip();

        $wanted = $pageKeys->map(fn ($k) => RateKey::of($k))->flip();
        $rates = $pageKeys->isEmpty() ? collect() : FeeRate::query()
            ->whereIn('fee_type_id', $pageKeys->pluck('fee_type_id')->unique()->all())
            ->orderBy('effective_from')->get()
            ->filter(fn (FeeRate $r) => $wanted->has(RateKey::of($r)))->groupBy(fn (FeeRate $r) => RateKey::of($r));

        $used = $rates->flatten()->isEmpty() ? collect() : DB::table('invoice_lines')->forCompany()->whereIn('fee_rate_id', $rates->flatten()->pluck('id')->all())->distinct()->pluck('fee_rate_id')->flip();

        $groups = $pageKeys->map(function ($k) use ($rates, $types, $courses, $programs, $paces, $branches, $today, $used, $off) {
            $key = RateKey::of($k);
            $type = $types[$k->fee_type_id];

            return [
                'key' => $key,
                'is_active' => $type->is_active && ! isset($off[$k->course_id]) && ! isset($off[$k->program_id]) && ! isset($off[$k->pace_plan_id]),
                'fee_type' => ['id' => $type->id, 'name' => $type->name, 'name_ur' => $type->name_ur, 'kind' => $type->kind->value],
                'target' => $k->course_id ? ['type' => 'course', 'id' => $k->course_id, 'name' => $courses[$k->course_id] ?? '?']
                    : ($k->program_id ? ['type' => 'program', 'id' => $k->program_id, 'name' => $programs[$k->program_id] ?? '?'] : ['type' => 'global', 'id' => null, 'name' => null]),
                'pace' => $k->pace_plan_id ? ['id' => $k->pace_plan_id, 'name' => $paces[$k->pace_plan_id] ?? '?'] : null,
                'branch' => $k->branch_id ? ['id' => $k->branch_id, 'name' => $branches[$k->branch_id] ?? '?'] : null,
                'rates' => ($rates[$key] ?? collect())->map(fn (FeeRate $r) => [
                    'id' => $r->id, 'amount' => (string) $r->amount, 'effective_from' => $r->effective_from->toDateString(), 'effective_to' => $r->effective_to?->toDateString(),
                    'reason' => $r->reason, 'revision_id' => $r->fee_revision_id, 'used' => $used->has($r->id),
                    'status' => $r->effective_from->toDateString() > $today ? 'scheduled' : ($r->effective_to !== null && $r->effective_to->toDateString() < $today ? 'past' : 'current'),
                ])->values(),
            ];
        })->values();

        return Inertia::render('Catalog/Fees/Rates', [
            'groups' => $groups,
            'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($total / self::PER_PAGE)), 'per_page' => self::PER_PAGE, 'total' => $total,
                'from' => $total === 0 ? null : ($page - 1) * self::PER_PAGE + 1, 'to' => min($total, $page * self::PER_PAGE)],
            'filters' => (object) $filters,
            'options' => [
                'fee_types' => FeeType::query()->active()->get(['id', 'name', 'kind']),
                'courses' => Course::query()->active()->orderBy('name')->get(['id', 'name', 'code']),
                'programs' => Program::query()->active()->orderBy('name')->get(['id', 'name', 'code']),
                'paces' => PacePlan::query()->active()->get(['id', 'name']),
                'branches' => Branch::query()->whereIn('id', $this->tenant()->accessibleBranchIds($user))->orderBy('name')->get(['id', 'name', 'code']),
            ],
            'today' => $today,
            'can' => ['manage' => $user->can('fees.rates.manage'), 'revise' => $user->can('fees.revise'), 'all_branches' => $user->can('branches.view_all')],
        ]);
    }

    public function store(FeeRateRequest $request, FeeRateService $service): RedirectResponse
    {
        $data = $request->validated();
        $this->authorizeScope($request, $data['branch_id'] ?? null);

        $service->add([
            'fee_type_id' => $data['fee_type_id'], 'course_id' => $data['course_id'] ?? null, 'program_id' => $data['program_id'] ?? null,
            'pace_plan_id' => $data['pace_plan_id'] ?? null, 'branch_id' => $data['branch_id'] ?? null,
        ], (string) $data['amount'], $data['effective_from'], $data['effective_to'] ?? null, $data['reason'] ?? null, $request->user());

        return back()->with('success', __('New rate saved. The previous rate ends the day before it starts.'));
    }

    public function update(FeeRateRequest $request, FeeRate $rate, FeeRateService $service): RedirectResponse
    {
        $this->authorizeScope($request, $rate->branch_id);
        $service->correct($rate, (string) $request->validated('amount'), $request->validated('reason'));

        return back()->with('success', __('Rate corrected.'));
    }

    public function destroy(Request $request, FeeRate $rate, FeeRateService $service): RedirectResponse
    {
        $this->authorizeScope($request, $rate->branch_id);
        $service->remove($rate);

        return back()->with('success', __('Scheduled rate removed.'));
    }
}
