<?php

namespace App\Http\Controllers\Promotions;

use App\Http\Requests\Promotions\SendRequest;
use App\Models\Crm\Lead;
use App\Models\Crm\MarketingContact;
use App\Models\Promotions\Coupon;
use App\Models\Promotions\Offer;
use App\Models\Student\Student;
use App\Services\Promotions\CardRenderer;
use App\Services\Promotions\CouponService;
use App\Services\Promotions\OfferSender;
use App\Services\Promotions\OfferText;
use App\Services\Promotions\Recipients;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** "Send offer": choose a coupon, the people (from a profile, an inquiry or a search), the channels; preview; decide at that moment. */
class SendController extends PromotionsController
{
    public function create(Request $request): Response
    {
        $today = now()->toDateString();
        $offers = Offer::query()->visible()->where('is_paused', false)->join('discount_schemes as s', 's.id', '=', 'offers.discount_scheme_id')
            ->where('s.is_active', true)->where(fn ($w) => $w->whereNull('s.valid_to')->orWhere('s.valid_to', '>=', $today))
            ->orderByDesc('offers.created_at')->get(['offers.*', 's.type as s_type', 's.value as s_value', 's.valid_to as s_to']);
        $kinds = DB::table('discount_scheme_fee_kinds')->forCompany()->whereIn('discount_scheme_id', $offers->pluck('discount_scheme_id'))->get(['discount_scheme_id', 'fee_kind'])->groupBy('discount_scheme_id');
        $shared = Coupon::query()->whereIn('offer_id', $offers->pluck('id'))->where('kind', 'shared')->where('is_void', false)->orderByDesc('created_at')->get(['id', 'offer_id', 'code', 'expires_on'])->groupBy('offer_id');

        $preselect = [];
        foreach (['student' => 'student', 'lead' => 'lead', 'contact' => 'contact'] as $param => $type) {
            foreach ((array) $request->query($param, []) as $id) {
                $preselect[] = ['type' => $type, 'id' => (string) $id];
            }
        }

        return Inertia::render('Promotions/Send', [
            'offers' => $offers->map(function (Offer $o) use ($kinds, $shared) {
                $scheme = new \App\Models\Fee\DiscountScheme(['value' => $o->s_value]);
                $scheme->type = \App\Enums\DiscountType::from($o->s_type);
                $t = OfferText::build($o, $scheme, $kinds->get($o->discount_scheme_id, collect())->pluck('fee_kind')->all());

                return ['id' => $o->id, 'name' => $o->name, 'value' => $t['value_en'], 'headline' => $t['headline_en'], 'until' => $o->s_to, 'design' => $o->design,
                    'coupons' => $shared->get($o->id, collect())->take(15)->map(fn ($c) => ['id' => $c->id, 'code' => $c->code])->values()];
            })->values(),
            'people' => $this->describe($preselect),
            'selectedOffer' => $request->query('offer'),
            'bodies' => ['en' => OfferSender::defaultBody('en'), 'ur' => OfferSender::defaultBody('ur')],
            'png' => CardRenderer::pngAvailable(),
        ]);
    }

    /** JSON: quick search over students, inquiries and marketing contacts the user may see, with their channel consent. */
    public function people(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($term)).'%';
        $refs = [];
        foreach (Student::query()->search($term)->limit(8)->pluck('id') as $id) {
            $refs[] = ['type' => 'student', 'id' => $id];
        }
        foreach (Lead::query()->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', $term).'%'))->limit(6)->pluck('id') as $id) {
            $refs[] = ['type' => 'lead', 'id' => $id];
        }
        foreach (MarketingContact::query()->whereRaw('lower(name) like ?', [$like])->limit(4)->pluck('id') as $id) {
            $refs[] = ['type' => 'contact', 'id' => $id];
        }

        return response()->json(['data' => $this->describe($refs)]);
    }

    /** JSON preview: the exact message for the first person, who can be reached on which channel, and where the card image is. */
    public function preview(SendRequest $request): JsonResponse
    {
        $v = $request->validated();
        $offer = Offer::query()->visible()->findOrFail($v['offer_id']);
        $coupon = $v['coupon_id'] ?? null ? Coupon::query()->where('offer_id', $offer->id)->where('is_void', false)->findOrFail($v['coupon_id']) : null;
        $people = Recipients::load($v['recipients']);
        abort_if($people === [], 404);

        $sender = app(OfferSender::class);
        $first = $people[0];
        $personal = $coupon === null ? Coupon::query()->where('offer_id', $offer->id)->where('recipient_type', $first['type'])->where('recipient_id', $first['id'])->first() : null;
        $code = ($coupon ?? $personal)?->code;
        $text = $sender->render($offer, $v['body'], $v['locale'], $first['name'], $code, ($coupon ?? $personal)?->expires_on?->toDateString());

        return response()->json([
            'message' => $text['body'], 'subject' => (['subject'] ?? null) ?: $text['subject'], 'code' => $code, 'new_code' => $code === null,
            'people' => collect($people)->map(fn ($p) => ['type' => $p['type'], 'id' => $p['id'], 'name' => $p['name'], 'channels' => $p['channels']])->all(),
            'card' => ['png' => CardRenderer::pngAvailable(), 'coupon' => ($coupon ?? $personal)?->id],
            'wa_link' => null,
        ]);
    }

    public function store(SendRequest $request, OfferSender $sender): RedirectResponse
    {
        $v = $request->validated();
        $offer = Offer::query()->visible()->findOrFail($v['offer_id']);
        $r = $sender->send($offer, $v['recipients'], $v['channels'], $v['body'], $v['locale'], $v['coupon_id'] ?? null, $v['subject'] ?? null);

        $msg = __(':queued message(s) queued for :people person(s).', ['queued' => $r['queued'], 'people' => $r['people']]);
        if ($r['skipped'] > 0) {
            $msg .= ' '.__(':n skipped because the person did not agree to that channel.', ['n' => $r['skipped']]);
        }
        if ($r['duplicates'] > 0) {
            $msg .= ' '.__(':n already sent today.', ['n' => $r['duplicates']]);
        }

        return redirect()->route('promotions.show', $offer)->with($r['queued'] > 0 ? 'success' : 'error', $msg);
    }

    /**
     * @param  list<array{type: string, id: string}>  $refs
     * @return list<array<string, mixed>>
     */
    private function describe(array $refs): array
    {
        return collect(Recipients::load($refs))->map(function ($p) {
            $model = $p['model'];
            $sub = match ($p['type']) {
                'student' => $model->admission_no ?? '',
                'lead' => 'Inquiry'.($model->phone ? ' · '.$model->phone : ''),
                default => 'Contact'.($model->phone ? ' · '.$model->phone : ''),
            };

            return ['type' => $p['type'], 'id' => $p['id'], 'name' => $p['name'], 'sub' => $sub, 'channels' => $p['channels']];
        })->values()->all();
    }
}
