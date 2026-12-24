<?php

namespace App\Http\Requests\Students;

use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Services\Students\StudentRules;

class UpdateStudentRequest extends StudentFormRequest
{
    public function rules(): array
    {
        // company scope applies; the controller still checks that this user may open the student
        $rules = StudentRules::person(current: Student::query()->withoutGlobalScope(BranchScope::class)->find($this->route('student')));
        $rules['dob'][] = 'before:admitted_on';

        // The edit wizard saves contacts and guardians with the person in one go; each list is only sent when it was changed.
        return $rules + [
            ...StudentRules::contacts('contacts', 12),
            'contacts' => ['sometimes', 'array', 'min:1', 'max:12'],
            ...StudentRules::guardians(),
            'guardians' => ['sometimes', 'array', 'max:4'],
            'confirm_duplicates' => ['sometimes', 'boolean'],
        ];
    }
}
