<?php

namespace Tests\Feature\Messaging;

use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\TemplateRenderer;
use Illuminate\Support\Facades\DB;

class MessengerTest extends MessagingTestCase
{
    public function test_channel_is_used_only_with_opt_in_and_no_consent_is_logged(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $student = $this->makeStudent($c, $b, 'Sana', ['whatsapp' => true, 'email' => false]);

        $rows = $this->as($c, $b, fn () => app(Messenger::class)->queue('fee_due_soon', $student, ['amount' => 'Rs 1', 'balance' => 'Rs 1', 'due_date' => '25-Dec-2026', 'course' => 'IT'], ['whatsapp', 'email', 'sms']));

        $byChannel = collect($rows)->keyBy(fn ($r) => $r->channel->value);
        $this->assertSame('queued', $byChannel['whatsapp']->status->value);
        $this->assertSame('+923001234567', $byChannel['whatsapp']->to_address);
        $this->assertStringContainsString('Sana Khan', $byChannel['whatsapp']->body);
        $this->assertSame('skipped', $byChannel['email']->status->value);
        $this->assertSame('skipped: no consent', $byChannel['email']->error);
        $this->assertSame('skipped', $byChannel['sms']->status->value);
        $this->assertNull($byChannel['sms']->body);
    }

    public function test_default_channels_log_only_one_skip_when_nothing_is_consented(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $student = $this->makeStudent($c, $b, 'Noor', []);

        $rows = $this->as($c, $b, fn () => app(Messenger::class)->queue('announcement', $student, ['message' => 'Hi']));

        $this->assertCount(1, $rows);
        $this->assertSame('skipped', $rows[0]->status->value);
    }

    public function test_urdu_template_and_dedupe_key_make_it_idempotent(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $student = $this->makeStudent($c, $b);
        $m = app(Messenger::class);
        $vars = ['locale' => 'ur', 'amount' => 'Rs 5', 'balance' => 'Rs 5', 'due_date' => 'x', 'course' => 'y', '_dedupe' => 'fee_due:abc:-3'];

        $first = $this->as($c, $b, fn () => $m->queue('fee_due_soon', $student, $vars, ['whatsapp']));
        $second = $this->as($c, $b, fn () => $m->queue('fee_due_soon', $student, $vars, ['whatsapp']));

        $this->assertCount(1, $first);
        $this->assertSame([], $second);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $first[0]->body);
        $this->assertSame('ur', $first[0]->payload['locale']);
        $this->assertSame(1, MessageOutbox::withoutGlobalScopes()->where('company_id', $c->id)->count());
    }

    public function test_guardian_contact_is_used_when_the_student_has_none(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $student = $this->makeStudent($c, $b, 'Zain', [], 'active', null);
        $g = (string) \Illuminate\Support\Str::uuid7();
        DB::table('guardians')->insert(['id' => $g, 'company_id' => $c->id, 'name' => 'Parent', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('student_guardians')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'company_id' => $c->id, 'student_id' => $student->id, 'guardian_id' => $g, 'relationship' => 'father', 'is_primary' => true, 'is_emergency' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->contact($c, $g, 'mobile', '+923331112233', false, true, false, true, 'guardian_id');

        $rows = $this->as($c, $b, fn () => app(Messenger::class)->queue('announcement', $student, ['message' => 'Hello'], ['whatsapp']));

        $this->assertSame('queued', $rows[0]->status->value);
        $this->assertSame('+923331112233', $rows[0]->to_address);
        $this->assertSame('guardian', $rows[0]->payload['via']);
        $this->assertSame($student->id, $rows[0]->related_id);
    }

    public function test_whatsapp_link_is_built_offline_and_normalises_pakistan_numbers(): void
    {
        $m = app(Messenger::class);

        $this->assertSame('https://wa.me/923001234567?text=Hello%20%26%20bye', $m->whatsappLink('0300-1234567', 'Hello & bye'));
        $this->assertStringStartsWith('https://wa.me/923001234567?', $m->whatsappLink('+92 300 1234567', 'x'));
    }

    public function test_renderer_replaces_placeholders_and_reports_unknown_ones(): void
    {
        $this->assertSame('Hi Ali, owes Rs 5', TemplateRenderer::render('Hi {student_name}, owes {amount}{missing}', ['student_name' => 'Ali', 'amount' => 'Rs 5']));
        $this->assertSame(['nope'], TemplateRenderer::unknown('{student_name} {nope}'));
    }
}
