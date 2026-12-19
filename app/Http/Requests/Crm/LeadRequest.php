<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Crm\Lead;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Quick-add / edit of an inquiry. Whitelisted fields only; programmes and the assignee are re-checked against the tenant in LeadService. */
class LeadRequest extends FormRequest
{
    use NormalizesInput;

    public function authorize(): bool
    {
        return true; // route middleware: crm.manage
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => [...Fields::phone(international: true), 'required_without:email'],
            'phone2' => Fields::phone(international: true),
            'email' => Fields::email(),
            'source' => ['required', Rule::in(Lead::SOURCES)],
            'preferred_time' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'program_ids' => ['nullable', 'array', 'max:10'],
            'program_ids.*' => ['uuid', Rule::exists('programs', 'id')->where('company_id', app(CurrentTenant::class)->companyId())],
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

    /** Phones become E.164 (overseas numbers keep their + code), e-mail lower-case. @return array<string, string> */
    protected function normalize(): array
    {
        return ['phone' => 'phone_intl', 'phone2' => 'phone_intl', 'email' => 'email', 'name' => 'text'];
    }
}
