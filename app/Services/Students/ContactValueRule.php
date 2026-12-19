<?php

namespace App\Services\Students;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/** Validates a contact `value` against its sibling `kind` (mobile = Pakistani 03xx, landline, e-mail). */
final class ContactValueRule implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $kind = Arr::get($this->data, (string) preg_replace('/\.value$/', '.kind', $attribute));
        $value = trim((string) $value);

        if ($kind === 'email') {
            if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $fail(__('Enter a valid e-mail address.'));
            }

            return;
        }

        $e164 = ContactNormalizer::phone($value);

        if ($kind === 'mobile' && ($e164 === null || ! ContactNormalizer::isPkMobile($e164))) {
            $fail(__('Enter a Pakistani mobile number like 0300-1234567.'));
        } elseif ($kind === 'landline' && ($e164 === null || ContactNormalizer::isPkMobile($e164))) {
            $fail(__('Enter a landline number like 05822-123456.'));
        }
    }
}
