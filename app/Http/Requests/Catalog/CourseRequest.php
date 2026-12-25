<?php

namespace App\Http\Requests\Catalog;

use App\Enums\CourseCategory;
use App\Enums\DurationUnit;
use App\Enums\RoomKind;
use Illuminate\Validation\Rule;

class CourseRequest extends CatalogRequest
{
    /** Course columns (the rest of the payload is teachers / first price). @return array<string, mixed> */
    public function course(): array
    {
        $v = collect($this->validated())->except(['teachers', 'tuition_amount'])->all();
        if (array_key_exists('duration_value', $v) && $v['duration_value'] === null) {
            $v['duration_unit'] = null;
        }

        return $v;
    }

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
            'category' => ['sometimes', Rule::in(CourseCategory::values())],
            'duration_value' => ['nullable', 'integer', 'between:1,400', 'required_with:duration_unit'],
            'duration_unit' => ['nullable', Rule::in(DurationUnit::values()), 'required_with:duration_value'],
            'hours_per_day' => ['nullable', 'numeric', 'gt:0', 'max:12'],
            'room_kind' => ['nullable', Rule::in(RoomKind::values())],
            'teachers' => ['sometimes', 'array', 'max:5'],
            'teachers.*.id' => ['required', 'uuid'],
            'teachers.*.role' => ['nullable', 'string', 'max:40'],
            'tuition_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'nvqf_level' => ['nullable', 'integer', 'between:1,8'],
            'software_version' => ['nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
