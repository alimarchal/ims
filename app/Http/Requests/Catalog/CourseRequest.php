<?php

namespace App\Http\Requests\Catalog;

class CourseRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        $ignore = $this->route('course')?->getKey();

        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', $this->uniqueInCompany('courses', 'code', $ignore)],
            'name' => ['required', 'string', 'max:120'],
            'name_ur' => ['nullable', 'string', 'max:120'],
            'credit_hours' => ['required', 'integer', 'between:1,2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
