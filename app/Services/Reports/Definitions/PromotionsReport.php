<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Offers performance: coupons made, people reached, redeemed, expired unused, discount given and what was billed (module promotions). */
class PromotionsReport extends Report
{
    public function key(): string
    {
        return 'promotions';
    }

    public function title(): array
    {
        return ['en' => 'Offers performance', 'ur' => 'آفرز کی کارکردگی'];
    }

    public function description(): array
    {
        return ['en' => 'Per offer: coupons, people reached, redeemed, expired unused, discount given and fees billed.', 'ur' => 'ہر آفر: کوپن، پہنچے ہوئے افراد، استعمال، دی گئی رعایت۔'];
    }

    public function permission(): string
    {
        return 'promotions.view';
    }

    public function icon(): string
    {
        return 'discounts';
    }

    public function defaultSort(): string
    {
        return '-redeemed';
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'offer', 'label' => ['en' => 'Offer', 'ur' => 'آفر'], 'type' => 'text'],
            ['key' => 'discount_text', 'label' => ['en' => 'Discount', 'ur' => 'رعایت'], 'type' => 'text'],
            ['key' => 'valid_to', 'label' => ['en' => 'Ends', 'ur' => 'اختتام'], 'type' => 'date'],
            ['key' => 'coupons', 'label' => ['en' => 'Coupons', 'ur' => 'کوپن'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'people', 'label' => ['en' => 'People reached', 'ur' => 'افراد'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'redeemed', 'label' => ['en' => 'Redeemed', 'ur' => 'استعمال شدہ'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'rate', 'label' => ['en' => 'Redeemed %', 'ur' => 'استعمال %'], 'type' => 'percent', 'align' => 'end'],
            ['key' => 'expired', 'label' => ['en' => 'Expired unused', 'ur' => 'غیر استعمال شدہ'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'discount', 'label' => ['en' => 'Discount given', 'ur' => 'دی گئی رعایت'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'billed', 'label' => ['en' => 'Fees billed', 'ur' => 'بلنگ'], 'type' => 'money', 'align' => 'end', 'total' => true],
        ];
    }

    public function filters(ReportContext $c): array
    {
        return [['key' => 'q', 'type' => 'text', 'label' => ['en' => 'Offer name', 'ur' => 'آفر کا نام']]];
    }

    public function query(ReportContext $c): Builder
    {
        $scope = $c->scope();
        $today = $c->today()->toDateString();
        $branch = $scope->branchId;
        $value = Sql::text('s.value');

        $coupons = fn () => DB::table('coupons as cp')->where('cp.company_id', $scope->companyId)->whereColumn('cp.offer_id', 'o.id')->where('cp.is_void', false);
        $red = fn () => DB::table('coupon_redemptions as cr')->where('cr.company_id', $scope->companyId)->whereColumn('cr.offer_id', 'o.id')->when($branch, fn ($q) => $q->where('cr.branch_id', $branch));
        $sends = fn () => DB::table('coupon_sends as cs')->where('cs.company_id', $scope->companyId)->whereColumn('cs.offer_id', 'o.id')->where('cs.status', 'queued')->when($branch, fn ($q) => $q->where('cs.branch_id', $branch));

        $q = $c->c('offers as o')->join('discount_schemes as s', fn ($j) => $j->on('s.id', '=', 'o.discount_scheme_id')->on('s.company_id', '=', 'o.company_id'))->whereNull('o.deleted_at');
        if ($branch !== null) {
            $q->where(fn ($w) => $w->whereNotExists(fn ($x) => $x->from('offer_branches as ob')->whereColumn('ob.offer_id', 'o.id'))
                ->orWhereExists(fn ($x) => $x->from('offer_branches as ob')->whereColumn('ob.offer_id', 'o.id')->where('ob.branch_id', $branch)));
        }
        if ($term = $c->filter('q')) {
            $q->whereRaw('lower(o.name) like ?', [ReportContext::like($term)]);
        }

        return $q
            ->selectSub($coupons()->selectRaw('count(*)'), 'coupons')
            ->selectSub($sends()->selectRaw('count(distinct cs.recipient_id)'), 'people')
            ->selectSub($red()->selectRaw('count(*)'), 'redeemed')
            ->selectSub($coupons()->whereIn('cp.kind', ['personal', 'batch'])->whereRaw('coalesce(cp.expires_on, s.valid_to) < ?', [$today])
                ->whereNotExists(fn ($x) => $x->from('coupon_redemptions as r2')->whereColumn('r2.coupon_id', 'cp.id'))->selectRaw('count(*)'), 'expired')
            ->selectSub(DB::table('coupon_redemptions as cr')->join('invoice_lines as il', fn ($j) => $j->on('il.enrollment_discount_id', '=', 'cr.enrollment_discount_id')->on('il.company_id', '=', 'cr.company_id'))
                ->join('invoices as i', fn ($j) => $j->on('i.id', '=', 'il.invoice_id')->where('i.status', '<>', 'void'))
                ->where('cr.company_id', $scope->companyId)->whereColumn('cr.offer_id', 'o.id')->when($branch, fn ($x) => $x->where('cr.branch_id', $branch))->selectRaw('coalesce(sum(il.discount_amount), 0)'), 'discount')
            ->selectSub(DB::table('coupon_redemptions as cr')->join('invoices as i', fn ($j) => $j->on('i.enrollment_id', '=', 'cr.enrollment_id')->on('i.company_id', '=', 'cr.company_id')->where('i.status', '<>', 'void'))
                ->where('cr.company_id', $scope->companyId)->whereColumn('cr.offer_id', 'o.id')->when($branch, fn ($x) => $x->where('cr.branch_id', $branch))->selectRaw('coalesce(sum(i.total), 0)'), 'billed')
            ->selectRaw(Sql::text('o.id')." as row_key, o.name as offer, s.valid_to, case when s.type = 'percent' then trim(trailing '.' from trim(trailing '0' from $value))||'%' else 'Rs '||trim(trailing '.' from trim(trailing '0' from $value)) end as discount_text")
            ->selectRaw('coalesce(round(100.0 * (select count(*) from coupon_redemptions r1 where r1.company_id = ? and r1.offer_id = o.id'.($branch ? ' and r1.branch_id = ?' : '').")
                / nullif((select count(distinct s1.recipient_id) from coupon_sends s1 where s1.company_id = ? and s1.offer_id = o.id and s1.status = 'queued'".($branch ? ' and s1.branch_id = ?' : '').'), 0), 1), 0.0) as rate',
                array_values(array_filter([$scope->companyId, $branch, $scope->companyId, $branch], fn ($v) => $v !== null)));
    }
}
