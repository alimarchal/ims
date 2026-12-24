<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\Campaigns\AudienceBuilder;
use App\Services\Crm\OptOutService;
use Illuminate\Support\Facades\DB;

uses(CrmCampaignTestHelpers::class);

test('campaign excludes people without consent or opted out', function () {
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
});

test('campaign with nobody reachable is refused and receptionist cannot create', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $mgr = $this->staff($c->id, $b->id, 'branch_manager');
    $recept = $this->staff($c->id, $b->id, 'receptionist');
    $this->contactRow($c, $b, 'No', '+923001000021');
    $aud = ['contacts' => ['enabled' => true]];

    $this->actingAs($mgr)->postJson('/crm/campaigns', $this->body($aud))->assertStatus(422);
    $this->actingAs($recept)->postJson('/crm/campaigns', $this->body($aud))->assertForbidden();
    $this->assertSame(0, DB::table('campaigns')->count());
});

test('audience never crosses branch or company', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $b2 = $this->branch($c, 'B2');
    ['company' => $oc, 'branch' => $ob] = $this->setupInstitute('Other Co');
    $mgr = $this->staff($c->id, $b->id, 'branch_manager');
    $this->contactRow($c, $b, 'Mine', '+923001000031', ['whatsapp_consent' => true]);
    $this->contactRow($c, $b2, 'Sibling', '+923001000032', ['whatsapp_consent' => true]);
    $this->contactRow($oc, $ob, 'Foreign', '+923001000033', ['whatsapp_consent' => true]);

    $pv = $this->actingAs($mgr)->postJson('/crm/campaigns/preview', ['audience' => ['contacts' => ['enabled' => true]], 'channels' => ['whatsapp']])->assertOk();
    $this->assertSame(1, $pv->json('sources.contacts.reachable'));
});

test('stop reply opts out contacts and leads and blocks future messages', function () {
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
});

test('audience normalize defaults are safe', function () {
    $a = AudienceBuilder::normalize([]);
    foreach (AudienceBuilder::SOURCES as $s) {
        $this->assertFalse($a[$s]['enabled']);
    }
});

trait CrmCampaignTestHelpers
{
    private function body(array $aud, array $channels = ['whatsapp']): array
    {
        return ['name' => 'Summer', 'audience' => $aud, 'channels' => $channels, 'locale' => 'en', 'body' => 'New batch starts Monday {name}', 'when' => 'now'];
    }
}

test('campaign list filters by name, status and channel and ignores malformed input', function () {
    ['company' => $c, 'branch' => $b] = $this->setupInstitute();
    $this->noDefaultRules($c);
    $mgr = $this->staff($c->id, $b->id, 'branch_manager');
    $this->contactRow($c, $b, 'Yes', '+923001000031', ['whatsapp_consent' => true]);
    $id = $this->actingAs($mgr)->postJson('/crm/campaigns', $this->body(['contacts' => ['enabled' => true]]))->assertSuccessful()->json('id');
    $row = DB::table('campaigns')->where('id', $id)->first(['name', 'status']);

    $count = fn (string $query) => count($this->actingAs($mgr)->get('/crm/campaigns'.$query)->assertOk()->viewData('page')['props']['campaigns']['data']);

    expect($count(''))->toBe(1)
        ->and($count('?filter[q]='.urlencode(mb_substr($row->name, 0, 3)).'&filter[status]='.$row->status.'&filter[channel]=whatsapp'))->toBe(1)
        ->and($count('?filter[q]=no-such-name'))->toBe(0)
        ->and($count('?filter[channel]=email'))->toBe(0)
        ->and($count('?filter[from]=not-a-date&filter[q][]=x'))->toBe(1);
});
