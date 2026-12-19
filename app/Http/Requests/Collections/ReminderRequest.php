<?php

namespace App\Http\Requests\Collections;

use Illuminate\Foundation\Http\FormRequest;

/** Reminders to one or many students through ONE channel; Messaging decides per student whether a consent exists. */
class ReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('collections.remind') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_ids' => ['required', 'array', 'min:1', 'max:100'],
            'student_ids.*' => ['uuid', 'distinct'],
            'channel' => ['required', 'in:whatsapp,sms,email'],
        ];
    }
}
