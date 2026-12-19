<?php

namespace App\Http\Requests\Students;

use App\Services\Students\StudentRules;

class SyncContactsRequest extends StudentFormRequest
{
    public function rules(): array
    {
        return [
            ...StudentRules::contacts('contacts', 12, true),
            'contacts' => ['required', 'array', 'min:1', 'max:12'],
            'confirm_duplicates' => ['sometimes', 'boolean'],
        ];
    }
}
