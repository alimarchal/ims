<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\DB;

/** Two requests of one browser at the same time, with real session rows. */
beforeEach(function () {
    config(['session.driver' => 'database', 'ims.security.duplicate_window' => 15]);
    app('session')->forgetDrivers();
    $this->school = $this->institute();
});

test('a background read does not put back an older session: the branch chosen meanwhile stays', function (string $url, array $headers) {
    $this->actingAs($this->school['owner'])->get('/dashboard')->assertOk();
    $before = DB::table('sessions')->sole();

    // while the page reads in the background, "another request" of the same browser switches the branch
    $chosen = base64_encode(serialize(['current_branch_id' => 'chosen meanwhile']));
    $switched = false;
    DB::listen(function ($q) use (&$switched, $before, $chosen): void {
        if (! $switched && str_contains($q->sql, 'branches')) {
            $switched = true;
            DB::table('sessions')->where('id', $before->id)->update(['payload' => $chosen, 'last_activity' => 1]);
        }
    });
    $this->withCookie(config('session.cookie'), $before->id)->withCredentials()->get($url, $headers)->assertOk();

    $after = DB::table('sessions')->where('id', $before->id)->sole();
    expect($switched)->toBeTrue()->and($after->payload)->toBe($chosen)
        ->and((int) $after->last_activity)->toBeGreaterThan(1); // still counts as being used
})->with([
    'list of the bell' => ['/notifications', ['Accept' => 'application/json']],
    'live stream' => ['/notifications/stream', ['Accept' => 'text/event-stream']],
    'page that refreshes itself' => ['/dashboard', ['X-Background' => '1']],
]);

test('a slow page that ends after the switch keeps the new branch and language', function () {
    $second = $this->branch($this->school['company'], 'TWO');
    $owner = $this->school['owner'];
    $this->actingAs($owner)->post('/branch/switch', ['branch_id' => $this->school['branch']->id]);
    $id = DB::table('sessions')->sole()->id;
    $read = fn (): array => json_decode(base64_decode((string) DB::table('sessions')->where('id', $id)->value('payload')), true);

    $switched = false;
    DB::listen(function ($q) use (&$switched, $id, $second, $read): void {
        if (! $switched && str_contains($q->sql, 'students')) {
            $switched = true;
            DB::table('sessions')->where('id', $id)->update(['payload' => base64_encode(json_encode(['current_branch_id' => $second->id, 'locale' => 'ur'] + $read()))]);
        }
    });
    $this->withCookie(config('session.cookie'), $id)->withCredentials()->get('/students')->assertOk();
    expect($switched)->toBeTrue()->and($read()['current_branch_id'])->toBe($second->id)->and($read()['_previous']['url'] ?? '')->toEndWith('/students');
});

test('a click writes the session, and the same person can switch on a second device as well', function () {
    $second = $this->branch($this->school['company'], 'TWO');
    foreach (['desk', 'phone'] as $device) {
        $this->flushSession();
        $this->actingAs($this->school['owner'])->post('/branch/switch', ['branch_id' => $second->id])
            ->assertSessionHas('current_branch_id', $second->id)->assertHeaderMissing('X-Idempotent-Replay');
    }
});

test('signing in starts a new session that is really stored, and signing out ends it', function () {
    $this->get('/login')->assertOk();
    $guest = DB::table('sessions')->sole()->id;
    $as = fn (?string $id) => $this->withCookie(config('session.cookie'), (string) $id)->withCredentials();

    $as($guest)->post('/login', ['email' => $this->school['owner']->email, 'password' => 'secret-123'])->assertRedirect();
    $signedIn = DB::table('sessions')->whereNotNull('user_id')->sole();
    expect($signedIn->id)->not->toBe($guest);

    app('auth')->forgetGuards();
    app('session')->forgetDrivers();
    $as($signedIn->id)->get('/dashboard')->assertOk();
    $as($signedIn->id)->post('/logout')->assertRedirect();
    expect(DB::table('sessions')->where('id', $signedIn->id)->exists())->toBeFalse();
});
