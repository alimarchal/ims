<?php

namespace App\Http\Controllers\Admin;

use App\Models\Branch;
use App\Models\Platform\Setting;
use App\Services\Audit\AuditLogger;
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
    public function edit(Request $request): Response
    {
        $branchId = $this->branchScope($request);
        $companyId = $this->companyId();
        $values = Setting::allFor($companyId, $branchId);
        $overridden = $branchId === null ? [] : DB::table('settings')->forCompany()->where('branch_id', $branchId)->pluck('key')->all();

        return Inertia::render('Admin/Settings/Edit', [
            'branch_id' => $branchId,
            'branches' => Branch::query()->whereIn('id', $this->tenant()->accessibleBranchIds($request->user()))->orderBy('name')->get(['id', 'name', 'code']),
            'values' => collect(array_keys($this->rules()))->mapWithKeys(fn ($k) => [$k => $values[$k] ?? config("ims.defaults.settings.{$k}")]),
            'overridden' => $overridden,
            'options' => ['timezones' => timezone_identifiers_list(), 'date_formats' => ['d-m-Y', 'd/m/Y', 'Y-m-d', 'd M Y']],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $branchId = $this->branchScope($request);
        $rules = $this->rules();
        $data = $request->validate(['values' => ['required', 'array']] + collect($rules)->mapWithKeys(fn ($r, $k) => ['values.'.str_replace('.', '\.', $k) => $r])->all());
        $values = array_intersect_key($data['values'], $rules);

        DB::transaction(function () use ($values, $branchId) {
            foreach ($values as $key => $value) {
                if (str_ends_with($key, 'weekly_off_days')) {
                    $value = array_values(array_unique(array_map('intval', (array) $value)));
                    sort($value);
                }
                Setting::put($key, $value, branchId: $branchId);
            }
        });

        app(AuditLogger::class)->log('settings.updated', null, ['branch_id' => $branchId, 'values' => $values]);

        return back(303)->with('success', __('Settings saved.'));
    }

    /** @return array<string, array<int, mixed>> key => validation rules for the value */
    private function rules(): array
    {
        return [
            'calendar.weekly_off_days' => ['array', 'max:6'],
            'calendar.weekly_off_days.*' => ['integer', 'between:0,6'],
            'locale.currency' => ['string', 'size:3'],
            'locale.timezone' => ['string', Rule::in(timezone_identifiers_list())],
            'locale.date_format' => ['string', Rule::in(['d-m-Y', 'd/m/Y', 'Y-m-d', 'd M Y'])],
            'locale.default_language' => ['in:en,ur'],
            'finance.fiscal_year_start_month' => ['integer', 'between:1,12'],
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
