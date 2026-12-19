<?php

namespace App\Http\Controllers\Promotions;

use App\Models\Promotions\Coupon;
use App\Models\Promotions\Offer;
use App\Services\Pdf\PdfFactory;
use App\Services\Promotions\CardRenderer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class CardController extends PromotionsController
{
    public function __construct(private readonly CardRenderer $cards) {}

    /** A4 sheet of cards: all active coupons of the offer (or ?coupons=id,id), newest first, 10 per page. */
    public function sheet(Request $request, Offer $offer): Response
    {
        $this->visible($offer);
        [$design, $bw, $lang] = $this->cardOptions($request, $offer);
        $q = Coupon::query()->where('offer_id', $offer->id)->where('is_void', false)->orderBy('created_at')->orderBy('code');
        if ($request->filled('coupons')) {
            $ids = array_values(array_filter(explode(',', (string) $request->query('coupons')), fn ($i) => \Illuminate\Support\Str::isUuid($i)));
            $q->whereIn('id', $ids ?: ['00000000-0000-0000-0000-000000000000']);
        }
        $coupons = $q->limit(200)->get()->all();
        abort_if($coupons === [], 404, __('Make some coupons first.'));

        return PdfFactory::inline($this->cards->sheet($offer, $coupons, $design, $bw, $lang), 'coupon-cards.pdf');
    }

    /** One real coupon as PDF or PNG (WhatsApp image). */
    public function single(Request $request, Coupon $coupon, string $ext): Response
    {
        $offer = $this->visible(Offer::query()->findOrFail($coupon->offer_id));
        [$design, $bw, $lang] = $this->cardOptions($request, $offer);
        $pdf = $this->cards->single($offer, $coupon->code, $coupon->expires_on?->toDateString(), $design, $bw, $lang);

        return $this->deliver($pdf, $ext, 'coupon-'.$coupon->code, $request->boolean('download'));
    }

    /** The card with a sample code (offer wizard and Send screen preview). */
    public function preview(Request $request, Offer $offer, string $ext): Response
    {
        $this->visible($offer);
        [$design, $bw, $lang] = $this->cardOptions($request, $offer);
        $code = null;
        $expires = null;
        if ($request->filled('coupon') && \Illuminate\Support\Str::isUuid((string) $request->query('coupon'))) {
            $c = Coupon::query()->where('offer_id', $offer->id)->find($request->query('coupon'));
            $code = $c?->code;
            $expires = $c?->expires_on?->toDateString();
        }

        return $this->deliver($this->cards->single($offer, $code, $expires, $design, $bw, $lang), $ext, 'coupon-preview', false, 150);
    }

    private function deliver(string $pdf, string $ext, string $name, bool $download, int $dpi = 300): Response
    {
        if ($ext === 'png') {
            $png = $this->cards->png($pdf, $dpi);
            abort_if($png === null, 501, __('This server cannot make images. Download the PDF instead.'));

            return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'.png"']);
        }

        return PdfFactory::inline($pdf, $name.'.pdf');
    }

    /** @return array{0: string, 1: bool, 2: string} */
    private function cardOptions(Request $request, Offer $offer): array
    {
        $v = $request->validate([
            'design' => ['nullable', Rule::in(Offer::DESIGNS)], 'bw' => ['nullable', 'boolean'], 'lang' => ['nullable', Rule::in(CardRenderer::LANGS)],
        ]);

        return [$v['design'] ?? $offer->design, (bool) ($v['bw'] ?? false), $v['lang'] ?? 'both'];
    }
}
