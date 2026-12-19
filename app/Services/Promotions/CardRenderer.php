<?php

namespace App\Services\Promotions;

use App\Enums\DiscountType;
use App\Models\Company;
use App\Models\Fee\DiscountScheme;
use App\Models\Promotions\Coupon;
use App\Models\Promotions\Offer;
use App\Services\Certificates\CertificateQr;
use App\Services\Pdf\PdfFactory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Coupon cards: an A4 sheet (10 cards per page, cut guides), one card as a PDF, and one card as a PNG image for WhatsApp
 * (the PDF rasterised at 300 dpi with pdftoppm, when the server has it). Four designs, colour or black and white,
 * English / Urdu / both. Cards never carry a person's name or any student data; the QR opens `/o/{code}` (validity only).
 */
final class CardRenderer
{
    public const CARD_W = 90;

    public const CARD_H = 54;

    public const LANGS = ['both', 'en', 'ur'];

    public function __construct(private readonly PdfFactory $pdf) {}

    /** @param list<Coupon> $coupons */
    public function sheet(Offer $offer, array $coupons, string $design, bool $bw, string $lang): string
    {
        $cards = array_map(fn (Coupon $c) => $this->data($offer, $c->code, $c->expires_on?->toDateString(), $design, $bw, $lang), $coupons);

        return $this->pdf->fromView('promotions.pdf.sheet', ['cards' => $cards, 'design' => $this->design($design, $offer), 'bw' => $bw], PdfFactory::A4, $bw, 'Coupon cards',
            ['margin_left' => 10, 'margin_right' => 10, 'margin_top' => 9, 'margin_bottom' => 9]);
    }

    /** One card on a card-sized page. $code null = a sample code for the preview. */
    public function single(Offer $offer, ?string $code, ?string $expiresOn, string $design, bool $bw, string $lang): string
    {
        $card = $this->data($offer, $code ?? 'SAMPLE-CODE', $expiresOn, $design, $bw, $lang);
        $config = ['format' => [self::CARD_W, self::CARD_H], 'orientation' => 'P', 'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
            'margin_header' => 0, 'margin_footer' => 0, 'default_font_size' => 8, 'autoPageBreak' => false];

        return $this->pdf->fromView('promotions.pdf.single', ['card' => $card, 'design' => $this->design($design, $offer), 'bw' => $bw], PdfFactory::A4, $bw, 'Coupon card', $config);
    }

    public static function pngAvailable(): bool
    {
        return (new ExecutableFinder)->find('pdftoppm') !== null;
    }

    /** PNG bytes of a one-page PDF, or null when the server cannot rasterise. */
    public function png(string $pdf, int $dpi = 300): ?string
    {
        if (! self::pngAvailable()) {
            return null;
        }
        $dir = storage_path('app/mpdf');
        @mkdir($dir, 0775, true);
        $in = tempnam($dir, 'card');
        file_put_contents($in, $pdf);
        try {
            $p = new Process(['pdftoppm', '-png', '-r', (string) $dpi, '-singlefile', $in, $in.'-img'], null, null, null, 30);
            $p->run();

            return $p->isSuccessful() && is_file($in.'-img.png') ? (string) file_get_contents($in.'-img.png') : null;
        } catch (Throwable) {
            return null;
        } finally {
            @unlink($in);
            @unlink($in.'-img.png');
        }
    }

    /** @return array<string, mixed> everything a card template prints */
    public function data(Offer $offer, string $code, ?string $expiresOn, string $design, bool $bw, string $lang): array
    {
        $scheme = DB::table('discount_schemes')->where('id', $offer->discount_scheme_id)->forCompany()->first(['type', 'value', 'valid_to']);
        $kinds = DB::table('discount_scheme_fee_kinds')->where('discount_scheme_id', $offer->discount_scheme_id)->forCompany()->pluck('fee_kind')->all();
        $model = new DiscountScheme(['value' => $scheme->value]);
        $model->type = DiscountType::from($scheme->type);
        $text = OfferText::build($offer, $model, $kinds);
        $company = Company::query()->find($offer->company_id);

        $end = $expiresOn && $scheme->valid_to ? min($expiresOn, $scheme->valid_to) : ($expiresOn ?? $scheme->valid_to);

        return $text + [
            'code' => $code,
            'institute' => (string) ($company?->name ?? ''),
            'logo' => $this->logo($company),
            'qr' => $this->qr(PublicOffers::url($code), $bw),
            'accent' => $bw ? '#000000' : $offer->accent,
            'expires' => $end ? CarbonImmutable::parse($end)->format('d M Y') : null,
            'lang' => in_array($lang, self::LANGS, true) ? $lang : 'both',
            'design' => $design,
            'bw' => $bw,
            'terms_en_short' => mb_substr($text['terms_en'], 0, 110),
            'terms_ur_short' => mb_substr($text['terms_ur'], 0, 110),
        ];
    }

    private function design(string $design, Offer $offer): string
    {
        return in_array($design, Offer::DESIGNS, true) ? $design : $offer->design;
    }

    private function qr(string $url, bool $bw): ?string
    {
        try {
            return 'data:image/svg+xml;base64,'.base64_encode(CertificateQr::svg($url, '#000000'));
        } catch (Throwable) {
            return null;
        }
    }

    private function logo(?Company $company): ?string
    {
        if ($company?->logo_path === null) {
            return null;
        }
        try {
            $disk = Storage::disk('public');
            if ($disk->exists($company->logo_path)) {
                return 'data:'.($disk->mimeType($company->logo_path) ?: 'image/png').';base64,'.base64_encode((string) $disk->get($company->logo_path));
            }
        } catch (Throwable) {
            // a missing logo never blocks a card
        }

        return null;
    }
}
