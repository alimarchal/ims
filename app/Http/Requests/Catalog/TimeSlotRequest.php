<?php

namespace App\Http\Requests\Catalog;

class TimeSlotRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:30'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'sort' => ['nullable', 'integer', 'between:0,1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
