<?php

namespace App\Http\Requests\Students;

class StudentNoteRequest extends StudentFormRequest
{
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'min:1', 'max:5000', 'regex:/\S/']];
    }
}
