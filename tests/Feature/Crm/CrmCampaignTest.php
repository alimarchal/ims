<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\Campaigns\AudienceBuilder;
use App\Services\Crm\OptOutService;
use Illuminate\Support\Facades\DB;

class CrmCampaignTest extends CrmTestCase
{
    private function body(array $aud, array $channels = ['whatsapp']): array
    {
        return ['name' => 'Summer', 'audience' => $aud, 'channels' => $channels, 'locale' => 'en', 'body' => 'New batch starts Monday {name}', 'when' => 'now'];
    }

    public function test_campaign_excludes_people_without_consent_or_opted_out(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $this->noDefaultRules($c);
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        $yes = $this->contactRow($c, $b, 'Yes', '+923001000011', ['whatsapp_consent' => true]);
        $no = $this->contactRow($c, $b, 'No', '+923001000012');
        $out = $this->contactRow($c, $b, 'Out', '+923001000013', ['whatsapp_consent' => true, 'opted_out_at' => now()]);
        $smsOnly = $this->contactRow($c, $b, 'SmsOnly', '+923001000014', ['sms_consent' => true]);
        $this->makeStudent($c, $b, 'Stud', ['whatsapp' => true], 'active', '+923211000001');
        $this->makeStudent($c, $b, 'NoStud', [], 'active', '+923211000002');

        $aud = ['contacts' => ['enabled' => true], 'students' => ['enabled' => true]];
        $pv = $this->actingAs($mgr)->postJson('/crm/campaigns/preview', ['audience' => $aud, 'channels' => ['whatsapp']])->assertOk();
        $this->assertSame(4, $pv->json('sources.contacts.total'));
        $this->assertSame(1, $pv->json('sources.contacts.reachable'));
        $this->assertSame(1, $pv->json('sources.students.reachable'));

        $id = $this->actingAs($mgr)->postJson('/crm/campaigns', $this->body($aud))->assertSuccessful()->json('id');

        $queued = DB::table('campaign_recipients')->where('campaign_id', $id)->where('status', 'queued')->pluck('source_id')->all();
        $this->assertContains($yes, $queued);
        foreach ([$no, $out, $smsOnly] as $x) {
            $this->assertNotContains($x, $queued);
        }
        $this->assertSame(2, count($queued));
        $this->assertSame(0, DB::table('message_outbox')->where('to_address', '+923001000012')->count());
        $this->assertSame(0, DB::table('message_outbox')->where('to_address', '+923001000013')->count());
        $this->assertSame(1, DB::table('message_outbox')->where('to_address', '+923001000011')->count());
        $body = (string) DB::table('message_outbox')->where('to_address', '+923001000011')->value('body');
        $this->assertStringContainsString('STOP', $body);
    }

    public function test_campaign_with_nobody_reachable_is_refused_and_receptionist_cannot_create(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        $recept = $this->staff($c->id, $b->id, 'receptionist');
        $this->contactRow($c, $b, 'No', '+923001000021');
        $aud = ['contacts' => ['enabled' => true]];

        $this->actingAs($mgr)->postJson('/crm/campaigns', $this->body($aud))->assertStatus(422);
        $this->actingAs($recept)->postJson('/crm/campaigns', $this->body($aud))->assertForbidden();
        $this->assertSame(0, DB::table('campaigns')->count());
    }

    public function test_audience_never_crosses_branch_or_company(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $b2 = $this->branch($c, 'B2');
        ['company' => $oc, 'branch' => $ob] = $this->setupInstitute('Other Co');
        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        $this->contactRow($c, $b, 'Mine', '+923001000031', ['whatsapp_consent' => true]);
        $this->contactRow($c, $b2, 'Sibling', '+923001000032', ['whatsapp_consent' => true]);
        $this->contactRow($oc, $ob, 'Foreign', '+923001000033', ['whatsapp_consent' => true]);

        $pv = $this->actingAs($mgr)->postJson('/crm/campaigns/preview', ['audience' => ['contacts' => ['enabled' => true]], 'channels' => ['whatsapp']])->assertOk();
        $this->assertSame(1, $pv->json('sources.contacts.reachable'));
    }

    public function test_stop_reply_opts_out_contacts_and_leads_and_blocks_future_messages(): void
    {
        ['company' => $c, 'branch' => $b] = $this->setupInstitute();
        $this->noDefaultRules($c);
        $contact = $this->contactRow($c, $b, 'Stopper', '+923001000041', ['whatsapp_consent' => true, 'sms_consent' => true]);

        $r = $this->as($c, null, fn () => app(OptOutService::class)->handleInbound('923001000041', 'stop'));
        $this->assertSame('out', $r);
        $this->assertNotNull(DB::table('marketing_contacts')->where('id', $contact)->value('opted_out_at'));
        $this->assertNull($this->as($c, null, fn () => app(OptOutService::class)->handleInbound('923001000041', 'hello there')));

        $mgr = $this->staff($c->id, $b->id, 'branch_manager');
        $pv = $this->actingAs($mgr)->postJson('/crm/campaigns/preview', ['audience' => ['contacts' => ['enabled' => true]], 'channels' => ['whatsapp', 'sms']])->assertOk();
        $this->assertSame(0, $pv->json('sources.contacts.reachable'));

        $this->as($c, null, fn () => app(OptOutService::class)->handleInbound('923001000041', 'START'));
        $this->assertNull(DB::table('marketing_contacts')->where('id', $contact)->value('opted_out_at'));
    }

    public function test_audience_normalize_defaults_are_safe(): void
    {
        $a = AudienceBuilder::normalize([]);
        foreach (AudienceBuilder::SOURCES as $s) {
            $this->assertFalse($a[$s]['enabled']);
        }
    }
}
