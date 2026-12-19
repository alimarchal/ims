<?php

namespace App\Http\Requests\Promotions;

use App\Services\Promotions\OfferSender;
use App\Services\Promotions\Recipients;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'offer_id' => ['required', 'uuid'],
            'coupon_id' => ['nullable', 'uuid'],
            'recipients' => ['required', 'array', 'min:1', 'max:200'],
            'recipients.*.type' => ['required', Rule::in(Recipients::TYPES)],
            'recipients.*.id' => ['required', 'uuid'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(OfferSender::CHANNELS)],
            'locale' => ['required', Rule::in(['en', 'ur'])],
            'body' => ['required', 'string', 'min:10', 'max:1000'],
            'subject' => ['nullable', 'string', 'max:150'],
        ];
    }
}
