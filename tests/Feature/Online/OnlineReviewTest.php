<?php

use App\Services\Online\OnlineTokens;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Online\OnlineHelpers;

uses(OnlineHelpers::class);

test('the applicant who agreed gets a confirmation and staff are told', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $staff = $this->staff($c->id, $b->id, 'receptionist');

    $this->register($code)->assertRedirect();

    $out = DB::table('message_outbox')->where('company_id', $c->id)->where('to_address', '+923001234567')->first();
    expect($out)->not->toBeNull()->and($out->body)->toContain(DB::table('online_registrations')->value('reference'));
    expect(DB::table('notifications')->where('notifiable_id', $staff->id)->exists())->toBeTrue();

    $this->flushLimits();
    $this->register($code, ['mobile' => '0301-7654321', 'whatsapp_opt_in' => '0'])->assertRedirect();
    expect(DB::table('message_outbox')->where('to_address', '+923017654321')->where('status', '<>', 'skipped')->exists())->toBeFalse();
});

test('staff approve: the student is admitted, the inquiry admitted and enrolment opens with the coupon', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $this->register($code, ['coupon_code' => 'SUMMER-10'])->assertRedirect();
    $reg = DB::table('online_registrations')->sole();
    $manager = $this->staff($c->id, $b->id, 'branch_manager');

    $this->actingAs($manager)->get('/online')->assertOk()->assertInertia(fn ($p) => $p->component('Online/Inbox')->has('registrations.data', 1));
    $this->actingAs($manager)->get("/online/{$reg->id}")->assertOk()->assertInertia(fn ($p) => $p->where('registration.reference', $reg->reference));

    $res = $this->actingAs($manager)->post("/online/{$reg->id}/approve");
    $student = DB::table('students')->where('company_id', $c->id)->where('first_name', 'Ayesha')->sole();
    $res->assertRedirect(route('enrollments.create', ['student' => $student->id, 'coupon' => 'SUMMER-10']));
    $this->actingAs($manager)->get($res->headers->get('Location'))->assertOk()
        ->assertInertia(fn ($p) => $p->where('prefill.coupon', 'SUMMER-10')->where('student.id', $student->id));

    $after = DB::table('online_registrations')->where('id', $reg->id)->sole();
    expect($after->status)->toBe('approved')->and($after->student_id)->toBe($student->id)->and((int) $after->reviewed_by)->toBe($manager->id)
        ->and(DB::table('leads')->where('id', $reg->lead_id)->value('status'))->toBe('admitted')
        ->and((bool) DB::table('contact_points')->where('student_id', $student->id)->where('value', '+923001234567')->value('whatsapp_opt_in'))->toBeTrue()
        ->and(DB::table('guardians as g')->join('student_guardians as sg', 'sg.guardian_id', '=', 'g.id')->where('sg.student_id', $student->id)->value('g.name'))->toBe('Imran Khan');

    // a second approve (double click) is refused and creates nothing
    $this->actingAs($manager)->post("/online/{$reg->id}/approve")->assertSessionHas('rule');
    expect(DB::table('students')->where('company_id', $c->id)->where('first_name', 'Ayesha')->count())->toBe(1);
});

test('approving a duplicate mobile needs the explicit confirmation', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $this->makeStudent($c, $b, 'Sara', ['whatsapp' => true], 'active', '+923001234567');
    $this->register($code)->assertRedirect();
    $reg = DB::table('online_registrations')->sole();
    $manager = $this->staff($c->id, $b->id, 'branch_manager');

    $this->actingAs($manager)->get("/online/{$reg->id}")->assertInertia(fn ($p) => $p->where('duplicates.0.kind', 'student'));
    $this->actingAs($manager)->post("/online/{$reg->id}/approve")->assertSessionHas('rule');
    expect(DB::table('online_registrations')->value('status'))->toBe('pending');

    $this->actingAs($manager)->post("/online/{$reg->id}/approve", ['confirm_duplicates' => true])->assertRedirect();
    expect(DB::table('online_registrations')->value('status'))->toBe('approved');
});

test('reject needs a reason, closes the new inquiry and is audited', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $this->register($code)->assertRedirect();
    $reg = DB::table('online_registrations')->sole();
    $staff = $this->staff($c->id, $b->id, 'receptionist');

    $this->actingAs($staff)->post("/online/{$reg->id}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($staff)->post("/online/{$reg->id}/reject", ['reason' => 'Spam entry'])->assertRedirect();

    expect(DB::table('online_registrations')->where('id', $reg->id)->value('status'))->toBe('rejected')
        ->and(DB::table('leads')->where('id', $reg->lead_id)->value('status'))->toBe('lost')
        ->and(DB::table('activity_log')->where('event', 'online.registration_rejected')->exists())->toBeTrue();

    $page = $this->get(parse_url(OnlineTokens::statusUrl($reg->id), PHP_URL_PATH));
    expect($page->viewData('page')['props']['registration']['status'])->toBe('rejected')
        ->and(json_encode($page->viewData('page')['props']))->not->toContain('Spam entry');
});

test('staff edit while pending only, with the same masks', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $this->register($code)->assertRedirect();
    $reg = DB::table('online_registrations')->sole();
    $staff = $this->staff($c->id, $b->id, 'receptionist');
    $base = ['name' => 'Ayesha Noor', 'gender' => 'female', 'mobile' => '0300 1234567', 'cnic' => '61101-1234567-8'];

    $this->actingAs($staff)->put("/online/{$reg->id}", ['mobile' => '12'] + $base)->assertSessionHasErrors('mobile');
    $this->actingAs($staff)->put("/online/{$reg->id}", $base)->assertRedirect();
    expect(DB::table('online_registrations')->where('id', $reg->id)->first())->name->toBe('Ayesha Noor')->cnic->toBe('6110112345678');
});
