<?php

namespace Tests\Feature\Promotions;

use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;

class HttpAccessTest extends PromotionsTestCase
{
    public function test_roles_see_only_what_their_permissions_allow(): void
    {
        $offer = $this->offer();
        $recept = $this->cashier('receptionist');
        $teacher = $this->cashier('teacher');
        $accountant = $this->cashier('accountant');
        $manager = $this->cashier('branch_manager');

        $this->actingAs($manager)->get('/promotions')->assertOk();
        $this->actingAs($manager)->get('/promotions/offers/create')->assertOk();
        $this->actingAs($manager)->get('/promotions/offers/'.$offer->id)->assertOk();

        $this->actingAs($recept)->get('/promotions')->assertOk();
        $this->actingAs($recept)->get('/promotions/offers/'.$offer->id)->assertOk();
        $this->actingAs($recept)->get('/promotions/send')->assertOk();
        $this->actingAs($recept)->get('/promotions/offers/create')->assertForbidden();
        $this->actingAs($recept)->post('/promotions/offers', [])->assertForbidden();
        $this->actingAs($recept)->post('/promotions/offers/'.$offer->id.'/coupons', ['mode' => 'shared'])->assertForbidden();
        $this->actingAs($recept)->delete('/promotions/offers/'.$offer->id)->assertForbidden();

        foreach ([$teacher, $accountant] as $u) {
            $this->actingAs($u)->get('/promotions')->assertForbidden();
            $this->actingAs($u)->get('/promotions/send')->assertForbidden();
            $this->actingAs($u)->get('/promotions/offers/'.$offer->id.'/cards.pdf')->assertForbidden();
        }
    }

    public function test_manager_creates_an_offer_with_validation(): void
    {
        $manager = $this->cashier('branch_manager');

        $this->actingAs($manager)->post('/promotions/offers', ['name' => ''])->assertSessionHasErrors(['name', 'type', 'value', 'valid_from', 'valid_to']);
        $this->actingAs($manager)->post('/promotions/offers', ['name' => 'X', 'type' => 'percent', 'value' => 150, 'valid_from' => '2027-03-01', 'valid_to' => '2027-04-01', 'design' => 'classic', 'accent' => '#112233'])
            ->assertSessionHasErrors('value');
        $this->actingAs($manager)->post('/promotions/offers', ['name' => 'X', 'type' => 'flat', 'value' => 1000, 'fee_kinds' => ['tuition'], 'valid_from' => '2027-03-01', 'valid_to' => '2027-02-01', 'design' => 'classic', 'accent' => '#112233'])
            ->assertSessionHasErrors('valid_to');
        $this->actingAs($manager)->post('/promotions/offers', ['name' => 'Flat 1000', 'type' => 'flat', 'value' => 1000, 'fee_kinds' => ['tuition'], 'valid_from' => '2027-03-01', 'valid_to' => '2027-04-01', 'design' => 'bold', 'accent' => '#112233', 'one_per_student' => true])
            ->assertRedirect();

        $this->assertSame(1, DB::table('offers')->where('name', 'Flat 1000')->count());
        $this->assertSame(1000.0, (float) DB::table('discount_schemes')->where('name', 'Flat 1000')->value('value'));
        $this->assertSame(['tuition'], DB::table('discount_scheme_fee_kinds')->where('discount_scheme_id', DB::table('discount_schemes')->where('name', 'Flat 1000')->value('id'))->pluck('fee_kind')->all());
    }

    public function test_another_institute_and_another_branch_cannot_reach_the_offer(): void
    {
        $offer = $this->offer(['name' => 'Branch A only', 'branch_ids' => [$this->branchA->id]]);
        $coupon = $this->shared($offer);
        $other = $this->institute('Rival Institute');
        $rival = $this->staff($other['company'], ['owner'], [$other['branch']]);
        $branchBStaff = $this->cashier('branch_manager', $this->branchB);
        $branchAStaff = $this->cashier('branch_manager', $this->branchA);

        foreach (['/promotions/offers/'.$offer->id, '/promotions/offers/'.$offer->id.'/edit', '/promotions/offers/'.$offer->id.'/cards.pdf', '/promotions/coupons/'.$coupon->id.'/card.pdf'] as $url) {
            $this->actingAs($rival)->get($url)->assertNotFound();
            $this->actingAs($branchBStaff)->get($url)->assertNotFound();
        }
        $this->actingAs($branchBStaff)->post('/promotions/offers/'.$offer->id.'/coupons', ['mode' => 'shared'])->assertNotFound();
        $this->actingAs($branchBStaff)->post('/promotions/offers/'.$offer->id.'/pause', ['paused' => true])->assertNotFound();
        $this->actingAs($branchBStaff)->delete('/promotions/offers/'.$offer->id)->assertNotFound();
        $this->assertFalse((bool) DB::table('offers')->where('id', $offer->id)->value('is_paused'));
        $this->actingAs($branchAStaff)->get('/promotions/offers/'.$offer->id)->assertOk();

        // and the lists do not show it
        $this->actingAs($branchBStaff)->get('/promotions')->assertOk()->assertDontSee('Branch A only');
        $this->actingAs($rival)->get('/promotions')->assertOk()->assertDontSee('Branch A only');
    }

