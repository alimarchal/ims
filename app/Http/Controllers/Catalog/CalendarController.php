<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\HolidayKind;
use App\Http\Requests\Catalog\HolidayRequest;
use App\Http\Requests\Catalog\WeeklyOffRequest;
use App\Models\Branch;
use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Catalog\HolidayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Annual calendar: weekly off days, public / religious / custom holidays per company or branch. */
class CalendarController extends CatalogController
{
    public function index(Request $request): Response
    {
        $year = (int) $request->query('year', today()->year);
        $year = max(2000, min(2100, $year));
        $branchId = $this->tenant()->branchId();

        $holidays = Holiday::query()->with('branch:id,name,code')
            ->when($branchId, fn ($q) => $q->forBranch($branchId))
            ->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"])->orderBy('date')->get();

        $user = $request->user();

        return Inertia::render('Catalog/Calendar/Index', [
            'year' => $year,
            'holidays' => $holidays->map(fn (Holiday $h) => [
                'id' => $h->id, 'date' => $h->date->toDateString(), 'name' => $h->name, 'name_ur' => $h->name_ur, 'kind' => $h->kind->value, 'is_closed' => $h->is_closed,
                'branch' => $h->branch?->only(['id', 'name', 'code']), 'estimate' => HolidayService::isEstimate($h),
            ])->values(),
            'weekly_off' => array_map('intval', (array) Setting::lookup('calendar.weekly_off_days', [0], $this->companyId(), $branchId)),
            'kinds' => HolidayKind::values(),
            'branches' => Branch::query()->whereIn('id', $this->tenant()->accessibleBranchIds($user))->orderBy('name')->get(['id', 'name', 'code']),
            'branch_id' => $branchId,
            'today' => $this->today($branchId),
            'can' => ['manage' => $user->can('calendar.manage'), 'all_branches' => $user->can('branches.view_all')],
        ]);
    }

    /** One line before saving: whose dates would move (nothing is written). */
    public function preview(Request $request, HolidayService $service): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:save,delete,load'],
            'holiday_id' => ['nullable', 'required_if:action,delete', 'uuid'],
            'year' => ['required_if:action,load', 'integer', 'between:2000,2100'],
            'date' => ['required_if:action,save', 'date_format:Y-m-d'],
            'is_closed' => ['sometimes', 'boolean'],
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $this->companyId())],
        ]);
        $holiday = isset($data['holiday_id']) ? Holiday::query()->findOrFail($data['holiday_id']) : null;
        $branchId = $holiday !== null ? $holiday->branch_id : ($data['branch_id'] ?? null);
        $this->authorizeScope($request, $branchId);
        $day = ['date' => $data['date'] ?? null, 'is_closed' => $data['is_closed'] ?? true];

        $move = $service->preview(fn (HolidayService $s) => match (true) {
            $data['action'] === 'load' => $s->loadPakistan((int) $data['year'], $branchId),
            $data['action'] === 'delete' => $s->delete($holiday),
            $holiday !== null => $s->update($holiday, $day),
            default => $s->create($day + ['name' => '-', 'kind' => 'custom', 'branch_id' => $branchId]),
        });

        return response()->json(['message' => $move->message(false)]);
    }

    public function store(HolidayRequest $request, HolidayService $service): RedirectResponse
    {
        $data = $request->validated();
        $this->authorizeScope($request, $data['branch_id'] ?? null);
        $holiday = $service->create($data);

        return back()->with('success', __(':name added to the calendar.', ['name' => $holiday->name]).$service->result());
    }

    public function update(HolidayRequest $request, Holiday $holiday, HolidayService $service): RedirectResponse
    {
        $this->authorizeScope($request, $holiday->branch_id);
        $service->update($holiday, $request->validated());

        return back()->with('success', __('Holiday saved.').$service->result());
    }

    public function destroy(Request $request, Holiday $holiday, HolidayService $service): RedirectResponse
    {
        $this->authorizeScope($request, $holiday->branch_id);
        $service->delete($holiday);

        return back()->with('success', __('Holiday deleted.').$service->result());
    }

    public function confirm(Request $request, Holiday $holiday, HolidayService $service): RedirectResponse
    {
        $this->authorizeScope($request, $holiday->branch_id);
        $service->confirm($holiday);

        return back()->with('success', __('Date confirmed.'));
    }

    public function weeklyOff(WeeklyOffRequest $request, HolidayService $service): RedirectResponse
    {
        $branchId = $request->validated('branch_id');
        $this->authorizeScope($request, $branchId);
        $service->setWeeklyOff($request->validated('days'), $branchId);

        return back()->with('success', __('Weekly off days saved.').$service->result());
    }

    public function loadPakistan(Request $request, HolidayService $service): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $this->companyId())],
        ]);
        $this->authorizeScope($request, $data['branch_id'] ?? null);
        $added = $service->loadPakistan((int) $data['year'], $data['branch_id'] ?? null);

        return back()->with('success', $added > 0
            ? __(':n holidays added for :year. Religious days are estimates: confirm them after moon sighting.', ['n' => $added, 'year' => $data['year']]).$service->result()
            : __('Nothing new to add: every holiday of :year is already in the calendar.', ['year' => $data['year']]));
    }

    /** For "Closed today" / "Open again": the closed holiday of today (the branch's own first), and whether it is a weekly off day. */
    private function today(?string $branchId): array
    {
        $holiday = Holiday::query()->forBranch($branchId)->whereDate('date', today())->orderByDesc('is_closed')->orderByRaw('branch_id IS NULL')->first();

        return ['date' => today()->toDateString(), 'weekly_off' => WorkingCalendar::for($this->companyId(), $branchId)->isWeeklyOff(today()),
            'holiday' => $holiday?->only(['id', 'name', 'name_ur', 'kind', 'is_closed', 'branch_id'])];
    }
}
