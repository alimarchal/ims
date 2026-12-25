<?php

namespace Tests\Feature\Notifications;

use App\Events\Billing\PaymentPosted;
use App\Models\Notifications\UserNotificationPreference;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Notifications\NotificationDigest;
use App\Services\Notifications\Notifier;
use App\Support\Flash;
use App\Support\Rbac\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(NotificationsTestHelpers::class);

beforeEach(function () {
    DefaultRoles::sync();
    config(['notifications.sse_seconds' => 0]); // one-shot stream (no sleeping in tests)
});

test('a user only sees their own notifications never another user or company', function () {
    $a = $this->institute('Alpha Institute');
    $b = $this->institute('Beta Institute');
    $a2 = $this->staff($a['company'], ['receptionist'], [$a['branch']]);
    $this->send($this->u($a), 'success');
    $this->send($a2, 'warning');
    $this->send($this->u($b), 'error');

    $r = $this->actingAs($this->u($a))->getJson('/notifications')->assertOk();
    $this->assertSame(1, $r->json('meta.total'));
    $this->assertSame('success', $r->json('data.0.level'));
    $this->assertSame(1, $r->json('unread'));

    $foreign = DB::table('notifications')->where('notifiable_id', (string) $this->u($b)->id)->value('id');
    $mine = DB::table('notifications')->where('notifiable_id', (string) $a2->id)->value('id');
    $this->actingAs($this->u($a))->postJson("/notifications/{$foreign}/read")->assertNotFound();
    $this->actingAs($this->u($a))->postJson("/notifications/{$mine}/read")->assertNotFound(); // same company, other user
    $this->actingAs($this->u($a))->deleteJson("/notifications/{$foreign}")->assertNotFound();
    $this->assertNull(DB::table('notifications')->where('id', $foreign)->value('read_at'));
});

test('read unread and read all', function () {
    $i = $this->institute();
    $u = $this->u($i);
    $this->send($u, 'info', 'k1');
    $this->send($u, 'urgent', 'k2');
    $id = DB::table('notifications')->where('dedupe_key', 'k1')->value('id');

    $this->actingAs($u)->postJson("/notifications/{$id}/read")->assertOk()->assertJson(['unread' => 1]);
    $this->assertNotNull(DB::table('notifications')->where('id', $id)->value('read_at'));
    $this->actingAs($u)->postJson("/notifications/{$id}/read")->assertOk()->assertJson(['unread' => 1]); // idempotent

    $this->actingAs($u)->getJson('/notifications?unread=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.level', 'urgent');
    $this->actingAs($u)->getJson('/notifications?level=info')->assertOk()->assertJsonPath('meta.total', 1);
    $this->actingAs($u)->postJson('/notifications/read-all')->assertOk()->assertJson(['unread' => 0]);
    $this->actingAs($u)->deleteJson("/notifications/{$id}")->assertOk();
    $this->assertDatabaseMissing('notifications', ['id' => $id]);
});

test('dedupe key stores one row per user', function () {
    $i = $this->institute();
    $this->send($this->u($i), 'info', 'same');
    $this->send($this->u($i), 'info', 'same');
    $this->send($this->u($i), 'info');
    $this->send($this->u($i), 'info');
    $this->assertSame(3, DB::table('notifications')->count());
});

test('preferences default validate and persist', function () {
    $i = $this->institute();
    $u = $this->u($i);
    $this->actingAs($u)->getJson('/notifications/preferences')->assertOk()->assertJson(['sound_enabled' => true, 'volume' => 70, 'quiet_mode' => false, 'muted_levels' => []]);

    $this->actingAs($u)->putJson('/notifications/preferences', ['volume' => 150])->assertUnprocessable()->assertJsonValidationErrors('volume');
    $this->actingAs($u)->putJson('/notifications/preferences', ['muted_levels' => ['bogus']])->assertUnprocessable();

    $this->actingAs($u)->putJson('/notifications/preferences', ['sound_enabled' => false, 'volume' => 35, 'quiet_mode' => true, 'muted_levels' => ['info', 'success']])
        ->assertOk()->assertJson(['sound_enabled' => false, 'volume' => 35, 'quiet_mode' => true, 'muted_levels' => ['info', 'success']]);
    $this->assertSame(35, UserNotificationPreference::query()->find($u->id)->volume);

    // partial update keeps the rest; other users are unaffected
    $this->actingAs($u)->putJson('/notifications/preferences', ['reduced_motion' => true])->assertOk()->assertJson(['reduced_motion' => true, 'volume' => 35]);
    $other = $this->staff($i['company'], ['receptionist'], [$i['branch']]);
    $this->actingAs($other)->getJson('/notifications/preferences')->assertJson(['volume' => 70, 'sound_enabled' => true]);
});

