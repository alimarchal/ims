<?php

namespace App\Http\Requests\Students;

use App\Services\Students\StudentRules;
use Illuminate\Validation\Rule;

class TransferStudentRequest extends StudentFormRequest
{
    public function rules(): array
    {
        return [
            'to_branch_id' => ['required', 'uuid', Rule::exists('branches', 'id')->where('company_id', StudentRules::companyId())->where('is_active', true)->whereNull('deleted_at')],
            // the move happens at once, so a later date would be untrue
            'effective_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->toDateString()],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
