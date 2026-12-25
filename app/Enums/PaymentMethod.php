<?php

namespace App\Enums;

/** Values of payments.method / refunds.method (database CHECK constraint lists the same values). */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Cheque = 'cheque';
    case Jazzcash = 'jazzcash';
    case Easypaisa = 'easypaisa';
    case Card = 'card';
    /** Advance that moved with a student to another branch: no money was received, so a person can never choose it. */
    case Transfer = 'transfer';

    /** @param  string|null  $locale  'en' on the printed documents, which are in English */
    public function label(?string $locale = null): string
    {
        return match ($this) {
            self::Cash => __('Cash', [], $locale),
            self::Bank => __('Bank transfer', [], $locale),
            self::Cheque => __('Cheque', [], $locale),
            self::Jazzcash => __('JazzCash', [], $locale),
            self::Easypaisa => __('Easypaisa', [], $locale),
            self::Card => __('Card', [], $locale),
            self::Transfer => __('Moved from another branch', [], $locale),
        };
    }

    /** Methods by which money is received or paid back: the choices on every form. @return list<self> */
    public static function real(): array
    {
        return array_values(array_filter(self::cases(), fn (self $m) => $m !== self::Transfer));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::real(), 'value');
    }
}
