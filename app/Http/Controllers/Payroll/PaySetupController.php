<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Requests\Payroll\PaySetupRequest;
use App\Models\Payroll\PayrollItemType;
use App\Models\Payroll\PayrollProfile;
use App\Services\Audit\AuditLogger;
use App\Services\Payroll\PayExample;
use App\Services\Payroll\PaySetupService;
use App\Services\Payroll\SecurityLedger;
use App\Services\Payroll\ShareCalculator;
use App\Services\Payroll\ShareTotals;
use App\Support\Database\Sql;
use App\Support\Flash;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The "Pay setup" screen of one person: save everything at once, live example, student search; and the institute's earning / deduction names. */
class PaySetupController extends PayrollController
{
    public function save(PaySetupRequest $request, PayrollProfile $profile, PaySetupService $setup): RedirectResponse
    {
        $n = $setup->save($profile, ['components' => $request->components()] + $request->safe()->only(['effective_from', 'reason', 'version', 'extras', 'removed_extras']), $request->user());

        return Flash::back('success', $n === 0 ? __('Nothing was changed.') : __('Pay setup saved.'));
    }

    /** What the typed setup gives in a full month, and a warning when a fee would be shared for more than 100 %. Nothing is saved. */
    public function example(PaySetupRequest $request, PayrollProfile $profile, PayExample $example, PaySetupService $setup): JsonResponse
    {
        $s = $request->validated('sample', []);
        $components = $request->components();

        return response()->json($example->run($profile->company_id, $components, [
            'fee' => (string) ($s['fee'] ?? '6000'), 'classes' => (int) ($s['classes'] ?? 26), 'hours' => (int) ($s['hours'] ?? 1), 'students' => (int) ($s['students'] ?? 20),
            'absent' => (int) ($s['absent'] ?? 0), 'focus' => isset($s['focus']) ? (int) $s['focus'] : null, 'held' => SecurityLedger::balanceCents($profile->company_id, $profile->id),
        ]) + ['warnings' => array_map(ShareTotals::message(...), array_slice($setup->overShared($profile, $components, $request->validated('effective_from')), 0, 5))]);
    }

    /** Students of the visible branches by name or admission number; one entry per enrolment when there are several. */
    public function students(Request $request, PayrollProfile $profile): JsonResponse
    {
        $q = mb_substr(trim((string) $request->query('q')), 0, 80);
        $current = $this->tenant()->branchId();
        $branches = $current !== null ? [$current] : $this->tenant()->accessibleBranchIds($request->user());
        $mine = $profile->user_id === null ? null : (new ShareCalculator)->linkQuery($profile->company_id)->join('enrollment_items as ei', 'ei.id', '=', 'l.enrollment_item_id')
            ->join('enrollments as e2', 'e2.id', '=', 'ei.enrollment_id')->where('l.teacher_id', $profile->user_id)->select('e2.student_id');
        $like = '%'.addcslashes($q, '%_\\').'%';

        $students = DB::table('students as s')->where('s.company_id', $profile->company_id)->whereNull('s.deleted_at')
            ->whereExists(fn ($w) => $w->selectRaw('1')->from('enrollments as e')->whereColumn('e.student_id', 's.id')->whereIn('e.branch_id', $branches))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw("concat_ws(' ', s.first_name, s.last_name) ".Sql::ilike().' ?', [$like])->orWhere('s.admission_no', Sql::ilike(), $like)))
            // without a search text: the person's own students
            ->when($q === '' && $mine !== null, fn ($w) => $w->whereIn('s.id', $mine))
            ->orderBy('s.first_name')->orderByRaw(Sql::order('s.last_name'))->limit(30)->get(['s.id', 's.first_name', 's.last_name', 's.admission_no']);
        $enrolments = DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->whereIn('e.student_id', $students->pluck('id'))
            ->whereIn('e.branch_id', $branches)->whereNotIn('e.status', ['dropped', 'transferred'])->orderBy('e.enrolled_on')->get(['e.id', 'e.student_id', 'p.name'])->groupBy('student_id');

        $out = [];
        foreach ($students as $s) {
            $name = trim($s->first_name.' '.$s->last_name).' ('.$s->admission_no.')';
            $out[] = ['student_id' => $s->id, 'enrollment_id' => null, 'label' => $name];
            foreach (($own = $enrolments->get($s->id, collect()))->count() > 1 ? $own : [] as $e) {
                $out[] = ['student_id' => $s->id, 'enrollment_id' => $e->id, 'label' => $name.' - '.$e->name];
            }
        }

        return response()->json(['data' => $out]);
    }

    public function storeType(Request $request, AuditLogger $audit): RedirectResponse
    {
        $type = PayrollItemType::query()->create($this->typeData($request) + ['is_active' => true]);
        $audit->log('payroll.item_type_saved', $type, ['name' => $type->name, 'direction' => $type->direction]);

        return Flash::back('success', __('Saved.'));
    }

    public function updateType(Request $request, PayrollItemType $type, AuditLogger $audit): RedirectResponse
    {
        $type->update($this->typeData($request, $type) + $request->validate(['is_active' => ['required', 'boolean']]));
        $audit->log('payroll.item_type_saved', $type, ['name' => $type->name, 'direction' => $type->direction, 'is_active' => $type->is_active]);

        return Flash::back('success', __('Saved.'));
    }

    /** @return array{direction: string, name: string, name_ur: ?string} */
    private function typeData(Request $request, ?PayrollItemType $type = null): array
    {
        $direction = $type?->direction ?? (string) $request->input('direction');
        $request->merge(['name' => trim((string) $request->input('name')), 'direction' => $direction]);

        return $request->validate([
            'direction' => ['required', 'in:earning,deduction'],
            'name' => ['required', 'string', 'max:80', Rule::unique('payroll_item_types', 'name')->where('company_id', (string) $this->tenant()->companyId())
                ->where('direction', $direction)->ignore($type?->id)],
            'name_ur' => ['nullable', 'string', 'max:80'],
        ]);
    }
}
