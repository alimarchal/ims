<?php

namespace App\Http\Requests\Students;

use App\Services\Students\StudentRules;

class UpdateStudentRequest extends StudentFormRequest
{
    public function rules(): array
    {
        $rules = StudentRules::person();
        $rules['dob'][] = 'before:admitted_on';

        return $rules;
    }
}
