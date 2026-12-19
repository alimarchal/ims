<?php

use App\Http\Controllers\Online\PublicSubmitController;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Online\OnlineHelpers;

uses(OnlineHelpers::class);

test('spam is refused: honeypot, too fast, stale, forged and other-link tokens', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $other = $this->makeLink($c, $b);

    $this->register($code, ['website' => 'http://spam.example'])->assertSessionHasErrors('form');
    $this->flushLimits();

    $fresh = $this->get("/j/{$code}/register")->viewData('page')['props']['form_token'];
    $this->post("/j/{$code}/register", ['name' => 'Fast Bot', 'gender' => 'male', 'mobile' => '03001112233', 'consent' => '1', 'form_token' => $fresh])->assertSessionHasErrors('form');
    $this->flushLimits();

    $stale = $this->props("/j/{$code}/register")['form_token'];
    $this->travel(3)->hours();
    $this->register($code, [], $stale)->assertSessionHasErrors('form');
    $this->flushLimits();

    $forged = Crypt::encryptString(json_encode(['s' => 'register|x', 't' => now()->subMinute()->getTimestamp(), 'n' => (string) Str::uuid(), 'c' => null]));
    $this->register($code, [], $forged)->assertSessionHasErrors('form');
    $this->register($code, [], 'not-a-token')->assertSessionHasErrors('form');
    $this->flushLimits();

    $otherToken = $this->props("/j/{$other}/register")['form_token'];
    $this->register($code, [], $otherToken)->assertSessionHasErrors('form');

    expect(DB::table('online_registrations')->count())->toBe(0)->and(DB::table('leads')->count())->toBe(0);
});

test('rate limits per IP (with a sum to answer) and per mobile', function () {
    ['link' => $code] = $this->onlineInstitute();

    foreach (['03001110001', '03001110002', '03001110003'] as $m) {
        $this->register($code, ['mobile' => $m])->assertRedirect();
    }
    $props = $this->props("/j/{$code}/register");
    expect($props['question'])->toMatch('/^\d \+ \d$/');
    [$a, $b] = array_map('intval', explode(' + ', $props['question']));
    $this->register($code, ['mobile' => '03001110004', 'answer' => $a + $b + 1], $props['form_token'])->assertSessionHasErrors('answer');
    $this->register($code, ['mobile' => '03001110004', 'answer' => $a + $b], $props['form_token'])->assertRedirect();
    expect(DB::table('online_registrations')->count())->toBe(4);

    // per mobile: answer the sum like a real visitor, still capped at MOBILE_LIMIT a day
    $this->flushLimits();
    $answered = function (array $data) use ($code) {
        $p = $this->props("/j/{$code}/register");
        if ($p['question'] ?? null) {
            $data['answer'] = array_sum(array_map('intval', explode(' + ', $p['question'])));
        }

        return $this->register($code, $data, $p['form_token']);
    };
    foreach (range(1, PublicSubmitController::MOBILE_LIMIT) as $i) {
        $answered(['mobile' => '03009998887', 'name' => 'Same Number'])->assertSessionDoesntHaveErrors();
    }
    $answered(['mobile' => '03009998887'])->assertSessionHasErrors('mobile');

    $this->flushLimits();
    foreach (range(1, PublicSubmitController::IP_LIMIT) as $i) {
        $this->post("/j/{$code}/register", []);
    }
    $this->post("/j/{$code}/register", [])->assertStatus(429); // the per-minute route throttle answers first
    $this->get("/j/{$code}")->assertOk(); // ...but only for posts: page views keep their own counter
    $this->travel(2)->minutes();
    $this->register($code, ['mobile' => '03005556667'])->assertSessionHasErrors('form');
});

test('the tenant comes from the link: other branches and institutes cannot be targeted', function () {
    ['company' => $c, 'branch' => $main, 'link' => $code] = $this->onlineInstitute();
    $gd = $this->branch($c, 'GD');
    $this->enable($c, $gd);
    ['company' => $other, 'branch' => $otherBranch] = $this->onlineInstitute('Other Institute');
    $foreignProgram = DB::table('programs')->where('company_id', $other->id)->value('id');

    // a branch link ignores a branch id sent by the browser
    $this->register($code, ['branch_id' => $gd->id])->assertRedirect();
    expect(DB::table('online_registrations')->sole()->branch_id)->toBe($main->id);

    // a company-wide link only accepts that company's enabled branches
    $wide = $this->makeLink($c, null);
    $this->flushLimits();
    $this->register($wide, ['branch_id' => $otherBranch->id, 'mobile' => '03001230000'])->assertSessionHasErrors('branch_id');
    $this->flushLimits();
    $this->register($wide, ['branch_id' => $gd->id, 'mobile' => '03001230001'])->assertRedirect();
    $this->flushLimits();
    $this->register($wide, ['branch_id' => $gd->id, 'mobile' => '03001230002', 'program_id' => $foreignProgram])->assertSessionHasErrors('program_id');

    expect(DB::table('online_registrations')->where('company_id', $other->id)->count())->toBe(0)
        ->and(DB::table('online_registrations')->where('branch_id', $gd->id)->count())->toBe(1);
});

