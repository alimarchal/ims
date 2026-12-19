<?php

namespace App\Http\Controllers\Payroll;

use App\Models\Academic\Course;
use App\Models\Academic\Program;
use App\Models\Payroll\PayrollAdvance;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRule;
use App\Models\User;
use App\Services\Payroll\AdvanceLedger;
use App\Services\Payroll\Paisa;
use App\Services\Payroll\PayrollDocuments;
use App\Services\Payroll\PayrollStaffService;
use App\Services\Payroll\SecurityLedger;
use App\Services\Pdf\PdfFactory;
use App\Support\Flash;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Paid people (teachers / staff): list, profile, pay rules, absences, advances, security deposit, statement. */
class StaffController extends PayrollController
{
    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today()->toDateString();
        $rows = QueryBuilder::for(PayrollProfile::query()->with('branch:id,name'))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->where('name', 'ilike', '%'.addcslashes(trim((string) $v), '%_\\').'%')),
                AllowedFilter::callback('active', fn ($q, $v) => $v === 'no' ? $q->where('is_active', false) : $q->where('is_active', true)),
            ])
            ->allowedSorts(['name', 'joined_on'])->defaultSort('name')
            ->paginate($this->perPage($request))->withQueryString();

        $ids = collect($rows->items())->pluck('id');
        $rules = DB::table('payroll_rules')->whereIn('profile_id', $ids)->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))->get()->groupBy('profile_id');
        $security = DB::table('payroll_security_entries')->whereIn('profile_id', $ids)->groupBy('profile_id')
            ->selectRaw("profile_id, SUM(CASE WHEN kind = 'retain' THEN amount ELSE -amount END) AS held")->pluck('held', 'profile_id');

        return Inertia::render('Payroll/Staff/Index', [
            'staff' => $this->page($rows, fn (PayrollProfile $p) => [
                'id' => $p->id, 'name' => $p->name, 'designation' => $p->designation, 'branch' => $p->branch?->name, 'is_active' => $p->is_active,
                'joined_on' => $p->joined_on->toDateString(), 'linked' => $p->user_id !== null,
                'pay' => $this->paySummary($rules->get($p->id, collect())), 'security' => (string) ($security[$p->id] ?? '0'),
            ]),
            'branches' => $this->branchOptions($request),
            'users' => $request->user()->can('payroll.manage') ? $this->staffUsers() : [],
            'can' => $this->can($request),
        ]);
    }

    public function store(Request $request, PayrollStaffService $staff): RedirectResponse
    {
        $data = $this->profileData($request);
        $branch = $this->targetBranch($request, $request->input('branch_id'));
        $p = $staff->saveProfile(null, $data, $branch->id, $request->user());

        return Flash::route('payroll.staff.show', 'success', __(':name added. Now set how they are paid.', ['name' => $p->name]), ['profile' => $p->id]);
    }

    public function update(Request $request, PayrollProfile $profile, PayrollStaffService $staff): RedirectResponse
    {
        $staff->saveProfile($profile, $this->profileData($request, $profile), $profile->branch_id, $request->user());

        return Flash::back('success', __('Saved.'));
    }

    public function show(Request $request, PayrollProfile $profile): Response
    {
        $profile->load(['branch:id,name', 'user:id,uuid,name']);
        $companyId = (string) $profile->company_id;
        $courses = Course::query()->orderBy('name')->get(['id', 'name'])->keyBy('id');
        $programs = Program::query()->orderBy('name')->get(['id', 'name'])->keyBy('id');
        $branches = DB::table('branches')->where('company_id', $companyId)->pluck('name', 'id');
        $today = CarbonImmutable::today()->toDateString();

        $rules = PayrollRule::query()->where('profile_id', $profile->id)->orderBy('kind')->orderByDesc('effective_from')->get()
            ->map(fn (PayrollRule $r) => [
                'id' => $r->id, 'kind' => $r->kind, 'amount' => $r->amount, 'percent' => $r->percent, 'unit' => $r->unit, 'cap' => $r->cap, 'label' => $r->label,
                'branch' => $r->branch_id ? ($branches[$r->branch_id] ?? null) : null, 'course' => $r->course_id ? $courses->get($r->course_id)?->name : null,
                'program' => $r->program_id ? $programs->get($r->program_id)?->name : null,
                'from' => $r->effective_from->toDateString(), 'to' => $r->effective_to?->toDateString(), 'reason' => $r->reason,
                'state' => $r->effective_from->toDateString() > $today ? 'future' : (($r->effective_to?->toDateString() ?? '9999') < $today ? 'ended' : 'current'),
            ])->all();

        $absences = DB::table('teacher_absences')->where('profile_id', $profile->id)->orderByDesc('absent_on')->limit(60)->get()
            ->map(fn ($a) => ['id' => $a->id, 'date' => $a->absent_on, 'kind' => $a->kind, 'is_paid' => (bool) $a->is_paid, 'classes' => (int) $a->classes_missed,
                'amount' => $a->deduct_amount, 'reason' => $a->reason])->all();

        $advances = PayrollAdvance::query()->where('profile_id', $profile->id)->orderByDesc('given_on')->get()
            ->map(function (PayrollAdvance $a) use ($companyId) {
                $s = AdvanceLedger::state($companyId, $a);

                return ['id' => $a->id, 'kind' => $a->kind, 'amount' => (string) $a->amount, 'instalment' => (string) $a->instalment, 'given_on' => $a->given_on->toDateString(),
                    'method' => $a->method, 'status' => $a->status, 'reason' => $a->reason, 'voucher' => $a->voucher_number,
                    'recovered' => Paisa::money($s['recovered']), 'outstanding' => Paisa::money(max(0, $s['outstanding']))];
            })->all();

        $security = DB::table('payroll_security_entries as e')->join('branches as b', 'b.id', '=', 'e.branch_id')->where('e.profile_id', $profile->id)
            ->orderBy('e.entry_on')->orderBy('e.created_at')->get(['e.id', 'e.kind', 'e.amount', 'e.entry_on', 'e.note', 'e.voucher_number', 'e.branch_id', 'b.name as branch']);
        $byBranch = $security->groupBy('branch_id')->map(fn ($g) => ['branch_id' => $g->first()->branch_id, 'branch' => $g->first()->branch,
            'held' => Paisa::money(SecurityLedger::balanceCents($companyId, $profile->id, $g->first()->branch_id))])->values()->all();

        $payslips = DB::table('payroll_run_lines as l')->join('payroll_runs as r', 'r.id', '=', 'l.run_id')->join('branches as b', 'b.id', '=', 'r.branch_id')
            ->where('l.profile_id', $profile->id)->whereIn('r.branch_id', $this->visibleBranches($request))
            ->orderByDesc('r.period')->limit(24)
            ->get(['r.id as run_id', 'l.id as line_id', 'r.number', 'r.period', 'r.status', 'b.name as branch', 'l.earnings', 'l.deductions', 'l.retention', 'l.recovery', 'l.net', 'l.paid_on'])
            ->map(fn ($r) => (array) $r)->all();

        return Inertia::render('Payroll/Staff/Show', [
            'profile' => [
                'id' => $profile->id, 'name' => $profile->name, 'designation' => $profile->designation, 'phone' => $profile->phone, 'cnic' => $profile->cnic,
                'bank_account' => $profile->bank_account, 'joined_on' => $profile->joined_on->toDateString(), 'left_on' => $profile->left_on?->toDateString(),
                'is_active' => $profile->is_active, 'notes' => $profile->notes, 'branch' => $profile->branch?->name, 'branch_id' => $profile->branch_id,
                'user' => $profile->user?->name,
            ],
            'rules' => $rules,
            'absences' => $absences,
            'advances' => $advances,
            'security' => ['entries' => $security->map(fn ($e) => (array) $e)->all(), 'by_branch' => $byBranch,
                'held' => Paisa::money(SecurityLedger::balanceCents($companyId, $profile->id))],
            'payslips' => $payslips,
            'options' => [
                'courses' => $courses->map(fn ($c) => ['value' => $c->id, 'label' => $c->name])->values()->all(),
                'programs' => $programs->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->values()->all(),
                'branches' => $branches->map(fn ($n, $id) => ['value' => $id, 'label' => $n])->values()->all(),
            ],
            'can' => $this->can($request),
        ]);
    }

    public function storeRule(Request $request, PayrollProfile $profile, PayrollStaffService $staff): RedirectResponse
    {
        $kind = (string) $request->input('kind');
        $percentKinds = ['fee_share', 'security_retention'];
        $scoped = ['fee_share', 'per_class', 'per_hour', 'per_student'];
        $data = $request->validate([
            'kind' => ['required', Rule::in(['base_salary', 'fee_share', 'per_class', 'per_hour', 'per_student', 'allowance', 'absence_deduction', 'monthly_fine', 'security_retention'])],
            'amount' => [Rule::requiredIf(! in_array($kind, $percentKinds, true)), 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'percent' => [Rule::requiredIf(in_array($kind, $percentKinds, true)), 'nullable', 'numeric', 'min:0', 'max:100'],
            'unit' => [Rule::requiredIf(in_array($kind, ['absence_deduction', 'security_retention'], true)), 'nullable',
                Rule::in($kind === 'absence_deduction' ? ['per_day', 'per_class'] : ['pay', 'share'])],
            'cap' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'label' => ['nullable', 'string', 'max:80'],
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $profile->company_id)],
            'course_id' => ['nullable', 'uuid', Rule::exists('courses', 'id')->where('company_id', $profile->company_id)],
            'program_id' => ['nullable', 'uuid', Rule::exists('programs', 'id')->where('company_id', $profile->company_id)],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $clean = [
            'kind' => $kind,
            'amount' => in_array($kind, $percentKinds, true) ? null : (string) $data['amount'],
            'percent' => in_array($kind, $percentKinds, true) ? (string) $data['percent'] : null,
            'unit' => in_array($kind, ['absence_deduction', 'security_retention'], true) ? $data['unit'] : null,
            'cap' => $kind === 'security_retention' && ! empty($data['cap']) ? (string) $data['cap'] : null,
            'label' => in_array($kind, ['allowance', 'monthly_fine'], true) ? (trim((string) ($data['label'] ?? '')) ?: null) : null,
            'branch_id' => in_array($kind, $scoped, true) ? ($data['branch_id'] ?? null) : null,
            'course_id' => in_array($kind, $scoped, true) ? ($data['course_id'] ?? null) : null,
            'program_id' => in_array($kind, $scoped, true) && empty($data['course_id']) ? ($data['program_id'] ?? null) : null,
            'effective_from' => $data['effective_from'],
            'reason' => $data['reason'] ?? null,
        ];
        $staff->addRule($profile, $clean, $request->user());

        return Flash::back('success', __('Pay rule saved.'));
    }

    public function endRule(Request $request, PayrollRule $rule, PayrollStaffService $staff): RedirectResponse
    {
        // the rule's person must be visible (branch scope)
        PayrollProfile::query()->whereKey($rule->profile_id)->firstOrFail();
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $staff->endRule($rule, $data['date']);

        return Flash::back('success', __('Rule ended.'));
    }

    public function storeAbsence(Request $request, PayrollProfile $profile, PayrollStaffService $staff): RedirectResponse
    {
        $staff->saveAbsence($profile, $this->absenceData($request), $request->user());

        return Flash::back('success', __('Absence saved.'));
    }

    public function storeAdvance(Request $request, PayrollProfile $profile, PayrollStaffService $staff): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:advance,loan'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'instalment' => ['required', 'numeric', 'gt:0', 'lte:amount'],
            'given_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', 'in:cash,bank'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $a = $staff->giveAdvance($profile, $data, $request->user());

        return Flash::back('success', __('Paid out (voucher :v). It is recovered from the next payrolls.', ['v' => $a->voucher_number]));
    }

    public function voidAdvance(Request $request, PayrollAdvance $advance, PayrollStaffService $staff): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $staff->voidAdvance($advance, $data['reason']);

        return Flash::back('success', __('Advance cancelled and its voucher reversed.'));
    }

    public function refundSecurity(Request $request, PayrollProfile $profile, PayrollStaffService $staff): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'method' => ['required', 'in:cash,bank'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $branch = $this->targetBranch($request, $data['branch_id']);
        $e = $staff->refundSecurity($profile, $branch->id, (string) $data['amount'], $data['method'], $data['date'], $data['note'] ?? null, $request->user());

        return Flash::back('success', __('Security deposit refunded (voucher :v).', ['v' => $e->voucher_number]));
    }

    public function statement(Request $request, PayrollProfile $profile, PayrollDocuments $docs): HttpResponse
    {
        return PdfFactory::inline($docs->statement($profile, $this->visibleBranches($request), $request->query('lang') === 'ur', $request->boolean('bw', true)), 'statement-'.$profile->id.'.pdf');
    }

    /** @return array<string, mixed> */
    private function profileData(Request $request, ?PayrollProfile $profile = null): array
    {
        Normalize::request($request, ['phone' => 'phone', 'cnic' => 'cnic', 'name' => 'text', 'bank_account' => 'text']);
        $data = $request->validate([
            'user' => ['nullable', 'uuid'],
            'name' => [Rule::requiredIf(! $request->filled('user') && $profile?->user_id === null), 'nullable', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:80'],
            'phone' => Fields::phone(),
            'cnic' => [...Fields::cnic(), Rule::unique('payroll_profiles', 'cnic')->where('company_id', (string) $this->tenant()->companyId())->ignore($profile?->id)],
            'bank_account' => ['nullable', 'string', 'max:60'],
            'joined_on' => ['required', 'date_format:Y-m-d'],
            'left_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:joined_on'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['cnic.unique' => __('Another staff profile already has this CNIC.')]);
        $userId = null;
        if (! empty($data['user']) && $profile === null) {
            $userId = User::query()->forCompany((string) $this->tenant()->companyId())->where('uuid', $data['user'])->value('id') ?? abort(422, __('Staff member not found.'));
        }
        unset($data['user']);
        $data['name'] = trim((string) ($data['name'] ?? ''));
        $data['is_active'] = $data['is_active'] ?? true;
        if ($profile === null) {
            $data['user_id'] = $userId;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function absenceData(Request $request): array
    {
        return $request->validate([
            'absent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'kind' => ['required', 'in:leave,absent,missed_class'],
            'is_paid' => ['boolean'],
            'classes_missed' => ['required', 'integer', 'min:0', 'max:24'],
            'deduct_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]) + ['is_paid' => false];
    }

    /** @return list<string> */
    private function visibleBranches(Request $request): array
    {
        $current = $this->tenant()->branchId();

        return $current !== null ? [$current] : $this->tenant()->accessibleBranchIds($request->user());
    }

    /** "Base 25,000 · Share 40% · Rs 500/day absent" (current rules). @param \Illuminate\Support\Collection<int, object> $rules @return list<string> */
    private function paySummary($rules): array
    {
        $out = [];
        foreach ($rules->whereNotIn('kind', ['absence_deduction', 'monthly_fine'])->groupBy('kind') as $kind => $group) {
            if ($group->first()->amount !== null) {
                $vals = $group->map(fn ($r) => (float) $r->amount)->unique()->sort()->values();
                $fmt = fn ($v) => 'Rs '.number_format($v);
            } else {
                $vals = $group->map(fn ($r) => (float) $r->percent)->unique()->sort()->values();
                $fmt = fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.').'%';
            }
            $out[] = $kind.'|'.($vals->count() > 1 ? $fmt($vals->first()).'-'.$fmt($vals->last()) : $fmt($vals->first()));
        }

        return $out;
    }
}
