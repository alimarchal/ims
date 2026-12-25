<?php

namespace App\Http\Requests\Billing;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Enrolment wizard (preview and confirm). Whitelisted fields only; ids are uuids resolved under the tenant scopes. */
class EnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: permission:enrollments.create
    }

    public function rules(): array
    {
        $confirm = $this->routeIs('enrollments.store');

        return [
            'student_id' => [$confirm ? 'required' : 'nullable', 'uuid'],
            'program_id' => ['required', 'uuid'],
            'pace_plan_id' => ['required', 'uuid'],
            'joining_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->subDays(31)->toDateString(), 'before_or_equal:'.now()->addYear()->toDateString()],
            'room_id' => ['nullable', 'uuid', 'required_with:slot_id'],
            'slot_id' => ['nullable', 'uuid', 'required_with:room_id'],
            // the exact hours of the day; the planner checks their number, branch and that they are active
            'slot_ids' => ['nullable', 'array', 'min:1', 'max:12'],
            'slot_ids.*' => ['uuid', 'distinct'],
            'teacher_id' => ['nullable', 'uuid'],
            'elective_course_ids' => ['nullable', 'array', 'max:30'],
            'elective_course_ids.*' => ['uuid'],
            'discount_scheme_ids' => ['nullable', 'array', 'max:5'],
            'discount_scheme_ids.*' => ['uuid'],
            'coupon_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/'],
            'manual_discount' => ['nullable', 'array:type,value,scope,note'],
            'manual_discount.type' => ['required_with:manual_discount', Rule::in(['percent', 'flat'])],
            'manual_discount.value' => ['required_with:manual_discount', 'numeric', 'decimal:0,2', 'gt:0', $this->input('manual_discount.type') === 'percent' ? 'max:100' : 'max:9999999'],
            'manual_discount.scope' => ['nullable', Rule::in(['course', 'plan'])],
            // saving needs to say why: a note here or a concession reason
            'manual_discount.note' => [Rule::requiredIf($confirm && $this->filled('manual_discount') && ! $this->filled('concession_reason_id')), 'nullable', 'string', 'max:255'],
            'extra_fee_type_ids' => ['nullable', 'array', 'max:10'],
            'extra_fee_type_ids.*' => ['uuid'],
            'price_lock' => ['nullable', 'boolean'],
            'concession_reason_id' => ['nullable', 'uuid'],
            'discount_note' => ['nullable', 'string', 'max:255'],
            'payment' => ['nullable', 'array'],
            'payment.amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
            'payment.method' => ['nullable', Rule::in(PaymentMethod::values())],
            'payment.reference' => ['nullable', 'string', 'max:60'],
            'payment.scope' => ['nullable', Rule::in(['first', 'all'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['manual_discount.note.required' => __('Write why this discount is given, or pick a concession reason.')];
    }

    /** @return array<string, mixed> input for ScheduleGenerator (teacher resolved by the controller) */
    public function plan(): array
    {
        $v = $this->validated();

        return [
            'student_id' => $v['student_id'] ?? null, 'program_id' => $v['program_id'], 'pace_plan_id' => $v['pace_plan_id'], 'joining_date' => $v['joining_date'],
            'elective_course_ids' => array_key_exists('elective_course_ids', $v) ? ($v['elective_course_ids'] ?? []) : null,
            'room_id' => $v['room_id'] ?? null, 'slot_id' => $v['slot_id'] ?? null, 'slot_ids' => $v['slot_ids'] ?? null,
            'manual_discount' => $v['manual_discount'] ?? null,
            'discount_scheme_ids' => $v['discount_scheme_ids'] ?? [], 'coupon_code' => $v['coupon_code'] ?? null,
            'extra_fee_type_ids' => $v['extra_fee_type_ids'] ?? [], 'price_lock' => (bool) ($v['price_lock'] ?? false),
            'concession_reason_id' => $v['concession_reason_id'] ?? null, 'discount_note' => $v['discount_note'] ?? null,
        ];
    }
}
