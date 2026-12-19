<?php

namespace App\Http\Requests\Crm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: crm.campaigns
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'audience' => ['required', 'array'],
            'audience.students' => ['nullable', 'array'],
            'audience.students.enabled' => ['nullable', 'boolean'],
            'audience.students.branch_id' => ['nullable', 'uuid'],
            'audience.students.program_id' => ['nullable', 'uuid'],
            'audience.students.statuses' => ['nullable', 'array', 'max:10'],
            'audience.students.statuses.*' => ['string', 'max:30'],
            'audience.students.fee' => ['nullable', Rule::in(['any', 'any_due', 'overdue', 'due_soon'])],
            'audience.leads' => ['nullable', 'array'],
            'audience.leads.enabled' => ['nullable', 'boolean'],
            'audience.leads.branch_id' => ['nullable', 'uuid'],
            'audience.leads.program_id' => ['nullable', 'uuid'],
            'audience.leads.statuses' => ['nullable', 'array', 'max:10'],
            'audience.leads.statuses.*' => ['string', 'max:20'],
            'audience.contacts' => ['nullable', 'array'],
            'audience.contacts.enabled' => ['nullable', 'boolean'],
            'audience.contacts.branch_id' => ['nullable', 'uuid'],
            'audience.contacts.tags' => ['nullable', 'array', 'max:20'],
            'audience.contacts.tags.*' => ['string', 'max:40'],
            'audience.contacts.source' => ['nullable', 'string', 'max:20'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(['sms', 'whatsapp', 'email'])],
            'locale' => ['required', Rule::in(['en', 'ur'])],
            'template_key' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_.]+$/'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'min:3', 'max:1500'],
            'when' => ['required', Rule::in(['now', 'later'])],
            'scheduled_at' => ['nullable', 'required_if:when,later', 'date', 'after:now'],
        ];
    }
}
