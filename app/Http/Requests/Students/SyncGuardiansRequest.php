<?php

namespace App\Http\Requests\Students;

use App\Services\Students\StudentRules;

class SyncGuardiansRequest extends StudentFormRequest
{
    public function rules(): array
    {
        return ['guardians' => ['present', 'array', 'max:4'], ...array_diff_key(StudentRules::guardians(), ['guardians' => true])];
    }
}
