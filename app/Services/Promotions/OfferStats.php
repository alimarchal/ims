<?php

namespace App\Services\Promotions;

use Illuminate\Support\Facades\DB;

/** Sent / redeemed / saving numbers of offers, in a handful of grouped queries (no per-row queries). */
final class OfferStats
{
    /**
     * @param  list<string>  $offerIds
     * @return array<string, array{coupons: int, people: int, messages: int, delivered: int, skipped: int, redeemed: int, discount: string, billed: string}>
     */
    public static function for(array $offerIds): array
    {
        $blank = ['coupons' => 0, 'people' => 0, 'messages' => 0, 'delivered' => 0, 'skipped' => 0, 'redeemed' => 0, 'discount' => '0.00', 'billed' => '0.00'];
        $out = array_fill_keys($offerIds, $blank);
        if ($offerIds === []) {
            return $out;
        }

        foreach (DB::table('coupons')->forCompany()->whereIn('offer_id', $offerIds)->where('is_void', false)->groupBy('offer_id')->selectRaw('offer_id, count(*) as n')->get() as $r) {
            $out[$r->offer_id]['coupons'] = (int) $r->n;
        }

        $sends = DB::table('coupon_sends as cs')->forCompany()->forBranch()->leftJoin('message_outbox as mo', 'mo.id', '=', 'cs.outbox_id')->whereIn('cs.offer_id', $offerIds)->groupBy('cs.offer_id')
            ->selectRaw("cs.offer_id, count(distinct cs.recipient_id) filter (where cs.status = 'queued') as people, count(*) filter (where cs.status = 'queued') as messages,
                count(*) filter (where mo.status = 'sent') as delivered, count(*) filter (where cs.status = 'skipped') as skipped")->get();
        foreach ($sends as $r) {
            $out[$r->offer_id] = array_merge($out[$r->offer_id], ['people' => (int) $r->people, 'messages' => (int) $r->messages, 'delivered' => (int) $r->delivered, 'skipped' => (int) $r->skipped]);
        }

        $red = DB::table('coupon_redemptions as cr')->forCompany()->forBranch()->leftJoin('invoice_lines as il', 'il.enrollment_discount_id', '=', 'cr.enrollment_discount_id')
            ->leftJoin('invoices as i', fn ($j) => $j->on('i.id', '=', 'il.invoice_id')->where('i.status', '<>', 'void'))->whereIn('cr.offer_id', $offerIds)->groupBy('cr.offer_id')
            ->selectRaw('cr.offer_id, count(distinct cr.id) as n, coalesce(sum(il.discount_amount) filter (where i.id is not null), 0) as discount')->get();
        foreach ($red as $r) {
            $out[$r->offer_id]['redeemed'] = (int) $r->n;
            $out[$r->offer_id]['discount'] = number_format((float) $r->discount, 2, '.', '');
        }

        $billed = DB::table('coupon_redemptions as cr')->forCompany()->forBranch()->join('invoices as i', fn ($j) => $j->on('i.enrollment_id', '=', 'cr.enrollment_id')->where('i.status', '<>', 'void'))
            ->whereIn('cr.offer_id', $offerIds)->groupBy('cr.offer_id')->selectRaw('cr.offer_id, sum(i.total) as billed')->get();
        foreach ($billed as $r) {
            $out[$r->offer_id]['billed'] = number_format((float) $r->billed, 2, '.', '');
        }

        return $out;
    }
}
