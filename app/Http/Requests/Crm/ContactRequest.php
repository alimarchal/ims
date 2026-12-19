<?php

namespace App\Http\Requests\Crm;

use App\Http\Requests\Concerns\NormalizesInput;
use App\Models\Crm\MarketingContact;
use App\Support\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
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
            'email' => Fields::email(),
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

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.required_without' => __('Enter a mobile number or an e-mail.')];
    }

    /** @return array<string, string> */
    protected function normalize(): array
    {
        return ['phone' => 'phone_intl', 'email' => 'email', 'name' => 'text'];
    }
}
