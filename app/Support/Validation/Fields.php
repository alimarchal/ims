<?php

namespace App\Support\Validation;

use App\Rules\Cnic;
use App\Rules\PakistaniMobile;
use App\Rules\PakistaniPhone;

/**
 * Rule sets for the fields every module has, sized to the database columns (phones varchar(20) in E.164, CNIC 13 digits,
 * e-mail 190, money numeric(12,2)). Pair them with Normalize so the stored value is canonical.
 */
final class Fields
{
    private static function presence(bool $required): string
    {
        return $required ? 'required' : 'nullable';
    }

    /** @return list<mixed> */
    public static function mobile(bool $required = false): array
    {
        return [self::presence($required), 'string', 'max:20', new PakistaniMobile];
    }

    /** Mobile or landline; `$international` also allows `+<country code>` numbers. @return list<mixed> */
    public static function phone(bool $required = false, bool $international = false): array
    {
        return [self::presence($required), 'string', 'max:20', new PakistaniPhone($international)];
    }

    /** @return list<mixed> */
    public static function cnic(bool $required = false, bool $bForm = false): array
    {
        return [self::presence($required), 'string', 'max:15', $bForm ? Cnic::bForm() : new Cnic];
    }

    /** @return list<mixed> */
    public static function email(bool $required = false, int $max = 190): array
    {
        return [self::presence($required), 'string', 'email:rfc', 'max:'.$max];
    }

    /** Rupees, never negative, at most 2 decimals. @return list<mixed> */
    public static function amount(bool $required = true, bool $positive = false, string $max = '99999999.99'): array
    {
        return [self::presence($required), 'numeric', 'decimal:0,2', $positive ? 'gt:0' : 'min:0', 'max:'.$max];
    }

    /** 0-100 with at most 2 decimals. @return list<mixed> */
    public static function percent(bool $required = true): array
    {
        return [self::presence($required), 'numeric', 'decimal:0,2', 'between:0,100'];
    }

    /** Pakistani postal code (5 digits). @return list<mixed> */
    public static function postalCode(bool $required = false): array
    {
        return [self::presence($required), 'string', 'regex:/^\d{5}$/'];
    }

    /** Roll / receipt / voucher / admission numbers: letters, digits, `-` and `/`. @return list<mixed> */
    public static function code(bool $required = false, int $max = 30): array
    {
        return [self::presence($required), 'string', 'max:'.$max, 'regex:/^[A-Z0-9][A-Z0-9\/-]*$/i'];
    }
}
