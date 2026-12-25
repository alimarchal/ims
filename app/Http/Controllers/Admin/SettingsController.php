<?php

namespace App\Http\Controllers\Admin;

use App\Models\Branch;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditVocabulary;
use App\Services\Catalog\HolidayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Core settings, company-wide or as a branch override (?branch_id=). Module settings live in their own screens but use the same
 * Setting::put()/lookup() API.
 */
class SettingsController extends AdminController
{
    private const NUMBERS = ['finance.fiscal_year_start_month', 'security.password_max_age_days', 'billing.manual_discount_max_percent'];

    private const SWITCHES = ['security.two_factor_required', 'billing.manual_discount_enabled', 'billing.holiday_moves_due', 'billing.holiday_returns_due'];

    public function edit(Request $request): Response
    {
        $branchId = $this->branchScope($request);
        $overridden = $branchId === null ? [] : DB::table('settings')->forCompany()->where('branch_id', $branchId)->pluck('key')->all();

        return Inertia::render('Admin/Settings/Edit', [
            'branch_id' => $branchId,
            'branches' => Branch::query()->whereIn('id', $this->tenant()->accessibleBranchIds($request->user()))->orderBy('name')->get(['id', 'name', 'code']),
            'values' => $this->effective($branchId),
            'institute' => $branchId === null ? null : $this->effective(null),
            'overridden' => $overridden,
            'options' => ['timezones' => timezone_identifiers_list()],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $branchId = $this->branchScope($request);
        $rules = $this->rules();
        $data = $request->validate(['values' => ['required', 'array']] + collect($rules)->mapWithKeys(fn ($r, $k) => ['values.'.str_replace(['.', '\.*'], ['\.', '.*'], $k) => $r])->all(), [],
            collect($rules)->mapWithKeys(fn ($r, $k) => ['values.'.$k => AuditVocabulary::field($k)[app()->getLocale() === 'ur' ? 'ur' : 'en']])->all());
        $values = array_intersect_key($data['values'], $rules);

        $institute = $this->effective(null);
        $old = $this->effective($branchId);
        $new = [];

        // as on the calendar page: new off days count from today and the schedules follow them
        app(HolidayService::class)->changeWeeklyOff($branchId, function () use ($values, $branchId, $institute, $old, &$new) {
            foreach ($values as $key => $value) {
                if (str_ends_with($key, 'weekly_off_days')) {
                    $value = array_values(array_unique(array_map('intval', (array) $value)));
                    sort($value);
                }
                if (in_array($key, self::NUMBERS, true)) {
                    $value = (int) $value;
                }
                if (in_array($key, self::SWITCHES, true)) {
                    $value = (bool) $value;
                }

                // a branch only stores what differs from the institute; the same value again removes the override
                if ($branchId !== null && $value === $institute[$key]) {
                    Setting::forget($key, $branchId);
                } else {
                    Setting::put($key, $value, branchId: $branchId);
                }
                if ($value !== $old[$key]) {
                    $new[$key] = $value;
                }
            }

            if ($new !== []) {
                app(AuditLogger::class)->log('settings.updated', null, ['group' => 'general', 'branch_id' => $branchId, 'old' => array_intersect_key($old, $new), 'new' => $new]);
            }
        });

        return back(303)->with('success', __('Settings saved.').app(HolidayService::class)->result());
    }

    /** Hub: every settings area with a description (the sections are built in the browser from the user's menu). */
    public function index(): Response
    {
        return Inertia::render('Admin/Settings/Index');
    }

    /** Value of every key for the institute or one branch, defaults filled in. @return array<string, mixed> */
    private function effective(?string $branchId): array
    {
        $values = Setting::allFor($this->companyId(), $branchId);
        $defaults = (array) config('ims.defaults.settings');

        return collect(array_keys($this->rules()))->reject(fn ($k) => str_ends_with($k, '.*'))
            ->mapWithKeys(fn ($k) => [$k => $values[$k] ?? $defaults[$k] ?? null])->all();
    }

    /** @return array<string, array<int, mixed>> key => validation rules for the value */
    private function rules(): array
    {
        return [
            'calendar.weekly_off_days' => ['array', 'max:6'],
            'calendar.weekly_off_days.*' => ['integer', 'between:0,6'],
            'locale.timezone' => ['string', Rule::in(timezone_identifiers_list())],
            'locale.default_language' => ['in:en,ur'],
            'finance.fiscal_year_start_month' => ['integer', 'between:1,12'],
            'billing.manual_discount_enabled' => ['boolean'],
            'billing.manual_discount_max_percent' => ['integer', 'between:0,100'],
            'billing.holiday_moves_due' => ['boolean'],
            'billing.holiday_returns_due' => ['boolean'],
            'security.password_max_age_days' => ['integer', 'between:0,365'],
            'security.two_factor_required' => ['boolean'],
        ];
    }

    private function branchScope(Request $request): ?string
    {
        $branchId = $request->input('branch_id', $request->query('branch_id'));

        if ($branchId === null || $branchId === '') {
            return null;
        }

        abort_unless(in_array($branchId, $this->tenant()->accessibleBranchIds($request->user()), true), 404);

        return $branchId;
    }
}
