<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\TeacherAbsence;
use App\Services\Payroll\PayrollStaffService;
use App\Support\Flash;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/** Teacher attendance for payroll: leave / absent days and missed classes, paid or unpaid (unpaid ones become deductions). */
class AbsenceController extends PayrollController
{
    public function index(Request $request): Response
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : CarbonImmutable::today()->format('Y-m');
        $start = CarbonImmutable::parse($month.'-01');
        $rows = QueryBuilder::for(TeacherAbsence::query()->with('profile:id,name,designation')->whereBetween('absent_on', [$start->toDateString(), $start->endOfMonth()->toDateString()]))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->whereHas('profile', fn ($p) => $p->where('name', 'ilike', '%'.addcslashes(trim((string) $v), '%_\\').'%'))),
                AllowedFilter::callback('paid', fn ($q, $v) => $q->where('is_paid', $v === 'yes')),
            ])
            ->allowedSorts(['absent_on'])->defaultSort('-absent_on')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Payroll/Absences', [
            'month' => $month,
            'absences' => $this->page($rows, fn (TeacherAbsence $a) => [
                'id' => $a->id, 'date' => $a->absent_on->toDateString(), 'kind' => $a->kind, 'is_paid' => $a->is_paid, 'classes' => $a->classes_missed,
                'amount' => $a->deduct_amount, 'reason' => $a->reason, 'person' => $a->profile?->name, 'profile_id' => $a->profile_id,
            ]),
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

    public function destroy(TeacherAbsence $absence, PayrollStaffService $staff): RedirectResponse
    {
        $staff->deleteAbsence($absence);

        return Flash::back('success', __('Absence removed.'));
    }
}
