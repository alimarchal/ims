<?php

namespace App\Services\Students;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Validates a contact `value` against its sibling `kind` (mobile = Pakistani 03xx, landline, e-mail) and refuses the same number /
 * e-mail entered twice for one person (`contacts.1.value` equal to `contacts.0.value` once both are canonical).
 */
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
            } elseif ($this->repeated($attribute, 'email', $value)) {
                $fail(__('This e-mail is already entered above.'));
            }

            return;
        }

        $e164 = ContactNormalizer::phone($value);

        if ($kind === 'mobile' && ($e164 === null || ! ContactNormalizer::isPkMobile($e164))) {
            $fail(__('Enter a Pakistani mobile number like 0300-1234567.'));
        } elseif ($kind === 'landline' && ($e164 === null || ContactNormalizer::isPkMobile($e164))) {
            $fail(__('Enter a landline number like 05822-123456.'));
        } elseif ($this->repeated($attribute, (string) $kind, $value)) {
            $fail(__('This number is already entered above.'));
        }
    }

    /** True when an earlier row of the same list (same person) holds the same canonical value. */
    private function repeated(string $attribute, string $kind, string $value): bool
    {
        if (preg_match('/^(.*)\.(\d+)\.value$/', $attribute, $m) !== 1) {
            return false;
        }

        $mine = ContactNormalizer::value($kind, $value);

        foreach ((array) Arr::get($this->data, $m[1], []) as $i => $row) {
            if ((int) $i >= (int) $m[2]) {
                break;
            }

            if (is_array($row) && isset($row['value']) && ContactNormalizer::value((string) ($row['kind'] ?? 'mobile'), (string) $row['value']) === $mine) {
                return true;
            }
        }

        return false;
    }
}
