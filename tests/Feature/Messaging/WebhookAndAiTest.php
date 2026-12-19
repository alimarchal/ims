<?php

namespace Tests\Feature\Messaging;

use App\Models\Platform\Setting;
use App\Services\Messaging\Ai\AiAssistant;
use App\Services\Messaging\Ai\PiiScrubber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WebhookAndAiTest extends MessagingTestCase
{
    private function sign(string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $body, 'appsecret');
    }

    private function hook(array $payload, ?string $sig = null)
    {
        $raw = json_encode($payload);

        return $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig ?? $this->sign($raw)], $raw);
    }

    public function test_handshake_requires_the_verify_token(): void
    {
        config(['messaging.whatsapp.verify_token' => 'secret-verify']);

        $this->get('/api/v1/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=secret-verify&hub_challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/api/v1/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=1')->assertForbidden();
    }

    public function test_forged_or_unsigned_posts_are_rejected_and_change_nothing(): void
    {
        config(['messaging.whatsapp.app_secret' => 'appsecret']);
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $st = $this->makeStudent($c, $b);

        $payload = ['entry' => [['changes' => [['value' => ['messages' => [['id' => 'm1', 'from' => '923001234567', 'text' => ['body' => 'STOP']]]]]]]]];
        $this->hook($payload, 'sha256=deadbeef')->assertForbidden();
        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload))->assertForbidden();

        $this->assertTrue((bool) DB::table('contact_points')->where('student_id', $st->id)->where('kind', 'mobile')->value('whatsapp_opt_in'));
    }

    public function test_stop_keyword_switches_whatsapp_consent_off_and_start_back_on_idempotently(): void
    {
        config(['messaging.whatsapp.app_secret' => 'appsecret']);
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $st = $this->makeStudent($c, $b);

        $stop = ['entry' => [['changes' => [['value' => ['messages' => [['id' => 'wamid.in1', 'from' => '923001234567', 'text' => ['body' => ' stop! ']]]]]]]]];
        $this->hook($stop)->assertOk();
        $this->hook($stop)->assertOk(); // replay
        $this->assertFalse((bool) DB::table('contact_points')->where('student_id', $st->id)->where('kind', 'mobile')->value('whatsapp_opt_in'));
        $this->assertSame(1, DB::table('messaging_webhook_events')->where('kind', 'inbound')->count());

        $start = ['entry' => [['changes' => [['value' => ['messages' => [['id' => 'wamid.in2', 'from' => '923001234567', 'text' => ['body' => 'START']]]]]]]]];
        $this->hook($start)->assertOk();
        $this->assertTrue((bool) DB::table('contact_points')->where('student_id', $st->id)->where('kind', 'mobile')->value('whatsapp_opt_in'));
    }

    public function test_delivery_status_updates_never_move_backwards(): void
    {
        config(['messaging.whatsapp.app_secret' => 'appsecret']);
        ['company' => $c] = $this->setupInstitute();
        $id = (string) Str::uuid7();
        DB::table('message_outbox')->insert(['id' => $id, 'company_id' => $c->id, 'channel' => 'whatsapp', 'to_address' => '+923001234567', 'status' => 'sent', 'sent_at' => now(), 'provider_message_id' => 'wamid.9', 'payload' => '{}']);
        $st = fn (string $s, int $ts) => ['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.9', 'status' => $s, 'timestamp' => $ts]]]]]]]];

        $this->hook($st('read', 1800000200))->assertOk();
        $this->hook($st('delivered', 1800000100))->assertOk();

        $row = DB::table('message_outbox')->where('id', $id)->first();
        $this->assertNotNull($row->read_at);
        $this->assertNotNull($row->delivered_at);

        $this->hook($st('failed', 1800000300))->assertOk();
        $this->assertSame('sent', DB::table('message_outbox')->where('id', $id)->value('status'), 'a delivered message cannot become failed');
    }

    public function test_ai_is_off_without_key_and_without_consent_and_respects_budget(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $ai = app(AiAssistant::class);

        config(['messaging.ai.api_key' => '']);
        $this->assertFalse($ai->available($c->id));

        config(['messaging.ai.api_key' => 'sk-test', 'messaging.ai.daily_calls' => 2]);
        $this->assertFalse($ai->available($c->id), 'company has not consented');
        $this->as($c, $b, fn () => $this->assertThrows(fn () => $ai->draft('reminder', 'fee reminder please', 'en'), \App\Exceptions\RuleViolation::class));

        Setting::put('messaging.ai_enabled', true, 'messaging', null, $c->id);
        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => 'Dear {student_name}, your fee is due.']]]], 200)]);

        $this->as($c, $b, function () use ($ai, $c) {
            $this->assertSame('Dear {student_name}, your fee is due.', $ai->draft('reminder', 'Remind about fee of Ali Raza 0300-1234567 ali@x.com', 'en'));
            $ai->translate('Hello {student_name}', 'ur');
            $this->assertThrows(fn () => $ai->insights(['collected' => 100]), \App\Exceptions\RuleViolation::class); // third call > budget of 2
        });

        Http::assertSent(function ($r) {
            $text = json_encode($r['messages']);

            return ! str_contains($text, '1234567') && ! str_contains($text, 'ali@x.com') && $r->hasHeader('Authorization');
        });
    }

    public function test_pii_scrubber_removes_contacts_but_keeps_placeholders(): void
    {
        $s = (new PiiScrubber)->scrub('Call 0300-1234567 or +92 321 7654321, mail a.b@mail.pk, CNIC 12345-1234567-1, ref https://x.pk/a Dear {student_name} Rs {amount}', ['Raza Ali']);

        $this->assertStringNotContainsString('1234567', $s);
        $this->assertStringNotContainsString('@mail.pk', $s);
        $this->assertStringContainsString('{student_name}', $s);
        $this->assertStringContainsString('{amount}', $s);
    }
}
