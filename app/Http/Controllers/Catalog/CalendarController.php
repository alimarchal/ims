<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\HolidayKind;
use App\Http\Requests\Catalog\HolidayRequest;
use App\Http\Requests\Catalog\WeeklyOffRequest;
use App\Models\Branch;
use App\Models\Calendar\Holiday;
use App\Models\Platform\Setting;
use App\Services\Catalog\HolidayService;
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
            'can' => ['manage' => $user->can('calendar.manage'), 'all_branches' => $user->can('branches.view_all')],
        ]);
    }

    public function store(HolidayRequest $request, HolidayService $service): RedirectResponse
    {
        $data = $request->validated();
        $this->authorizeScope($request, $data['branch_id'] ?? null);
        $holiday = $service->create($data);

        return back()->with('success', __(':name added to the calendar.', ['name' => $holiday->name]));
    }

    public function update(HolidayRequest $request, Holiday $holiday, HolidayService $service): RedirectResponse
    {
        $this->authorizeScope($request, $holiday->branch_id);
        $service->update($holiday, $request->validated());

        return back()->with('success', __('Holiday saved.'));
    }

    public function destroy(Request $request, Holiday $holiday, HolidayService $service): RedirectResponse
    {
        $this->authorizeScope($request, $holiday->branch_id);
        $service->delete($holiday);

        return back()->with('success', __('Holiday deleted.'));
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

        return back()->with('success', __('Weekly off days saved.'));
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
            ? __(':n holidays added for :year. Religious days are estimates: confirm them after moon sighting.', ['n' => $added, 'year' => $data['year']])
            : __('Nothing new to add: every holiday of :year is already in the calendar.', ['year' => $data['year']]));
    }
}
