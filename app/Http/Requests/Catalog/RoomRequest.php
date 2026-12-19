<?php

namespace App\Http\Requests\Catalog;

use App\Enums\RoomKind;
use Illuminate\Validation\Rule;

class RoomRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'kind' => ['required', Rule::in(RoomKind::values())],
            'capacity' => ['required', 'integer', 'between:1,500'],
            'equipment_notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
