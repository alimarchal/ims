<?php

namespace App\Rules;

use App\Support\Validation\Pk;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A Pakistani mobile number in any common form (0300-1234567, 03001234567, +92 300 1234567, 92300..., 0092..., Urdu digits).
 * Store it with `Pk::mobile($value)` (E.164 `+923001234567`); requests using `NormalizesInput` already receive that form.
 */
final class PakistaniMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_scalar($value) || Pk::mobile((string) $value) === null) {
            $fail(__('Enter a Pakistani mobile number like 0300-1234567.'));
        }
    }
}
