<?php

namespace App\Http\Requests\Students;

use App\Enums\StudentDocumentKind;
use Illuminate\Validation\Rule;

class UploadDocumentRequest extends StudentFormRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(StudentDocumentKind::values())],
            'file' => ['required', 'file', 'max:10240', $this->input('kind') === 'other' ? 'mimes:jpg,jpeg,png,webp,pdf' : 'mimes:jpg,jpeg,png,webp'],
        ];
    }
}
