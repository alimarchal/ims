<?php

namespace App\Services\Promotions;

use App\Enums\DiscountType;
use App\Exceptions\RuleViolation;
use App\Models\Fee\DiscountScheme;
use App\Models\Promotions\Coupon;
use App\Models\Promotions\CouponSend;
use App\Models\Promotions\Offer;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\TemplateRenderer;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * "Send offer": the staff member picks a coupon (shared code, or a personal one made per person), the channels and the wording,
 * sees the preview, and only then presses Send. Consent is respected: students/guardians through Messenger (a missing opt-in is
 * logged as `skipped: no consent` in the outbox), inquiries and marketing contacts through their own consent flags (and opt-out).
 * Every attempt is written to `coupon_sends` so sent / redeemed / expired can be tracked per coupon and per person.
 */
final class OfferSender
{
    public const CHANNELS = ['whatsapp', 'sms', 'email'];

    public function __construct(private readonly Messenger $messenger, private readonly CouponService $coupons, private readonly CardRenderer $cards, private readonly CurrentTenant $tenant, private readonly AuditLogger $audit) {}

    public static function defaultBody(string $locale): string
    {
        return $locale === 'ur'
            ? '{institute}: محترم {student_name}، {offer}۔ کوپن کوڈ {code} {expiry} تک استعمال کریں۔ تفصیل: {link}'
            : '{institute}: Dear {student_name}, {offer}. Use coupon {code} until {expiry}. Details: {link}';
    }

    /**
     * Message text for one person (also the live preview). $code null = the code is made at send time (personal coupons).
     *
     * @return array{body: string, subject: string, code: string}
     */
    public function render(Offer $offer, string $template, string $locale, string $name, ?string $code, ?string $expiresOn): array
    {
        $v = $this->vars($offer, $locale, $name, $code, $expiresOn);

        return ['body' => TemplateRenderer::render($template, $v), 'subject' => TemplateRenderer::render($locale === 'ur' ? '{institute}: خصوصی پیشکش' : '{institute}: a special offer for you', $v), 'code' => $v['code']];
    }

    /**
     * @param  list<array{type: string, id: string}>  $refs
     * @param  list<string>  $channels
     * @param  ?string  $couponId  a shared/batch coupon to send as is; null = a personal coupon per recipient
     * @return array{people: int, queued: int, skipped: int, duplicates: int, details: list<array<string, mixed>>}
     */
    public function send(Offer $offer, array $refs, array $channels, string $template, string $locale, ?string $couponId, ?string $subject = null, bool $attachCard = true): array
    {
        $channels = array_values(array_intersect($channels, self::CHANNELS));
        if ($channels === []) {
            throw new RuleViolation('no_channel', __('Choose at least one channel.'));
        }
        if ($offer->is_paused) {
            throw new RuleViolation('offer_paused', __('This offer is paused. Resume it first.'));
        }
        $people = Recipients::load($refs);
        if ($people === []) {
            throw new RuleViolation('no_recipient', __('Nobody to send to.'));
        }

        $shared = $couponId ? Coupon::query()->where('offer_id', $offer->id)->where('is_void', false)->findOrFail($couponId) : null;
        $userId = $this->tenant->user()?->id;
        $totals = ['people' => count($people), 'queued' => 0, 'skipped' => 0, 'duplicates' => 0, 'details' => []];

        foreach ($people as $p) {
            $coupon = $shared ?? $this->coupons->personal($offer, $p['type'], $p['id'], $p['name']);
            $text = $this->render($offer, $template, $locale, $p['name'], $coupon->code, $coupon->expires_on?->toDateString());
            $attach = $attachCard && in_array('email', $channels, true) ? $this->storeCard($offer, $coupon) : null;
            $dedupe = 'promo:'.$coupon->id.':'.$p['id'].':'.now()->format('Ymd');

            $rows = $p['type'] === 'student'
                ? $this->viaMessenger($p, $channels, $text, $subject, $dedupe, $attach, $userId)
                : $this->viaOwnConsent($p, $channels, $text, $subject, $dedupe, $attach, $userId);

            if ($rows === []) {
                $totals['duplicates']++;
            }
            foreach ($rows as $r) {
                $send = new CouponSend;
                $send->forceFill([
                    'branch_id' => $p['branch_id'], 'coupon_id' => $coupon->id, 'offer_id' => $offer->id, 'recipient_type' => $p['type'], 'recipient_id' => $p['id'],
                    'channel' => $r['channel'], 'status' => $r['status'], 'skip_reason' => $r['reason'], 'outbox_id' => $r['outbox'], 'sent_by' => $userId,
                ])->save();
                $totals[$r['status'] === 'queued' ? 'queued' : 'skipped']++;
                $totals['details'][] = ['name' => $p['name'], 'channel' => $r['channel'], 'status' => $r['status'], 'reason' => $r['reason']];
            }
        }

        $this->audit->log('offer.sent', $offer, ['people' => $totals['people'], 'queued' => $totals['queued'], 'skipped' => $totals['skipped'], 'channels' => $channels]);

        return $totals;
    }

