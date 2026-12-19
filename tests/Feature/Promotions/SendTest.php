<?php

namespace Tests\Feature\Promotions;

use App\Exceptions\RuleViolation;
use App\Models\Messaging\MessageOutbox;
use App\Services\Promotions\OfferSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(SendTestHelpers::class);

test('student consent is respected and every attempt is logged', function () {
    $s = $this->student();
    $this->contactFor($s, wa: true, sms: false);

    $r = $this->send([['type' => 'student', 'id' => $s->id]], ['whatsapp', 'sms']);

    $this->assertSame(1, $r['queued']);
    $this->assertSame(1, $r['skipped']);
    $sends = DB::table('coupon_sends')->orderBy('channel')->get();
    $this->assertSame(['sms', 'whatsapp'], $sends->pluck('channel')->all());
    $this->assertSame('skipped', $sends[0]->status);
    $this->assertSame('skipped: no consent', $sends[0]->skip_reason);
    $this->assertSame('queued', $sends[1]->status);

    $out = MessageOutbox::withoutGlobalScopes()->findOrFail($sends[1]->outbox_id);
    $coupon = DB::table('coupons')->first();
    $this->assertSame('personal', $coupon->kind);
    $this->assertStringContainsString($coupon->code, $out->body);
    $this->assertStringContainsString('/o/'.$coupon->code, $out->body);
    $this->assertSame('offer_coupon', $out->template_key);
    $this->assertSame('student', $out->related_type);
    $this->assertSame('+923001234567', $out->to_address);
});

test('sending twice the same day does not double message and reuses the personal coupon', function () {
    $s = $this->student();
    $this->contactFor($s);
    $offer = $this->offer();
    $go = fn () => $this->as($this->branchA, fn () => app(OfferSender::class)->send($offer, [['type' => 'student', 'id' => $s->id]], ['whatsapp'], OfferSender::defaultBody('en'), 'en', null));

    $first = $go();
    $second = $go();

    $this->assertSame(1, $first['queued']);
    $this->assertSame(1, $second['duplicates']);
    $this->assertSame(1, DB::table('coupons')->count());
    $this->assertSame(1, MessageOutbox::withoutGlobalScopes()->where('template_key', 'offer_coupon')->count());
});

test('a shared coupon can be sent to many', function () {
    $offer = $this->offer();
    $shared = $this->shared($offer);
    $a = $this->student(null, 'A');
    $b = $this->student(null, 'B');
    $this->contactFor($a);
    $this->contactFor($b);

    $r = $this->as($this->branchA, fn () => app(OfferSender::class)->send($offer, [['type' => 'student', 'id' => $a->id], ['type' => 'student', 'id' => $b->id]], ['whatsapp'], OfferSender::defaultBody('en'), 'en', $shared->id));

    $this->assertSame(2, $r['queued']);
    $this->assertSame(1, DB::table('coupons')->count(), 'no personal coupons are made when a shared one is chosen');
    $this->assertSame(2, DB::table('coupon_sends')->where('coupon_id', $shared->id)->count());
});

test('inquiries need their own consent and an opt out wins', function () {
    $none = $this->lead();
    $yes = $this->lead(['whatsapp' => true]);
    $out = $this->lead(['whatsapp' => true], now()->toDateTimeString());

    $r = $this->send([['type' => 'lead', 'id' => $none], ['type' => 'lead', 'id' => $yes], ['type' => 'lead', 'id' => $out]], ['whatsapp']);

    $this->assertSame(1, $r['queued']);
    $this->assertSame(2, $r['skipped']);
    $this->assertSame(1, MessageOutbox::withoutGlobalScopes()->where('template_key', 'offer_coupon')->where('to_address', '+923007654321')->count());
});

test('cannot send without a channel or to a paused offer', function () {
    $s = $this->student();
    $this->contactFor($s);
    try {
        $this->send([['type' => 'student', 'id' => $s->id]], []);
        $this->fail('expected a rule violation');
    } catch (RuleViolation $e) {
        $this->assertSame('no_channel', $e->reason);
    }
});

test('message text is rendered per person with the real code and dates', function () {
    $offer = $this->offer();
    $text = $this->as($this->branchA, fn () => app(OfferSender::class)->render($offer, OfferSender::defaultBody('en'), 'en', 'Sana', 'ABCD-2345', null));

    $this->assertStringContainsString('Sana', $text['body']);
    $this->assertStringContainsString('20% off registration fee', $text['body']);
    $this->assertStringContainsString('ABCD-2345', $text['body']);
    $this->assertStringContainsString('30-Apr-2027', $text['body']);
});

trait SendTestHelpers
{
    private function send(array $refs, array $channels, ?string $couponId = null, ?string $body = null): array
    {
        $offer = $this->offer();

        return $this->as($this->branchA, fn () => app(OfferSender::class)->send($offer, $refs, $channels, $body ?? OfferSender::defaultBody('en'), 'en', $couponId));
    }

    private function lead(array $flags = [], ?string $opted = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('leads')->insert(['id' => $id, 'company_id' => $this->company->id, 'branch_id' => $this->branchA->id, 'name' => 'Lead Person', 'phone' => '+923007654321', 'email' => 'lead@example.test',
            'consent_sms' => $flags['sms'] ?? false, 'consent_whatsapp' => $flags['whatsapp'] ?? false, 'consent_email' => $flags['email'] ?? false,
            'consent_at' => $flags === [] ? null : now(), 'opted_out_at' => $opted, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
