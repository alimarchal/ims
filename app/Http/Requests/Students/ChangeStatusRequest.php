<?php

namespace App\Http\Requests\Students;

use App\Services\Students\StudentRules;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends StudentFormRequest
{
    public function rules(): array
    {
        return [
            'status_id' => ['required', 'uuid', Rule::exists('student_statuses', 'id')->where('company_id', StudentRules::companyId())->where('is_active', true)],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
