<?php

namespace App\Services\Promotions;

use App\Enums\DiscountType;
use App\Models\Fee\DiscountScheme;
use App\Models\Promotions\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Public offer page data for `/o/{code}`: resolved across institutes BEFORE any tenant is known with one indexed query on the
 * unique code. It reads only the offer wording, dates and the institute name. It never reads recipients, redemptions,
 * counts or branches' private data, so nothing personal can leak through it.
 */
final class PublicOffers
{
    public static function url(string $code): string
    {
        return rtrim((string) config('app.url'), '/').'/o/'.$code;
    }

    /** @return array<string, mixed>|null */
    public static function find(string $input): ?array
    {
        $code = CouponCodes::normalize($input);
        if (strlen($code) < 4) {
            $code = '0000-IMPOSSIBLE';
        }

        $row = DB::table('coupons as c')
            ->join('offers as o', fn ($j) => $j->on('o.id', '=', 'c.offer_id')->on('o.company_id', '=', 'c.company_id'))
            ->join('discount_schemes as s', fn ($j) => $j->on('s.id', '=', 'o.discount_scheme_id')->on('s.company_id', '=', 'o.company_id'))
            ->join('companies as co', 'co.id', '=', 'c.company_id')
            ->where('c.code', $code)->whereNull('o.deleted_at')
            ->first(['c.code', 'c.expires_on', 'c.is_void', 'o.id as offer_id', 'o.company_id', 'o.headline_en', 'o.headline_ur', 'o.terms_en', 'o.terms_ur', 'o.is_paused',
                'o.accent', 'o.name', 's.type', 's.value', 's.valid_from', 's.valid_to', 's.is_active', 'co.name as institute']);
        if ($row === null) {
            return null;
        }

        $kinds = DB::table('discount_scheme_fee_kinds')->where('discount_scheme_id', DB::table('offers')->where('id', $row->offer_id)->value('discount_scheme_id'))->where('company_id', $row->company_id)->pluck('fee_kind')->all();
        $offer = new Offer(['headline_en' => $row->headline_en, 'headline_ur' => $row->headline_ur, 'terms_en' => $row->terms_en, 'terms_ur' => $row->terms_ur]);
        $scheme = new DiscountScheme(['value' => $row->value]);
        $scheme->type = DiscountType::from($row->type);
        $text = OfferText::build($offer, $scheme, $kinds);

        $today = now()->toDateString();
        $until = collect([$row->expires_on, $row->valid_to])->filter()->min();
        $status = match (true) {
            (bool) $row->is_void || (bool) $row->is_paused || ! $row->is_active => 'inactive',
            $row->valid_from !== null && $row->valid_from > $today => 'upcoming',
            $until !== null && $until < $today => 'expired',
            default => 'valid',
        };

        return $text + [
            'code' => $row->code, 'institute' => $row->institute, 'accent' => $row->accent, 'status' => $status,
            'from' => $row->valid_from, 'until' => $until,
        ];
    }
}
