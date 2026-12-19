<?php

namespace App\Services\Promotions;

use App\Exceptions\RuleViolation;
use App\Models\Fee\DiscountScheme;
use App\Models\Fee\DiscountSchemeFeeKind;
use App\Models\Promotions\Offer;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates and edits an offer together with its discount scheme (one transaction). The scheme is what billing enforces
 * (value, dates, cap, approval); the offer adds scope lists, wording and design.
 */
final class OfferService
{
    public function __construct(private readonly CurrentTenant $tenant, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $d validated by OfferRequest */
    public function create(array $d): Offer
    {
        return DB::transaction(function () use ($d) {
            $scheme = new DiscountScheme;
            $scheme->fill($this->schemeFields($d) + ['code' => 'offer_'.Str::lower(Str::random(10)), 'is_active' => true])->save();
            $this->syncKinds($scheme, $d['fee_kinds'] ?? []);

            $offer = new Offer;
            $offer->fill($this->offerFields($d));
            $offer->discount_scheme_id = $scheme->id;
            $offer->created_by = $this->tenant->user()?->id;
            $offer->save();
            $this->syncScope($offer, $d);

            $this->audit->log('offer.created', $offer, ['name' => $offer->name, 'value' => $d['value'], 'type' => $d['type']]);

            return $offer;
        });
    }

    /** @param array<string, mixed> $d */
    public function update(Offer $offer, array $d): Offer
    {
        return DB::transaction(function () use ($offer, $d) {
            $scheme = DiscountScheme::query()->whereKey($offer->discount_scheme_id)->lockForUpdate()->firstOrFail();
            $scheme->fill($this->schemeFields($d))->save();
            $this->syncKinds($scheme, $d['fee_kinds'] ?? []);
            $offer->fill($this->offerFields($d))->save();
            $this->syncScope($offer, $d);
            $this->audit->log('offer.updated', $offer, ['name' => $offer->name]);

            return $offer;
        });
    }

    public function pause(Offer $offer, bool $paused): void
    {
        $offer->forceFill(['is_paused' => $paused])->save();
        $this->audit->log($paused ? 'offer.paused' : 'offer.resumed', $offer);
    }

    public function delete(Offer $offer): void
    {
        if (DB::table('coupon_redemptions')->where('offer_id', $offer->id)->exists()) {
            throw new RuleViolation('offer_in_use', __('Students already used this offer. Pause it instead.'));
        }
        DB::transaction(function () use ($offer) {
            $schemeId = $offer->discount_scheme_id;
            DB::table('coupon_sends')->where('offer_id', $offer->id)->delete();
            DB::table('coupons')->where('offer_id', $offer->id)->delete();
            $offer->forceDelete();
            DB::table('discount_scheme_fee_kinds')->where('discount_scheme_id', $schemeId)->delete();
            DB::table('discount_schemes')->where('id', $schemeId)->delete();
            $this->audit->log('offer.deleted', null, ['offer' => $offer->id, 'name' => $offer->name]);
        });
    }

    /** @param array<string, mixed> $d @return array<string, mixed> */
    private function schemeFields(array $d): array
    {
        return [
            'name' => $d['name'], 'type' => $d['type'], 'value' => $d['value'],
            'valid_from' => $d['valid_from'] ?? null, 'valid_to' => $d['valid_to'] ?? null,
            'max_redemptions' => $d['max_redemptions'] ?? null, 'requires_approval' => (bool) ($d['requires_approval'] ?? false),
        ];
    }

    /** @param array<string, mixed> $d @return array<string, mixed> */
    private function offerFields(array $d): array
    {
        return [
            'name' => $d['name'], 'headline_en' => $d['headline_en'] ?? null, 'headline_ur' => $d['headline_ur'] ?? null,
            'terms_en' => $d['terms_en'] ?? null, 'terms_ur' => $d['terms_ur'] ?? null,
            'design' => $d['design'] ?? 'classic', 'accent' => $d['accent'] ?? '#0A66C2',
            'one_per_student' => (bool) ($d['one_per_student'] ?? true), 'stackable' => (bool) ($d['stackable'] ?? false),
        ];
    }

    /** @param list<string> $kinds */
    private function syncKinds(DiscountScheme $scheme, array $kinds): void
    {
        DiscountSchemeFeeKind::query()->where('discount_scheme_id', $scheme->id)->whereNotIn('fee_kind', $kinds ?: ['-'])->delete();
        $have = DiscountSchemeFeeKind::query()->where('discount_scheme_id', $scheme->id)->pluck('fee_kind')->map(fn ($k) => $k->value)->all();
        foreach (array_diff($kinds, $have) as $kind) {
            (new DiscountSchemeFeeKind)->fill(['discount_scheme_id' => $scheme->id, 'fee_kind' => $kind])->save();
        }
    }

    /** @param array<string, mixed> $d */
    private function syncScope(Offer $offer, array $d): void
    {
        $company = $offer->company_id;
        $branches = $this->limitBranches($d['branch_ids'] ?? []);
        foreach ([['offer_branches', 'branch_id', $branches], ['offer_programs', 'program_id', $d['program_ids'] ?? []], ['offer_courses', 'course_id', $d['course_ids'] ?? []]] as [$table, $col, $ids]) {
            DB::table($table)->where('offer_id', $offer->id)->delete();
            if ($ids !== []) {
                DB::table($table)->insert(array_map(fn ($id) => ['company_id' => $company, 'offer_id' => $offer->id, $col => $id], array_values(array_unique($ids))));
            }
        }
    }

    /**
     * Staff pinned to some branches can only make offers for those branches; "all branches" is for people who see them all.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function limitBranches(array $ids): array
    {
        if ($this->tenant->user() === null) {
            return array_values($ids); // system / console context: nobody to limit
        }
        $mine = $this->tenant->accessibleBranchIds();
        $companyBranches = DB::table('branches')->where('company_id', $this->tenant->companyId())->count();
        if ($ids === []) {
            return count($mine) >= $companyBranches ? [] : $mine;
        }
        $ids = array_values(array_intersect($ids, $mine));
        if ($ids === []) {
            throw new RuleViolation('offer_branch_forbidden', __('You can only make offers for your own branches.'));
        }

        return $ids;
    }
}
