<?php

namespace App\Http\Requests\Messaging;

use App\Enums\StudentStatusCode;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Audience + message of a bulk send/announcement. Whitelisted fields only. */
class ComposeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('messages.send') ?? false;
    }

    public function rules(): array
    {
        $company = app(CurrentTenant::class)->companyId();

        return [
            'branch_id' => ['nullable', 'uuid'],
            'program_id' => ['nullable', 'uuid', Rule::exists('programs', 'id')->where('company_id', $company)],
            'statuses' => ['nullable', 'array', 'max:10'],
            'statuses.*' => ['string', Rule::in(StudentStatusCode::values())],
            'fee' => ['nullable', Rule::in(['any', 'overdue', 'due_soon', 'any_due'])],
            'due_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'student_ids' => ['nullable', 'array', 'max:500'],
            'student_ids.*' => ['uuid'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', Rule::in(['sms', 'whatsapp', 'email'])],
            'locale' => ['required', Rule::in(['en', 'ur'])],
            'subject' => ['nullable', 'string', 'max:150'],
            'body' => [$this->routeIs('messages.compose.preview') ? 'nullable' : 'required', 'string', 'min:3', 'max:900'],
            'token' => ['nullable', 'uuid'],
        ];
    }
}
