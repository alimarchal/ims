<?php

namespace App\Rules;

use App\Support\Validation\Pk;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Mobile or landline (051-1234567, 05822-123456, +92 ...). `international: true` also accepts other countries' numbers written
 * with their `+` code (CRM inquiries from overseas). `landlineOnly: true` refuses mobiles. Stored as E.164 via `Pk::phone()`.
 */
final class PakistaniPhone implements ValidationRule
{
    public function __construct(private readonly bool $international = false, private readonly bool $landlineOnly = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = is_scalar($value) ? (string) $value : '';

        if ($this->landlineOnly) {
            if (Pk::landline($value) === null) {
                $fail(__('Enter a landline number like 051-1234567.'));
            }

            return;
        }

        if (Pk::phone($value, $this->international) === null) {
            $fail(__('Enter a phone number like 0300-1234567 or 051-1234567.'));
        }
    }
}
