<?php

use App\Services\Messaging\MessagingSettings;
use App\Services\Online\BookingService;
use App\Services\Online\OnlineTokens;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Online\OnlineHelpers;

uses(OnlineHelpers::class);

/** First bookable date + time of the link's branch. @return array{0: string, 1: string} */
function firstFreeSlot(object $test, string $code, string $branchId): array
{
    $days = $test->getJson("/j/{$code}/slots?branch={$branchId}")->assertOk()->json('dates');
    $day = collect($days)->first(fn ($d) => $d['free'] > 0 && $d['date'] > now()->toDateString());
    $slots = $test->getJson("/j/{$code}/slots?branch={$branchId}&date={$day['date']}")->json('slots');

    return [$day['date'], collect($slots)->first(fn ($s) => $s['free'] > 0)['time']];
}

test('booking creates a CRM appointment with the inquiry, reminder and a manage link', function () {
    ['company' => $c, 'branch' => $b] = $i = $this->onlineInstitute();
    $code = $this->makeLink($c, $b, 'book');
    $token = $this->props("/j/{$code}")['form_token'];
    [$date, $time] = firstFreeSlot($this, $code, $b->id);

    $res = $this->post("/j/{$code}/book", ['purpose' => 'demo_class', 'date' => $date, 'time' => $time, 'name' => 'Bilal Ahmed', 'mobile' => '03451234567',
        'whatsapp_opt_in' => '1', 'website' => '', 'form_token' => $token]);
    $booking = DB::table('online_bookings')->sole();
    $res->assertRedirect(OnlineTokens::manageUrl($booking->id));

    $a = DB::table('appointments')->where('id', $booking->appointment_id)->sole();
    expect($a->kind)->toBe('demo_class')->and($a->status)->toBe('scheduled')->and((int) $a->remind_before_minutes)->toBe(1440)
        ->and($a->lead_id)->toBe($booking->lead_id)
        ->and(CarbonImmutable::parse($a->starts_at)->setTimezone(MessagingSettings::timezone($c->id))->format('Y-m-d H:i'))->toBe("{$date} {$time}")
        ->and(DB::table('leads')->where('id', $booking->lead_id)->value('status'))->toBe('appointment');

    $manage = $this->get(parse_url(OnlineTokens::manageUrl($booking->id), PHP_URL_PATH));
    expect($manage->viewData('page')['component'])->toBe('Public/Booking')
        ->and($manage->viewData('page')['props']['booking']['can_change'])->toBeTrue();
});

test('a full slot cannot be booked twice (capacity) and holidays are closed', function () {
    ['company' => $c, 'branch' => $b] = $this->onlineInstitute('Cap Institute', ['slot_capacity' => 1]);
    $code = $this->makeLink($c, $b, 'book');
    [$date, $time] = firstFreeSlot($this, $code, $b->id);

    $book = function (string $mobile) use ($code, $date, $time) {
        $token = $this->props("/j/{$code}")['form_token'];

        return $this->post("/j/{$code}/book", ['purpose' => 'counselling', 'date' => $date, 'time' => $time, 'name' => 'Visitor One', 'mobile' => $mobile, 'website' => '', 'form_token' => $token]);
    };

    $book('03001112221')->assertRedirect();
    $this->flushLimits();
    $book('03001112222')->assertSessionHas('rule', fn ($r) => $r['reason'] === 'online_slot_taken');
    expect(DB::table('online_bookings')->count())->toBe(1);

    $slot = collect($this->getJson("/j/{$code}/slots?branch={$b->id}&date={$date}")->json('slots'))->firstWhere('time', $time);
    expect($slot['free'])->toBe(0);

    DB::table('holidays')->where('company_id', $c->id)->where('date', $date)->delete();
    DB::table('holidays')->insert(['id' => (string) Str::uuid7(), 'company_id' => $c->id, 'branch_id' => null, 'name' => 'Closed day', 'kind' => 'custom',
        'date' => $date, 'is_closed' => true, 'created_at' => now(), 'updated_at' => now()]);
    expect(app(BookingService::class)->slots($c->id, $b->id, $date))->toBe([]);
});

test('a date that does not exist has no times', function () {
    ['company' => $c, 'branch' => $b] = $this->onlineInstitute();
    $code = $this->makeLink($c, $b, 'book');

    foreach (['2026-99-99', '2026-13-01', 'abc'] as $date) {
        $this->getJson("/j/{$code}/slots?date={$date}")->assertOk()->assertExactJson(['slots' => []]);
    }
});

test('the visitor can move and cancel through the opaque link only', function () {
    ['company' => $c, 'branch' => $b] = $this->onlineInstitute();
    $code = $this->makeLink($c, $b, 'book');
    [$date, $time] = firstFreeSlot($this, $code, $b->id);
    $token = $this->props("/j/{$code}")['form_token'];
    $this->post("/j/{$code}/book", ['purpose' => 'admission', 'date' => $date, 'time' => $time, 'name' => 'Hina Bibi', 'mobile' => '03111234567', 'website' => '', 'form_token' => $token]);
    $booking = DB::table('online_bookings')->sole();
    $path = parse_url(OnlineTokens::manageUrl($booking->id), PHP_URL_PATH);

    $slots = $this->getJson("{$path}/slots?date={$date}")->json('slots');
    $other = collect($slots)->first(fn ($s) => $s['free'] > 0 && $s['time'] !== $time)['time'];
    $this->post("{$path}/reschedule", ['date' => $date, 'time' => $other])->assertRedirect($path);
    $start = CarbonImmutable::parse(DB::table('appointments')->where('id', $booking->appointment_id)->value('starts_at'))->setTimezone(MessagingSettings::timezone($c->id));
    expect($start->format('H:i'))->toBe($other)->and(DB::table('online_bookings')->value('reschedules'))->toBe(1);

    $this->post("{$path}/cancel")->assertRedirect($path);
    expect(DB::table('appointments')->where('id', $booking->appointment_id)->value('status'))->toBe('cancelled');
    $this->post("{$path}/cancel")->assertSessionHas('rule');

    $this->get('/a/'.str_repeat('A', 32))->assertNotFound()->assertInertia(fn ($p) => $p->component('Public/Unavailable'));
});

test('the bookings inbox filters by the status each booking shows', function () {
    ['company' => $c, 'branch' => $b] = $i = $this->onlineInstitute();
    $code = $this->makeLink($c, $b, 'book');
    $token = $this->props("/j/{$code}")['form_token'];
    [$date, $time] = firstFreeSlot($this, $code, $b->id);
    $this->post("/j/{$code}/book", ['purpose' => 'demo_class', 'date' => $date, 'time' => $time, 'name' => 'Bilal Ahmed', 'mobile' => '03451234567',
        'whatsapp_opt_in' => '1', 'website' => '', 'form_token' => $token])->assertRedirect();
    $this->actingAs($this->staff($c->id, $b->id, 'branch_manager'));

    $count = fn (string $status) => count($this->get('/online?tab=bookings&filter[status]='.$status)->assertOk()->viewData('page')['props']['bookings']['data']);

    expect($count('scheduled'))->toBe(1)->and($count('cancelled'))->toBe(0)->and($count('done,scheduled'))->toBe(1);

    DB::table('online_bookings')->update(['cancelled_at' => now()]);
    expect($count('scheduled'))->toBe(0)->and($count('cancelled'))->toBe(1);
});
