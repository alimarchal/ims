<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Validation\Rule;

/** New rate (POST) or correction of an unused one (PUT: amount + note only). */
class FeeRateRequest extends CatalogRequest
{
    public function rules(): array
    {
        if ($this->isMethod('PUT')) {
            return ['amount' => ['required', 'numeric', 'min:0', 'max:99999999'], 'reason' => ['nullable', 'string', 'max:255']];
        }

        return [
            'fee_type_id' => ['required', 'uuid', $this->existsInCompany('fee_types')],
            'target' => ['required', Rule::in(['global', 'course', 'program'])],
            'course_id' => ['exclude_unless:target,course', 'required', 'uuid', $this->existsInCompany('courses')],
            'program_id' => ['exclude_unless:target,program', 'required', 'uuid', $this->existsInCompany('programs')],
            'pace_plan_id' => ['nullable', 'uuid', $this->existsInCompany('pace_plans')],
            'branch_id' => ['nullable', 'uuid', $this->existsInCompany('branches')],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