    /** @return array<string, string> */
    private function vars(Offer $offer, string $locale, string $name, ?string $code, ?string $expiresOn): array
    {
        $scheme = DB::table('discount_schemes')->where('id', $offer->discount_scheme_id)->forCompany()->first(['type', 'value', 'valid_to']);
        $kinds = DB::table('discount_scheme_fee_kinds')->where('discount_scheme_id', $offer->discount_scheme_id)->forCompany()->pluck('fee_kind')->all();
        $model = new DiscountScheme(['value' => $scheme->value]);
        $model->type = DiscountType::from($scheme->type);
        $t = OfferText::build($offer, $model, $kinds);
        $end = $expiresOn && $scheme->valid_to ? min($expiresOn, $scheme->valid_to) : ($expiresOn ?? $scheme->valid_to);
        $company = DB::table('companies')->where('id', $offer->company_id)->first(['name', 'short_name']);
        $code ??= 'XXXX-XXXX';

        return [
            'student_name' => $name, 'institute' => (string) ($company->short_name ?: $company->name), 'offer' => $locale === 'ur' ? $t['headline_ur'] : $t['headline_en'],
            'code' => $code, 'expiry' => $end ? CarbonImmutable::parse($end)->format('d-M-Y') : ($locale === 'ur' ? 'اگلے اعلان' : 'further notice'),
            'link' => PublicOffers::url($code),
        ];
    }

    /** @param array<string, mixed> $p @return list<array{channel: string, status: string, reason: ?string, outbox: ?string}> */
    private function viaMessenger(array $p, array $channels, array $text, ?string $subject, string $dedupe, ?string $attach, ?int $userId): array
    {
        /** @var Student $student */
        $student = $p['model'];
        $rows = $this->messenger->queue('offer_coupon', $student, [
            '_body' => $text['body'], '_subject' => $subject ?: $text['subject'], '_dedupe' => $dedupe, '_created_by' => $userId,
            '_related' => ['type' => 'student', 'id' => $student->id], '_extra' => ['kind' => 'offer', 'code' => $text['code']],
        ], $channels, $attach);

        return array_map(fn ($o) => ['channel' => $o->channel->value, 'status' => $o->status->value === 'skipped' ? 'skipped' : 'queued',
            'reason' => $o->status->value === 'skipped' ? mb_substr((string) ($o->error ?: 'skipped'), 0, 60) : null, 'outbox' => $o->id], $rows);
    }

    /** @param array<string, mixed> $p @return list<array{channel: string, status: string, reason: ?string, outbox: ?string}> */
    private function viaOwnConsent(array $p, array $channels, array $text, ?string $subject, string $dedupe, ?string $attach, ?int $userId): array
    {
        $model = $p['model'];
        $rows = [];
        foreach ($channels as $channel) {
            if (! ($p['channels'][$channel] ?? false)) {
                $rows[] = ['channel' => $channel, 'status' => 'skipped', 'reason' => 'skipped: no consent', 'outbox' => null];

                continue;
            }
            $address = $channel === 'email' ? mb_strtolower((string) $model->email) : ContactPoint::normalizePhone((string) $model->phone);
            $outbox = $this->messenger->queueRaw((string) $model->company_id, $model->branch_id, $channel, $address, $channel === 'email' ? ($subject ?: $text['subject']) : null, $text['body'],
                ['kind' => 'offer', 'code' => $text['code'], 'via' => 'self', 'automated' => false], $dedupe.':'.$channel, $userId !== null ? (string) $userId : null, 'offer_coupon');
            if ($outbox === null) {
                continue;
            }
            $rows[] = ['channel' => $channel, 'status' => 'queued', 'reason' => null, 'outbox' => $outbox->id];
        }

        return $rows;
    }

    /** The card as a PDF on the private disk (e-mail attachment). Returns the path relative to the local disk. */
    private function storeCard(Offer $offer, Coupon $coupon): string
    {
        $path = 'promotions/cards/'.$coupon->code.'.pdf';
        Storage::disk('local')->put($path, $this->cards->single($offer, $coupon->code, $coupon->expires_on?->toDateString(), $offer->design, false, 'both'));

        return $path;
    }
}
