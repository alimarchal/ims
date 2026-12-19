<?php

namespace App\Http\Requests\Promotions;

use App\Models\Promotions\Offer;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware carries the permission
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $company = app(CurrentTenant::class)->companyId();
        $in = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company);

        return [
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['percent', 'flat'])],
            'value' => ['required', 'numeric', 'gt:0', 'max:'.($this->input('type') === 'percent' ? 100 : 9999999)],
            'fee_kinds' => ['nullable', 'array', 'max:6'],
            'fee_kinds.*' => [Rule::in(['registration', 'tuition', 'diploma', 'exam', 'material', 'other'])],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'requires_approval' => ['boolean'],
            'one_per_student' => ['boolean'],
            'stackable' => ['boolean'],
            'branch_ids' => ['nullable', 'array', 'max:50'],
            'branch_ids.*' => ['uuid', $in('branches')],
            'program_ids' => ['nullable', 'array', 'max:100'],
            'program_ids.*' => ['uuid', $in('programs')],
            'course_ids' => ['nullable', 'array', 'max:100'],
            'course_ids.*' => ['uuid', $in('courses')],
            'headline_en' => ['nullable', 'string', 'max:80'],
            'headline_ur' => ['nullable', 'string', 'max:120'],
            'terms_en' => ['nullable', 'string', 'max:600'],
            'terms_ur' => ['nullable', 'string', 'max:600'],
            'design' => ['required', Rule::in(Offer::DESIGNS)],
            'accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        $v = $this->validated();
        foreach (['headline_en', 'headline_ur', 'terms_en', 'terms_ur'] as $k) {
            $v[$k] = isset($v[$k]) && trim((string) $v[$k]) !== '' ? trim((string) $v[$k]) : null;
        }

        return $v;
    }
}
