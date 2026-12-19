<?php

namespace App\Services\Promotions;

use App\Models\Fee\DiscountScheme;
use App\Models\Promotions\Offer;
use Carbon\CarbonInterface;

/**
 * The wording of an offer in English and Urdu, built from the real discount (so a card can never promise something the
 * billing rule does not give). Staff may override the headline and terms; the value line and the "applies to" line stay computed.
 */
final class OfferText
{
    /** @var array<string, array{en: string, ur: string}> */
    private const KINDS = [
        'registration' => ['en' => 'registration fee', 'ur' => 'رجسٹریشن فیس'],
        'tuition' => ['en' => 'tuition fee', 'ur' => 'ٹیوشن فیس'],
        'diploma' => ['en' => 'certificate fee', 'ur' => 'سرٹیفکیٹ فیس'],
        'exam' => ['en' => 'exam fee', 'ur' => 'امتحانی فیس'],
        'material' => ['en' => 'material fee', 'ur' => 'مواد کی فیس'],
        'other' => ['en' => 'other fees', 'ur' => 'دیگر فیس'],
    ];

    /**
     * @param  list<string>  $kinds  fee kinds of the scheme (empty = every fee)
     * @return array{value_en: string, value_ur: string, applies_en: string, applies_ur: string, headline_en: string, headline_ur: string, free: bool, terms_en: string, terms_ur: string}
     */
    public static function build(Offer $offer, DiscountScheme $scheme, array $kinds): array
    {
        $isPercent = $scheme->type->value === 'percent';
        $amount = (float) $scheme->value;
        $free = $isPercent && $amount >= 100;
        $num = rtrim(rtrim(number_format($amount, 2, '.', ','), '0'), '.');

        $parts = array_values(array_filter($kinds, fn ($k) => isset(self::KINDS[$k])));
        $en = $parts === [] ? 'all fees' : implode(' & ', array_map(fn ($k) => self::KINDS[$k]['en'], $parts));
        $ur = $parts === [] ? 'تمام فیس' : implode(' اور ', array_map(fn ($k) => self::KINDS[$k]['ur'], $parts));

        $valueEn = $free ? 'FREE' : ($isPercent ? $num.'% OFF' : 'Rs '.$num.' OFF');
        $valueUr = $free ? 'مفت' : ($isPercent ? $num.' فیصد رعایت' : $num.' روپے رعایت');

        return [
            'value_en' => $valueEn, 'value_ur' => $valueUr,
            'applies_en' => ucfirst($en), 'applies_ur' => $ur,
            'headline_en' => $offer->headline_en ?: ($free ? 'Free '.$en : ($isPercent ? $num.'% off '.$en : 'Rs '.$num.' off '.$en)),
            'headline_ur' => $offer->headline_ur ?: ($free ? $ur.' مفت' : ($isPercent ? $ur.' پر '.$num.' فیصد رعایت' : $ur.' پر '.$num.' روپے رعایت')),
            'free' => $free,
            'terms_en' => (string) $offer->terms_en, 'terms_ur' => (string) $offer->terms_ur,
        ];
    }

    public static function date(?CarbonInterface $d): string
    {
        return $d ? $d->format('d M Y') : '';
    }
}
