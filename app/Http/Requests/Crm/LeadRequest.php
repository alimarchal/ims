<?php

namespace App\Http\Requests\Crm;

use App\Models\Crm\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Quick-add / edit of an inquiry. Whitelisted fields only; programmes and the assignee are re-checked against the tenant in LeadService. */
class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: crm.manage
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'required_without:email'],
            'phone2' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'source' => ['required', Rule::in(Lead::SOURCES)],
            'preferred_time' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'program_ids' => ['nullable', 'array', 'max:10'],
            'program_ids.*' => ['uuid', Rule::exists('programs', 'id')->where('company_id', app(\App\Support\Tenancy\CurrentTenant::class)->companyId())],
            'assigned_to' => ['nullable', 'integer'],
            'next_follow_up_on' => ['nullable', 'date'],
            'consent_messages' => ['nullable', 'boolean'],
            'branch_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.required_without' => __('Enter a mobile number or an e-mail.')];
    }

    protected function prepareForValidation(): void
    {
        $phone = \App\Services\Crm\Phone::normalize($this->input('phone'));
        $this->merge(['phone' => $this->filled('phone') && $phone === null ? $this->input('phone') : $phone]);
    }

    /** @return array<string, mixed> */
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $v): void {
            foreach (['phone', 'phone2'] as $f) {
                if ($this->filled($f) && \App\Services\Crm\Phone::normalize((string) $this->input($f)) === null) {
                    $v->errors()->add($f, __('This does not look like a valid mobile number.'));
                }
            }
        }];
    }
}
