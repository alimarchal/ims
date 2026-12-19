<?php

namespace Tests\Feature\Messaging;

use App\Models\Platform\Setting;
use App\Services\Messaging\Dispatcher;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ReminderScheduler;
use App\Services\Messaging\WeeklyFeeSummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class AutomationTest extends MessagingTestCase
{
    private function outbox(string $companyId)
    {
        return DB::table('message_outbox')->where('company_id', $companyId);
    }

    public function test_reminder_scheduler_is_idempotent_and_skips_paid_void_and_inactive_students(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $this->noDefaultRules($c);
        $today = CarbonImmutable::parse('2026-12-19', 'Asia/Karachi');
        $this->rule($c, 'fee_due', -3, ['whatsapp', 'email']);
        $this->rule($c, 'fee_overdue', 2, ['whatsapp']);

        $due = $this->makeStudent($c, $b, 'Due');
        $this->makeInvoice($c, $b, $due, $today->addDays(3));                         // fee_due -3 matches
        $this->makeInvoice($c, $b, $due, $today->addDays(5));                         // not yet
        $over = $this->makeStudent($c, $b, 'Over');
        $this->makeInvoice($c, $b, $over, $today->subDays(2));                        // overdue +2 matches
        $dropped = $this->makeStudent($c, $b, 'Gone', ['whatsapp' => true], 'dropped');
        $this->makeInvoice($c, $b, $dropped, $today->addDays(3));                     // not active
        $void = $this->makeStudent($c, $b, 'Void');
        $v = $this->makeInvoice($c, $b, $void, $today->addDays(3));
        DB::table('invoices')->where('id', $v)->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => 'x']);

        $s = app(ReminderScheduler::class);
        $first = $s->run($today, $c->id);
        $second = $s->run($today, $c->id);
        $third = $s->run($today, $c->id);

        $this->assertSame(3, $first['queued']);        // due: whatsapp + email, over: whatsapp
        $this->assertSame(0, $second['queued']);
        $this->assertSame(0, $third['queued']);
        $this->assertSame(3, $this->outbox($c->id)->count());
        $this->assertSame(1, $this->outbox($c->id)->where('template_key', 'fee_overdue')->count());
        $this->assertSame(2, $this->outbox($c->id)->where('template_key', 'fee_due_soon')->count());
    }

    public function test_dispatcher_sends_email_marks_sent_and_leaves_wa_link_rows_queued(): void
    {
        Mail::fake();
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $st = $this->makeStudent($c, $b);
        $this->as($c, $b, fn () => app(Messenger::class)->queue('announcement', $st, ['message' => 'Closed Friday'], ['whatsapp', 'email']));

        $r = app(Dispatcher::class)->run(50, $c->id);

        $this->assertSame(1, $r['sent']);
        $this->assertSame('sent', $this->outbox($c->id)->where('channel', 'email')->value('status'));
        $this->assertSame('queued', $this->outbox($c->id)->where('channel', 'whatsapp')->value('status'), 'link mode: staff open the wa.me link');
        Mail::assertSentCount(0); // html mails go through Mail::html (raw), counted as sent via the mailer
    }

    public function test_cloud_failure_retries_with_backoff_then_fails_after_max_attempts(): void
    {
        config(['messaging.whatsapp.mode' => 'cloud', 'messaging.whatsapp.phone_number_id' => '123', 'messaging.whatsapp.access_token' => 'TOKEN', 'messaging.dispatch.max_attempts' => 2]);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 131056, 'message' => 'rate TOKEN']], 429)]);
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $st = $this->makeStudent($c, $b);
        $this->as($c, $b, fn () => app(Messenger::class)->queue('announcement', $st, ['message' => 'Hi'], ['whatsapp']));

        $r1 = app(Dispatcher::class)->run(10, $c->id);
        $row = $this->outbox($c->id)->first();
        $this->assertSame(1, $r1['retried']);
        $this->assertSame('queued', $row->status);
        $this->assertSame(1, $row->attempts);
        $this->assertTrue(now()->parse($row->scheduled_at)->isFuture());
        $this->assertStringNotContainsString('TOKEN', (string) $row->error, 'secrets are scrubbed from stored errors');

        $this->outbox($c->id)->update(['scheduled_at' => now()->subMinute()]);
        $r2 = app(Dispatcher::class)->run(10, $c->id);
        $this->assertSame(1, $r2['failed']);
        $this->assertSame('failed', $this->outbox($c->id)->value('status'));
        Http::assertSent(fn ($req) => str_contains($req->url(), '/123/messages') && $req['template']['name'] === 'ims_announcement');
    }

    public function test_cloud_success_stores_provider_id_and_permanent_error_fails_immediately(): void
    {
        config(['messaging.whatsapp.mode' => 'cloud', 'messaging.whatsapp.phone_number_id' => '123', 'messaging.whatsapp.access_token' => 'T']);
        Http::fakeSequence('graph.facebook.com/*')->push(['messages' => [['id' => 'wamid.1']]], 200)->push(['error' => ['code' => 132001, 'message' => 'template missing']], 400);
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $m = app(Messenger::class);
        $this->as($c, $b, fn () => $m->queue('announcement', $this->makeStudent($c, $b, 'A'), ['message' => 'Hi'], ['whatsapp']));
        $this->as($c, $b, fn () => $m->queue('announcement', $this->makeStudent($c, $b, 'B'), ['message' => 'Hi'], ['whatsapp']));

        $r = app(Dispatcher::class)->run(10, $c->id);

        $this->assertSame(1, $r['sent']);
        $this->assertSame(1, $r['failed']);
        $this->assertSame('wamid.1', $this->outbox($c->id)->where('status', 'sent')->value('provider_message_id'));
    }

    public function test_automated_messages_wait_out_quiet_hours_and_the_daily_cap(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $st = $this->makeStudent($c, $b);
        $this->as($c, $b, fn () => app(Messenger::class)->queue('announcement', $st, ['message' => 'Auto', '_automated' => true], ['email']));

        Setting::put('messaging.quiet_hours', ['start' => '00:00', 'end' => '23:59'], 'messaging', null, $c->id);
        $r = app(Dispatcher::class)->run(10, $c->id);
        $this->assertSame(1, $r['deferred']);
        $row = $this->outbox($c->id)->first();
        $this->assertSame('queued', $row->status);
        $this->assertTrue(now()->parse($row->scheduled_at)->isFuture());

        Setting::put('messaging.quiet_hours', ['start' => '', 'end' => ''], 'messaging', null, $c->id);
        Setting::put('messaging.daily_cap', 1, 'messaging', null, $c->id);
        $this->outbox($c->id)->update(['scheduled_at' => now()->subMinute()]);
        DB::table('message_outbox')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'company_id' => $c->id, 'channel' => 'email', 'to_address' => 'x@example.test', 'status' => 'sent', 'sent_at' => now(), 'payload' => '{}']);
        $r = app(Dispatcher::class)->run(10, $c->id);
        $this->assertSame(1, $r['deferred'], 'cap reached');
    }

    public function test_sms_http_gateway_fills_placeholders_and_normalises_numbers(): void
    {
        config(['messaging.sms.driver' => 'http', 'messaging.sms.http.url' => 'https://sms.example.test/send', 'messaging.sms.sender' => 'IMS',
            'messaging.sms.http.headers' => '{"Authorization":"Bearer k"}']);
        Http::fake(['sms.example.test/*' => Http::response(['id' => 'm1'], 200)]);
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $st = $this->makeStudent($c, $b, 'Sms', ['sms' => true], 'active', '+923007654321');
        $this->as($c, $b, fn () => app(Messenger::class)->queue('announcement', $st, ['message' => 'Quote " test'], ['sms']));

        app(Dispatcher::class)->run(10, $c->id);

        Http::assertSent(fn ($r) => $r['to'] === '+923007654321' && str_contains($r['message'], 'Quote " test') && $r['sender'] === 'IMS' && $r->hasHeader('Authorization'));
        $this->assertSame('sent', $this->outbox($c->id)->value('status'));
    }

    public function test_weekly_summary_groups_unpaid_lines_and_is_not_sent_twice(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $st = $this->makeStudent($c, $b, 'Week');
        $now = CarbonImmutable::parse('2026-12-21 08:05', 'Asia/Karachi'); // Monday
        $this->assertSame([], app(WeeklyFeeSummary::class)->build($c->id, $now->startOfDay())['groups']);
        Setting::put('messaging.weekly_summary', ['enabled' => true, 'recipients' => ['boss@example.test', 'bad'], 'weekday' => 1, 'hour' => 8], 'messaging', null, $c->id);

        $this->assertSame(1, app(WeeklyFeeSummary::class)->run($now, false, $c->id));
        $this->assertSame(0, app(WeeklyFeeSummary::class)->run($now, false, $c->id));
        $this->assertSame(0, app(WeeklyFeeSummary::class)->run($now->setTime(9, 0), false, $c->id), 'only in the configured hour');
        $row = $this->outbox($c->id)->where('template_key', 'weekly_summary')->first();
        $this->assertSame('boss@example.test', $row->to_address);
        $this->assertStringContainsString('Nothing unpaid', $row->body);
    }
}
