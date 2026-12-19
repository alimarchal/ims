<?php

namespace App\Http\Requests\Catalog;

use App\Enums\HolidayKind;
use Illuminate\Validation\Rule;

class HolidayRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'name' => ['required', 'string', 'max:120'],
            'name_ur' => ['nullable', 'string', 'max:120'],
            'kind' => ['required', Rule::in(HolidayKind::values())],
            'is_closed' => ['sometimes', 'boolean'],
            // NULL = every branch (head office only), else one branch the user can access
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', $this->companyId())],
        ];
    }
}
