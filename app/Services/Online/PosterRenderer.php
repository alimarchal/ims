<?php

namespace App\Services\Online;

use App\Models\Online\OnlineLink;
use App\Services\Certificates\CertificateQr;
use App\Services\Pdf\PdfFactory;
use App\Services\Promotions\CardRenderer;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

/** QR code (PNG), A4 poster (PDF, PNG through pdftoppm) and the ready-to-paste WhatsApp text of a campaign link. Offline: no remote assets. */
final class PosterRenderer
{
    public const HEADLINES = [
        'register' => ['en' => 'Register online', 'ur' => 'آن لائن رجسٹریشن'],
        'book' => ['en' => 'Book your visit', 'ur' => 'ملاقات کا وقت لیں'],
        'courses' => ['en' => 'Our courses', 'ur' => 'ہمارے کورسز'],
        'offer' => ['en' => 'Special offer', 'ur' => 'خصوصی آفر'],
    ];

    public function __construct(private readonly PdfFactory $pdf, private readonly CardRenderer $cards) {}

    public static function qrPng(string $text, int $size = 1024): string
    {
        return (new Writer(new GDLibRenderer($size, 4)))->writeString($text, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::Q());
    }

    public static function pngAvailable(): bool
    {
        return CardRenderer::pngAvailable();
    }

    public function pdf(OnlineLink $link, string $lang, ?string $headline): string
    {
        $c = DB::table('companies')->where('id', $link->company_id)->first(['name', 'short_name', 'phone']);
        $b = $link->branch_id ? DB::table('branches')->where('id', $link->branch_id)->first(['name', 'phone', 'address']) : null;
        $h = self::HEADLINES[$link->page];
        $data = [
            'institute' => (string) $c->name, 'branch' => $b?->name, 'address' => $b?->address, 'phone' => $b->phone ?? $c->phone,
            'headline' => $headline !== null && trim($headline) !== '' ? trim($headline) : $h['en'], 'headline_ur' => $h['ur'], 'lang' => $lang,
            'url' => $link->url(), 'short' => preg_replace('#^https?://#', '', $link->url()), 'coupon' => $link->coupon_code,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(CertificateQr::svg($link->url())),
        ];

        return $this->pdf->fromView('online.poster', $data, PdfFactory::A4, true, 'Poster '.$link->code);
    }

    public function png(string $pdf): ?string
    {
        return $this->cards->png($pdf, 150);
    }

    public static function whatsappText(OnlineLink $link): string
    {
        $h = self::HEADLINES[$link->page];

        return $h['en'].' / '.$h['ur']."\n".$link->url().($link->coupon_code ? "\nCode: ".$link->coupon_code : '');
    }
}