test('staff see only their branch and institute; other roles and guests are kept out', function () {
    ['company' => $c, 'branch' => $main, 'link' => $code] = $this->onlineInstitute();
    $gd = $this->branch($c, 'GD');
    ['company' => $other, 'branch' => $otherBranch] = $this->onlineInstitute('Other Institute');
    $this->register($code)->assertRedirect();
    $reg = DB::table('online_registrations')->sole();

    $this->get('/online')->assertRedirect('/login');
    $this->get("/online/{$reg->id}")->assertRedirect('/login');

    $this->actingAs($this->staff($c->id, $main->id, 'teacher'))->get('/online')->assertForbidden();
    $this->actingAs($this->staff($c->id, $main->id, 'receptionist'))->get('/online/settings')->assertForbidden();
    $this->actingAs($this->staff($c->id, $gd->id, 'branch_manager'))->get("/online/{$reg->id}")->assertNotFound();
    $this->actingAs($this->staff($c->id, $gd->id, 'branch_manager'))->post("/online/{$reg->id}/approve")->assertNotFound();
    $this->actingAs($this->staff($other->id, $otherBranch->id, 'branch_manager'))->get("/online/{$reg->id}")->assertNotFound();
    $this->actingAs($this->staff($other->id, $otherBranch->id, 'branch_manager'))->get('/online')
        ->assertInertia(fn ($p) => $p->has('registrations.data', 0));

    $link = DB::table('online_links')->where('code', $code)->value('id');
    $this->actingAs($this->staff($other->id, $otherBranch->id, 'branch_manager'))->get("/online/links/{$link}/qr")->assertNotFound();
});

test('nothing leaks: unknown, paused and switched-off links look the same; an existing student changes nothing', function () {
    ['company' => $c, 'branch' => $b, 'link' => $code] = $this->onlineInstitute();
    $paused = $this->makeLink($c, $b, 'register', ['is_active' => false]);
    $expired = $this->makeLink($c, $b, 'register', ['expires_on' => now()->subDays(2)->toDateString()]);

    foreach (['/j/ZZZZZZZ', "/j/{$paused}", "/j/{$expired}", '/r/'.str_repeat('x', 32), '/j/bad!code'] as $url) {
        $res = $this->get($url);
        expect($res->status())->toBe(404)->and($res->getContent())->not->toContain('Online Institute');
    }

    $this->enable($c, $b, ['book' => false]);
    $this->get("/j/{$code}/book")->assertNotFound();

    // the reply for a mobile that already belongs to a student is the same pending flow
    $this->makeStudent($c, $b, 'Known', ['whatsapp' => true], 'active', '+923001234567');
    $this->flushLimits();
    $res = $this->register($code);
    $res->assertRedirect();
    expect($res->headers->get('Location'))->toStartWith(config('app.url').'/r/');
    $status = $this->get(parse_url($res->headers->get('Location'), PHP_URL_PATH));
    expect(json_encode($status->viewData('page')['props']))->not->toContain('Known')->not->toContain('student');
    expect($status->headers->get('Cache-Control'))->toContain('no-store')->and($status->headers->get('X-Robots-Tag'))->toContain('noindex');
});

test('public routes are exactly the campaign pages and nothing else', function () {
    $public = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $r) => str_starts_with((string) $r->getName(), 'online.'))
        ->reject(fn (Route $r) => in_array('auth', $r->gatherMiddleware(), true))
        ->map(fn (Route $r) => implode('|', array_diff($r->methods(), ['HEAD'])).' '.$r->uri())->sort()->values()->all();

    expect($public)->toBe([
        'GET a/{token}', 'GET a/{token}/slots', 'GET j/{code}', 'GET j/{code}/slots', 'GET j/{code}/{page}', 'GET r/{token}',
        'POST a/{token}/cancel', 'POST a/{token}/reschedule', 'POST j/{code}/book', 'POST j/{code}/coupon', 'POST j/{code}/register',
    ]);

    // every staff route needs a permission
    $staff = collect(app('router')->getRoutes()->getRoutes())->filter(fn (Route $r) => str_starts_with($r->uri(), 'online'));
    foreach ($staff as $r) {
        expect(collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'permission:online.')))->toBeTrue($r->uri());
    }
});

test('browsing the pages does not use up the allowance for sending the form', function () {
    ['link' => $code] = $this->onlineInstitute();
    foreach (range(1, 12) as $i) {
        $this->get("/j/{$code}")->assertOk();
    }
    $this->register($code)->assertRedirect()->assertSessionDoesntHaveErrors();
});