    public function test_send_endpoints_validate_and_queue_with_consent(): void
    {
        $offer = $this->offer();
        $recept = $this->cashier('receptionist');
        $s = $this->student();
        $this->contactFor($s);
        $body = ['offer_id' => $offer->id, 'recipients' => [['type' => 'student', 'id' => $s->id]], 'channels' => ['whatsapp', 'email'], 'locale' => 'en', 'body' => 'Dear {student_name}, use {code} {link}'];

        $this->actingAs($recept)->postJson('/promotions/send/preview', $body)->assertOk()->assertJsonPath('new_code', true)
            ->assertJsonPath('people.0.channels.whatsapp', true)->assertJsonPath('people.0.channels.email', false)
            ->assertJsonPath('message', 'Dear '.$s->first_name.' Khan, use XXXX-XXXX '.rtrim((string) config('app.url'), '/').'/o/XXXX-XXXX');
        $this->assertSame(0, DB::table('coupons')->count(), 'previewing makes no coupon and sends nothing');
        $this->assertSame(0, DB::table('coupon_sends')->count());

        $this->actingAs($recept)->postJson('/promotions/send', array_merge($body, ['channels' => ['fax']]))->assertUnprocessable();
        $this->actingAs($recept)->post('/promotions/send', $body)->assertRedirect();
        $this->assertSame(1, DB::table('coupon_sends')->where('status', 'queued')->count());
        $this->assertSame(1, DB::table('coupon_sends')->where('status', 'skipped')->count());

        // the sender cannot reach people of another branch
        $outsider = $this->student($this->branchB, 'Outsider');
        $this->actingAs($recept)->postJson('/promotions/send/preview', array_merge($body, ['recipients' => [['type' => 'student', 'id' => $outsider->id]]]))->assertNotFound();
    }

    public function test_coupon_check_endpoint_for_the_enrolment_wizard(): void
    {
        $coupon = $this->shared($this->offer(), max: 5);
        $recept = $this->cashier('receptionist');
        $s = $this->student();

        $this->actingAs($recept)->getJson('/promotions/coupons/check?code='.strtolower($coupon->code).'&student_id='.$s->id.'&program_id='.$this->program->id.'&joining_date=2027-03-01')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('value', '20% OFF');
        $this->actingAs($recept)->getJson('/promotions/coupons/check?code=NOPE-0000')->assertOk()->assertJsonPath('ok', false)->assertJsonPath('reason', 'coupon_invalid');
        $this->actingAs($recept)->getJson('/promotions/coupons/check?code='.$coupon->code.'&joining_date=2027-06-01')->assertOk()->assertJsonPath('ok', false);
        $this->actingAs($this->cashier('teacher'))->getJson('/promotions/coupons/check?code='.$coupon->code)->assertForbidden();
    }

    public function test_the_wizard_enrolment_records_the_redemption_over_http(): void
    {
        $coupon = $this->shared($this->offer());
        $recept = $this->cashier('receptionist');
        $s = $this->student();

        $this->actingAs($recept)->postJson('/enrollments/preview', $this->input(['student_id' => $s->id, 'coupon_code' => $coupon->code]))->assertOk()
            ->assertJsonPath('plan.invoices.0.discount', '100.00');
        $this->actingAs($recept)->postJson('/enrollments', $this->input(['student_id' => $s->id, 'coupon_code' => $coupon->code]))->assertCreated();
        $this->assertSame(1, DB::table('coupon_redemptions')->where('coupon_id', $coupon->id)->count());
        $this->actingAs($recept)->postJson('/enrollments/preview', $this->input(['student_id' => $this->student(null, 'N')->id, 'coupon_code' => $coupon->code, 'room_id' => null, 'slot_id' => null]))->assertOk();
    }

    public function test_cards_render_as_pdf_in_every_design_and_black_and_white(): void
    {
        $offer = $this->offer();
        $coupon = $this->shared($offer);
        $this->shared($offer);
        $manager = $this->cashier('branch_manager');

        foreach (['classic', 'bold', 'ticket', 'minimal'] as $design) {
            $res = $this->actingAs($manager)->get('/promotions/offers/'.$offer->id.'/cards.pdf?design='.$design.'&bw=1&lang=ur')->assertOk();
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }
        $this->actingAs($manager)->get('/promotions/coupons/'.$coupon->id.'/card.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($manager)->get('/promotions/offers/'.$offer->id.'/card-preview.pdf')->assertOk();
        $this->actingAs($manager)->get('/promotions/offers/'.$offer->id.'/cards.pdf?design=evil')->assertSessionHasErrors('design');
        if (\App\Services\Promotions\CardRenderer::pngAvailable()) {
            $png = $this->actingAs($manager)->get('/promotions/coupons/'.$coupon->id.'/card.png')->assertOk();
            $this->assertStringStartsWith("\x89PNG", $png->getContent());
        }
    }

    public function test_offers_list_does_not_run_a_query_per_offer(): void
    {
        $manager = $this->cashier('branch_manager');
        foreach (range(1, 3) as $i) {
            $this->shared($this->offer(['name' => 'Offer '.$i]));
        }
        $this->actingAs($manager)->get('/promotions')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($manager)->get('/promotions')->assertOk();
        $few = count(DB::getQueryLog());

        foreach (range(4, 10) as $i) {
            $this->shared($this->offer(['name' => 'Offer '.$i]));
        }
        DB::flushQueryLog();
        $this->actingAs($manager)->get('/promotions')->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many, 'same number of queries for 3 and 10 offers');
    }
}
