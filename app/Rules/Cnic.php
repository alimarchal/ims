<?php

namespace App\Rules;

use App\Support\Validation\Pk;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * CNIC / B-Form: 13 digits written 12345-1234567-1 (dashes optional, Urdu digits accepted) that pass a sanity check
 * (province digit 1-9, not a placeholder like 00000-0000000-0). Store with `Pk::cnic($value)` (13 digits).
 */
final class Cnic implements ValidationRule
{
    /** @param 'cnic'|'bform' $kind only changes the wording of the message */
    public function __construct(private readonly string $kind = 'cnic') {}

    public static function bForm(): self
    {
        return new self('bform');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $raw = is_scalar($value) ? (string) $value : '';
        $digits = Pk::cnic($raw);
        $format = preg_match('/^\s*\d{5}[-\s]?\d{7}[-\s]?\d\s*$/', Pk::latinDigits($raw)) === 1;

        if ($digits === null || ! $format) {
            $fail($this->kind === 'bform'
                ? __('Enter the CNIC / B-Form number as 12345-1234567-1 (13 digits).')
                : __('Enter the CNIC as 12345-1234567-1.'));

            return;
        }

        if (! Pk::cnicPlausible($digits)) {
            $fail(__('This CNIC number does not look real. Check it against the card.'));
        }
    }
}
