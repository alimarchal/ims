<?php

namespace App\Http\Requests\Catalog;

use App\Enums\FeeKind;
use Illuminate\Validation\Rule;

class FeeTypeRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtolower(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        $ignore = $this->route('feeType')?->getKey();

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[a-z][a-z0-9_]*$/', $this->uniqueInCompany('fee_types', 'code', $ignore)],
            'name' => ['required', 'string', 'max:80'],
            'name_ur' => ['nullable', 'string', 'max:80'],
            'kind' => ['required', Rule::in(FeeKind::values())],
            'income_account_role' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9._-]+$/i'],
            'sort' => ['nullable', 'integer', 'between:0,1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
