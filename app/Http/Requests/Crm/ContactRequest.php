<?php

namespace App\Http\Requests\Crm;

use App\Models\Crm\MarketingContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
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
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'source' => ['required', Rule::in(MarketingContact::SOURCES)],
            'notes' => ['nullable', 'string', 'max:500'],
            'tags' => ['nullable', 'array', 'max:15'],
            'tags.*' => ['string', 'max:40'],
            'sms_consent' => ['nullable', 'boolean'],
            'whatsapp_consent' => ['nullable', 'boolean'],
            'email_consent' => ['nullable', 'boolean'],
            'consent_source' => ['nullable', 'string', 'max:80'],
            'branch_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> */
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $v): void {
            if ($this->filled('phone') && \App\Services\Crm\Phone::normalize((string) $this->input('phone')) === null) {
                $v->errors()->add('phone', __('This does not look like a valid mobile number.'));
            }
        }];
    }
}
