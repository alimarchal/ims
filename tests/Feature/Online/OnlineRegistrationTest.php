<?php

use App\Services\Online\OnlineTokens;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Online\OnlineHelpers;

uses(OnlineHelpers::class);

beforeEach(function () {
    config(['filesystems.disks.private' => ['driver' => 'local', 'root' => storage_path('framework/testing/private')]]);
    Storage::fake('private');
});

test('a registration is stored as pending with campaign data, an inquiry and a status page', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();

    $props = $this->props("/j/{$code}?utm_source=fb");
    expect($props['branches'])->toHaveCount(1)->and($props)->not->toHaveKey('company_id');

    $res = $this->register($code, ['utm' => ['utm_source' => 'fb']]);
    $reg = DB::table('online_registrations')->where('company_id', $c->id)->sole();
    $res->assertRedirect(OnlineTokens::statusUrl($reg->id));

    expect($reg->status)->toBe('pending')
        ->and($reg->mobile)->toBe('+923001234567')
        ->and($reg->branch_id)->toBe($b->id)
        ->and(json_decode($reg->utm, true))->toMatchArray(['utm_campaign' => 'summer', 'utm_source' => 'fb'])
        ->and(DB::table('students')->where('company_id', $c->id)->where('first_name', 'Ayesha')->exists())->toBeFalse();

    $lead = DB::table('leads')->where('id', $reg->lead_id)->sole();
    expect($lead->source)->toBe('facebook')->and((bool) $lead->consent_whatsapp)->toBeTrue()->and($lead->status)->toBe('new');
    expect(DB::table('online_links')->where('code', $code)->value('submissions'))->toBe(1);
    expect(DB::table('activity_log')->where('event', 'online.registration_received')->exists())->toBeTrue();

    $status = $this->get(parse_url(OnlineTokens::statusUrl($reg->id), PHP_URL_PATH));
    $status->assertOk();
    $page = $status->viewData('page');
    expect($page['component'])->toBe('Public/Status')
        ->and($page['props']['registration']['reference'])->toBe($reg->reference)
        ->and($page['props']['registration']['first_name'])->toBe('Ayesha')
        ->and(json_encode($page['props']))->not->toContain('1234567')->not->toContain('Imran');
});

test('sending the same form twice creates one registration', function () {
    ['company' => $c, 'link' => $code] = $this->onlineInstitute();
    $token = $this->props("/j/{$code}/register")['form_token'];

    $first = $this->register($code, [], $token);
    $second = $this->register($code, [], $token);

    expect(DB::table('online_registrations')->where('company_id', $c->id)->count())->toBe(1)
        ->and(DB::table('leads')->where('company_id', $c->id)->count())->toBe(1)
        ->and($second->headers->get('Location'))->toBe($first->headers->get('Location'));
});

test('an existing open inquiry with the same mobile is reused', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $lead = $this->lead($c, $b, 'Ayesha', '+923001234567');

    $this->register($code)->assertRedirect();

    expect(DB::table('leads')->where('company_id', $c->id)->count())->toBe(1)
        ->and(DB::table('online_registrations')->where('company_id', $c->id)->value('lead_id'))->toBe($lead);
});

test('strict validation: masks, lengths, required consent and switched off fields', function () {
    ['branch' => $b, 'company' => $c, 'link' => $code] = $this->onlineInstitute();

    $this->register($code, ['mobile' => '0511234567', 'cnic' => '12345', 'name' => str_repeat('a', 130), 'consent' => '', 'gender' => 'x'])
        ->assertSessionHasErrors(['mobile', 'cnic', 'name', 'consent', 'gender']);

    $this->enable($c, $b, ['fields' => ['cnic' => false]]);
    $this->flushLimits();
    $this->register($code, ['cnic' => '35202-1234567-9'])->assertSessionHasErrors(['cnic']);
    expect(DB::table('online_registrations')->count())->toBe(0);
});

test('photo upload accepts only small images and is served to staff only', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();

    $this->register($code, ['photo' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])->assertSessionHasErrors('photo');
    $this->flushLimits();
    $this->register($code, ['photo' => UploadedFile::fake()->image('big.jpg', 800, 800)->size(5000)])->assertSessionHasErrors('photo');
    $this->flushLimits();
    $this->register($code, ['photo' => UploadedFile::fake()->image('me.jpg', 400, 400)])->assertRedirect();

    $reg = DB::table('online_registrations')->where('company_id', $c->id)->sole();
    expect($reg->photo_path)->toStartWith('online/'.$c->id.'/');
    $this->get("/online/{$reg->id}/photo")->assertRedirect('/login');
    $this->actingAs($this->staff($c->id, $b->id, 'receptionist'))->get("/online/{$reg->id}/photo")->assertOk();
});

test('coupon live check answers only for codes of the link institute', function () {
    ['company' => $c, 'link' => $code] = $this->onlineInstitute();
    ['company' => $other] = $this->onlineInstitute('Other Institute');

    foreach ([[$c, 'OURS-2026'], [$other, 'THEIRS-2026']] as [$company, $coupon]) {
        $schemeId = (string) Str::uuid7();
        DB::table('discount_schemes')->insert(['id' => $schemeId, 'company_id' => $company->id, 'code' => 'promo_'.substr(md5($coupon), 0, 6), 'name' => 'Promo '.$coupon, 'type' => 'percent', 'value' => 10, 'is_active' => true,
            'valid_from' => now()->subDay()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        $offer = (string) Str::uuid7();
        DB::table('offers')->insert(['id' => $offer, 'company_id' => $company->id, 'discount_scheme_id' => $schemeId, 'name' => 'Offer', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('coupons')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'offer_id' => $offer, 'code' => $coupon, 'kind' => 'shared', 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->postJson("/j/{$code}/coupon", ['coupon' => 'ours-2026'])->assertOk()->assertJsonPath('status', 'valid');
    $this->postJson("/j/{$code}/coupon", ['coupon' => 'THEIRS-2026'])->assertOk()->assertExactJson(['status' => 'invalid', 'code' => 'THEIRS-2026']);
    $this->postJson("/j/{$code}/coupon", ['coupon' => 'NOPE-0000'])->assertOk()->assertExactJson(['status' => 'invalid', 'code' => 'NOPE-0000']);

    // a plain fee-discount coupon (no offer) counts too, as it does at enrolment; another institute's stays unknown
    foreach ([[$c, 'FEE-OURS'], [$other, 'FEE-THEIRS']] as [$company, $coupon]) {
        DB::table('discount_schemes')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'code' => 'cp_'.substr(md5($coupon), 0, 6), 'name' => 'Fee '.$coupon, 'type' => 'percent', 'value' => 5,
            'is_active' => true, 'coupon_code' => $coupon, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->postJson("/j/{$code}/coupon", ['coupon' => 'fee-ours'])->assertOk()->assertJsonPath('status', 'valid')->assertJsonPath('headline', 'Fee FEE-OURS');
    $this->postJson("/j/{$code}/coupon", ['coupon' => 'FEE-THEIRS'])->assertOk()->assertExactJson(['status' => 'invalid', 'code' => 'FEE-THEIRS']);
});
