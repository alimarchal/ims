<?php

namespace App\Http\Requests\Students;

use App\Services\Students\StudentFiles;
use App\Services\Students\StudentRules;
use Illuminate\Validation\Rule;

class AdmitStudentRequest extends StudentFormRequest
{
    public function rules(): array
    {
        $rules = StudentRules::person();
        $rules['dob'][] = 'before:admitted_on';

        return $rules + [
            'branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')->where('company_id', StudentRules::companyId())->where('is_active', true)],
            ...StudentRules::contacts('contacts', 12, true),
            'contacts' => ['required', 'array', 'min:1', 'max:12'],
            ...StudentRules::guardians(),
            'confirm_duplicates' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'cnic_front' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'cnic_back' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            // any other document type of the institute's list (Settings > Form lists)
            'documents' => ['sometimes', 'array', 'max:10'],
            'documents.*.kind' => ['required', 'string', Rule::notIn(StudentFiles::SINGLE), StudentRules::documentType()],
            'documents.*.file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ];
    }
}
