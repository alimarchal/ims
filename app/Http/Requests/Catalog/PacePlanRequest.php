<?php

namespace App\Http\Requests\Catalog;

class PacePlanRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtolower(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        $ignore = $this->route('pacePlan')?->getKey();

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[a-z][a-z0-9_]*$/', $this->uniqueInCompany('pace_plans', 'code', $ignore)],
            'name' => ['required', 'string', 'max:60'],
            'name_ur' => ['nullable', 'string', 'max:60'],
            'hours_per_day' => ['required', 'numeric', 'gt:0', 'lte:12'],
            'sort' => ['nullable', 'integer', 'between:0,1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
