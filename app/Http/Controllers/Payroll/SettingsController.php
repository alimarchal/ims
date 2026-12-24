<?php

namespace App\Http\Controllers\Payroll;

use App\Services\Audit\AuditLogger;
use App\Services\Payroll\PayrollSettings;
use App\Services\Payroll\PayrollStaffService;
use App\Services\Payroll\ShareCalculator;
use App\Support\Flash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Institute payroll settings (share basis, fee kinds) and the split of a class's fee share among its teachers. */
class SettingsController extends PayrollController
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'share_basis' => ['required', 'in:'.implode(',', PayrollSettings::BASES)],
            'period_start_day' => ['nullable', 'integer', 'between:1,28'],
            'share_fee_kinds' => ['required', 'array', 'min:1'],
            'share_fee_kinds.*' => ['in:'.implode(',', PayrollSettings::KINDS)],
        ]);
        PayrollSettings::save((string) $this->tenant()->companyId(), $data['share_basis'], $data['share_fee_kinds'], isset($data['period_start_day']) ? (int) $data['period_start_day'] : null);
        app(AuditLogger::class)->log('payroll.settings_saved', null, $data);

        return Flash::back('success', __('Payroll settings saved. New payrolls use them.'));
    }

    public function weights(Request $request, string $item): JsonResponse
    {
        $companyId = (string) $this->tenant()->companyId();
        $this->assertItemVisible($request, $item);
        $teachers = (new ShareCalculator)->teachersOf($companyId, $item);
        $names = DB::table('users')->whereIn('id', array_keys($teachers))->pluck('name', 'id');

        return response()->json(['data' => collect($teachers)->map(fn ($t, $id) => ['teacher_id' => $id, 'name' => $names[$id] ?? '?', 'weight' => $t['weight'], 'has_profile' => $t['profile'] !== null])->values()->all()]);
    }

    public function saveWeights(Request $request, string $item, PayrollStaffService $staff): RedirectResponse
    {
        $this->assertItemVisible($request, $item);
        $data = $request->validate(['weights' => ['required', 'array', 'min:1', 'max:10'], 'weights.*' => ['integer', 'min:0', 'max:100']]);
        $staff->saveWeights($item, $data['weights']);

        return Flash::back('success', __('Split saved. Work the payroll out again to use it.'));
    }

    private function assertItemVisible(Request $request, string $item): void
    {
        abort_unless(Str::isUuid($item), 404);
        $current = $this->tenant()->branchId();
        $branches = $current !== null ? [$current] : $this->tenant()->accessibleBranchIds($request->user());
        $ok = DB::table('enrollment_items as ei')->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->where('ei.company_id', $this->tenant()->companyId())->where('ei.id', $item)->whereIn('e.branch_id', $branches)->exists();
        abort_unless($ok, 404);
    }
}
