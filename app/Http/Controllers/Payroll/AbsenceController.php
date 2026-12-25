<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\PayrollLeave;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\TeacherAbsence;
use App\Services\Payroll\PayPeriod;
use App\Services\Payroll\PayrollStaffService;
use App\Support\Database\Sql;
use App\Support\Flash;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Teacher attendance for payroll: leave / absent days and missed classes, paid or unpaid (unpaid ones become deductions). */
class AbsenceController extends PayrollController
{
    public function index(Request $request): Response
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $asked = (string) ($request->input('filter.month') ?: $request->query('month'))) ? $asked : CarbonImmutable::today()->format('Y-m');
        $start = CarbonImmutable::parse($month.'-01');
        $rows = QueryBuilder::for(TeacherAbsence::query()->with('profile:id,name,designation')->whereBetween('absent_on', [$start->toDateString(), $start->endOfMonth()->toDateString()]))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->whereHas('profile', fn ($p) => $p->where('name', Sql::ilike(), '%'.addcslashes(trim((string) $v), '%_\\').'%'))),
                AllowedFilter::callback('month', fn ($q) => $q), // applied above
                AllowedFilter::callback('person', fn ($q, $v) => $q->whereIn('profile_id', array_filter(is_array($v) ? $v : explode(',', (string) $v), fn ($id) => Str::isUuid($id)))),
                AllowedFilter::callback('kind', fn ($q, $v) => $q->whereIn('kind', array_intersect(is_array($v) ? $v : explode(',', (string) $v), ['leave', 'absent', 'missed_class']))),
                AllowedFilter::callback('paid', fn ($q, $v) => $q->where('is_paid', $v === 'yes')),
            ])
            ->allowedSorts(['absent_on'])->defaultSort('-absent_on')->orderByDesc('id')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Payroll/Absences', [
            'month' => $month,
            'absences' => $this->page($rows, fn (TeacherAbsence $a) => [
                'id' => $a->id, 'date' => $a->absent_on->toDateString(), 'kind' => $a->kind, 'is_paid' => $a->is_paid, 'classes' => $a->classes_missed,
                'amount' => $a->deduct_amount, 'reason' => $a->reason, 'person' => $a->profile?->name, 'profile_id' => $a->profile_id,
            ]),
            'leaves' => PayrollLeave::query()->with('profile:id,name')->where('starts_on', '<=', $start->endOfMonth()->toDateString())->where('ends_on', '>=', $start->toDateString())
                ->orderByDesc('starts_on')->limit(200)->get()->map(self::leaveRow(...))->all(),
            'people' => PayrollProfile::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->all(),
            'can' => $this->can($request),
        ]);
    }

    public function store(Request $request, PayrollStaffService $staff): RedirectResponse
    {
        $data = $request->validate([
            'profile_id' => ['required', 'uuid'],
            'absent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'kind' => ['required', 'in:leave,absent,missed_class'],
            'is_paid' => ['boolean'],
            'classes_missed' => ['required', 'integer', 'min:0', 'max:24'],
            'deduct_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $profile = PayrollProfile::query()->findOrFail($data['profile_id']);
        unset($data['profile_id']);
        $staff->saveAbsence($profile, $data + ['is_paid' => false], $request->user());

        return Flash::back('success', __('Absence saved.'));
    }

    /** @return array<string, mixed> */
    public static function leaveRow(PayrollLeave $l): array
    {
        return ['id' => $l->id, 'from' => $l->starts_on->toDateString(), 'to' => $l->ends_on->toDateString(), 'days' => PayPeriod::days($l->starts_on->toDateString(), $l->ends_on->toDateString()),
            'pay' => $l->pay, 'amount' => $l->amount, 'cut_share' => $l->cut_share, 'reason' => $l->reason, 'profile_id' => $l->profile_id]
            + ($l->relationLoaded('profile') ? ['person' => $l->profile?->name] : []);
    }

    /** Absence from one day to another. */
    public function storeLeave(Request $request, PayrollStaffService $staff): RedirectResponse
    {
        $data = $request->validate([
            'profile_id' => ['required', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', function (string $a, mixed $v, callable $fail) use ($request): void {
                $from = (string) $request->input('starts_on');
                if (strtotime($from) !== false && is_string($v) && strtotime($v) !== false && PayPeriod::days($from, $v) > 366) {
                    $fail(__('An absence can last one year at most.'));
                }
            }],
            'pay' => ['required', 'in:'.implode(',', PayrollLeave::PAY)],
            'amount' => ['required_if:pay,custom', 'nullable', 'numeric', 'gt:0', 'max:9999999'],
            'cut_share' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $profile = PayrollProfile::query()->findOrFail($data['profile_id']);
        unset($data['profile_id']);
        $staff->saveLeave($profile, $data, $request->user());

        return Flash::back('success', __('Absence saved. Work an open payroll out again to use it.'));
    }

    public function destroyLeave(PayrollLeave $leave, PayrollStaffService $staff): RedirectResponse
    {
        $staff->deleteLeave($leave);

        return Flash::back('success', __('Absence removed.'));
    }

    public function destroy(TeacherAbsence $absence, PayrollStaffService $staff): RedirectResponse
    {
        $staff->deleteAbsence($absence);

        return Flash::back('success', __('Absence removed.'));
    }
}
