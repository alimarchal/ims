<?php

namespace App\Http\Requests\Notifications;

use App\Models\Notifications\UserNotificationPreference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'sound_enabled' => ['sometimes', 'boolean'],
            'volume' => ['sometimes', 'integer', 'between:0,100'],
            'quiet_mode' => ['sometimes', 'boolean'],
            'reduced_motion' => ['sometimes', 'boolean'],
            'muted_levels' => ['sometimes', 'array', 'max:5'],
            'muted_levels.*' => ['string', Rule::in(UserNotificationPreference::LEVELS), 'distinct'],
        ];
    }
}
