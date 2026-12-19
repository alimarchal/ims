<?php

namespace App\Http\Controllers\Promotions;

use App\Exceptions\RuleViolation;
use App\Http\Requests\Promotions\CouponRequest;
use App\Models\Fee\DiscountScheme;
use App\Models\Promotions\Coupon;
use App\Models\Promotions\Offer;
use App\Services\Promotions\CouponCodes;
use App\Services\Promotions\CouponGuard;
use App\Services\Promotions\CouponService;
use App\Services\Promotions\OfferText;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CouponController extends PromotionsController
{
    public function store(CouponRequest $request, Offer $offer, CouponService $coupons): RedirectResponse
    {
        $this->visible($offer);
        $v = $request->validated();
        if ($v['mode'] === 'shared') {
            $c = $coupons->shared($offer, $v['code'] ?? null, isset($v['max_uses']) ? (int) $v['max_uses'] : null, $v['expires_on'] ?? null);

            return back()->with('success', __('Coupon :code is ready.', ['code' => $c->code]));
        }
        $made = $coupons->batch($offer, (int) ($v['count'] ?? 10));

        return back()->with('success', __(':n single-use coupons are ready. Print them from "Print cards".', ['n' => $made->count()]));
    }

    public function void(Request $request, Coupon $coupon, CouponService $coupons): RedirectResponse
    {
        $this->visible(Offer::query()->findOrFail($coupon->offer_id));
        $coupons->void($coupon, $request->boolean('void', true));

        return back()->with('success', $coupon->is_void ? __('Coupon cancelled.') : __('Coupon restored.'));
    }

    /**
     * JSON for the enrolment wizard: "is this coupon good for this student and program?" with the wording to show.
     * Same rules as the real enrolment (CouponGuard), without locking or recording anything.
     */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:200'],
            'student_id' => ['nullable', 'uuid'],
            'program_id' => ['nullable', 'uuid'],
            'joining_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $code = CouponCodes::normalize($data['code']);
        if ($code === '') {
            return response()->json(['ok' => false, 'code' => '', 'message' => __('Type or scan a coupon code.')]);
        }
        $on = CarbonImmutable::parse($data['joining_date'] ?? now())->startOfDay();

        try {
            $schemeId = CouponGuard::resolve(['coupon_code' => $code, 'student_id' => $data['student_id'] ?? null, 'program_id' => $data['program_id'] ?? null], $on, false);
        } catch (RuleViolation $e) {
            return response()->json(['ok' => false, 'code' => $code, 'reason' => $e->reason, 'message' => $e->getMessage()]);
        }

        if ($schemeId === null) {
            $legacy = DiscountScheme::query()->with('feeKinds')->where('coupon_code', $code)->availableOn($on->toDateString())->first();

            return response()->json($legacy
                ? ['ok' => true, 'code' => $code, 'title' => $legacy->name, 'value' => $legacy->type->value === 'percent' ? rtrim(rtrim((string) $legacy->value, '0'), '.').'%' : 'Rs '.number_format((float) $legacy->value), 'until' => $legacy->valid_to?->format('d-M-Y')]
                : ['ok' => false, 'code' => $code, 'reason' => 'coupon_invalid', 'message' => __('Coupon ":code" does not exist.', ['code' => $code])]);
        }

        $offer = Offer::query()->whereHas('coupons', fn ($q) => $q->where('code', $code))->firstOrFail();
        $scheme = DiscountScheme::query()->with('feeKinds')->findOrFail($schemeId);
        $t = OfferText::build($offer, $scheme, $scheme->feeKinds->map(fn ($k) => $k->fee_kind->value)->all());
        $coupon = Coupon::query()->where('code', $code)->first();
        $until = CouponService::lastDay($coupon, $scheme->valid_to?->toDateString());

        // the saving is shown in the enrolment preview; here only the wording and the dates
        if ($scheme->valid_from && $scheme->valid_from->toDateString() > $on->toDateString()) {
            return response()->json(['ok' => false, 'code' => $code, 'reason' => 'discount_expired', 'message' => __('This offer starts on :date.', ['date' => $scheme->valid_from->format('d-M-Y')])]);
        }

        return response()->json(['ok' => true, 'code' => $code, 'title' => $t['headline_en'], 'value' => $t['value_en'], 'applies' => $t['applies_en'], 'until' => $until?->format('d-M-Y')]);
    }
}
