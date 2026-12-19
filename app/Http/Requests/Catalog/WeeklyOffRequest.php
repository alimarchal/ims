<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Validation\Rule;

class WeeklyOffRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'days' => ['present', 'array', 'max:6'],
            'days.*' => ['integer', 'between:0,6', 'distinct'],
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $this->companyId())],
        ];
    }
}
