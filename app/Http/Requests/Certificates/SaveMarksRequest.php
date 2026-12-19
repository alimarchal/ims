<?php

namespace App\Http\Requests\Certificates;

use Illuminate\Foundation\Http\FormRequest;

class SaveMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware `permission:marks.enter` + ItemAccess scope
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'marks' => ['required', 'array', 'min:1', 'max:12'],
            'marks.*.component_id' => ['required', 'uuid', 'distinct'],
            'marks.*.obtained' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'marks.*.max' => ['nullable', 'numeric', 'gt:0', 'max:999.99'],
            'marks.*.grade' => ['nullable', 'string', 'max:10'],
            'marks.*.pass' => ['nullable', 'in:pass,fail'],
            'marks.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