test('feed includes preferences and pages render', function () {
    $i = $this->institute();
    $this->send($this->u($i), 'success');
    $this->actingAs($this->u($i))->getJson('/notifications')->assertJsonStructure(['data', 'meta' => ['total', 'from', 'to'], 'unread', 'preferences' => ['volume']]);
    $this->actingAs($this->u($i))->get('/notifications')->assertOk()->assertInertia(fn ($p) => $p->component('Notifications/Index')->where('unread', 1));
    $this->actingAs($this->u($i))->get('/notifications/settings')->assertOk()->assertInertia(fn ($p) => $p->component('Notifications/Settings'));
});

test('stream requires login and only streams own rows', function () {
    $this->get('/notifications/stream')->assertRedirect('/login');

    $a = $this->institute('Alpha Institute');
    $b = $this->institute('Beta Institute');
    $this->send($this->u($a), 'urgent', 'u1');
    $this->send($this->u($b), 'error', 'b1');

    $res = $this->actingAs($this->u($a))->get('/notifications/stream?after='.urlencode(now()->subMinute()->toIso8601String()))->assertOk();
    $this->assertStringStartsWith('text/event-stream', (string) $res->headers->get('Content-Type'));
    $body = $res->streamedContent();
    $this->assertStringContainsString('event: notification', $body);
    $this->assertStringContainsString('"level":"urgent"', $body);
    $this->assertStringNotContainsString('"level":"error"', $body);
    $this->assertStringContainsString('event: fallback', $body); // built-in/zero-hold mode tells the client to poll
});

test('stream resumes after last event id', function () {
    $i = $this->institute();
    $this->send($this->u($i), 'info', 'e1');
    $cursor = CarbonImmutable::parse(DB::table('notifications')->value('created_at'))->format('Y-m-d\TH:i:s.uP');

    $body = $this->actingAs($this->u($i))->get('/notifications/stream', ['Last-Event-ID' => $cursor])->streamedContent();
    $this->assertStringNotContainsString('event: notification', $body);

    usleep(2000);
    $this->send($this->u($i), 'warning', 'e2');
    $body = $this->actingAs($this->u($i))->get('/notifications/stream', ['Last-Event-ID' => $cursor])->streamedContent();
    $this->assertStringContainsString('"level":"warning"', $body);
});

test('recipients follow permission and branch and the actor is left out', function () {
    $i = $this->institute();
    $b2 = $this->branch($i['company'], 'B2');
    $cashier = $this->staff($i['company'], ['receptionist'], [$i['branch']]);   // payments.collect
    $accountant = $this->staff($i['company'], ['accountant'], [$i['branch']]);  // payments.void
    $otherBranch = $this->staff($i['company'], ['receptionist'], [$b2]);
    $viewer = $this->staff($i['company'], ['viewer'], [$i['branch']]);           // neither

    $notifier = app(Notifier::class);
    $ids = $notifier->recipients('payments.collect', $i['company']->id, $i['branch']->id)->pluck('id')->all();
    $this->assertContains($cashier->id, $ids);
    $this->assertNotContains($otherBranch->id, $ids);
    $this->assertNotContains($viewer->id, $ids);
    $this->assertNotContains($accountant->id, $ids);

    $n = new ImsNotification('urgent', ['en' => 'Paid'], ['en' => 'x'], null, null, $i['company']->id, $i['branch']->id, 'p1');
    $this->actingAs($cashier);
    $notifier->toPermission('payments.collect', $i['company']->id, $i['branch']->id, $n);
    $this->assertSame(0, DB::table('notifications')->where('notifiable_id', (string) $cashier->id)->count(), 'the actor is not notified of their own action');
    $notifier->toPermission('payments.collect', $i['company']->id, $i['branch']->id, $n, excludeActor: false);
    $this->assertSame(1, DB::table('notifications')->where('notifiable_id', (string) $cashier->id)->count());
});

test('domain listeners are registered and never break the caller', function () {
    $this->assertTrue(Event::hasListeners(PaymentPosted::class));
    $i = $this->institute();
    // unknown payment id: the listener swallows it
    event(new PaymentPosted((string) Str::uuid(), $i['company']->id, $i['branch']->id));
    $this->assertSame(0, DB::table('notifications')->count());
});

