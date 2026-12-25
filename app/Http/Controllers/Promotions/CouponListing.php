<?php

namespace App\Http\Controllers\Promotions;

use App\Models\Promotions\Coupon;
use App\Models\Promotions\Offer;
use App\Services\Promotions\CouponService;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The coupons of one offer with their tracking: who got it, on which channels, sent / delivered / redeemed / expired. */
class CouponListing
{
    /** @return array{data: list<array<string, mixed>>, meta: array<string, int|null>} */
    public function page(Offer $offer, Request $request): array
    {
        $status = (string) $request->input('filter.coupon_status', '');
        $term = trim((string) $request->input('filter.cq', ''));
        $schemeEnd = DB::table('discount_schemes')->forCompany()->where('id', $offer->discount_scheme_id)->value('valid_to');

        $q = Coupon::query()->where('offer_id', $offer->id)
            ->when($term !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'like', '%'.strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $term)).'%')->orWhere('recipient_name', Sql::ilike(), '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%')))
            ->addSelect(['coupons.*'])
            ->selectSub(DB::table('coupon_sends')->whereColumn('coupon_sends.coupon_id', 'coupons.id')->where('status', 'queued')->selectRaw('count(*)'), 'sent_count')
            ->selectSub(DB::table('coupon_sends')->whereColumn('coupon_sends.coupon_id', 'coupons.id')->where('status', 'skipped')->selectRaw('count(*)'), 'skipped_count')
            ->selectSub(DB::table('coupon_sends as cs')->join('message_outbox as mo', 'mo.id', '=', 'cs.outbox_id')->whereColumn('cs.coupon_id', 'coupons.id')->where('mo.status', 'sent')->selectRaw('count(*)'), 'delivered_count')
            ->selectSub(DB::table('coupon_sends')->whereColumn('coupon_sends.coupon_id', 'coupons.id')->selectRaw(Sql::join('channel', ',', distinct: true)), 'channels')
            ->selectSub(DB::table('coupon_redemptions')->whereColumn('coupon_redemptions.coupon_id', 'coupons.id')->selectRaw('count(*)'), 'used_count')
            ->selectSub(DB::table('coupon_sends')->whereColumn('coupon_sends.coupon_id', 'coupons.id')->selectRaw('max(created_at)'), 'last_sent_at')
            ->orderByDesc('created_at');

        $today = now()->toDateString();
        $page = $q->paginate(max(5, min(100, (int) $request->input('per_page', 20))))->withQueryString();
        $rows = collect($page->items())->map(function (Coupon $c) use ($schemeEnd, $today) {
            $last = CouponService::lastDay($c, $schemeEnd)?->toDateString();
            $used = (int) $c->used_count;
            $state = match (true) {
                (bool) $c->is_void => 'void',
                $used > 0 && $c->kind !== 'shared' => 'redeemed',
                $last !== null && $last < $today => 'expired',
                $used > 0 => 'in_use',
                (int) $c->sent_count > 0 => 'sent',
                default => 'new',
            };

            return ['id' => $c->id, 'code' => $c->code, 'kind' => $c->kind, 'recipient' => $c->recipient_name, 'recipient_type' => $c->recipient_type, 'max_uses' => $c->kind === 'shared' ? $c->max_uses : 1,
                'used' => $used, 'sent' => (int) $c->sent_count, 'skipped' => (int) $c->skipped_count, 'delivered' => (int) $c->delivered_count, 'channels' => $c->channels ? explode(',', $c->channels) : [],
                'last_sent_at' => $c->last_sent_at ? CarbonImmutable::parse($c->last_sent_at)->toIso8601String() : null, 'expires_on' => $last, 'state' => $state];
        });

        return [
            'data' => $status !== '' ? $rows->where('state', $status)->values()->all() : $rows->values()->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ];
    }
}
