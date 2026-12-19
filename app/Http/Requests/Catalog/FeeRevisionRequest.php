<?php

namespace App\Http\Requests\Catalog;

use App\Enums\FeeRevisionScope;
use App\Services\Catalog\FeeRevisionService;
use Illuminate\Validation\Rule;

/** Wizard input, used by both the preview (no reason / fingerprint) and the apply call. */
class FeeRevisionRequest extends CatalogRequest
{
    public function rules(): array
    {
        $apply = $this->routeIs('fees.revisions.store');

        return [
            'scope' => ['required', Rule::in(['all', 'fee_type', 'program', 'course'])],
            'fee_type_ids' => ['nullable', 'array', 'max:50'],
            'fee_type_ids.*' => ['uuid', $this->existsInCompany('fee_types')],
            'program_ids' => ['exclude_unless:scope,program', 'required', 'array', 'min:1', 'max:100'],
            'program_ids.*' => ['uuid', $this->existsInCompany('programs')],
            'course_ids' => ['exclude_unless:scope,course', 'required', 'array', 'min:1', 'max:300'],
            'course_ids.*' => ['uuid', $this->existsInCompany('courses')],
            'from_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'mode' => ['required', Rule::in(['amount', 'percent'])],
            'amount' => ['exclude_unless:mode,amount', 'required', 'numeric', 'min:0', 'max:99999999'],
            'percent' => ['exclude_unless:mode,percent', 'required', 'numeric', 'decimal:0,2', 'gt:-100', 'lte:1000'],
            'round_to' => ['nullable', 'integer', Rule::in(FeeRevisionService::ROUND_STEPS)],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'branch_id' => ['nullable', 'uuid', $this->existsInCompany('branches')],
            'apply_to' => ['required', Rule::in(FeeRevisionScope::values())],
            'student_ids' => ['exclude_unless:apply_to,selected_students', 'required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['uuid', $this->existsInCompany('students')],
            'honour_price_lock' => ['required', 'boolean'],
            'title' => ['nullable', 'string', 'max:120'],
            'reason' => [$apply ? 'required' : 'nullable', 'string', 'min:3', 'max:500'],
            'fingerprint' => [$apply ? 'required' : 'nullable', 'string', 'size:64'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // scope "fee_type" needs at least one fee type
        if ($this->input('scope') === 'fee_type' && empty($this->input('fee_type_ids'))) {
            $this->merge(['fee_type_ids' => null]);
        }
    }

    public function after(): array
    {
        return [fn ($v) => $this->input('scope') === 'fee_type' && empty($this->input('fee_type_ids'))
            ? $v->errors()->add('fee_type_ids', __('Choose at least one fee type.')) : null];
    }
}
