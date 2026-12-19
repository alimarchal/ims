<?php

namespace App\Http\Requests\Messaging;

use App\Enums\ReminderEvent;
use App\Services\Messaging\TemplateDefaults;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // also used by Reporting > Fee reminders (reminders.manage), docs/guides/reports.md
        return ($this->user()?->can('messages.rules') || $this->user()?->can('reminders.manage')) ?? false;
    }

    public function rules(): array
    {
        return [
            'event' => ['required', Rule::in(ReminderEvent::values())],
            'offset_days' => ['required', 'integer', 'between:-365,365'],
            'template_key' => ['required', Rule::in(array_column(TemplateDefaults::KEYS, 'key'))],
            'send_time' => ['required', 'date_format:H:i'],
            'branch_id' => ['nullable', 'uuid'],
            // a programme's own rules replace the general ones for its students (ReminderPolicy::programScope)
            'program_id' => ['nullable', 'uuid', Rule::exists('programs', 'id')->where('company_id', app(CurrentTenant::class)->companyId())],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', Rule::in(['sms', 'whatsapp', 'email'])],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($this->input('event') === 'fee_overdue' && (int) $this->input('offset_days') < 1) {
                $v->errors()->add('offset_days', __('Overdue reminders go out 1 or more days after the due date.'));
            }
        }];
    }
}
