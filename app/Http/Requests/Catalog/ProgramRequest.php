<?php

namespace App\Http\Requests\Catalog;

use App\Enums\BillingMode;
use App\Enums\CourseCategory;
use App\Enums\CourseMode;
use App\Enums\ProgramKind;
use Illuminate\Validation\Rule;

class ProgramRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        $ignore = $this->route('program')?->getKey();

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', $this->uniqueInCompany('programs', 'code', $ignore)],
            'name' => ['required', 'string', 'max:120'],
            'name_ur' => ['nullable', 'string', 'max:120'],
            'kind' => ['required', Rule::in(ProgramKind::values())],
            'duration_months' => ['nullable', 'integer', 'between:1,60'],
            'category' => ['sometimes', Rule::in(CourseCategory::values())],
            'billing_mode' => ['sometimes', Rule::in(BillingMode::values())],
            'course_mode' => ['sometimes', Rule::in(CourseMode::values())],
            'nvqf_level' => ['nullable', 'integer', 'between:1,8'],
            'note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
