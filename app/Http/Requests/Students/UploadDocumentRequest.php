<?php

namespace App\Http\Requests\Students;

use App\Services\Students\StudentFiles;
use App\Services\Students\StudentRules;

class UploadDocumentRequest extends StudentFormRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', StudentRules::documentType()],
            'file' => ['required', 'file', 'max:10240', in_array($this->input('kind'), StudentFiles::SINGLE, true) ? 'mimes:jpg,jpeg,png,webp' : 'mimes:jpg,jpeg,png,webp,pdf'],
        ];
    }
}
