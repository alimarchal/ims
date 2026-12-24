<?php

namespace App\Http\Requests\Lifecycle;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Freeze / mark inactive / re-join / drop / complete: whitelisted fields (the permission is checked by the route). */
class LifecycleActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $preview = $this->routeIs('lifecycle.preview');

        return [
            'action' => [$preview ? 'required' : 'prohibited', 'string', Rule::in(['freeze', 'inactive', 'rejoin', 'drop', 'complete'])],
            'effective_on' => ['nullable', 'date_format:Y-m-d'],
            'return_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_on'],
            'reason' => [$preview ? 'nullable' : 'required', 'string', 'min:3', 'max:255'],
            'expected_status' => [$preview ? 'nullable' : 'required', 'string', Rule::in(['active', 'frozen', 'inactive', 'completed', 'dropped', 'transferred'])],
            'void_invoice_ids' => ['nullable', 'array', 'max:100'],
            'void_invoice_ids.*' => ['uuid'],
            // re-join: another room and other hours than before the break (both or neither)
            'room_id' => ['nullable', 'uuid', 'required_with:slot_ids', Rule::prohibitedIf(($preview ? $this->input('action') : $this->route('action')) !== 'rejoin')],
            'slot_ids' => ['nullable', 'array', 'min:1', 'max:12', 'required_with:room_id'],
            'slot_ids.*' => ['uuid', 'distinct'],
            'refund_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'refund_method' => ['nullable', Rule::in(array_column(PaymentMethod::cases(), 'value'))],
        ];
    }
}
