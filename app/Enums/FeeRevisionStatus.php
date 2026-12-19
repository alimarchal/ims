<?php

namespace App\Enums;

/** Values of fee_revisions.status (database CHECK constraint lists the same values). */
enum FeeRevisionStatus: string
{
    case Draft = 'draft';
    case Previewed = 'previewed';
    case Applied = 'applied';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Previewed => __('Previewed'),
            self::Applied => __('Applied'),
            self::Reversed => __('Reversed'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
