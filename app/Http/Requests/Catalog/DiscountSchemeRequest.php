<?php

namespace App\Http\Requests\Catalog;

use App\Enums\DiscountType;
use App\Enums\FeeKind;
use Illuminate\Validation\Rule;

class DiscountSchemeRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtolower(trim((string) $this->input('code'))),
            'coupon_code' => ($c = strtoupper(trim((string) $this->input('coupon_code')))) === '' ? null : $c,
        ]);
    }

    public function rules(): array
    {
        $ignore = $this->route('scheme')?->getKey();

        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[a-z][a-z0-9_]*$/', $this->uniqueInCompany('discount_schemes', 'code', $ignore)],
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(DiscountType::values())],
            'value' => ['required', 'numeric', 'gt:0', 'max:99999999', Rule::when($this->input('type') === 'percent', ['lte:100'])],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'coupon_code' => ['nullable', 'string', 'regex:/^[A-Z0-9-]{3,30}$/', $this->uniqueInCompany('discount_schemes', 'coupon_code', $ignore)],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'requires_approval' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'fee_kinds' => ['present', 'array'],
            'fee_kinds.*' => ['string', Rule::in(FeeKind::values()), 'distinct'],
        ];
    }
}
