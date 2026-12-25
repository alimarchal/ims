<?php

namespace App\Http\Requests\Catalog;

use App\Enums\DiscountType;
use Illuminate\Validation\Rule;

class LateFeeRuleRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'fee_type_id' => ['required', 'uuid', Rule::exists('fee_types', 'id')->where('company_id', $this->companyId())->where('kind', 'fine')->where('is_active', true)],
            'branch_id' => ['nullable', 'uuid', $this->existsInCompany('branches')],
            'grace_days' => ['required', 'integer', 'between:0,365'],
            'type' => ['required', Rule::in(DiscountType::values())],
            'value' => ['required', 'numeric', 'gt:0', 'max:99999999', Rule::when($this->input('type') === 'percent', ['lte:100'])],
            'cap' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
        ];
    }
}
