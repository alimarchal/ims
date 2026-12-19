<?php

namespace App\Http\Requests\Promotions;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['shared', 'batch'])],
            'code' => ['nullable', 'string', 'max:24', 'regex:/^[A-Za-z0-9-]{4,24}$/'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'count' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