test('prune command removes old read and very old rows', function () {
    $i = $this->institute();
    foreach (['old_read', 'old_unread', 'fresh'] as $k) {
        $this->send($this->u($i), 'info', $k);
    }
    DB::table('notifications')->where('dedupe_key', 'old_read')->update(['read_at' => now()->subDays(60), 'created_at' => now()->subDays(60)]);
    DB::table('notifications')->where('dedupe_key', 'old_unread')->update(['created_at' => now()->subDays(60)]);

    $this->artisan('ims:notifications:prune')->assertSuccessful();
    $this->assertDatabaseMissing('notifications', ['dedupe_key' => 'old_read']);
    $this->assertDatabaseHas('notifications', ['dedupe_key' => 'old_unread']);
    $this->assertDatabaseHas('notifications', ['dedupe_key' => 'fresh']);

    DB::table('notifications')->where('dedupe_key', 'old_unread')->update(['created_at' => now()->subDays(200)]);
    $this->artisan('ims:notifications:prune')->assertSuccessful();
    $this->assertDatabaseMissing('notifications', ['dedupe_key' => 'old_unread']);
});

test('flash helper shares every type with inertia', function () {
    $i = $this->institute();
    $this->actingAs($this->u($i))->withSession(['success' => 'Saved', 'warning' => 'Careful', 'info' => 'FYI'])->get('/notifications')
        ->assertInertia(fn ($p) => $p->where('flash.success', 'Saved')->where('flash.warning', 'Careful')->where('flash.info', 'FYI')->where('flash.error', null));

    Flash::warning('w');
    Flash::info('i');
    $this->assertSame('w', session('warning'));
    $this->assertSame('i', session('info'));
    $this->expectException(HttpException::class);
    Flash::back('bogus', 'x');
});

test('invalid level is rejected', function () {
    $this->expectException(\InvalidArgumentException::class);
    new ImsNotification('loud', ['en' => 'x']);
});

test('many alerts of one request become one summary', function () {
    $i = $this->institute();
    $u = $this->u($i);
    $digest = app(NotificationDigest::class);
    $n = fn (string $body, string $key) => new ImsNotification('warning', ['en' => 'Status'], ['en' => $body], '/students', 'students', $i['company']->id, $i['branch']->id, $key);
    $send = fn (ImsNotification $x) => app(Notifier::class)->toUsers([$u], $x);
    for ($k = 1; $k <= 200; $k++) {
        $digest->add('frozen', "s{$k}", $n("Student {$k}", "one:{$k}"), $send, fn (int $c) => $n("{$c} students", 'many'));
    }
    $digest->add('dropped', 's1', $n('Only one', 'single'), $send, fn (int $c) => $n('never', 'never'));
    $this->assertSame(0, DB::table('notifications')->count());

    $digest->flush();
    $digest->flush(); // nothing left
    $this->assertSame(['many', 'single'], DB::table('notifications')->orderBy('dedupe_key')->pluck('dedupe_key')->all());
    $this->assertStringContainsString('200 students', (string) DB::table('notifications')->where('dedupe_key', 'many')->value('data'));
});

test('streams never take more workers than allowed', function () {
    config(['notifications.sse_seconds' => 1, 'notifications.sse_interval' => 1, 'notifications.sse_max' => 1]);
    $u = $this->u($this->institute());

    $held = Cache::lock('ims:sse:slot:1', 60);
    $this->assertTrue($held->get());
    $this->assertStringContainsString('"busy":true', $this->actingAs($u)->get('/notifications/stream')->streamedContent());

    $held->release();
    $this->assertStringContainsString('event: bye', $this->actingAs($u)->get('/notifications/stream')->streamedContent());
    $this->assertTrue(Cache::lock('ims:sse:slot:1', 5)->get(), 'the place is given back');
});

test('a stream that fails before its loop gives the place back', function () {
    config(['notifications.sse_seconds' => 1, 'notifications.sse_interval' => 1, 'notifications.sse_max' => 1]);
    $u = $this->u($this->institute());
    $this->partialMock(Notifier::class, fn ($m) => $m->shouldReceive('inbox')->andThrow(new \RuntimeException('database gone')));
    $res = $this->actingAs($u)->get('/notifications/stream')->assertOk();

    $level = ob_get_level();
    $failed = false;
    try {
        $res->streamedContent();
    } catch (\RuntimeException) {
        $failed = true;
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }
    $this->assertTrue($failed);
    $this->assertTrue(Cache::lock('ims:sse:slot:1', 5)->get(), 'the place is given back');
});

trait NotificationsTestHelpers
{
    /** @var array<string, User> */
    private array $users = [];

    /** One signed-in-able member (current password, unlike the onboarding owner) per institute. */
    private function u(array $institute): User
    {
        return $this->users[$institute['company']->id] ??= $this->staff($institute['company'], ['branch_manager'], [$institute['branch']]);
    }

    private function send(User $to, string $level = 'info', ?string $key = null, ?string $branchId = null): void
    {
        app(Notifier::class)->toUsers([$to], new ImsNotification($level, ['en' => 'Hello', 'ur' => 'سلام'], ['en' => 'Body'], '/students', 'students', $to->company_id, $branchId, $key));
    }
}
