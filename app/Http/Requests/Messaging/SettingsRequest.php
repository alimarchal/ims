<?php

namespace App\Http\Requests\Messaging;

use App\Services\Messaging\TemplateDefaults;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('messages.settings') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $recipients = $this->input('weekly_summary.recipients');

        if (is_string($recipients)) {
            $this->merge(['weekly_summary' => array_merge((array) $this->input('weekly_summary'), ['recipients' => preg_split('/[\s,;]+/', trim($recipients), -1, PREG_SPLIT_NO_EMPTY) ?: []])]);
        }
    }

    public function rules(): array
    {
        $keys = array_column(TemplateDefaults::KEYS, 'key');

        return [
            'default_channels' => ['required', 'array', 'min:1'],
            'default_channels.*' => ['string', Rule::in(['sms', 'whatsapp', 'email'])],
            'default_locale' => ['required', Rule::in(['en', 'ur'])],
            'quiet_hours.start' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours.end'],
            'quiet_hours.end' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours.start'],
            'daily_cap' => ['required', 'integer', 'min:0', 'max:100000'],
            'weekly_summary.enabled' => ['required', 'boolean'],
            'weekly_summary.recipients' => ['nullable', 'array', 'max:10'],
            'weekly_summary.recipients.*' => ['email:rfc', 'max:190'],
            'weekly_summary.weekday' => ['required', 'integer', 'between:0,6'],
            'weekly_summary.hour' => ['required', 'integer', 'between:0,23'],
            'ai_enabled' => ['required', 'boolean'],
            'ai_daily_calls' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'wa_templates' => ['nullable', 'array'],
            'wa_templates.*' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9_]*$/'],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            if ($this->boolean('weekly_summary.enabled') && ! $this->input('weekly_summary.recipients')) {
                $v->errors()->add('weekly_summary.recipients', __('Add at least one e-mail address.'));
            }
        }];
    }
}
