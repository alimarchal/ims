<?php

namespace App\Http\Requests\Payroll;

use App\Models\Payroll\PayrollProfile;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The pay setup form (save, and the live example of what is typed). Access is decided by the route's permission. */
class PaySetupRequest extends FormRequest
{
    public const KINDS = ['base_salary', 'fee_share', 'per_class', 'per_hour', 'per_student', 'allowance', 'absence_deduction', 'monthly_fine', 'security_retention', 'work_hours'];

    private const PERCENT = ['fee_share', 'security_retention'];

    private const SCOPED = ['fee_share', 'per_class', 'per_hour', 'per_student'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $company = (string) app(CurrentTenant::class)->companyId();
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company);

        $rules = [
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'components' => ['present', 'array', 'max:300'],
            'components.*' => [function (string $attribute, mixed $c, callable $fail): void {
                $kind = is_array($c) ? ($c['kind'] ?? null) : null;
                $field = in_array($kind, self::PERCENT, true) ? 'percent' : 'amount';
                if (! is_array($c) || ! is_numeric($c[$field] ?? null) || (float) $c[$field] <= 0) {
                    $fail(__('Enter a value greater than zero.'));
                } elseif ($kind === 'work_hours' && (float) $c['amount'] > 24) {
                    $fail(__('A day has 24 hours.'));
                } elseif ($kind === 'work_hours' && empty($c['time_from']) !== empty($c['time_to'])) {
                    $fail(__('Enter both times or none.'));
                } elseif (($kind === 'absence_deduction' && ! in_array($c['unit'] ?? null, ['per_day', 'per_class'], true))
                    || ($kind === 'security_retention' && ! in_array($c['unit'] ?? null, ['pay', 'share'], true))) {
                    $fail(__('Choose how it is counted.'));
                }
            }],
            'components.*.kind' => ['required', Rule::in(self::KINDS)],
            'components.*.amount' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            'components.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'components.*.unit' => ['nullable', 'string', 'max:9'],
            'components.*.cap' => ['nullable', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'components.*.label' => ['nullable', 'string', 'max:80'],
            'components.*.branch_id' => ['nullable', 'uuid', $own('branches')],
            'components.*.course_id' => ['nullable', 'uuid', $own('courses')],
            'components.*.program_id' => ['nullable', 'uuid', $own('programs')],
            'components.*.student_id' => ['nullable', 'uuid', $own('students')],
            'components.*.enrollment_id' => ['nullable', 'uuid', $own('enrollments')],
            'components.*.time_from' => ['nullable', 'date_format:H:i'],
            'components.*.time_to' => ['nullable', 'date_format:H:i'],
        ];

        return $rules + ($this->routeIs('payroll.staff.example') ? [
            'sample' => ['array'],
            'sample.fee' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            'sample.classes' => ['nullable', 'integer', 'min:0', 'max:400'],
            'sample.hours' => ['nullable', 'integer', 'min:1', 'max:12'],
            'sample.students' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'sample.absent' => ['nullable', 'integer', 'min:0', 'max:28'],
            'sample.focus' => ['nullable', 'integer', 'min:0', 'max:300'],
        ] : [
            'reason' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'size:32'],
            'extras' => ['array', 'max:20'],
            'extras.*.direction' => ['required', 'in:earning,deduction'],
            'extras.*.label' => ['required', 'string', 'max:80'],
            'extras.*.amount' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
            'extras.*.month' => ['required', 'date_format:Y-m'],
            'extras.*.student_id' => ['nullable', 'uuid', $own('students')],
            'extras.*.reason' => ['nullable', 'string', 'max:255'],
            'removed_extras' => ['array', 'max:60'],
            'removed_extras.*' => ['uuid'],
        ]);
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [$this->checkStudents(...)];
    }

    /**
     * Students and enrolments must belong to a branch this user can work in (the same people the student search offers), and an enrolment to
     * its student. What the saved setup already names may stay: somebody with fewer branches can still save the rest of the form.
     */
    private function checkStudents(Validator $v): void
    {
        $asked = [];
        foreach (['components', 'extras'] as $list) {
            foreach ((array) $this->input($list, []) as $i => $row) {
                $student = is_array($row) ? ($row['student_id'] ?? null) : null;
                if (is_string($student) && Str::isUuid($student)) {
                    $enrolment = $list === 'components' ? ($row['enrollment_id'] ?? null) : null;
                    $asked["{$list}.{$i}.student_id"] = [$student, is_string($enrolment) && Str::isUuid($enrolment) ? $enrolment : null];
                }
            }
        }
        if ($asked === []) {
            return;
        }
        $tenant = app(CurrentTenant::class);
        $branches = $tenant->branchId() !== null ? [$tenant->branchId()] : $tenant->accessibleBranchIds($this->user());
        $ids = array_values(array_unique(array_column($asked, 0)));
        $enrolments = DB::table('enrollments')->where('company_id', $tenant->companyId())->whereIn('student_id', $ids)->whereIn('branch_id', $branches)->pluck('student_id', 'id');
        $visible = DB::table('students')->where('company_id', $tenant->companyId())->whereNull('deleted_at')->whereIn('id', $ids)->whereIn('branch_id', $branches)->pluck('id')
            ->merge($enrolments->values())->flip();
        $profile = $this->route('profile');
        $saved = DB::table('payroll_rules')->where('company_id', $tenant->companyId())->where('profile_id', $profile instanceof PayrollProfile ? $profile->id : $profile)
            ->whereNotNull('student_id')->get(['student_id', 'enrollment_id'])->map(fn ($r) => $r->student_id.'|'.$r->enrollment_id)->flip();

        foreach ($asked as $field => [$student, $enrolment]) {
            if (! $saved->has($student.'|'.$enrolment) && (! $visible->has($student) || ($enrolment !== null && ($enrolments[$enrolment] ?? null) !== $student))) {
                $v->errors()->add($field, __('Choose a student of your branch.'));
            }
        }
    }

    /** Clean components: only the columns their kind uses. @return list<array<string, mixed>> */
    public function components(): array
    {
        return array_values(array_map(function (array $c): array {
            $kind = $c['kind'];
            $text = fn (string $k) => isset($c[$k]) && trim((string) $c[$k]) !== '' ? trim((string) $c[$k]) : null;
            $percent = in_array($kind, self::PERCENT, true);
            $student = $kind === 'fee_share' ? $text('student_id') : null;
            $scoped = in_array($kind, self::SCOPED, true) && $student === null;

            return [
                'kind' => $kind,
                'amount' => $percent ? null : $text('amount'),
                'percent' => $percent ? $text('percent') : null,
                'unit' => in_array($kind, ['absence_deduction', 'security_retention'], true) ? $text('unit') : null,
                'cap' => $kind === 'security_retention' ? $text('cap') : null,
                'label' => in_array($kind, ['allowance', 'monthly_fine'], true) ? $text('label') : null,
                'branch_id' => $scoped ? $text('branch_id') : null,
                'course_id' => $scoped ? $text('course_id') : null,
                'program_id' => $scoped && $text('course_id') === null ? $text('program_id') : null,
                'student_id' => $student,
                'enrollment_id' => $student === null ? null : $text('enrollment_id'),
                'time_from' => $kind === 'work_hours' ? $text('time_from') : null,
                'time_to' => $kind === 'work_hours' ? $text('time_to') : null,
            ];
        }, $this->validated('components', [])));
    }
}
