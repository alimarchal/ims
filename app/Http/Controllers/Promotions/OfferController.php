<?php

namespace App\Http\Controllers\Promotions;

use App\Enums\DiscountType;
use App\Http\Requests\Promotions\OfferRequest;
use App\Models\Fee\DiscountScheme;
use App\Models\Promotions\Offer;
use App\Services\Promotions\CardRenderer;
use App\Services\Promotions\OfferService;
use App\Services\Promotions\OfferStats;
use App\Services\Promotions\OfferText;
use App\Support\Database\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OfferController extends PromotionsController
{
    public function index(Request $request): Response
    {
        $q = is_string($v = $request->input('filter.q')) ? trim($v) : '';
        $status = (string) $request->input('filter.status', '');
        $rows = Offer::query()->visible()->join('discount_schemes as s', 's.id', '=', 'offers.discount_scheme_id')
            ->when($q !== '', fn ($w) => $w->where('offers.name', Sql::ilike(), '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%'))
            ->orderByDesc('offers.created_at')
            ->get(['offers.*', 's.type as s_type', 's.value as s_value', 's.valid_from as s_from', 's.valid_to as s_to', 's.max_redemptions as s_cap', 's.is_active as s_active', 's.requires_approval as s_appr']);
        $stats = OfferStats::for($rows->pluck('id')->all());
        $kinds = DB::table('discount_scheme_fee_kinds')->forCompany()->whereIn('discount_scheme_id', $rows->pluck('discount_scheme_id'))->get(['discount_scheme_id', 'fee_kind'])->groupBy('discount_scheme_id');

        $data = $rows->map(function (Offer $o) use ($stats, $kinds) {
            $scheme = (object) ['type' => $o->s_type, 'value' => $o->s_value, 'valid_from' => $o->s_from, 'valid_to' => $o->s_to, 'max_redemptions' => $o->s_cap, 'is_active' => $o->s_active, 'requires_approval' => $o->s_appr];

            return $this->offerCard($o, $scheme, $kinds->get($o->discount_scheme_id, collect())->pluck('fee_kind')->all(), $stats[$o->id]);
        })->when($status !== '', fn ($c) => $c->where('status', $status))->values();

        return Inertia::render('Promotions/Offers/Index', [
            'offers' => $data,
            'totals' => ['active' => $data->where('status', 'active')->count(), 'sent' => $data->sum(fn ($o) => $o['stats']['people']), 'redeemed' => $data->sum(fn ($o) => $o['stats']['redeemed'])],
            'can' => ['manage' => $request->user()->can('promotions.manage'), 'send' => $request->user()->can('promotions.send')],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Promotions/Offers/Form', $this->formProps(null));
    }

    public function store(OfferRequest $request, OfferService $offers): RedirectResponse
    {
        $offer = $offers->create($request->fields());

        return redirect()->route('promotions.show', $offer)->with('success', __('Offer ":name" is ready. Now make coupons and cards.', ['name' => $offer->name]));
    }

    public function edit(Offer $offer): Response
    {
        return Inertia::render('Promotions/Offers/Form', $this->formProps($this->visible($offer)));
    }

    public function update(OfferRequest $request, Offer $offer, OfferService $offers): RedirectResponse
    {
        $offers->update($this->visible($offer), $request->fields());

        return redirect()->route('promotions.show', $offer)->with('success', __('Offer saved.'));
    }

    public function pause(Request $request, Offer $offer, OfferService $offers): RedirectResponse
    {
        $offers->pause($this->visible($offer), $request->boolean('paused'));

        return back()->with('success', $offer->is_paused ? __('Offer paused. Its coupons stop working until you resume it.') : __('Offer resumed.'));
    }

    public function destroy(Offer $offer, OfferService $offers): RedirectResponse
    {
        $offers->delete($this->visible($offer));

        return redirect()->route('promotions.index')->with('success', __('Offer deleted.'));
    }

    public function show(Request $request, Offer $offer, CouponListing $listing): Response
    {
        $this->visible($offer);
        $scheme = DB::table('discount_schemes')->forCompany()->where('id', $offer->discount_scheme_id)->first();
        $kinds = DB::table('discount_scheme_fee_kinds')->forCompany()->where('discount_scheme_id', $offer->discount_scheme_id)->pluck('fee_kind')->all();
        $stats = OfferStats::for([$offer->id])[$offer->id];
        $model = new DiscountScheme(['value' => $scheme->value]);
        $model->type = DiscountType::from($scheme->type);

        return Inertia::render('Promotions/Offers/Show', [
            'offer' => $this->offerCard($offer, $scheme, $kinds, $stats) + [
                'text' => OfferText::build($offer, $model, $kinds),
                'headline_en' => $offer->headline_en, 'headline_ur' => $offer->headline_ur, 'terms_en' => $offer->terms_en, 'terms_ur' => $offer->terms_ur,
                'branches' => $offer->scopeIds('offer_branches', 'branch_id') === [] ? [] : DB::table('branches')->whereIn('id', $offer->scopeIds('offer_branches', 'branch_id'))->pluck('name')->all(),
                'programs' => DB::table('programs')->whereIn('id', $offer->scopeIds('offer_programs', 'program_id'))->pluck('name')->all(),
                'courses' => DB::table('courses')->whereIn('id', $offer->scopeIds('offer_courses', 'course_id'))->pluck('name')->all(),
                'is_paused' => $offer->is_paused,
            ],
            'coupons' => $listing->page($offer, $request),
            'png' => CardRenderer::pngAvailable(),
            'designs' => Offer::DESIGNS,
            'can' => ['manage' => $request->user()->can('promotions.manage'), 'send' => $request->user()->can('promotions.send')],
        ]);
    }

    /** @return array<string, mixed> */
    private function formProps(?Offer $offer): array
    {
        $scheme = $offer ? DB::table('discount_schemes')->forCompany()->where('id', $offer->discount_scheme_id)->first() : null;
        $today = now();

        return [
            'offer' => $offer ? [
                'id' => $offer->id, 'name' => $offer->name, 'type' => $scheme->type, 'value' => (string) (float) $scheme->value,
                'fee_kinds' => DB::table('discount_scheme_fee_kinds')->forCompany()->where('discount_scheme_id', $offer->discount_scheme_id)->pluck('fee_kind')->all(),
                'valid_from' => $scheme->valid_from, 'valid_to' => $scheme->valid_to, 'max_redemptions' => $scheme->max_redemptions,
                'requires_approval' => (bool) $scheme->requires_approval, 'one_per_student' => $offer->one_per_student, 'stackable' => $offer->stackable,
                'branch_ids' => $offer->scopeIds('offer_branches', 'branch_id'), 'program_ids' => $offer->scopeIds('offer_programs', 'program_id'), 'course_ids' => $offer->scopeIds('offer_courses', 'course_id'),
                'headline_en' => $offer->headline_en, 'headline_ur' => $offer->headline_ur, 'terms_en' => $offer->terms_en, 'terms_ur' => $offer->terms_ur, 'design' => $offer->design, 'accent' => $offer->accent,
            ] : [
                'id' => null, 'name' => '', 'type' => 'percent', 'value' => '20', 'fee_kinds' => ['registration'], 'valid_from' => $today->toDateString(), 'valid_to' => $today->addMonths(2)->toDateString(),
                'max_redemptions' => null, 'requires_approval' => false, 'one_per_student' => true, 'stackable' => false, 'branch_ids' => [], 'program_ids' => [], 'course_ids' => [],
                'headline_en' => null, 'headline_ur' => null, 'terms_en' => null, 'terms_ur' => null, 'design' => 'classic', 'accent' => '#0A66C2',
            ],
            'branches' => $this->options('branches', 'name', true),
            'programs' => $this->options('programs'),
            'courses' => $this->options('courses'),
            'designs' => Offer::DESIGNS,
            'png' => CardRenderer::pngAvailable(),
        ];
    }
}
