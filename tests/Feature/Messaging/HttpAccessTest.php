<?php

namespace Tests\Feature\Messaging;

use App\Models\Messaging\MessageOutbox;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HttpAccessTest extends MessagingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DefaultRoles::sync();
    }

    private function staff(string $companyId, string $branchId, string $role): User
    {
        $u = new User;
        $u->forceFill(['name' => 'S '.Str::random(4), 'email' => Str::lower(Str::random(8)).'@example.test', 'password' => bcrypt('x'), 'company_id' => $companyId,
            'default_branch_id' => $branchId, 'is_active' => true, 'password_changed_at' => now()])->save();
        $u->syncBranches([$branchId]);
        $u->syncRoles([$role]);

        return $u;
    }

    public function test_roles_get_the_documented_permissions(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $recept = $this->staff($c->id, $b->id, 'receptionist');
        $acct = $this->staff($c->id, $b->id, 'accountant');
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');

        $this->assertTrue($recept->can('messages.view') && $recept->can('messages.send'));
        $this->assertFalse($recept->can('messages.settings') || $recept->can('messages.rules') || $recept->can('messages.templates') || $recept->can('ai.use'));
        $this->assertTrue($acct->can('messages.view'));
        $this->assertFalse($acct->can('messages.send'));
        foreach (['messages.view', 'messages.send', 'messages.settings', 'messages.templates', 'messages.rules', 'ai.use'] as $p) {
            $this->assertTrue($mgr->can($p), $p);
        }
    }

    public function test_unauthorised_roles_are_refused_by_direct_url(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $acct = $this->staff($c->id, $b->id, 'accountant');
        $recept = $this->staff($c->id, $b->id, 'receptionist');

        $this->actingAs($acct)->get('/messages')->assertOk();
        $this->actingAs($acct)->get('/messages/compose')->assertForbidden();
        $this->actingAs($acct)->post('/messages/compose/preview', [])->assertForbidden();
        $this->actingAs($recept)->get('/messages/compose')->assertOk();
        foreach (['/messages/settings', '/messages/rules', '/messages/templates', '/messages/templates/fee_overdue', '/messages/ai/status'] as $url) {
            $this->actingAs($recept)->get($url)->assertForbidden();
        }
        $this->actingAs($recept)->put('/messages/settings', [])->assertForbidden();
        $this->actingAs($recept)->postJson('/messages/ai/draft', [])->assertForbidden();
    }

    public function test_outbox_list_is_branch_and_company_isolated_and_actions_404_for_foreign_rows(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $b2 = $this->branch($c, 'B2');
        ['company' => $other, 'branch' => $ob] = $this->setupInstitute('Other');
        $recept = $this->staff($c->id, $b->id, 'receptionist');

        $mk = fn (string $company, ?string $branch, string $to, string $status = 'failed') => tap((string) Str::uuid7(), fn ($id) => DB::table('message_outbox')->insert([
            'id' => $id, 'company_id' => $company, 'branch_id' => $branch, 'channel' => 'email', 'to_address' => $to, 'status' => $status, 'payload' => '{}', 'body' => 'x']));
        $mine = $mk($c->id, $b->id, 'mine@example.test');
        $otherBranch = $mk($c->id, $b2->id, 'otherbranch@example.test');
        $foreign = $mk($other->id, $ob->id, 'foreign@example.test');

        $res = $this->actingAs($recept)->get('/messages')->assertOk();
        $json = json_encode($res->viewData('page')['props']['messages']['data']);
        $this->assertStringContainsString('mine@example.test', $json);
        $this->assertStringNotContainsString('otherbranch@example.test', $json);
        $this->assertStringNotContainsString('foreign@example.test', $json);

        $this->actingAs($recept)->post("/messages/{$otherBranch}/resend")->assertNotFound();
        $this->actingAs($recept)->post("/messages/{$foreign}/resend")->assertNotFound();
        $this->actingAs($recept)->post("/messages/{$mine}/resend")->assertRedirect();
        $this->assertSame('queued', DB::table('message_outbox')->where('id', $mine)->value('status'));
    }

    public function test_outbox_list_uses_a_constant_number_of_queries(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $user = $this->staff($c->id, $b->id, 'branch_manager');
        $st = $this->makeStudent($c, $b);

        $make = function (int $n) use ($c, $b, $st) {
            for ($i = 0; $i < $n; $i++) {
                $this->as($c, $b, fn () => app(Messenger::class)->queue('announcement', $st, ['message' => 'm'.$i], ['whatsapp', 'email']));
            }
        };
        $count = function () use ($user) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user)->get('/messages?per_page=50')->assertOk();

            return count(DB::getQueryLog());
        };
        $make(3);
        $count(); // warm-up (permission / settings caches)
        $few = $count();
        $make(20);
        $many = $count();

        $this->assertSame($few, $many, 'no N+1 on the outbox list');
    }

    public function test_template_editor_rejects_unknown_placeholders_and_saves_valid_text(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        $this->actingAs($mgr)->get('/messages/templates')->assertOk();
        $tpl = DB::table('message_templates')->where('company_id', $c->id)->where('key', 'fee_overdue')->where('channel', 'whatsapp')->where('locale', 'en')->value('id');

        $this->actingAs($mgr)->put("/messages/templates/{$tpl}", ['body' => 'Hi {student_name} {bogus}', 'is_active' => true])->assertSessionHasErrors('body');
        $this->actingAs($mgr)->put("/messages/templates/{$tpl}", ['body' => 'Hi {student_name}, pay {balance}', 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('Hi {student_name}, pay {balance}', DB::table('message_templates')->where('id', $tpl)->value('body'));
        $this->actingAs($mgr)->post("/messages/templates/{$tpl}/reset")->assertRedirect();
        $this->assertStringContainsString('{institute}', DB::table('message_templates')->where('id', $tpl)->value('body'));
    }

    public function test_compose_counts_consent_and_sends_once_per_token(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $user = $this->staff($c->id, $b->id, 'receptionist');
        $this->makeStudent($c, $b, 'One', ['whatsapp' => true, 'email' => true]);
        $this->makeStudent($c, $b, 'Two', ['whatsapp' => false, 'email' => true]);

        $filters = ['statuses' => ['active'], 'channels' => ['whatsapp', 'email'], 'locale' => 'en'];
        $this->actingAs($user)->postJson('/messages/compose/preview', $filters)->assertOk()->assertJson(['total' => 2, 'whatsapp' => 1, 'email' => 2, 'sms' => 0]);

        $token = (string) Str::uuid();
        $payload = $filters + ['body' => 'Closed on Friday', 'subject' => 'Notice', 'token' => $token];
        $this->actingAs($user)->post('/messages/compose', $payload)->assertRedirect('/messages');
        $this->actingAs($user)->post('/messages/compose', $payload)->assertRedirect('/messages'); // double click: same token

        $rows = DB::table('message_outbox')->where('company_id', $c->id)->where('template_key', 'announcement')->get();
        $this->assertCount(4, $rows);
        $this->assertSame(1, $rows->where('channel', 'whatsapp')->where('status', 'skipped')->count());
        $this->assertSame('Notice', $rows->where('channel', 'email')->first()->subject);
    }

    public function test_reminder_rule_crud_enforces_validation_and_uniqueness(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        $this->actingAs($mgr)->get('/messages/rules')->assertOk();

        $rule = ['event' => 'fee_overdue', 'offset_days' => 10, 'template_key' => 'fee_overdue', 'send_time' => '09:30', 'branch_id' => $b->id, 'channels' => ['whatsapp'], 'is_active' => true];
        $this->actingAs($mgr)->post('/messages/rules', ['offset_days' => 0] + $rule)->assertSessionHasErrors('offset_days');
        $this->actingAs($mgr)->post('/messages/rules', ['channels' => []] + $rule)->assertSessionHasErrors('channels');
        $this->actingAs($mgr)->post('/messages/rules', ['branch_id' => null] + $rule)->assertForbidden(); // company-wide rules need branches.view_all
        $this->actingAs($mgr)->post('/messages/rules', $rule)->assertSessionHasNoErrors();
        $dup = $this->actingAs($mgr)->post('/messages/rules', $rule);
        $this->assertSame(303, $dup->getStatusCode(), (string) $dup->getContent());
        $dup->assertSessionHas('rule'); // duplicate -> rule modal
        $this->assertSame(1, DB::table('reminder_rules')->where('company_id', $c->id)->where('offset_days', 10)->count());
    }

    public function test_provider_settings_never_reveal_secrets_and_ai_stays_hidden_without_key(): void
    {
        config(['messaging.whatsapp.access_token' => 'SUPER-SECRET-TOKEN', 'messaging.ai.api_key' => '']);
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');

        $res = $this->actingAs($mgr)->get('/messages/settings')->assertOk();
        $this->assertStringNotContainsString('SUPER-SECRET-TOKEN', json_encode($res->viewData('page')));
        $this->assertTrue($res->viewData('page')['props']['providers']['whatsapp']['keys']['WHATSAPP_ACCESS_TOKEN']);
        $this->assertFalse($res->viewData('page')['props']['providers']['ai']['real']);
        $this->actingAs($mgr)->getJson('/messages/ai/status')->assertOk()->assertJson(['available' => false]);
        $this->actingAs($mgr)->postJson('/messages/ai/draft', ['kind' => 'reminder', 'instruction' => 'remind fees', 'locale' => 'en'])->assertStatus(422)->assertJson(['reason' => 'ai_unavailable']);

        $this->actingAs($mgr)->put('/messages/settings', ['default_channels' => ['email'], 'default_locale' => 'ur', 'daily_cap' => 50, 'ai_enabled' => false,
            'weekly_summary' => ['enabled' => true, 'recipients' => 'a@example.test, b@example.test', 'weekday' => 1, 'hour' => 8]])->assertSessionHasNoErrors();
        $this->assertSame(['a@example.test', 'b@example.test'], \App\Services\Messaging\MessagingSettings::get('weekly_summary', [], $c->id)['recipients']);
    }

    public function test_test_send_in_link_mode_returns_a_wa_me_link_without_network(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');

        $res = $this->actingAs($mgr)->postJson('/messages/settings/test', ['channel' => 'whatsapp', 'address' => '0300-1234567'])->assertOk()->json();

        $this->assertSame('manual', $res['status']);
        $this->assertStringStartsWith('https://wa.me/923001234567?text=', $res['wa_link']);
        $this->actingAs($mgr)->postJson('/messages/settings/test', ['channel' => 'email', 'address' => 'nonsense'])->assertStatus(422);
    }
}
