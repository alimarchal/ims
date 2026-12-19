<?php

namespace Tests\Feature\Promotions;

use Illuminate\Support\Facades\DB;

class PublicPageTest extends PromotionsTestCase
{
    public function test_public_page_shows_validity_and_nothing_about_people(): void
    {
        $offer = $this->offer(['terms_en' => 'New admissions only.']);
        $s = $this->student(null, 'Zainab');
        $this->contactFor($s);
        $personal = $this->personal($offer, $s);
        $this->as($this->branchA, fn () => app(\App\Services\Promotions\OfferSender::class)->send($offer, [['type' => 'student', 'id' => $s->id]], ['whatsapp'], '{institute} {code}', 'en', null));

        $html = $this->get('/o/'.strtolower($personal->code))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->getContent();

        $this->assertStringContainsString($personal->code, $html);
        $this->assertStringContainsString('Offer valid', $html);
        $this->assertStringContainsString('20% OFF', $html);
        $this->assertStringContainsString('New admissions only.', $html);
        foreach (['Zainab', 'Khan', '+92300', '923001234567', $s->admission_no, $s->id, $this->branchA->id, 'redeem', 'sent'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "public page must not contain $secret");
        }
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_status_follows_dates_pause_and_void(): void
    {
        $offer = $this->offer();
        $c = $this->shared($offer);

        $this->get('/o/'.$c->code)->assertSee('Offer valid');

        \Carbon\Carbon::setTestNow('2027-05-15');
        $this->get('/o/'.$c->code)->assertSee('Offer has ended');
        \Carbon\Carbon::setTestNow('2027-03-01 10:00:00');

        $this->as($this->branchA, fn () => app(\App\Services\Promotions\OfferService::class)->pause($offer, true));
        $this->get('/o/'.$c->code)->assertSee('not available right now');
    }

    public function test_unknown_and_malformed_codes_look_the_same_and_leak_nothing(): void
    {
        $this->shared($this->offer());
        $a = $this->get('/o/ZZZZ-0000')->assertNotFound()->getContent();
        $b = $this->get('/o/x')->assertNotFound()->getContent();
        $strip = fn (string $h) => preg_replace('/nonce="[^"]*"/', '', $h);
        $this->assertSame($strip($a), $strip($b));
        $this->assertStringContainsString('Offer not found', $a);
        $this->assertStringNotContainsString($this->company->name, $a);
        $this->get('/o/'.str_repeat('A', 60))->assertNotFound();
    }

    public function test_repeated_misses_are_throttled(): void
    {
        for ($i = 0; $i < \App\Http\Controllers\Promotions\PublicOfferController::MISS_LIMIT; $i++) {
            $this->get('/o/MISS-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT))->assertNotFound();
        }
        $this->get('/o/MISS-9999')->assertStatus(429);
    }

    public function test_the_page_is_reachable_without_login_and_needs_no_tenant(): void
    {
        $c = $this->shared($this->offer());
        $this->assertGuest();
        $this->get('/o/'.$c->code)->assertOk();
        $this->assertSame(1, DB::table('coupons')->count());
    }
}
