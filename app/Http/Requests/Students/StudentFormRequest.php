<?php

namespace App\Http\Requests\Students;

use App\Support\Validation\Normalize;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the module's requests. Authorization is the route's `permission:` middleware plus the tenant scopes, so authorize()
 * is true here. Multipart requests may carry the structured data as one JSON field `payload` (files stay normal fields).
 */
abstract class StudentFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = $this->input('payload');

        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);

            if (is_array($decoded)) {
                $this->merge($decoded);
            }
        }

        // CNIC / B-Form typed with dashes or Urdu digits -> 13 digits (contacts are canonicalised by StudentService)
        Normalize::request($this, ['cnic' => 'cnic', 'guardians.*.cnic' => 'cnic']);
    }

    public function attributes(): array
    {
        return [
            'first_name' => __('first name'), 'last_name' => __('last name'), 'dob' => __('date of birth'), 'cnic' => __('CNIC'),
            'admitted_on' => __('admission date'), 'contacts.*.value' => __('number / e-mail'), 'guardians.*.name' => __('guardian name'),
            'guardians.*.cnic' => __('guardian CNIC'), 'guardians.*.contacts.*.value' => __('guardian number'),
        ];
    }

    public function messages(): array
    {
        return [
            'cnic.regex' => __('Enter the CNIC as 12345-1234567-1.'),
            'guardians.*.cnic.regex' => __('Enter the CNIC as 12345-1234567-1.'),
            'dob.before' => __('Date of birth must be before the admission date.'),
        ];
    }
}
